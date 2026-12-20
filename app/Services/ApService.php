<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\CuadranteMensual;
use App\Support\DestinatariosAvisos;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Support\Facades\DB;

/**
 * Asuntos personales (AP). Mismas reglas que js/services/apService.js.
 * Aprobar / rechazar / cancelar pasan por app_resolver_ausencia (SQL), como en la app original.
 */
class ApService extends AusenciaService
{
    protected function exigeAprobacionAjena(): bool
    {
        return true;
    }

    public const TABLA = 'app_solicitudes_ap';

    public const KIND = 'ap';

    public const COLECCION = 'solicitudesAp';

    /** Días de AP del año: cuota propia del agente > cuota anual > valor por defecto. */
    public function totalDias(Policia $p, int $anio): int
    {
        if ($p->dias_ap_defecto !== null && $p->dias_ap_defecto !== '' && (int) $p->dias_ap_defecto >= 0) {
            return min(366, (int) $p->dias_ap_defecto);
        }
        $cuota = DB::table('app_cuotas')->where('policia_id', $p->id)->where('anio', $anio)->value('dias_ap');
        if ($cuota !== null) {
            return max(0, (int) $cuota);
        }

        return $this->reglas->ap()['diasApDefecto'];
    }

    public function diasRestantes(Policia $p, int $anio, ?int $excluirId = null): int
    {
        $usados = DB::table(self::TABLA)
            ->where('solicitante_id', $p->id)
            ->whereIn('estado', Ausencias::ACTIVOS)
            ->whereBetween('fecha', ["{$anio}-01-01", "{$anio}-12-31"])
            ->when($excluirId, fn ($q) => $q->where('id', '!=', $excluirId))
            ->count();

        return max(0, $this->totalDias($p, $anio) - $usados);
    }

    /** Art. 20–21: mínimo de agentes; viernes/sábado tarde con justo el mínimo → no. */
    public function assertDotacion(string $fecha, string $turno): void
    {
        $min = $this->reglas->ap()['minAgentesEnTurno'];
        $n = count($this->ausencias->agentesEnTurno($fecha, $turno));
        if ($min > 0 && $n < $min) {
            throw new ErrorNegocio("Solo pueden solicitarse AP si hay al menos {$min} agentes en el turno (hay {$n}) (Art. 20).");
        }
        $dow = Fechas::diaSemana($fecha);
        if ($min > 0 && CuadranteMensual::normalizar($turno) === 'noche' && in_array($dow, [5, 6], true) && $n === $min) {
            throw new ErrorNegocio('No se conceden AP en el turno de tarde de viernes o sábado cuando solo hay tres agentes (Art. 21).');
        }
    }

    /** Máximo de AP que se pueden unir, entre sí o con descansos, festivos o vacaciones (Art. 42 bis.3). */
    public const MAX_AP_UNIDOS = 2;

