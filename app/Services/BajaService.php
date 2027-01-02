<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AgendaAgentes;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Bajas. Mismas reglas que js/services/bajaService.js (Art. 10, 23 y 25 al aprobar). */
class BajaService extends AusenciaService
{
    public const TABLA = 'app_solicitudes_baja';

    public const KIND = 'baja';

    public const COLECCION = 'solicitudesBaja';

    /** Una baja no dura más: con más, seguramente el año está mal escrito. */
    public const MAX_ANIOS = 2;

    /** Con lo que se anula el AP de un compañero del grupo (Art. 23). */
    private const MOTIVO_AP = 'Anulada automáticamente: baja de un compañero del mismo grupo (Art. 23)';

    /** Lo que se dice antes de deshacer una baja aprobada. */
    public const AL_DESHACER = 'Los turnos extra que se le quitaron y los AP de compañeros que se anularon por esta baja no vuelven solos: se les avisará para que los pidan otra vez.';

    private function diasTrabajoEnRango(int $pid, string $ini, string $fin): int
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->whereBetween('d.fecha', [$ini, $fin])
            ->where('d.tipo', 'trabajo')->whereNotNull('d.turno')->count();
    }

    private function validarDatos(string $ini, string $fin, string $motivo): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new ErrorNegocio('Indica fecha de inicio y fin del periodo de baja.');
        }
        if (! Fechas::anioPosible($ini) || ! Fechas::anioPosible($fin)) {
            throw new ErrorNegocio(Fechas::REVISA_ANIO);
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha de fin no puede ser anterior a la de inicio.');
        }
        if ($fin > date('Y-m-d', strtotime("{$ini} +".self::MAX_ANIOS.' years'))) {
            throw new ErrorNegocio('Una baja puede ser como máximo de dos años. Revisa la fecha de fin.');
        }
        if (mb_strlen(trim($motivo)) < 5) {
            throw new ErrorNegocio('Debes indicar el motivo (mínimo 5 caracteres).');
        }
    }

    public function crear(Policia $user, string $ini, string $fin, string $motivo): object
    {
        // Puede empezar en días ya pasados: si te pones enfermo hoy, la registras mañana.
        $this->validarDatos($ini, $fin, $motivo);
        if (! $this->diasTrabajoEnRango((int) $user->id, $ini, $fin)) {
            throw new ErrorNegocio('No tienes turnos de trabajo asignados en ese periodo.');
        }
        $solapa = DB::table(self::TABLA)->where('solicitante_id', $user->id)->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists();
        if ($solapa) {
            throw new ErrorNegocio('Ya tienes una solicitud de baja que solapa con esas fechas.');
        }
        $this->ausencias->assertSinConflictos('baja', (int) $user->id, $ini, $fin);

        $id = $this->insertar($user, ['fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => trim($motivo)]);
        $s = $this->find($id);
        $num = $user->numero_interno ?: $user->username;
        $this->avisarPendiente(
            $user,
            $id,
            "Nueva solicitud de baja de Nº {$num}: ".$this->rango($s).'.',
            'bajas',
            'ha comunicado una baja '.self::cuando($s).'.',
        );

        return $this->find($id);
    }

    /** Registrar bajas de otros agentes (quedan aprobadas al guardarlas): el admin y los «Responsables del cuadrante». */
    public static function puedeRegistrarDeOtros(?Policia $user): bool
    {
        return CuadranteAdminService::puedeAjustar($user);
    }

    /**
     * El admin o un responsable del cuadrante registra la baja de otro agente: queda aprobada y aplicada
     * al momento (cuadrante, Art. 10, 23 y 25) y se avisa al agente. No hay aviso de «pendiente de aprobar».
     * Si no se puede aplicar, no se guarda nada.
     */
    public function registrarDeOtro(Policia $autor, int $agenteId, string $ini, string $fin, string $motivo): object
    {
        if (! self::puedeRegistrarDeOtros($autor)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede registrar bajas de otros agentes.');
        }
        if ($agenteId === (int) $autor->id) {
            return $this->crear($autor, $ini, $fin, $motivo);
        }
        $agente = Policia::query()->whereKey($agenteId)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->sinCuentaAdmin()->first()
            ?? throw new ErrorNegocio('Agente no encontrado o inactivo.');
        $num = $agente->numero_interno ?: $agente->username;

        // Puede ser con fechas pasadas: la baja se suele registrar el día después.
        $this->validarDatos($ini, $fin, $motivo);
        $solapa = DB::table(self::TABLA)->where('solicitante_id', $agente->id)->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists();
        if ($solapa) {
            throw new ErrorNegocio("Nº {$num} ya tiene una baja que solapa con esas fechas.");
        }
        if (! $this->diasTrabajoEnRango((int) $agente->id, $ini, $fin)) {
            throw new ErrorNegocio("Nº {$num} no tiene turnos de trabajo asignados en ese periodo.");
        }
        $this->ausencias->assertSinConflictos('baja', (int) $agente->id, $ini, $fin);

        return ComoUsuario::transaccion(function () use ($autor, $agente, $ini, $fin, $motivo) {
            $id = $this->insertar($agente, ['fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => trim($motivo), 'registrado_por_id' => $autor->id]);

            return $this->aprobarYAplicar($autor, $id, 'registrada');
        });
    }

    /** @param  array<string, int>  $sustitutos */
    public static function textoCubierta(array $sustitutos): string
    {
        $nums = Policia::query()->whereIn('id', $sustitutos)->get()->map(fn ($p) => 'Nº '.$p->etiqueta())->implode(' y ');

        return "Turno cubierto por {$nums}: cuenta como turno extra y se le ha avisado.";
    }

    /** @var list<string> turnos («fecha|turno») que ya tienen sustituto: no se avisa de que quedan por cubrir */
    private array $conSustituto = [];

    /**
     * Baja que otro agente cubre por urgencia: queda aprobada y el turno de su primer día se le asigna al sustituto como
     * turno extra. Todo o nada: si no se le puede asignar, tampoco se guarda la baja.
     *
     * @param  array<string, int>|int  $sustitutos  quién hace cada turno de ese día (con su horario, como Jornada::agenda()); un solo agente si solo hay un turno
     */
    public function registrarCubierta(Policia $autor, int $agenteId, string $ini, string $fin, string $motivo, array|int $sustitutos, bool $forzar = false): object
    {
        $this->validarDatos($ini, $fin, $motivo);
        $deBaja = Policia::find($agenteId) ?? throw new ErrorNegocio('Agente no encontrado o inactivo.');
        $num = $deBaja->numero_interno ?: $deBaja->username;
        $turnos = array_values(array_unique(Jornada::agenda($agenteId, $ini)));
        if (! $turnos) {
            throw new ErrorNegocio("Nº {$num} no tiene turno de trabajo el ".Fechas::corta($ini).': no hay nada que cubrir.');
        }
        if (is_int($sustitutos)) {
            if (count($turnos) > 1) {
                throw new ErrorNegocio("Nº {$num} tiene varios turnos el ".Fechas::corta($ini).'. Pon la baja desde el cuadrante general, en «Poner una ausencia», y elige quién cubre cada uno.');
            }
            $sustitutos = [$turnos[0] => $sustitutos];
        }
        $sustitutos = array_filter(array_intersect_key($sustitutos, array_flip($turnos)));
        if (! $sustitutos) {
            throw new ErrorNegocio('Elige quién cubre el turno.');
        }
        if (in_array($agenteId, $sustitutos, true)) {
            throw new ErrorNegocio('El turno lo tiene que cubrir otro agente.');
        }
        $this->conSustituto = array_map(fn ($t) => "{$ini}|".CuadranteMensual::normalizar($t), array_keys($sustitutos));

        try {
            return ComoUsuario::transaccion(function () use ($autor, $deBaja, $ini, $fin, $motivo, $sustitutos, $forzar) {
                // Los que ya hacía como turno extra: la baja deja libre esa plaza y es la que se da.
                $extras = DB::table(TurnoExtraService::TABLA)->where('fecha', $ini)->where('policia_asignado_id', $deBaja->id)->pluck('id', 'turno');
                $s = $this->registrarDeOtro($autor, (int) $deBaja->id, $ini, $fin, $motivo);
                if ($s->estado === 'pendiente_aprobacion') {
                    $s = $this->aprobar($autor, (int) $s->id);
                }
                foreach ($sustitutos as $turno => $pid) {
                    // Con horario a medida, el sustituto hace (y suma) esas horas y no las 12 del turno normal.
                    $horario = CuadranteMensual::horario($turno);
                    app(TurnoExtraService::class)->cubrirBaja($autor, $s, $deBaja, $ini, $horario ? "extra@{$horario[0]}-{$horario[1]}" : (string) $turno,
                        (int) $pid, $forzar, isset($extras[$turno]) ? (int) $extras[$turno] : null);
                }

                return $s;
            });
        } finally {
            $this->conSustituto = [];
        }
    }

    /**
     * El admin y los responsables del cuadrante editan cualquier baja, en cualquier estado (también la suya y las
     * aprobadas), como podía el admin. El agente, la suya mientras está pendiente.
     */
    public function puedeEditar(object $s, Policia $user): bool
    {
        if ($user->gestionaCuadrante()) {
            return true;
        }

        return (int) $s->solicitante_id === (int) $user->id && $s->estado === 'pendiente_aprobacion';
    }

    public function editar(Policia $user, int $id, string $ini, string $fin, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeEditar($s, $user)) {
            throw new ErrorNegocio('No puedes editar esta solicitud.');
        }
        $this->validarDatos($ini, $fin, $motivo);
        if ($s->estado === 'aprobada') {
            return $this->editarAprobada($user, $s, $ini, $fin, $motivo);
        }
        // Las rechazadas o canceladas no ocupan esos días.
        if ($s->estado === 'pendiente_aprobacion') {
            $pid = (int) $s->solicitante_id;
            $otra = DB::table(self::TABLA)->where('solicitante_id', $pid)->where('id', '!=', $id)->whereIn('estado', Ausencias::ACTIVOS)
                ->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists();
            if ($otra) {
                throw new ErrorNegocio('Hay otra baja que solapa con esas fechas.');
            }
            $this->ausencias->assertSinConflictos('baja', $pid, $ini, $fin, ['bajaId' => $id],
                $pid === (int) $user->id ? null : (string) (Policia::whereKey($pid)->value('numero_interno') ?: $pid));
        }
        ComoUsuario::run($user, fn () => DB::table(self::TABLA)->where('id', $id)->update([
            'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => trim($motivo),
        ]));

        return $this->find($id);
    }

    /**
     * Baja ya aplicada: se deshace en el cuadrante (como al cancelarla, sin avisos) y se vuelve a aplicar
     * con las fechas nuevas (Art. 10, 23 y 25). Si algo no cuadra, no cambia nada.
     */
    private function editarAprobada(Policia $user, object $s, string $ini, string $fin, string $motivo): object
    {
        $id = (int) $s->id;
        $pid = (int) $s->solicitante_id;
        $iniAnt = substr((string) $s->fecha_inicio, 0, 10);
        $finAnt = substr((string) $s->fecha_fin, 0, 10);
        $solapa = DB::table(self::TABLA)->where('solicitante_id', $pid)->where('id', '!=', $id)->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists();
        if ($solapa) {
            throw new ErrorNegocio('Hay otra baja que solapa con esas fechas.');
        }
        $this->ausencias->assertSinConflictos('baja', $pid, $ini, $fin, ['bajaId' => $id]);

        return ComoUsuario::transaccion(function () use ($user, $id, $pid, $iniAnt, $finAnt, $ini, $fin, $motivo) {
            ComoUsuario::autorizado($user, function () use ($id, $pid, $iniAnt, $finAnt, $ini, $fin, $motivo) {
                DB::table('app_cuadrante_dias')
                    ->whereIn('cuadrante_id', DB::table('app_cuadrantes')->select('id')->where('policia_id', $pid))
                    ->whereBetween('fecha', [$iniAnt, $finAnt])->where('tipo', 'baja')
                    ->update(['tipo' => DB::raw("coalesce(tipo_anterior, 'trabajo')"), 'tipo_anterior' => null, 'actualizado_en' => now()]);
                // Las plazas sin cubrir se vuelven a calcular; las ya cubiertas fuera del nuevo periodo dejan de ser de esta baja.
                DB::table('app_vacantes')->where('solicitud_baja_id', $id)->whereNull('policia_asignado_id')->delete();
                DB::table('app_vacantes')->where('solicitud_baja_id', $id)->where(fn ($q) => $q->where('fecha', '<', $ini)->orWhere('fecha', '>', $fin))
                    ->update(['solicitud_baja_id' => null]);
                DB::table(self::TABLA)->where('id', $id)->update([
                    'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => trim($motivo), 'estado' => 'pendiente_aprobacion',
                ]);
            });

            $aplicada = $this->aprobarYAplicar($user, $id, 'modificada');
            // Los días que salen de la baja vuelven a ser de trabajo: su cobertura ya no hace falta.
            $coberturas = app(TurnoExtraService::class);
            if ($iniAnt < $ini) {
                $coberturas->retirarCoberturasDelPeriodo($user, 'baja', $pid, $iniAnt, min($finAnt, date('Y-m-d', strtotime("{$ini} -1 day"))));
            }
            if ($finAnt > $fin) {
                $coberturas->retirarCoberturasDelPeriodo($user, 'baja', $pid, max($iniAnt, date('Y-m-d', strtotime("{$fin} +1 day"))), $finAnt);
            }

            return $aplicada;
        });
    }

    public function aprobar(Policia $user, int $id): object
    {
        return $this->aprobarYAplicar($user, $id, 'aprobada');
    }

    /**
     * $modo: 'aprobada' (la aprueba un mando), 'registrada' (la registra un mando para el agente) o
     * 'modificada' (un mando cambia una ya aprobada; el permiso ya se ha comprobado en editar()).
     */
    private function aprobarYAplicar(Policia $user, int $id, string $modo): object
    {
        $s = $modo === 'modificada' ? $this->find($id) : $this->cargarPendiente($id, $user, 'aprobar');
        $sol = Policia::find($s->solicitante_id);
        if (! $sol || ! $s->fecha_inicio || ! $s->fecha_fin) {
            throw new ErrorNegocio('La solicitud no tiene datos completos.');
        }
        $ini = substr($s->fecha_inicio, 0, 10);
        $fin = substr($s->fecha_fin, 0, 10);

        ComoUsuario::transaccion(function () use ($user, $id, $sol, $ini, $fin) {
            // Las horas de más de una jornada alargada se van con ella. Las de días ya pasados las hizo: se quedan.
            $cuadrante = app(CuadranteAdminService::class);
            // Como mucho hasta donde llega su cuadrante: una de antes podía tener un fin muy lejano.
            $tope = min($fin, substr((string) DB::table('app_cuadrantes')->where('policia_id', $sol->id)->max('fecha_fin'), 0, 10));
            for ($f = max($ini, Fechas::hoy()); $f <= $tope; $f = date('Y-m-d', strtotime("{$f} +1 day"))) {
                $cuadrante->quitarHorasDeMas($user, (int) $sol->id, $f);
            }
            $this->resolver($user, $id, 'aprobar');
        });

        // Días que la función SQL ha marcado como baja.
        $diasBaja = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $sol->id)->whereBetween('d.fecha', [$ini, $fin])
            ->where('d.tipo', 'baja')->whereNotNull('d.turno')
            ->orderBy('d.fecha')->orderBy('d.id')->get(['d.fecha', 'd.turno']);

        $porCubrir = [];
        try {
            // Efectos de una aprobación ya autorizada.
            $porCubrir = ComoUsuario::autorizado($user, fn () => $this->efectosAprobacion($user, $sol, $id, $diasBaja));
        } catch (ErrorNegocio $e) {
            // Igual que en la app original: la baja ya está aprobada aunque falle algún efecto.
            Log::warning('Baja aprobada, pero no se aplicaron sus efectos', ['baja' => $id, 'error' => $e->getMessage()]);
        }

        if ($diasBaja->isEmpty()) {
            throw new ErrorNegocio('No hay turnos de trabajo que marcar como baja en ese periodo.');
        }

        $s = $this->find($id);
        $autor = $user->numero_interno ? "Nº {$user->numero_interno}" : 'el administrador';
        $propia = (int) $user->id === (int) $s->solicitante_id;
        if (! ($modo === 'modificada' && $propia)) {
            $this->avisos->campana((int) $s->solicitante_id, $modo === 'aprobada' ? 'success' : 'info', match ($modo) {
                'registrada' => 'Se te ha registrado una baja del '.Fechas::corta($ini).' al '.Fechas::corta($fin)." (la ha registrado {$autor}).",
                'modificada' => 'Se ha modificado tu baja: ahora es del '.Fechas::corta($ini).' al '.Fechas::corta($fin)." (la ha modificado {$autor}).",
                default => 'Tu baja del '.Fechas::corta($ini).' al '.Fechas::corta($fin).' ha sido aprobada.',
            }, "/bajas/{$id}", 'bajas');
        }
        if ($porCubrir) {
            // Solo a quien crea turnos extra (admin y creadores): la plantilla no ve nada hasta que se publique.
            $num = $sol->numero_interno ?: $sol->username;
            $te = app(TurnoExtraService::class);
            $gestores = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->get()
                ->filter(fn ($p) => $te->puedeEnlaceDotacion($p) && (int) $p->id !== (int) $user->id && (int) $p->id !== (int) $sol->id);
            foreach ($gestores as $g) {
                $this->avisos->campana((int) $g->id, 'warning',
                    "Baja de Nº {$num}: quedan menos de 2 policías en ".implode(', ', $porCubrir).'. Si hace falta, publícalo en «Turnos extra → Publicar turnos».',
                    '/turnos-extra', 'turnos-extra');
            }
        }

        return $s;
    }

    /**
     * Art. 10, 23 y 25.
     *
     * @return list<string> turnos que quedan con menos de 2 agentes («12/03 Día»)
     */
    private function efectosAprobacion(Policia $user, Policia $sol, int $bajaId, $diasBaja): array
    {
        $ap = app(ApService::class);
        $porCubrir = [];
        $num = $sol->numero_interno ?: $sol->id;

        foreach ($diasBaja as $d) {
            $fecha = substr($d->fecha, 0, 10);
            $turno = (string) CuadranteMensual::normalizar($d->turno);
            // Un día ya pasado (baja registrada con retraso) solo se marca en el cuadrante: no se reponen turnos,
            // no se anulan AP de compañeros ni queda «por cubrir».
            if ($fecha < Fechas::hoy()) {
                continue;
            }

            // Art. 10: si el turno lo tenía por un cambio, avisar al agente original y reponerle el turno.
            // Unas horas extra que tuviera además ese día no venían del cambio: no se le pasan.
            if (! TurnoExtraService::asignadosEl((int) $sol->id, $fecha)->has(trim((string) $d->turno)) && ($orig = $this->agenteOriginalTrasCambio((int) $sol->id, $fecha))) {
                $this->avisos->campana($orig, 'warning',
                    "Nº {$num} causa baja el ".Fechas::corta($fecha).' en un turno que asumió por cambio contigo. Si puedes, debes cubrirlo (Art. 10).',
                    "/bajas/{$bajaId}", 'bajas');
                // Con el turno tal cual (un extra lleva su horario: extra@HH:MM-HH:MM).
                $this->reponerTurnoOriginal($orig, $fecha, trim((string) $d->turno));
            }

            // Si ese turno era un extra que tenía asignado (de día, de tarde o por horas), la plaza vuelve a quedar libre para otro.
            app(TurnoExtraService::class)->liberarPorBaja($user, $sol, $fecha, trim((string) $d->turno));

            // Art. 23 y 25 miran la dotación del turno de día o de noche. Un extra por horas no cuenta en ella:
            // no se convoca otro extra para cubrirlo (sin horario, rompería la lista de turnos extra).
            if (! in_array($turno, ['dia', 'noche'], true)) {
                continue;
            }

            // Art. 23: anular AP aprobadas de compañeros del mismo grupo ese día y turno.
            if ($sol->grupo !== null) {
                $aps = DB::table('app_solicitudes_ap as a')->join('policias as p', 'p.id', '=', 'a.solicitante_id')
                    ->where('a.estado', 'aprobada')->where('a.fecha', $fecha)
                    ->where('a.solicitante_id', '!=', $sol->id)->where('p.grupo', $sol->grupo)
                    ->get(['a.id', 'a.turno']);
                foreach ($aps as $a) {
                    if (CuadranteMensual::normalizar($a->turno) === $turno) {
                        $ap->anularAprobada($user, (int) $a->id, self::MOTIVO_AP);
                    }
                }
            }

            // Art. 25: si quedan menos de 2 agentes, el turno queda por cubrir. No se abre ningún turno extra:
            // lo publica el admin o un responsable del cuadrante desde «Publicar turnos».
            $clave = "{$fecha}|{$turno}";
            if (! isset($porCubrir[$clave]) && ! in_array($clave, $this->conSustituto, true) && count($this->ausencias->agentesEnTurno($fecha, $turno, [(int) $sol->id])) < 2) {
                $porCubrir[$clave] = Fechas::corta($fecha).' '.CuadranteMensual::labelTurno($turno);
            }
        }

        // Los turnos extra de otros municipios no salen en el cuadrante: se miran por las fechas de la baja.
        $s = $this->find($bajaId);
        app(TurnoMunicipalService::class)->liberarPorBaja($user, $sol, substr((string) $s->fecha_inicio, 0, 10), substr((string) $s->fecha_fin, 0, 10));

        return array_values($porCubrir);
    }

    /** Agente con quien se hizo un cambio aprobado que dejó este turno al solicitante. Un extra cambiado por otro no vuelve a nadie: su plaza queda libre. */
    private function agenteOriginalTrasCambio(int $pid, string $fecha): ?int
    {
        $c = DB::table('app_solicitudes_cambio')->where('estado', 'aprobada')->where('tipo', '!=', CambioTurnoService::TIPO_EXTRA)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('solicitante_id', $pid)->where('fecha_destinatario', $fecha))
                ->orWhere(fn ($q) => $q->where('destinatario_id', $pid)->where('fecha_solicitante', $fecha)))
            ->orderBy('id')->first();
        if (! $c) {
            return null;
        }

        return (int) $c->solicitante_id === $pid ? (int) $c->destinatario_id : (int) $c->solicitante_id;
    }

    /** Si el agente original está libre ese día, se le vuelve a poner el turno de trabajo. */
    private function reponerTurnoOriginal(int $origId, string $fecha, string $turno): void
    {
        $orig = Policia::find($origId);
        if (! $orig || $orig->eliminado) {
            return;
        }
        $dias = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $origId)->where('d.fecha', $fecha)->get(['d.id', 'd.tipo']);
        if ($dias->contains('tipo', 'trabajo') || ! $dias->contains('tipo', 'libre')) {
            return;
        }
        $cuad = DB::table('app_cuadrantes')->where('policia_id', $origId)
            ->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->orderBy('id')->first();
        if (! $cuad) {
            return;
        }
        // Si no cumple el descanso o las horas máximas no se le pone solo: lo decide el responsable.
        if ($no = (new AgendaAgentes([$origId], [$fecha]))->motivoNoCabe($orig, $fecha, $turno)) {
            $num = $orig->numero_interno ?: $orig->username;
            foreach (Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->get()->filter(fn ($p) => $p->gestionaCuadrante()) as $gestor) {
                $this->avisos->campana((int) $gestor->id, 'warning',
                    'El turno de '.CuadranteMensual::labelTurno($turno).' del '.Fechas::corta($fecha)." queda por cubrir: volvía a Nº {$num} por una baja tras un cambio (Art. 10), pero no se le ha puesto. {$no['motivo']}.",
                    '/cuadrante?mes='.substr($fecha, 0, 7), 'cuadrante');
            }

            return;
        }
        DB::table('app_cuadrante_dias')->whereIn('id', $dias->where('tipo', 'libre')->pluck('id'))->delete();
        DB::table('app_cuadrante_dias')->insert([
            'id' => $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias'),
            'cuadrante_id' => $cuad->id,
            'fecha' => $fecha,
            'tipo' => 'trabajo',
            'turno' => $turno,
            'actualizado_en' => now(),
        ]);
        $this->avisos->campana($origId, 'info',
            'Se te ha reasignado el turno de '.CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).' por baja tras cambio (Art. 10).',
            '/cuadrantes', 'cuadrante');
    }

    public function rechazar(Policia $user, int $id, string $motivo): object
    {
        $this->cargarPendiente($id, $user, 'rechazar');
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $this->resolver($user, $id, 'rechazar', $motivo);
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'warning',
            'Tu solicitud de baja del '.Fechas::corta($s->fecha_inicio).' al '.Fechas::corta($s->fecha_fin).' ha sido rechazada. Motivo: '.trim((string) $s->motivo_rechazo), "/bajas/{$id}", 'bajas');

        return $s;
    }

    public function cancelar(Policia $user, int $id, string $motivo): object
    {
        $s = $this->cargarCancelable($id, $user, $motivo);
        $estabaAprobada = $s->estado === 'aprobada';
        $porSolicitante = (int) $s->solicitante_id === (int) $user->id;

        $this->resolver($user, $id, 'cancelar', $motivo);
        if ($estabaAprobada) {
            app(TurnoExtraService::class)->retirarCoberturasDelPeriodo($user, 'baja', (int) $s->solicitante_id, $s->fecha_inicio, $s->fecha_fin);
            try {
                ComoUsuario::autorizado($user, function () use ($id) {
                    DB::table('app_vacantes')->where('solicitud_baja_id', $id)->whereNull('policia_asignado_id')->delete();
                    DB::table('app_vacantes')->where('solicitud_baja_id', $id)->update(['solicitud_baja_id' => null]);
                });
            } catch (ErrorNegocio $e) {
                Log::warning('Baja cancelada, pero no se pudieron quitar sus vacantes', ['baja' => $id, 'error' => $e->getMessage()]);
            }
            $this->avisarApAnulados($s);
        }

        $s = $this->find($id);
        if ($porSolicitante) {
            $this->avisarCancelada($user, $id, 'bajas');
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning',
                'Tu solicitud de baja del '.Fechas::corta($s->fecha_inicio).' al '.Fechas::corta($s->fecha_fin).' ha sido cancelada: '.$s->motivo_cancelacion
                    .($estabaAprobada && $this->perdioExtras($s) ? "\nLos turnos extra que se te quitaron por la baja no vuelven solos: si los quieres, apúntate otra vez o habla con un responsable." : ''), "/bajas/{$id}", 'bajas');
        }

        return $s;
    }

    /** Se deshace una baja: los AP de compañeros que anuló (Art. 23) no vuelven solos, pero los pueden pedir otra vez. */
    private function avisarApAnulados(object $baja): void
    {
        $grupo = Policia::whereKey($baja->solicitante_id)->value('grupo');
        if ($grupo === null) {
            return;
        }
        $anulados = DB::table(ApService::TABLA.' as a')->join('policias as p', 'p.id', '=', 'a.solicitante_id')
            ->where('a.estado', 'cancelada')->where('a.motivo_cancelacion', self::MOTIVO_AP)->where('a.cancelada_en', '>=', $baja->creado_en)
            ->whereBetween('a.fecha', [max(substr((string) $baja->fecha_inicio, 0, 10), Fechas::hoy()), substr((string) $baja->fecha_fin, 0, 10)])
            ->where('p.grupo', $grupo)->where('a.solicitante_id', '!=', $baja->solicitante_id)
            // Si ya ha pedido otra ausencia para ese día, no hay nada que decirle.
            ->whereNotExists(fn ($q) => $q->from(ApService::TABLA.' as o')->whereColumn('o.solicitante_id', 'a.solicitante_id')->whereColumn('o.fecha', 'a.fecha')->whereIn('o.estado', Ausencias::ACTIVOS))
            ->orderBy('a.fecha')->get(['a.solicitante_id', 'a.fecha'])->unique(fn ($a) => $a->solicitante_id.'|'.$a->fecha);
        foreach ($anulados as $a) {
            $this->avisos->campana((int) $a->solicitante_id, 'info',
                'La baja por la que se anuló tu AP del '.Fechas::corta($a->fecha).' se ha cancelado. El AP no vuelve solo: si todavía lo quieres, pídelo otra vez.', '/ap', 'ap');
        }
    }

    /** ¿Se le quitó algún turno extra (de Sa Pobla o de otro municipio) que aún no ha pasado en las fechas de la baja? */
    private function perdioExtras(object $baja): bool
    {
        $pid = (int) $baja->solicitante_id;
        $ini = max(substr((string) $baja->fecha_inicio, 0, 10), Fechas::hoy());
        $fin = substr((string) $baja->fecha_fin, 0, 10);

        return DB::table(TurnoExtraService::TABLA)->whereBetween('fecha', [$ini, $fin])->where('inscripciones', 'like', '%cancelado%')->pluck('inscripciones')
            ->contains(fn ($j) => collect(json_decode((string) $j, true) ?: [])->contains(fn ($i) => (int) ($i['policiaId'] ?? 0) === $pid && ($i['estado'] ?? '') === 'cancelado'))
            || DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
                ->where('i.policia_id', $pid)->where('i.estado', 'cancelado')->where('t.activo', true)->whereBetween('t.fecha_inicio', [$ini, $fin])->exists();
    }

    private function rango(object $s): string
    {
        return Fechas::corta($s->fecha_inicio).' – '.Fechas::corta($s->fecha_fin);
    }
}
