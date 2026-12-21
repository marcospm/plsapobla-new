<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\DestinatariosAvisos;
use App\Support\ErrorCupo;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Database\Query\Builder;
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

    /** Los AP gastan días del año que indica la solicitud (anio) o, si no lo indica, del año de su fecha. */
    public function diasRestantes(Policia $p, int $anio, ?int $excluirId = null): int
    {
        $usados = self::delAnio(DB::table(self::TABLA), $anio)
            ->where('solicitante_id', $p->id)
            ->whereIn('estado', Ausencias::ACTIVOS)
            ->when($excluirId, fn ($q) => $q->where('id', '!=', $excluirId))
            ->count();

        return max(0, $this->totalDias($p, $anio) - $usados);
    }

    /** Filtra los AP que cuentan para $anio. */
    public static function delAnio(Builder $q, int $anio): Builder
    {
        return $q->where(fn ($w) => $w->where('anio', $anio)
            ->orWhere(fn ($o) => $o->whereNull('anio')->whereBetween('fecha', ["{$anio}-01-01", "{$anio}-12-31"])));
    }

    /** Año al que corresponde un AP guardado. */
    public static function anioDe(object $s): int
    {
        return (int) ($s->anio ?? substr((string) $s->fecha, 0, 4));
    }

    /**
     * Años que se pueden elegir para un AP de $fecha: el de la fecha y el anterior (hay quien arrastra AP del año
     * pasado). Sin fecha, el año en curso y el siguiente.
     *
     * @return list<int>
     */
    public static function aniosPosibles(?string $fecha = null): array
    {
        if ($fecha && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $y = (int) substr($fecha, 0, 4);

            return [$y - 1, $y];
        }
        $y = (int) substr(Fechas::hoy(), 0, 4);

        return [$y, $y + 1];
    }

    /** Año elegido para un AP de $fecha: el indicado si es válido; si no se indica, el de la fecha. */
    private static function anioPara(string $fecha, ?int $anio): int
    {
        $y = (int) substr($fecha, 0, 4);
        if ($anio === null || $anio === 0) {
            return $y;
        }
        if (! in_array($anio, self::aniosPosibles($fecha), true)) {
            throw new ErrorNegocio('El año de los AP tiene que ser '.($y - 1).' o '.$y.'.');
        }

        return $anio;
    }

    /**
     * El administrador o un responsable del cuadrante cambia el año al que corresponde un AP (también si ya está
     * aprobado): así un AP que se arrastra del año anterior no gasta días del año nuevo. Queda en la auditoría.
     */
    public function cambiarAnio(Policia $user, int $id, int $anio): object
    {
        if (! $user->gestionaCuadrante()) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede cambiar el año de un AP.');
        }
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $s->fecha) {
            throw new ErrorNegocio('La solicitud no tiene fecha.');
        }
        $antes = self::anioDe($s);
        $anio = self::anioPara(substr((string) $s->fecha, 0, 10), $anio);
        if ($anio === $antes) {
            return $s;
        }
        $agente = Policia::find($s->solicitante_id);
        $num = $agente?->numero_interno ?: ($agente?->username ?: (string) $s->solicitante_id);
        ComoUsuario::run($user, function () use ($id, $anio, $antes, $user, $s, $num) {
            DB::table(self::TABLA)->where('id', $id)->update(['anio' => $anio]);
            DB::table('app_auditoria')->insert(['accion' => 'cambiar_anio_ap', 'actor_id' => $user->id, 'actor_label' => $user->nombre ?: $user->username,
                'objetivo_id' => $s->solicitante_id, 'objetivo_label' => "Nº {$num}",
                'resumen' => 'AP del '.Fechas::corta($s->fecha)." de Nº {$num}: año {$antes} → {$anio}",
                'detalle' => json_encode(['ap' => $id, 'antes' => $antes, 'despues' => $anio]), 'canal' => 'app']);
        });

        return $this->find($id);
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

    private function assertCuota(Policia $p, int $anio, ?int $excluirId = null): void
    {
        if ($this->diasRestantes($p, $anio, $excluirId) < 1) {
            throw new ErrorCupo("No te quedan días de AP disponibles para {$anio}.", 'AP', $anio);
        }
    }

    public function crear(Policia $user, string $fecha, string $turno, string $motivo, ?int $anio = null): object
    {
        $id = $this->insertar($user, $this->validarNueva($user, $fecha, $turno, $motivo, $anio));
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

    /** Qué hacer si un AP urgente no llega a la antelación mínima. */
    public const URGENTE = 'Si es urgente, ponte en contacto con el administrador o un responsable del cuadrante: ellos lo pueden registrar sin la antelación mínima.';

    /**
     * El administrador o un responsable del cuadrante pide un AP en nombre de otro agente: mismas reglas que si lo
     * pidiera él salvo la antelación mínima (urgencias: el Reglamento no la exige si lo autoriza el órgano competente),
     * y queda aprobado y aplicado al guardarlo. El suyo propio va como cualquier solicitud.
     */
    public function crearEnNombreDe(Policia $autor, int $agenteId, string $fecha, string $turno, string $motivo, ?int $anio = null): object
    {
        $agente = $this->agenteEnNombreDe($autor, $agenteId);
        if ((int) $agente->id === (int) $autor->id) {
            return $this->crear($autor, $fecha, $turno, $motivo, $anio);
        }

        return $this->registrarEnNombreDe($autor, $agente, fn () => $this->validarNueva($agente, $fecha, $turno, $motivo, $anio, sinMinimo: true));
    }

    /** Cambia día, turno, motivo o año de un AP pendiente (el agente o quien gestiona el cuadrante), con las mismas reglas. */
    public function editar(Policia $user, int $id, string $fecha, string $turno, string $motivo, ?int $anio = null): object
    {
        return $this->editarPendiente($user, $id, fn (Policia $agente) => $this->validarNueva($agente, $fecha, $turno, $motivo, $anio));
    }

    /**
     * Reglas para pedir un AP. Devuelve la fila a guardar. Con $sinMinimo no se mira la antelación mínima (urgencia que
     * registra quien gestiona el cuadrante, Art. 42 bis.3). No hay límite de AP seguidos.
     *
     * @return array{fecha: string, turno: string, motivo: string, anio: int}
     */
    private function validarNueva(Policia $user, string $fecha, string $turno, string $motivo, ?int $anio = null, bool $sinMinimo = false): array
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
        $this->ausencias->assertAntelacionVentana($fecha, $turnoCuadrante, $sinMinimo ? null : $r['minHorasAntelacion'], $r['maxHorasAntelacion'], 'AP', self::URGENTE);
        $this->assertDotacion($fecha, $turnoCuadrante);
        $this->ausencias->assertSinConflictos('ap', (int) $user->id, $fecha);
        $anio = self::anioPara($fecha, $anio);
        $this->assertCuota($user, $anio);

        return ['fecha' => $fecha, 'turno' => $turnoCuadrante, 'motivo' => $motivo, 'anio' => $anio];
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
        $this->assertCuota($sol, self::anioDe($s), $id);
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