    /**
     * Art. 42 bis.3 del Reglamento: se pueden unir como mucho dos días de AP, entre sí o con descansos,
     * festivos o vacaciones. Se recorre el tramo de días seguidos sin trabajo alrededor del AP pedido
     * (libres y turnos ya cubiertos por AP, vacaciones, compensación o baja) y se cuentan sus AP.
     * Solo se miran los días en que el agente tiene cuadrante (hasta 60 días antes y después): sin cuadrante no se
     * sabe si trabaja, así que esos días no cuentan como descanso (p. ej. diciembre cuando el cuadrante empieza en enero).
     */
    private function assertMaxApUnidos(Policia $p, string $fecha, string $turno, ?int $excluirId = null): void
    {
        $pid = (int) $p->id;
        $desde = date('Y-m-d', strtotime("{$fecha} -60 days"));
        $hasta = date('Y-m-d', strtotime("{$fecha} +60 days"));
        $conCuadrante = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->whereBetween('d.fecha', [$desde, $hasta])
            ->selectRaw('min(d.fecha) as primero, max(d.fecha) as ultimo')->first();
        if ($conCuadrante?->primero) {
            $desde = min($fecha, max($desde, substr((string) $conCuadrante->primero, 0, 10)));
            $hasta = max($fecha, min($hasta, substr((string) $conCuadrante->ultimo, 0, 10)));
        }
        $clave = fn ($f, $t) => substr((string) $f, 0, 10).'|'.CuadranteMensual::normalizar((string) $t);

        $trabajo = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->whereBetween('d.fecha', [$desde, $hasta])->where('d.tipo', 'trabajo')->whereNotNull('d.turno')
            ->get(['d.fecha', 'd.turno'])->groupBy(fn ($d) => substr((string) $d->fecha, 0, 10));
        $aps = DB::table(self::TABLA)->where('solicitante_id', $pid)->whereIn('estado', Ausencias::ACTIVOS)->whereBetween('fecha', [$desde, $hasta])
            ->when($excluirId, fn ($q) => $q->where('id', '!=', $excluirId))->get(['fecha', 'turno'])
            ->mapWithKeys(fn ($a) => [$clave($a->fecha, $a->turno) => substr((string) $a->fecha, 0, 10)])->all();
        $aps[$clave($fecha, $turno)] = $fecha;
        $comp = DB::table('app_solicitudes_compensacion')->where('solicitante_id', $pid)->whereIn('estado', Ausencias::ACTIVOS)
            ->whereBetween('fecha', [$desde, $hasta])->get(['fecha', 'turno'])->mapWithKeys(fn ($c) => [$clave($c->fecha, $c->turno) => true])->all();
        $rangos = collect(['app_solicitudes_vacaciones', 'app_solicitudes_baja'])->flatMap(fn ($t) => DB::table($t)->where('solicitante_id', $pid)
            ->whereIn('estado', Ausencias::ACTIVOS)->where('fecha_inicio', '<=', $hasta)->where('fecha_fin', '>=', $desde)->get(['fecha_inicio', 'fecha_fin']))
            ->map(fn ($r) => [substr((string) $r->fecha_inicio, 0, 10), substr((string) $r->fecha_fin, 0, 10)]);

        $trabaja = function (string $f) use ($trabajo, $aps, $comp, $rangos, $clave): bool {
            if ($rangos->contains(fn ($r) => $r[0] <= $f && $r[1] >= $f)) {
                return false;
            }
            foreach ($trabajo[$f] ?? [] as $d) {
                $k = $clave($f, $d->turno);
                if (! isset($aps[$k]) && ! isset($comp[$k])) {
                    return true;
                }
            }

            return false;
        };
        $ini = $fecha;
        while ($ini > $desde && ! $trabaja($prev = date('Y-m-d', strtotime("{$ini} -1 day")))) {
            $ini = $prev;
        }
        $fin = $fecha;
        while ($fin < $hasta && ! $trabaja($next = date('Y-m-d', strtotime("{$fin} +1 day")))) {
            $fin = $next;
        }
        $delTramo = array_values(array_filter($aps, fn ($f) => $f >= $ini && $f <= $fin));
        $unidos = count($delTramo);
        if ($unidos > self::MAX_AP_UNIDOS) {
            sort($delTramo);
            $dias = array_map(fn ($f) => Fechas::corta($f), $delTramo);
            $lista = implode(', ', array_slice($dias, 0, -1)).' y '.end($dias);
            $e = new ErrorNegocio('No se pueden juntar más de '.self::MAX_AP_UNIDOS.' AP sin trabajar ningún día entre ellos (Art. 42 bis.3). '
                .'Los libres, festivos y vacaciones no cuentan como separación. '
                ."Con este serían {$unidos} AP seguidos: {$lista}, sin ningún día de trabajo entre el ".Fechas::corta($ini).' y el '.Fechas::corta($fin).'. '
                .'Elige un día que deje al menos un día de trabajo entre medias.');
            $e->sePuedeJustificar = true;
            throw $e;
        }
    }

    private function assertCuota(Policia $p, string $fecha, ?int $excluirId = null): void
    {
        $anio = (int) substr($fecha, 0, 4);
        if ($this->diasRestantes($p, $anio, $excluirId) < 1) {
            throw new ErrorNegocio("No te quedan días de AP disponibles para {$anio}.");
        }
    }

    public function crear(Policia $user, string $fecha, string $turno, string $motivo): object
    {
        $id = $this->insertar($user, $this->validarNueva($user, $fecha, $turno, $motivo));
        $s = $this->find($id);
        $num = $user->numero_interno ?: $user->username;
        $this->avisarPendiente(
            $user,
            $id,
            "Nº {$num} solicita un AP el ".Fechas::corta($s->fecha).' ('.CuadranteMensual::labelTurno($s->turno).').',
            $this->avisos->texto('ap.pendiente', ['agente' => $num, 'fecha' => Fechas::conDia($s->fecha), 'turno' => CuadranteMensual::labelTurno($s->turno), 'motivo' => $s->motivo]),
            'ap',
        );

        return $this->find($id);
    }

    /** Mínimo de caracteres de la justificación para registrar más de dos AP unidos. */
    public const MIN_EXCEPCION_UNION = 10;

    /**
     * El administrador o un responsable del cuadrante pide un AP en nombre de otro agente: mismas reglas que si lo
     * pidiera él, y queda aprobado y aplicado al guardarlo. El suyo propio va como cualquier solicitud.
     * Con $excepcionUnion (por qué) lo registra aunque queden unidos más de dos AP (Art. 42 bis.3): la justificación
     * queda guardada en la solicitud. El resto de reglas se comprueban igual.
     */
    public function crearEnNombreDe(Policia $autor, int $agenteId, string $fecha, string $turno, string $motivo, ?string $excepcionUnion = null): object
    {
        $agente = $this->agenteEnNombreDe($autor, $agenteId);
        if ((int) $agente->id === (int) $autor->id) {
            return $this->crear($autor, $fecha, $turno, $motivo);
        }
        $excepcionUnion = trim((string) $excepcionUnion);
        if ($excepcionUnion !== '' && mb_strlen($excepcionUnion) < self::MIN_EXCEPCION_UNION) {
            throw new ErrorNegocio('Explica por qué se registra igualmente con más de '.self::MAX_AP_UNIDOS.' AP unidos (mínimo '.self::MIN_EXCEPCION_UNION.' caracteres).');
        }

        return $this->registrarEnNombreDe($autor, $agente, fn () => $this->validarNueva($agente, $fecha, $turno, $motivo, $excepcionUnion !== '' ? $excepcionUnion : null));
    }

    /** Cambia día, turno o motivo de un AP pendiente (el agente o quien gestiona el cuadrante), con las mismas reglas. */
    public function editar(Policia $user, int $id, string $fecha, string $turno, string $motivo): object
    {
        return $this->editarPendiente($user, $id, fn (Policia $agente) => $this->validarNueva($agente, $fecha, $turno, $motivo));
    }

    /**
     * Reglas para pedir un AP. Devuelve la fila a guardar. Con $excepcionUnion no se mira el máximo de AP unidos.
     *
     * @return array{fecha: string, turno: string, motivo: string, excepcion_union?: string}
     */
    private function validarNueva(Policia $user, string $fecha, string $turno, string $motivo, ?string $excepcionUnion = null): array
    {
        $motivo = trim($motivo);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! $turno || $turno === 'libre') {
            throw new ErrorNegocio('Indica un día y turno de trabajo válidos.');
        }
        if ($fecha < Fechas::hoy()) {
            throw new ErrorNegocio('No puedes solicitar AP para fechas pasadas.');
        }
        if (mb_strlen($motivo) < 5) {
            throw new ErrorNegocio('Debes indicar el motivo (mínimo 5 caracteres).');
        }

        $turnoCuadrante = $this->ausencias->turnoTrabajo((int) $user->id, $fecha, $turno);
        if (! $turnoCuadrante) {
            throw new ErrorNegocio('No tienes turno de '.CuadranteMensual::labelTurno($turno).' asignado el '.Fechas::corta($fecha).'.');
        }

        $r = $this->reglas->ap();
        $this->ausencias->assertFueraSantAntoni($fecha, $fecha, 'días de asuntos propios');
        $this->ausencias->assertAntelacionVentana($fecha, $turnoCuadrante, $r['minHorasAntelacion'], $r['maxHorasAntelacion'], 'AP');
        $this->assertDotacion($fecha, $turnoCuadrante);
        $this->ausencias->assertSinConflictos('ap', (int) $user->id, $fecha);
        if ($excepcionUnion === null) {
            $this->assertMaxApUnidos($user, $fecha, $turnoCuadrante);
        }
        $this->assertCuota($user, $fecha);

        return ['fecha' => $fecha, 'turno' => $turnoCuadrante, 'motivo' => $motivo] + ($excepcionUnion !== null ? ['excepcion_union' => $excepcionUnion] : []);
    }

    public function aprobar(Policia $user, int $id): object
    {
        $s = $this->cargarPendiente($id, $user, 'aprobar');
        $sol = Policia::find($s->solicitante_id);
        if (! $sol || ! $s->fecha || ! $s->turno) {
            throw new ErrorNegocio('La solicitud no tiene datos completos.');
        }
        $fecha = substr($s->fecha, 0, 10);
        $this->ausencias->assertFueraSantAntoni($fecha, $fecha, 'días de asuntos propios');
        $this->assertDotacion($fecha, $s->turno);
        $this->assertCuota($sol, $fecha, $id);
        if (trim((string) ($s->excepcion_union ?? '')) === '') {
            $this->assertMaxApUnidos($sol, $fecha, $s->turno, $id);
        }
        if (! $this->ausencias->turnoTrabajo((int) $sol->id, $fecha, $s->turno)) {
            throw new ErrorNegocio('El turno ya no está asignado en el cuadrante.');
        }

        $this->resolver($user, $id, 'aprobar');
        $s = $this->find($id);

        $cuando = Fechas::corta($fecha).' ('.CuadranteMensual::labelTurno($s->turno).')';
        $this->avisos->campana((int) $s->solicitante_id, 'success',
            $this->textoAprobada("Tu AP del {$cuando} ha sido aprobada.", "Se te ha registrado un AP el {$cuando}"), "/ap/{$id}", 'ap');
        if ((int) $user->id !== (int) $s->solicitante_id) {
            $this->avisos->telegram($sol, $this->avisos->texto('ap.aprobada', $this->datosTelegram($s)), 'ap');
        }

        return $s;
    }

    /** Anula una AP aprobada (p. ej. Art. 23, tras la baja de un compañero del grupo). */
    public function anularAprobada(Policia $actor, int $id, string $motivo): void
    {
        $s = $this->find($id);
        if (! $s || $s->estado !== 'aprobada') {
            return;
        }
        $this->resolver($actor, $id, 'cancelar', $motivo);
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'warning',
            'Tu AP del '.Fechas::corta($s->fecha).' ha quedado sin efecto: '.($s->motivo_cancelacion ?: $motivo), "/ap/{$id}", 'ap');
    }

    public function rechazar(Policia $user, int $id, string $motivo): object
    {
        $s = $this->cargarPendiente($id, $user, 'rechazar');
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }

        $this->resolver($user, $id, 'rechazar', $motivo);
        $s = $this->find($id);
        $fecha = substr($s->fecha, 0, 10);

        $this->avisos->campana((int) $s->solicitante_id, 'warning',
            'Tu solicitud de AP del '.Fechas::corta($fecha).' ha sido rechazada. Motivo: '.trim((string) $s->motivo_rechazo), "/ap/{$id}", 'ap');
        $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('ap.rechazada', $this->datosTelegram($s)), 'ap');

        return $s;
    }

    public function cancelar(Policia $user, int $id, string $motivo): object
    {
        $s = $this->cargarCancelable($id, $user, $motivo);
        $porSolicitante = (int) $s->solicitante_id === (int) $user->id;
        $estabaAprobada = $s->estado === 'aprobada';

        $this->resolver($user, $id, 'cancelar', $motivo);
        $s = $this->find($id);
        $fecha = substr($s->fecha, 0, 10);
        if ($estabaAprobada) {
            app(TurnoExtraService::class)->retirarCoberturas($user, 'ap', (int) $s->solicitante_id, [[$fecha, (string) CuadranteMensual::normalizar($s->turno)]]);
        }
        $sol = Policia::find($s->solicitante_id);
        if ($porSolicitante) {
            $this->avisos->telegramVarios(DestinatariosAvisos::filtrar('ap', 'telegram', $this->avisos->aprobadores((int) $s->solicitante_id)), $this->avisos->texto('ap.cancelada_agente', $this->datosTelegram($s)), 'ap');
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning',
                'Tu AP del '.Fechas::corta($fecha).' ha sido cancelada: '.$s->motivo_cancelacion, "/ap/{$id}", 'ap');
            $this->avisos->telegram($sol, $this->avisos->texto('ap.cancelada', $this->datosTelegram($s)), 'ap');
        }

        return $s;
    }
}
