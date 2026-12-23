<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\CuadranteRepository;
use App\Support\DestinatariosAvisos;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\PlantillasTelegram;
use App\Support\Reglas;
use App\Support\Responsable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cambios de turno (cambioTurnoService.js). Flujo: el agente propone un intercambio →
 * el compañero acepta y se aplica. Si Configuraciones exige la aprobación del responsable,
 * tras aceptar el compañero falta que lo apruebe el administrador o un responsable del cuadrante.
 * Mejora: la aplicación al cuadrante es una única transacción con la solicitud bloqueada.
 */
class CambioTurnoService
{
    public const TABLA = 'app_solicitudes_cambio';

    public const ESTADOS = [
        'pendiente_destinatario' => ['Pendiente del compañero', 'badge-warning'],
        'pendiente_aprobaciones' => ['Pendiente de aprobación', 'badge-warning'],
        'aprobada' => ['Aprobado y aplicado', 'badge-success'],
        'rechazada' => ['Rechazado', 'badge-danger'],
        'cancelada' => ['Cancelado', 'badge-secondary'],
    ];

    public function __construct(private Reglas $reglas, private Ausencias $ausencias, private Avisos $avisos, private PlantillasTelegram $textos) {}

    /**
     * Día y turno que cede y recibe cada uno, para las plantillas de Telegram.
     *
     * @return array{cedes: string, recibes: string}
     */
    private function cedesRecibes(object $s, string $papel): array
    {
        $sol = $this->diaLabel($s->fecha_solicitante, $s->turno_solicitante);
        $dest = $this->diaLabel($s->fecha_destinatario, $s->turno_destinatario);

        return $papel === 'solicitante' ? ['cedes' => $sol, 'recibes' => $dest] : ['cedes' => $dest, 'recibes' => $sol];
    }

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    private static function num(?object $p): string
    {
        return (string) ($p?->numero_interno ?: $p?->username ?: $p?->id ?? '—');
    }

    /** AP, compensación o vacaciones (activas o ya en el cuadrante) impiden cambiar ese día. */
    public function bloqueo(int $pid, string $f): ?array
    {
        $tipos = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $f)->pluck('d.tipo')->all();
        $activa = fn (string $t) => DB::table($t)->where('solicitante_id', $pid)->whereIn('estado', Ausencias::ACTIVOS);
        $ap = $activa('app_solicitudes_ap')->where('fecha', $f)->first(['estado']);
        if ($ap || in_array('ap', $tipos, true)) {
            return ['tipo' => 'ap', 'label' => 'AP', 'pendiente' => $ap?->estado === 'pendiente_aprobacion'];
        }
        $comp = $activa('app_solicitudes_compensacion')->where('fecha', $f)->first(['estado']);
        if ($comp || in_array('compensacion', $tipos, true)) {
            return ['tipo' => 'compensacion', 'label' => 'compensación', 'pendiente' => $comp?->estado === 'pendiente_aprobacion'];
        }
        $vac = $activa('app_solicitudes_vacaciones')->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->first(['estado']);
        if ($vac || in_array('vacaciones', $tipos, true)) {
            return ['tipo' => 'vacaciones', 'label' => 'vacaciones', 'pendiente' => $vac?->estado === 'pendiente_aprobacion'];
        }

        return null;
    }

    /** Servicio extraordinario: turno extra@… o turno que el agente cubre por una vacante (Art. 13). */
    public function esExtra(int $pid, string $f, ?string $turno): bool
    {
        $n = CuadranteMensual::normalizar($turno);
        if (! $n || $n === 'libre') {
            return false;
        }
        if ($n === 'extra') {
            return true;
        }

        return DB::table('app_vacantes')->where('policia_asignado_id', $pid)->where('fecha', $f)->get(['turno'])
            ->contains(fn ($v) => CuadranteMensual::normalizar($v->turno) === $n);
    }

    /** Opciones de asignación del agente en una fecha (para el formulario). Un turno extra no se puede cambiar: no sale. */
    public function asignaciones(int $pid, string $f): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            return ['opciones' => [], 'mensaje' => 'Fecha no válida.'];
        }
        if ($b = $this->bloqueo($pid, $f)) {
            $txt = Fechas::corta($f);

            return ['opciones' => [], 'bloqueado' => true, 'mensaje' => $b['pendiente']
                ? "Hay {$b['label']} pendiente de aprobación el {$txt}. No se puede intercambiar."
                : "Ese día es de {$b['label']} ({$txt}). No se puede intercambiar."];
        }
        $dias = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $f)->get(['d.tipo', 'd.turno']);
        $turnos = $dias->where('tipo', 'trabajo')->whereNotNull('turno')->pluck('turno')->all();
        usort($turnos, fn ($a, $b) => Fechas::inicioTurno($f, $a) <=> Fechas::inicioTurno($f, $b));
        $op = [];
        $hayExtra = false;
        foreach ($turnos as $t) {
            if ($this->esExtra($pid, $f, $t)) {
                $hayExtra = true;

                continue;
            }
            $op[] = ['value' => $t, 'label' => CuadranteMensual::labelTurno($t), 'esExtra' => false];
        }
        if ($op) {
            return ['opciones' => $op];
        }
        if ($hayExtra) {
            return ['opciones' => [], 'mensaje' => 'El '.Fechas::corta($f).' es un turno extra. Los turnos extra no se pueden cambiar: solo los turnos normales del cuadrante.'];
        }
        if ($dias->contains('tipo', 'libre')) {
            return ['opciones' => [], 'mensaje' => 'Ese día es libre ('.Fechas::corta($f).'). El cambio es turno por turno: no se puede ceder ni recibir un día libre.'];
        }

        return ['opciones' => [], 'mensaje' => 'No tiene un turno de trabajo el '.Fechas::corta($f).'.'];
    }

    /**
     * Lo que enseña el formulario: los turnos del cuadrante que además cumplen la antelación.
     * Un turno que empieza demasiado pronto no se puede ceder ni recibir.
     *
     * @return array{opciones: list<array{value: string, label: string, esExtra: bool}>, mensaje?: string, bloqueado?: bool, dia?: string}
     */
    public function asignacionesEnPlazo(int $pid, string $f): array
    {
        $info = $this->asignaciones($pid, $f);
        if ($info['opciones'] === []) {
            return $info;
        }
        $limite = $this->limiteAntelacion();
        $aTiempo = [];
        $primero = null;
        foreach ($info['opciones'] as $op) {
            if ($this->cumpleAntelacion($f, $op['value'], $limite)) {
                $aTiempo[] = $op;

                continue;
            }
            try {
                $inicio = Fechas::inicioTurno($f, $op['value']);
                if ($primero === null || $inicio < $primero) {
                    $primero = $inicio;
                }
            } catch (ErrorNegocio) {
                // Un extra sin hora de inicio no se puede pedir con antelación.
            }
        }
        if ($aTiempo !== []) {
            $info['opciones'] = $aTiempo;

            return $info;
        }
        $cuando = $primero ? ' (inicio del turno: '.Fechas::fechaHora($primero).')' : '';

        return ['opciones' => [], 'mensaje' => 'Hace falta una antelación de '.$this->horasAntelacion()." horas{$cuando}."];
    }

    /**
     * Intercambios que pasarían las mismas reglas que crear() (cambioTurnoSugerencias.js):
     * mismo año, antelación, sin AP/vacaciones/compensación, sin cambio ya autorizado,
     * sin turnos extra (ni el propio ni el del compañero), día libre para recibir el turno y jornada/descanso válidos.
     *
     * @return array{ok: bool, motivo?: string, anio?: int, fecha?: string, turno?: string, turnoLabel?: string, fechaLabel?: string, esExtra?: bool, total?: int, items?: list<array{destinatarioId: int, fecha: string, turno: string, persona: string, fechaLabel: string, turnoLabel: string}>}
     */
    public function sugerir(Policia $sol, string $fecha, string $turno): array
    {
        $fecha = substr($fecha, 0, 10);
        $turno = trim($turno);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $turno === '') {
            return ['ok' => false, 'motivo' => 'Elige primero la fecha y el turno que quieres cambiar.'];
        }
        if ($turno === 'libre') {
            return ['ok' => false, 'motivo' => 'No puedes ceder un día libre. Elige un turno de trabajo.'];
        }

        $info = $this->asignaciones((int) $sol->id, $fecha);
        if (! in_array($turno, array_column($info['opciones'], 'value'), true)) {
            return ['ok' => false, 'motivo' => $info['mensaje'] ?? 'Ese día no tienes esa asignación.'];
        }

        $anio = (int) substr($fecha, 0, 4);
        $horas = $this->horasAntelacion();
        try {
            $this->assertAntelacion($fecha, $turno, $horas, 'turno que quieres cambiar');
        } catch (ErrorNegocio $e) {
            return ['ok' => false, 'motivo' => $e->getMessage()];
        }

        $abierta = DB::table(self::TABLA)->where('solicitante_id', $sol->id)
            ->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])
            ->where('fecha_solicitante', $fecha)->where('turno_solicitante', $turno)->exists();
        if ($abierta) {
            return ['ok' => false, 'motivo' => 'Ya tienes una propuesta de cambio abierta para ese turno. Cancélala antes de pedir otra.'];
        }

        $idx = $this->indiceParaSugerencias($anio);
        $solId = (int) $sol->id;
        $claveSol = "{$solId}|{$fecha}";
        if (isset($idx['previo'][$claveSol])) {
            return ['ok' => false, 'motivo' => 'Ya existe un cambio autorizado que afecta al '.Fechas::corta($fecha).' para este agente (Art. 9).'];
        }

        if ($this->marcadoExtra($idx['extras'], $solId, $fecha, $turno)) {
            return ['ok' => false, 'motivo' => 'El '.Fechas::corta($fecha).' es un turno extra. Los turnos extra no se pueden cambiar.'];
        }
        $limite = $this->limiteAntelacion();
        $items = [];

        $colegas = Policia::query()->where('id', '!=', $solId)
            ->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")
            ->get(['id', 'numero_interno', 'username', 'grupo']);

        foreach ($colegas as $colega) {
            $destId = (int) $colega->id;
            if (isset($idx['bloqueado']["{$destId}|{$fecha}"]) || isset($idx['previo']["{$destId}|{$fecha}"])) {
                continue;
            }
            foreach ($idx['dias'][$destId] ?? [] as $dia) {
                if (isset($idx['bloqueado']["{$solId}|{$dia['fecha']}"]) || isset($idx['previo']["{$solId}|{$dia['fecha']}"])) {
                    continue;
                }
                if ($fecha !== $dia['fecha'] && (! empty($idx['trabajo']["{$solId}|{$dia['fecha']}"]) || ! empty($idx['trabajo']["{$destId}|{$fecha}"]))) {
                    continue;
                }
                foreach ($dia['opciones'] as $turnoDest) {
                    if ($turnoDest === 'libre' || ($dia['fecha'] === $fecha && $turnoDest === $turno)) {
                        continue;
                    }
                    if ($this->marcadoExtra($idx['extras'], $destId, $dia['fecha'], $turnoDest)) {
                        continue;
                    }
                    if (! $this->cumpleAntelacion($dia['fecha'], $turnoDest, $limite)) {
                        continue;
                    }
                    if (! $this->jornadaTrasIntercambio($solId, $destId, $fecha, $turno, $dia['fecha'], $turnoDest, $idx['trabajo'], self::num($sol), self::num($colega))) {
                        continue;
                    }
                    $num = (string) ($colega->numero_interno ?: $colega->username ?: $colega->id);
                    $items[] = [
                        'destinatarioId' => $destId,
                        'fecha' => $dia['fecha'],
                        'turno' => $turnoDest,
                        'persona' => 'Nº '.$num.($colega->grupo !== null ? ' · Grupo '.$colega->grupo : ''),
                        'fechaLabel' => Fechas::conDia($dia['fecha']),
                        'turnoLabel' => CuadranteMensual::labelTurno($turnoDest),
                        'orden' => $this->ordenTurno($turnoDest),
                        'numero' => $num,
                    ];
                }
            }
        }

        usort($items, fn ($a, $b) => [$a['fecha'], $a['orden'], $a['numero']] <=> [$b['fecha'], $b['orden'], $b['numero']]);
        foreach ($items as &$item) {
            unset($item['orden'], $item['numero']);
        }
        unset($item);

        return [
            'ok' => true,
            'anio' => $anio,
            'fecha' => $fecha,
            'turno' => $turno,
            'turnoLabel' => CuadranteMensual::labelTurno($turno),
            'fechaLabel' => Fechas::conDia($fecha),
            'esExtra' => false,
            'total' => count($items),
            'items' => $items,
        ];
    }

    /** Agenda del año (y el día anterior/posterior) para calcular sugerencias sin una consulta por candidato. */
    private function indiceParaSugerencias(int $anio): array
    {
        $desde = sprintf('%04d-12-31', $anio - 1);
        $hasta = sprintf('%04d-01-01', $anio + 1);
        $anioIni = sprintf('%04d-01-01', $anio);
        $anioFin = sprintf('%04d-12-31', $anio);
        $bloqueado = [];
        $previo = [];
        $extras = [];
        $trabajo = [];
        $crudas = [];

        $marcar = function (array &$set, $pid, $fecha) {
            $id = (int) $pid;
            $f = substr((string) $fecha, 0, 10);
            if ($id && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
                $set["{$id}|{$f}"] = true;
            }
        };
        $marcarRango = function (array &$set, $pid, $ini, $fin) use ($marcar) {
            $d = substr((string) $ini, 0, 10);
            $end = substr((string) $fin, 0, 10);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || $d > $end) {
                return;
            }
            for ($guard = 0; $d <= $end && $guard < 400; $guard++) {
                $marcar($set, $pid, $d);
                $d = (new \DateTimeImmutable($d))->modify('+1 day')->format('Y-m-d');
            }
        };

        foreach (['app_solicitudes_ap', 'app_solicitudes_compensacion'] as $tabla) {
            foreach (DB::table($tabla)->whereIn('estado', Ausencias::ACTIVOS)->whereBetween('fecha', [$desde, $hasta])->get(['solicitante_id', 'fecha']) as $s) {
                $marcar($bloqueado, $s->solicitante_id, $s->fecha);
            }
        }
        foreach (DB::table('app_solicitudes_vacaciones')->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $hasta)->where('fecha_fin', '>=', $desde)->get(['solicitante_id', 'fecha_inicio', 'fecha_fin']) as $s) {
            $marcarRango($bloqueado, $s->solicitante_id, $s->fecha_inicio, $s->fecha_fin);
        }
        foreach (DB::table(self::TABLA)->where('estado', 'aprobada')
            ->where(fn ($q) => $q->whereBetween('fecha_solicitante', [$anioIni, $anioFin])->orWhereBetween('fecha_destinatario', [$anioIni, $anioFin]))
            ->get(['solicitante_id', 'destinatario_id', 'fecha_solicitante', 'fecha_destinatario']) as $s) {
            foreach ([$s->solicitante_id, $s->destinatario_id] as $pid) {
                $marcar($previo, $pid, $s->fecha_solicitante);
                $marcar($previo, $pid, $s->fecha_destinatario);
            }
        }
        foreach (DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->whereBetween('fecha', [$anioIni, $anioFin])->get(['policia_asignado_id', 'fecha', 'turno']) as $v) {
            $n = CuadranteMensual::normalizar($v->turno);
            $f = substr((string) $v->fecha, 0, 10);
            if ($n && $n !== 'libre') {
                $extras[(int) $v->policia_asignado_id."|{$f}|{$n}"] = true;
            }
        }

        foreach (DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->whereBetween('d.fecha', [$desde, $hasta])->get(['c.policia_id', 'd.fecha', 'd.tipo', 'd.turno']) as $d) {
            $pid = (int) $d->policia_id;
            $f = substr((string) $d->fecha, 0, 10);
            $key = "{$pid}|{$f}";
            if (in_array($d->tipo, ['ap', 'vacaciones', 'compensacion'], true)) {
                $bloqueado[$key] = true;
            }
            if ($d->tipo === 'libre') {
                $crudas[$key]['libre'] = true;
                $crudas[$key]['turnos'] ??= [];
            }
            if ($d->tipo === 'trabajo' && $d->turno && $d->turno !== 'libre') {
                $crudas[$key]['turnos'][] = (string) $d->turno;
                $crudas[$key]['libre'] ??= false;
                $trabajo[$key][] = (string) $d->turno;
                $n = CuadranteMensual::normalizar($d->turno);
                if ($n === 'extra') {
                    $extras["{$pid}|{$f}|{$n}"] = true;
                }
            }
        }

        $dias = [];
        foreach ($crudas as $key => $slot) {
            if (! str_starts_with(substr($key, strpos($key, '|') + 1), (string) $anio)) {
                continue;
            }
            if (isset($bloqueado[$key]) || isset($previo[$key])) {
                continue;
            }
            $opciones = [];
            $vistos = [];
            foreach ($slot['turnos'] ?? [] as $t) {
                if (isset($vistos[$t])) {
                    continue;
                }
                $vistos[$t] = true;
                $opciones[] = $t;
            }
            usort($opciones, fn ($a, $b) => $this->ordenTurno($a) <=> $this->ordenTurno($b));
            if (! $opciones) {
                continue;
            }
            $sep = strpos($key, '|');
            $dias[(int) substr($key, 0, $sep)][] = ['fecha' => substr($key, $sep + 1), 'opciones' => $opciones];
        }

        return compact('bloqueado', 'previo', 'extras', 'trabajo', 'dias');
    }

    private function marcadoExtra(array $extras, int $pid, string $fecha, string $turno): bool
    {
        $n = CuadranteMensual::normalizar($turno);
        if (! $n || $n === 'libre') {
            return false;
        }

        return $n === 'extra' || isset($extras["{$pid}|{$fecha}|{$n}"]);
    }

    private function cumpleAntelacion(string $fecha, string $turno, \DateTimeImmutable $limite): bool
    {
        try {
            return Fechas::inicioTurno($fecha, $turno === 'libre' ? 'dia' : $turno) >= $limite;
        } catch (ErrorNegocio) {
            return false;
        }
    }

    private function jornadaTrasIntercambio(int $solId, int $destId, string $fSol, string $tSol, string $fDest, string $tDest, array $trabajo, string $numSol, string $numDest): bool
    {
        $overlay = [];
        $poner = function (int $pid, string $f, array $turnos) use (&$overlay) {
            $overlay["{$pid}|{$f}"] = array_values(array_filter($turnos, fn ($t) => $t && $t !== 'libre'));
        };
        $poner($solId, $fSol, []);
        $poner($solId, $fDest, [$tDest]);
        $poner($destId, $fDest, []);
        $poner($destId, $fSol, [$tSol]);
        $sumar = fn (string $f, int $n) => (new \DateTimeImmutable($f))->modify(($n >= 0 ? '+' : '')."{$n} day")->format('Y-m-d');

        try {
            foreach ([[$solId, $numSol], [$destId, $numDest]] as [$pid, $num]) {
                $fechas = [$sumar($fSol, -1), $fSol, $sumar($fSol, 1), $sumar($fDest, -1), $fDest, $sumar($fDest, 1)];
                Jornada::assertAgenda($num, array_values(array_unique($fechas)),
                    fn ($f) => $overlay["{$pid}|{$f}"] ?? ($trabajo["{$pid}|{$f}"] ?? []));
            }

            return true;
        } catch (ErrorNegocio) {
            return false;
        }
    }

    private function ordenTurno(string $turno): int
    {
        return match (CuadranteMensual::normalizar($turno)) {
            'dia' => 6 * 60,
            'noche' => 18 * 60,
            'extra' => preg_match('/^extra@(\d{2}):(\d{2})-/', $turno, $m) ? ((int) $m[1] * 60 + (int) $m[2]) : 19 * 60,
            'libre' => -1,
            default => 99 * 60,
        };
    }

    private function assertSinAusencias(object $sol, object $dest, string $fSol, string $fDest, bool $cobertura = false): void
    {
        $checks = $cobertura
            ? [[$sol, $fSol, 'solicitante', 'el día a cubrir'], [$dest, $fSol, 'destinatario', 'el día a cubrir']]
            : [[$sol, $fSol, 'solicitante', 'su día'], [$sol, $fDest, 'solicitante', 'el día del compañero'],
                [$dest, $fDest, 'destinatario', 'su día'], [$dest, $fSol, 'destinatario', 'el día del compañero']];
        foreach ($checks as [$p, $f, $papel, $cual]) {
            if ($b = $this->bloqueo((int) $p->id, $f)) {
                throw new ErrorNegocio(self::num($p)." ({$papel}) tiene {$b['label']} el ".Fechas::corta($f)." ({$cual}). No se puede realizar el cambio.");
            }
        }
    }

    /** Los dos lados son un turno de trabajo. Un día libre no se cede ni se recibe. */
    private function assertTurnoPorTurno(string $tSol, string $tDest): void
    {
        if ($tSol === 'libre' || $tDest === 'libre' || $tSol === '' || $tDest === '') {
            throw new ErrorNegocio('El cambio es turno por turno. Un día libre no se intercambia: tu compañero no puede cederte su día libre ni tú puedes ceder el tuyo.');
        }
    }

    /** Art. 9: no cabe otro cambio sobre un día que ya tiene un cambio autorizado. */
    private function assertFechaSinCambioPrevio(int $pid, string $f, ?int $excluir = null): void
    {
        $hay = DB::table(self::TABLA)->where('estado', 'aprobada')
            ->where(fn ($q) => $q->where('solicitante_id', $pid)->orWhere('destinatario_id', $pid))
            ->where(fn ($q) => $q->where('fecha_solicitante', $f)->orWhere('fecha_destinatario', $f))
            ->when($excluir, fn ($q) => $q->where('id', '!=', $excluir))->exists();
        if ($hay) {
            throw new ErrorNegocio('Ya existe un cambio autorizado que afecta al '.Fechas::corta($f).' para este agente (Art. 9).');
        }
    }

    /** Un turno extra no se cambia: ni el del que pide ni el del compañero. Solo los turnos normales del cuadrante. */
    private function assertExtrasEmparejados(object $sol, string $fSol, string $tSol, object $dest, string $fDest, string $tDest): void
    {
        $mio = $this->esExtra((int) $sol->id, $fSol, $tSol);
        $suyo = $this->esExtra((int) $dest->id, $fDest, $tDest);
        if (! $mio && ! $suyo) {
            return;
        }
        throw new ErrorNegocio($mio
            ? 'El '.Fechas::corta($fSol).' es un turno extra. Los turnos extra no se pueden cambiar: solo tus turnos normales del cuadrante.'
            : 'El '.Fechas::corta($fDest).' tu compañero tiene un turno extra. Los turnos extra no se pueden cambiar.');
    }

    /**
     * Mejora de integridad: en un intercambio de fechas distintas, cada uno debe estar libre el día que recibe.
     * (La app original sobrescribía ese día y podía borrar un turno sin avisar.)
     */
    private function assertLibreDiaQueRecibe(object $sol, object $dest, string $fSol, string $fDest): void
    {
        if ($fSol === $fDest) {
            return;
        }
        foreach ([[$sol, $fDest], [$dest, $fSol]] as [$p, $f]) {
            if ($t = Jornada::turnosTrabajo((int) $p->id, $f)) {
                throw new ErrorNegocio('Nº '.self::num($p).' ya trabaja el '.Fechas::corta($f).' ('.CuadranteMensual::labelTurno($t[0]).'): no puede recibir otro turno ese día.');
            }
        }
    }

    /** Instante a partir del cual un turno ya cumple la antelación mínima. */
    public function limiteAntelacion(): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('now', Fechas::tz()))->modify('+'.$this->horasAntelacion().' hours');
    }

    public function horasAntelacion(): int
    {
        $ct = (array) (app(AppState::class)->rules()['cambiosTurno'] ?? []);
        if (is_numeric($ct['minHorasAntelacion'] ?? null) && $ct['minHorasAntelacion'] >= 0) {
            return (int) $ct['minHorasAntelacion'];
        }
        if (is_numeric($ct['minDiasAntelacion'] ?? null) && $ct['minDiasAntelacion'] >= 0) {
            return (int) $ct['minDiasAntelacion'] * 24;
        }

        return 72;
    }

    /**
     * Configuraciones → Cambios de turno. Por defecto no: el cambio se aplica en cuanto el compañero acepta.
     * Activado, después de aceptar el compañero falta que lo apruebe el administrador o un responsable del cuadrante.
     */
    public function requiereAprobacionResponsable(): bool
    {
        // Por defecto, sí: solo se salta si en Configuraciones se ha desactivado expresamente.
        return (app(AppState::class)->rules()['cambiosTurno']['requiereAprobacionResponsable'] ?? true) !== false;
    }

    private function assertAntelacion(string $f, string $t, int $horas, string $etq): void
    {
        if ($t === 'libre') {
            $t = 'dia'; // un libre se mide desde el inicio del día de servicio
        }
        $inicio = Fechas::inicioTurno($f, $t);
        if ($inicio < $this->limiteAntelacion()) {
            throw new ErrorNegocio("El {$etq} debe solicitarse con al menos {$horas} horas de antelación (inicio del turno: ".Fechas::fechaHora($inicio).').');
        }
    }

    public function crear(Policia $sol, int $destId, string $fSol, string $tSol, string $fDest, string $tDest, string $motivo): object
    {
        $dest = Policia::find($destId);
        if (! $dest || $dest->eliminado || ! $dest->activo || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fSol) || ! $tSol) {
            throw new ErrorNegocio('Completa todos los campos obligatorios.');
        }
        if ((int) $sol->id === (int) $dest->id) {
            throw new ErrorNegocio('No puedes solicitar un cambio contigo mismo.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDest) || ! $tDest) {
            throw new ErrorNegocio('Indica el día y el turno de tu compañero.');
        }
        $this->validarPropuesta($sol, $dest, $fSol, $tSol, $fDest, $tDest, false);

        $id = ComoUsuario::run($sol, function () use ($sol, $dest, $fSol, $tSol, $fDest, $tDest, $motivo) {
            $id = $this->ausencias->siguienteId(self::TABLA, 'solicitudesCambio');
            DB::table(self::TABLA)->insert([
                'id' => $id, 'solicitante_id' => $sol->id, 'destinatario_id' => $dest->id,
                'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest,
                'tipo' => 'intercambio', 'motivo' => trim($motivo) ?: null,
                'estado' => 'pendiente_destinatario', 'creado_en' => now(),
            ]);

            return $id;
        });
        $s = $this->find($id);

        $this->avisos->campana((int) $dest->id, 'info', 'Nº '.self::num($sol).' te solicita un cambio de turno ('.Fechas::corta($fSol).' ↔ '.Fechas::corta($fDest).').', "/cambios/{$id}", 'cambios');
        $this->avisos->telegram($sol, $this->textos->render('cambio.solicitado.solicitante', ['companero' => self::num($dest)] + $this->cedesRecibes($s, 'solicitante')), 'cambios');
        $this->avisos->telegram($dest, $this->textos->render('cambio.solicitado.companero', ['solicitante' => self::num($sol), 'motivo' => $s->motivo]
            + $this->cedesRecibes($s, 'destinatario')), 'cambios', TelegramBotService::tecladoInicial('D', $id, (int) $dest->id));

        return $s;
    }

    /** Hacer cambios de turno a mano entre dos agentes (quedan aprobados al confirmarlos): el admin y los responsables del cuadrante. */
    public static function puedeCambiarAMano(?Policia $u): bool
    {
        return $u !== null && $u->gestionaCuadrante();
    }

    /**
     * Comprueba un cambio a mano sin guardar nada (pantalla «¿Confirmas el cambio?»): las mismas reglas que si lo
     * pidieran los dos agentes (antelación, descanso, jornada, dotación, ausencias…). Devuelve los dos agentes.
     *
     * @return array{0: Policia, 1: Policia}
     */
    public function comprobarManual(Policia $gestor, int $solId, int $destId, string $fSol, string $tSol, string $fDest, string $tDest): array
    {
        if (! self::puedeCambiarAMano($gestor)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede hacer un cambio de turno a mano.');
        }
        $activo = fn (int $id) => Policia::query()->whereKey($id)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->first();
        $sol = $activo($solId);
        $dest = $activo($destId);
        if (! $sol || ! $dest) {
            throw new ErrorNegocio('Elige los dos agentes del cambio.');
        }
        if ((int) $sol->id === (int) $dest->id) {
            throw new ErrorNegocio('Elige dos agentes distintos.');
        }
        foreach ([[$fSol, $tSol, $sol], [$fDest, $tDest, $dest]] as [$f, $t, $p]) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) || ! $t) {
                throw new ErrorNegocio('Indica el día y el turno de Nº '.self::num($p).'.');
            }
        }
        $this->validarPropuesta($sol, $dest, $fSol, $tSol, $fDest, $tDest, true);

        return [$sol, $dest];
    }

    /**
     * Cambio de turno hecho a mano por el administrador o un responsable del cuadrante, ya confirmado: se vuelven a
     * comprobar todas las reglas y queda aprobado y aplicado en el cuadrante en la misma transacción. Se avisa a los dos.
     */
    public function registrarManual(Policia $gestor, int $solId, int $destId, string $fSol, string $tSol, string $fDest, string $tDest, string $motivo): object
    {
        [$sol, $dest] = $this->comprobarManual($gestor, $solId, $destId, $fSol, $tSol, $fDest, $tDest);

        $id = ComoUsuario::autorizado($gestor, function () use ($gestor, $sol, $dest, $fSol, $tSol, $fDest, $tDest, $motivo) {
            $id = $this->ausencias->siguienteId(self::TABLA, 'solicitudesCambio');
            DB::table(self::TABLA)->insert([
                'id' => $id, 'solicitante_id' => $sol->id, 'destinatario_id' => $dest->id,
                'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest,
                'tipo' => 'intercambio', 'motivo' => trim($motivo) ?: null,
                'estado' => 'pendiente_aprobaciones', 'creado_en' => now(), 'aceptada_destinatario_en' => now(),
                'registrado_por_id' => $gestor->id,
            ]);
            $s = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first();
            $this->validarYAplicar($s, $sol, $dest);
            DB::table(self::TABLA)->where('id', $id)->update([
                'estado' => 'aprobada', 'aplicada_en' => now(),
                'aprobacion_supervisor_solicitante_en' => now(), 'aprobacion_supervisor_solicitante_por_id' => $gestor->id,
            ]);

            return $id;
        });

        $s = $this->find($id);
        $quien = self::num($gestor);
        $this->avisos->campana((int) $sol->id, 'info', "Nº {$quien} ha hecho un cambio de turno entre tú y Nº ".self::num($dest).' ('.Fechas::corta($fSol).' ↔ '.Fechas::corta($fDest).'). Ya está aplicado en el cuadrante.', "/cambios/{$id}", 'cambios');
        $this->avisos->campana((int) $dest->id, 'info', "Nº {$quien} ha hecho un cambio de turno entre tú y Nº ".self::num($sol).' ('.Fechas::corta($fDest).' ↔ '.Fechas::corta($fSol).'). Ya está aplicado en el cuadrante.', "/cambios/{$id}", 'cambios');
        $this->avisarAplicado($s, $sol, $dest, 'aprobado');

        return $s;
    }

    /**
     * Reglas de un cambio nuevo (pedido por un agente o hecho a mano): turno por turno, ausencias, extras, cuadrante,
     * antelación, cambios previos, libre del día que recibe, mismo año, descanso y jornada, y sin otra propuesta abierta.
     * Con $manual, los mensajes nombran a cada agente en lugar de «tú» y «tu compañero».
     */
    private function validarPropuesta(Policia $sol, Policia $dest, string $fSol, string $tSol, string $fDest, string $tDest, bool $manual): void
    {
        $this->assertTurnoPorTurno($tSol, $tDest);
        // Primero las ausencias: dan el mensaje más claro (AP, compensación o vacaciones).
        $this->assertSinAusencias($sol, $dest, $fSol, $fDest);
        // Antes que el cuadrante: un turno extra no sale entre las opciones, y así el mensaje es claro.
        $this->assertExtrasEmparejados($sol, $fSol, $tSol, $dest, $fDest, $tDest);
        // Lo propuesto tiene que coincidir con lo que hay en el cuadrante (mejora de integridad).
        if (! in_array($tSol, array_column($this->asignaciones((int) $sol->id, $fSol)['opciones'], 'value'), true)) {
            throw new ErrorNegocio(($manual ? 'Nº '.self::num($sol).' no tiene ' : 'No tienes ').CuadranteMensual::labelTurno($tSol).' el '.Fechas::corta($fSol).' en el cuadrante.');
        }
        if (! in_array($tDest, array_column($this->asignaciones((int) $dest->id, $fDest)['opciones'], 'value'), true)) {
            throw new ErrorNegocio(($manual ? 'Nº '.self::num($dest) : 'Tu compañero').' no tiene '.CuadranteMensual::labelTurno($tDest).' el '.Fechas::corta($fDest).' en el cuadrante.');
        }
        if ($fSol === $fDest && $tSol === $tDest) {
            throw new ErrorNegocio('Los dos tenéis la misma asignación ese día: no hay nada que intercambiar.');
        }
        $this->assertSinAusencias($sol, $dest, $fSol, $fDest);
        $horas = $this->horasAntelacion();
        $this->assertAntelacion($fSol, $tSol, $horas, 'turno del solicitante');
        $this->assertAntelacion($fDest, $tDest, $horas, 'turno del destinatario');
        foreach ([$sol, $dest] as $p) {
            foreach ([$fSol, $fDest] as $f) {
                $this->assertFechaSinCambioPrevio((int) $p->id, $f);
            }
        }
        $this->assertLibreDiaQueRecibe($sol, $dest, $fSol, $fDest);
        if (substr($fSol, 0, 4) !== substr($fDest, 0, 4)) {
            throw new ErrorNegocio('El intercambio de un servicio por otro tiene que quedar dentro del mismo año natural.');
        }
        Jornada::assertTrasCambio($sol, $dest, $fSol, $tSol, $fDest, $tDest);
        // Mejora: no dejar dos propuestas abiertas sobre el mismo día y turno del solicitante.
        $abierta = DB::table(self::TABLA)->where('solicitante_id', $sol->id)->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])
            ->where('fecha_solicitante', $fSol)->where('turno_solicitante', $tSol)->exists();
        if ($abierta) {
            throw new ErrorNegocio($manual
                ? 'Nº '.self::num($sol).' ya tiene una propuesta de cambio abierta para ese turno. Hay que cancelarla antes.'
                : 'Ya tienes una propuesta de cambio abierta para ese turno. Cancélala antes de pedir otra.');
        }
    }

    /** Los dos agentes, quien gestiona el cuadrante y, solo para leer, los supervisores (los cambios de todos los grupos). */
    public function puedeVer(Policia $u, object $s): bool
    {
        return $u->gestionaCuadrante() || $u->isSupervisor() || $this->esInteresado($s, $u);
    }

    public function puedeAceptar(object $s, Policia $u): bool
    {
        return $s->estado === 'pendiente_destinatario' && (int) $s->destinatario_id === (int) $u->id;
    }

    /** Está en «Responsables del cuadrante» (Configuraciones). Ser administrador no basta. */
    private function esResponsableCuadrante(Policia $u): bool
    {
        return ! $u->eliminado && in_array((int) $u->id, app(Reglas::class)->ajustadoresCuadrante(), true);
    }

    /** Uno de los dos agentes del cambio (quien lo pide o el compañero). */
    public function esInteresado(object $s, Policia $u): bool
    {
        return in_array((int) $u->id, [(int) $s->solicitante_id, (int) $s->destinatario_id], true);
    }

    /**
     * Aprueban un administrador o un responsable del cuadrante; cualquiera de ellos basta. Uno de los dos agentes del
     * cambio solo si es responsable del cuadrante de Configuraciones (no basta con ser administrador): primero acepta
     * o pide como agente y luego aprueba como mando.
     */
    public function puedeAprobar(object $s, Policia $u): bool
    {
        if ($s->estado !== 'pendiente_aprobaciones' || ! $s->aceptada_destinatario_en || $u->eliminado) {
            return false;
        }
        if ($this->esInteresado($s, $u)) {
            return $this->esResponsableCuadrante($u);
        }

        return $u->gestionaCuadrante();
    }

    /**
     * Quién recibe el aviso para aprobar: los administradores y los responsables del cuadrante (activos y sin contar a
     * los dos interesados).
     *
     * @return Collection<int, Policia>
     */
    public function aprobadoresCambio(object $s): Collection
    {
        return Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where('activo', true)
            ->whereNotIn('id', [(int) $s->solicitante_id, (int) $s->destinatario_id])->get()
            ->filter(fn (Policia $p) => $this->puedeAprobar($s, $p))->values();
    }

    /**
     * Supervisores que reciben el aviso solo para leer: activos, que no lo pueden aprobar y que no son parte del cambio.
     *
     * @return Collection<int, Policia>
     */
    private function supervisoresInformados(object $s): Collection
    {
        return Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where('activo', true)->get()
            ->filter(fn (Policia $p) => $this->soloLee($s, $p))->values();
    }

    /** Un supervisor ante un cambio pendiente de aprobación: lo ve como quien lo aprueba, pero solo para leer. */
    public function soloLee(object $s, Policia $u): bool
    {
        return $s->estado === 'pendiente_aprobaciones' && $u->isSupervisor() && ! $this->esInteresado($s, $u) && ! $this->puedeAprobar($s, $u);
    }

    public function puedeRechazar(object $s, Policia $u): bool
    {
        return $this->puedeAceptar($s, $u) || $this->puedeAprobar($s, $u);
    }

    /**
     * Mientras falta la aprobación, los dos agentes pueden echarse atrás (el compañero, una vez
     * lo ha aceptado). Aprobado del todo, ya no: solo lo deshace el administrador o un responsable del cuadrante,
     * y el cuadrante vuelve a como estaba.
     */
    public function puedeCancelar(object $s, Policia $u): bool
    {
        if (! in_array($s->estado, ['pendiente_destinatario', 'pendiente_aprobaciones', 'aprobada'], true)) {
            return false;
        }
        if ($s->estado === 'aprobada') {
            return CuadranteAdminService::puedeAjustar($u);
        }
        if ($u->gestionaCuadrante()) {
            return true;
        }
        if ($s->estado === 'pendiente_destinatario') {
            return (int) $s->solicitante_id === (int) $u->id; // el compañero todavía puede rechazarlo
        }

        return in_array((int) $u->id, [(int) $s->solicitante_id, (int) $s->destinatario_id], true);
    }

    public function aceptar(Policia $dest, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_destinatario') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if ((int) $s->destinatario_id !== (int) $dest->id) {
            throw new ErrorNegocio('Solo el policía destinatario puede aceptar esta solicitud.');
        }
        $sol = Policia::find($s->solicitante_id);
        $this->assertTurnoPorTurno((string) $s->turno_solicitante, (string) $s->turno_destinatario);
        $this->assertSinAusencias($sol, $dest, $s->fecha_solicitante, $s->fecha_destinatario);
        if (! $this->requiereAprobacionResponsable()) {
            return $this->aceptarYAplicar($dest, $sol, $id);
        }

        $n = ComoUsuario::run($dest, fn () => DB::table(self::TABLA)->where('id', $id)->where('estado', 'pendiente_destinatario')->update([
            'estado' => 'pendiente_aprobaciones', 'aceptada_destinatario_en' => now(),
            'aplicada_en' => null, 'aprobacion_supervisor_solicitante_en' => null, 'aprobacion_supervisor_solicitante_por_id' => null,
        ]));
        if (! $n) {
            throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
        }
        $s = $this->find($id);
        $aprobadores = $this->aprobadoresCambio($s);
        // Nadie que pueda aprobarlo (caso extremo): queda aprobado y aplicado en cuanto el compañero acepta.
        if ($aprobadores->isEmpty()) {
            try {
                return $this->aplicarAprobacion($dest, $id);
            } catch (ErrorNegocio) {
            }
        }
        $this->avisos->campana((int) $s->solicitante_id, 'info', 'Nº '.self::num($dest).' ha aceptado tu cambio de turno. '
            .($this->puedeAprobar($s, $sol) ? 'Como responsable del cuadrante, ya puedes aprobarlo.' : 'Pendiente de aprobación.'), "/cambios/{$id}", 'cambios');
        $this->avisos->telegram($sol, $this->textos->render('cambio.aceptado.solicitante', ['companero' => self::num($dest)] + $this->cedesRecibes($s, 'solicitante')), 'cambios');
        $texto = $this->textos->render('cambio.pendiente.responsable', [
            'solicitante' => self::num($sol), 'cede_solicitante' => $this->diaLabel($s->fecha_solicitante, $s->turno_solicitante),
            'companero' => self::num($dest), 'cede_companero' => $this->diaLabel($s->fecha_destinatario, $s->turno_destinatario), 'motivo' => $s->motivo,
        ]);
        // Quién recibe el aviso lo elige el administrador en la pantalla de Cambios de turno (por defecto, todos).
        foreach (DestinatariosAvisos::filtrar('cambios', 'app', $aprobadores) as $p) {
            $this->avisos->campana((int) $p->id, 'info', 'Cambio de turno pendiente de tu aprobación: Nº '.self::num($sol).' ↔ Nº '.self::num($dest)
                .' ('.Fechas::corta($s->fecha_solicitante).' ↔ '.Fechas::corta($s->fecha_destinatario).').', "/cambios/{$id}", 'cambios');
        }
        foreach (DestinatariosAvisos::filtrar('cambios', 'telegram', $aprobadores) as $p) {
            $this->avisos->telegram($p, $texto, 'cambios', TelegramBotService::tecladoInicial('S', $id, (int) $p->id));
        }
        // A los supervisores, solo para que lo sepan: sin botones. Al abrirlo ven en qué estado está.
        $informativo = $this->textos->render('cambio.pendiente.supervisor', [
            'solicitante' => self::num($sol), 'cede_solicitante' => $this->diaLabel($s->fecha_solicitante, $s->turno_solicitante),
            'companero' => self::num($dest), 'cede_companero' => $this->diaLabel($s->fecha_destinatario, $s->turno_destinatario), 'motivo' => $s->motivo,
        ]);
        foreach ($this->supervisoresInformados($s) as $p) {
            $this->avisos->campana((int) $p->id, 'info', 'Cambio de turno pendiente de aprobación: Nº '.self::num($sol).' ↔ Nº '.self::num($dest)
                .' ('.Fechas::corta($s->fecha_solicitante).' ↔ '.Fechas::corta($s->fecha_destinatario).').', "/cambios/{$id}", 'cambios');
            $this->avisos->telegram($p, $informativo, 'cambios');
        }

        return $s;
    }

    /**
     * Sin aprobación del responsable (Configuraciones): al aceptar el compañero se valida todo y se aplica
     * en la misma transacción. Si algo ya no cuadra, la solicitud sigue pendiente del compañero.
     */
    private function aceptarYAplicar(Policia $dest, Policia $sol, int $id): object
    {
        ComoUsuario::autorizado($dest, function () use ($id, $sol, $dest) {
            $s = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first();
            if (! $s || $s->estado !== 'pendiente_destinatario' || (int) $s->destinatario_id !== (int) $dest->id) {
                throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
            }
            $this->validarYAplicar($s, $sol, $dest);
            DB::table(self::TABLA)->where('id', $id)->update([
                'estado' => 'aprobada', 'aceptada_destinatario_en' => now(), 'aplicada_en' => now(),
                'aprobacion_supervisor_solicitante_en' => null, 'aprobacion_supervisor_solicitante_por_id' => null,
            ]);
        });

        $s = $this->find($id);
        $this->avisos->campana((int) $sol->id, 'success', 'Nº '.self::num($dest).' ha aceptado tu cambio de turno y ya está aplicado en el cuadrante.', "/cambios/{$id}", 'cambios');
        $this->avisarAplicado($s, $sol, $dest, 'aceptado');

        return $s;
    }

    /** Vuelve a comprobar las reglas con la fila ya bloqueada y escribe el intercambio en el cuadrante. */
    private function validarYAplicar(object $s, Policia $sol, Policia $dest): void
    {
        $this->validarAplicacion($s, $sol, $dest);
        $this->aplicar($s, $sol, $dest);
    }

    /** Las reglas que se miran al aprobar, sin escribir nada. */
    private function validarAplicacion(object $s, Policia $sol, Policia $dest): void
    {
        $fSol = substr($s->fecha_solicitante, 0, 10);
        $fDest = substr($s->fecha_destinatario, 0, 10);
        $this->assertSinAusencias($sol, $dest, $fSol, $fDest);
        foreach ([$sol, $dest] as $p) {
            foreach ([$fSol, $fDest] as $f) {
                $this->assertFechaSinCambioPrevio((int) $p->id, $f, (int) $s->id);
            }
        }
        $this->assertTurnoPorTurno((string) $s->turno_solicitante, (string) $s->turno_destinatario);
        $this->assertExtrasEmparejados($sol, $fSol, $s->turno_solicitante, $dest, $fDest, $s->turno_destinatario);
        $this->assertLibreDiaQueRecibe($sol, $dest, $fSol, $fDest);
        // Lo que se cede tiene que seguir en el cuadrante (puede haber cambiado desde la solicitud).
        if (! in_array($s->turno_solicitante, Jornada::turnosTrabajo((int) $sol->id, $fSol), true)
            || ! in_array($s->turno_destinatario, Jornada::turnosTrabajo((int) $dest->id, $fDest), true)) {
            throw new ErrorNegocio('El cuadrante ha cambiado desde que se pidió el cambio: los turnos ya no coinciden. Hay que pedirlo de nuevo.');
        }
        Jornada::assertTrasCambio($sol, $dest, $fSol, $s->turno_solicitante, $fDest, $s->turno_destinatario);
    }

    /** Telegram a los dos agentes: el intercambio ya está en el cuadrante. */
    /** $como: «aceptado» (sin responsable) o «aprobado». */
    private function avisarAplicado(object $s, Policia $sol, Policia $dest, string $como): void
    {
        foreach ([[$sol, 'solicitante', $dest], [$dest, 'destinatario', $sol]] as [$p, $papel, $otro]) {
            $this->avisos->telegram($p, $this->textos->render('cambio.aplicado', ['como' => $como, 'otro' => self::num($otro)] + $this->cedesRecibes($s, $papel)), 'cambios');
        }
    }

    /** Aprobación (administrador o responsable del cuadrante): valida todo otra vez y aplica. */
    public function aprobar(Policia $u, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobaciones') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $s->aceptada_destinatario_en) {
            throw new ErrorNegocio('El compañero debe aceptar el cambio antes de que se apruebe.');
        }
        if ($this->esInteresado($s, $u) && ! $this->esResponsableCuadrante($u)) {
            throw new ErrorNegocio('Un cambio de turno no lo puede aprobar uno de los dos agentes: tiene que aprobarlo un administrador o un responsable del cuadrante.');
        }
        if (! $this->puedeAprobar($s, $u)) {
            throw new ErrorNegocio('Solo un administrador o un responsable del cuadrante pueden aprobar este cambio.');
        }

        return $this->aplicarAprobacion($u, $id);
    }

    /** Aplica un cambio ya aceptado por el compañero (permiso comprobado antes) y avisa a los dos. */
    private function aplicarAprobacion(Policia $u, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        $sol = Policia::find($s->solicitante_id);
        $dest = Policia::find($s->destinatario_id);
        if (! $sol || ! $dest) {
            throw new ErrorNegocio('La solicitud no tiene datos de turno completos.');
        }

        // Permiso ya comprobado arriba: se escribe con permisos de servidor.
        ComoUsuario::autorizado($u, function () use ($id, $u, $sol, $dest) {
            // Bloqueo de la fila: dos aprobaciones a la vez no pueden aplicar el cambio dos veces.
            $s = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first();
            if (! $s || $s->estado !== 'pendiente_aprobaciones' || $s->aplicada_en) {
                throw new ErrorNegocio('La solicitud ya se ha resuelto. Recarga la página.');
            }
            $this->validarYAplicar($s, $sol, $dest);
            DB::table(self::TABLA)->where('id', $id)->update([
                'estado' => 'aprobada', 'aplicada_en' => now(),
                'aprobacion_supervisor_solicitante_en' => now(), 'aprobacion_supervisor_solicitante_por_id' => $u->id,
            ]);
        });

        $s = $this->find($id);
        $this->avisos->campana((int) $sol->id, 'success', 'Tu cambio de turno con Nº '.self::num($dest).' ha sido aprobado y aplicado.', "/cambios/{$id}", 'cambios');
        $this->avisos->campana((int) $dest->id, 'success', 'El cambio de turno con Nº '.self::num($sol).' ha sido aprobado y aplicado.', "/cambios/{$id}", 'cambios');
        $this->avisarAplicado($s, $sol, $dest, 'aprobado');

        return $s;
    }

    public function rechazar(Policia $u, int $id, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! in_array($s->estado, ['pendiente_destinatario', 'pendiente_aprobaciones'], true)) {
            throw new ErrorNegocio('Esta solicitud ya no puede rechazarse.');
        }
        if (! $this->puedeRechazar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para rechazar esta solicitud.');
        }
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $n = ComoUsuario::run($u, fn () => DB::table(self::TABLA)->where('id', $id)->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])
            ->update(['estado' => 'rechazada', 'rechazada_en' => now(), 'rechazada_por_id' => $u->id, 'motivo_rechazo' => trim($motivo)]));
        if (! $n) {
            throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
        }
        $s = $this->find($id);
        foreach (array_diff([(int) $s->solicitante_id, (int) $s->destinatario_id], [(int) $u->id]) as $tid) {
            $this->avisos->campana($tid, 'warning', "El cambio de turno #{$id} ha sido rechazado.", "/cambios/{$id}", 'cambios');
            $this->avisos->telegram(Policia::find($tid), $this->textos->render('cambio.rechazado', [
                'quien' => self::num($u), 'intercambio' => mb_substr($this->detalle($s)[0], 2), 'motivo' => trim($motivo)]), 'cambios');
        }

        return $s;
    }

    /** Ver puedeCancelar() para quién puede. Si ya estaba aplicada, se deshace en el cuadrante y queda como «deshecha». */
    public function cancelar(Policia $u, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado === 'cancelada' || $s->estado === 'rechazada') {
            throw new ErrorNegocio($s->estado === 'cancelada' ? 'Esta solicitud ya está cancelada.' : 'Esta solicitud ya está rechazada; no hace falta cancelarla.');
        }
        if (! $this->puedeCancelar($s, $u)) {
            throw new ErrorNegocio($s->estado === 'aprobada'
                ? 'Este cambio ya está aprobado. Para deshacerlo, ponte en contacto con el administrador o un responsable del cuadrante.'
                : 'No tienes permiso para cancelar esta solicitud.');
        }
        $sol = Policia::find($s->solicitante_id);
        $dest = Policia::find($s->destinatario_id);
        $aplicado = false;

        ComoUsuario::autorizado($u, function () use ($id, $u, $sol, $dest, &$aplicado) {
            $s = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first();
            if (! $s || in_array($s->estado, ['cancelada', 'rechazada'], true)) {
                throw new ErrorNegocio('La solicitud ya se ha resuelto. Recarga la página.');
            }
            $aplicado = $s->aplicada_en || $s->estado === 'aprobada';
            if ($aplicado) {
                $this->deshacer($s, $sol, $dest);
            }
            DB::table(self::TABLA)->where('id', $id)->update([
                'estado' => 'cancelada', 'aplicada_en' => null,
                'cancelada_en' => now(), 'cancelada_por_id' => $u->id, 'deshecha' => $aplicado,
            ]);
        });

        $s = $this->find($id);
        $quien = self::num($u);
        $aviso = $aplicado
            ? "Nº {$quien} ha deshecho el cambio de turno y el cuadrante ha vuelto a como estaba."
            : "Nº {$quien} ha cancelado la solicitud de cambio de turno.";
        foreach (array_unique([(int) $sol->id, (int) $dest->id]) as $tid) {
            if ($tid !== (int) $u->id) {
                $this->avisos->campana($tid, 'info', $aviso, "/cambios/{$id}", 'cambios');
            }
        }
        $oficial = $s->aprobacion_supervisor_solicitante_por_id ? (int) $s->aprobacion_supervisor_solicitante_por_id : null;
        if ($oficial && ! in_array($oficial, [(int) $u->id, (int) $sol->id, (int) $dest->id], true)) {
            $this->avisos->campana($oficial, 'warning', $aviso, "/cambios/{$id}", 'cambios');
        }
        if ((int) $dest->id !== (int) $u->id) {
            $this->avisos->telegram($dest, $this->textos->render($aplicado ? 'cambio.deshecho' : 'cambio.cancelado', ['quien' => $quien] + $this->cedesRecibes($s, 'destinatario')), 'cambios');
        }
        if ($aplicado && (int) $sol->id !== (int) $u->id) {
            $this->avisos->telegram($sol, $this->textos->render('cambio.deshecho', ['quien' => $quien] + $this->cedesRecibes($s, 'solicitante')), 'cambios');
        }

        return $s;
    }

    // ---- Escritura en el cuadrante (dentro de la transacción) ----

    private function cuadranteVigente(object $p, string $f): int
    {
        $id = DB::table('app_cuadrantes')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id');
        if (! $id) {
            throw new ErrorNegocio('No hay cuadrante vigente para '.self::num($p).' el '.Fechas::corta($f).'.');
        }

        return (int) $id;
    }

    /** Deja al agente ese día solo con la asignación $recibe (libre o un turno). */
    private function ponerSolo(object $p, string $f, string $recibe): void
    {
        $cuad = $this->cuadranteVigente($p, $f);
        DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', $p->id)->select('id'))
            ->where('fecha', $f)->delete();
        DB::table('app_cuadrante_dias')->insert([
            'id' => $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias'),
            'cuadrante_id' => $cuad, 'fecha' => $f,
            'tipo' => $recibe === 'libre' ? 'libre' : 'trabajo', 'turno' => $recibe === 'libre' ? null : $recibe,
            'actualizado_en' => now(),
        ]);
    }

    private function moverVacante(string $f, string $turno, int $desde, int $hacia): void
    {
        $n = CuadranteMensual::normalizar($turno);
        $ids = DB::table('app_vacantes')->where('policia_asignado_id', $desde)->where('fecha', $f)->get(['id', 'turno'])
            ->filter(fn ($v) => CuadranteMensual::normalizar($v->turno) === $n)->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('app_vacantes')->whereIn('id', $ids)->update(['policia_asignado_id' => $hacia]);
        }
    }

    private function aplicar(object $s, object $sol, object $dest): void
    {
        $fSol = substr($s->fecha_solicitante, 0, 10);
        $fDest = substr($s->fecha_destinatario, 0, 10);
        $solExtra = $this->esExtra((int) $sol->id, $fSol, $s->turno_solicitante);
        $destExtra = $this->esExtra((int) $dest->id, $fDest, $s->turno_destinatario);
        if ($fSol === $fDest) {
            $this->ponerSolo($sol, $fSol, $s->turno_destinatario);
            $this->ponerSolo($dest, $fDest, $s->turno_solicitante);
        } else {
            // Cada uno deja su fecha (queda libre) y pasa a cubrir la del otro.
            $this->ponerSolo($sol, $fSol, 'libre');
            $this->ponerSolo($dest, $fDest, 'libre');
            $this->ponerSolo($sol, $fDest, $s->turno_destinatario);
            $this->ponerSolo($dest, $fSol, $s->turno_solicitante);
        }
        if ($solExtra) {
            $this->moverVacante($fSol, $s->turno_solicitante, (int) $sol->id, (int) $dest->id);
        }
        if ($destExtra) {
            $this->moverVacante($fDest, $s->turno_destinatario, (int) $dest->id, (int) $sol->id);
        }
    }

    private function deshacer(object $s, object $sol, object $dest): void
    {
        $fSol = substr($s->fecha_solicitante, 0, 10);
        $fDest = substr($s->fecha_destinatario, 0, 10);
        $extraSol = $this->esExtra((int) $dest->id, $fSol, $s->turno_solicitante);
        $extraDest = $this->esExtra((int) $sol->id, $fDest, $s->turno_destinatario);
        if ($fSol === $fDest) {
            $this->ponerSolo($sol, $fSol, $s->turno_solicitante);
            $this->ponerSolo($dest, $fDest, $s->turno_destinatario);
        } else {
            $this->ponerSolo($sol, $fDest, 'libre');
            $this->ponerSolo($dest, $fSol, 'libre');
            $this->ponerSolo($sol, $fSol, $s->turno_solicitante);
            $this->ponerSolo($dest, $fDest, $s->turno_destinatario);
        }
        if ($extraSol) {
            $this->moverVacante($fSol, $s->turno_solicitante, (int) $dest->id, (int) $sol->id);
        }
        if ($extraDest) {
            $this->moverVacante($fDest, $s->turno_destinatario, (int) $sol->id, (int) $dest->id);
        }
    }

    /**
     * Cómo queda la dotación de los turnos afectados si el cambio se aplica: en cada fecha y turno,
     * sale el que cede y entra el que lo recibe (si ese día no está de baja, de vacaciones ni de policía tutor).
     *
     * @param  array<string, array<string, mixed>>  $vistas  meses ya leídos, por «AAAA-MM»
     * @return list<array{fecha: string, turno: string, antes: int, despues: int, minimo: int, sale: string, entra: string, festivo: ?string}>
     */
    public function dotacionSiSeAcepta(object $s, array $vistas = []): array
    {
        $sol = Policia::find($s->solicitante_id);
        $dest = Policia::find($s->destinatario_id);
        $movimientos = [
            [substr((string) $s->fecha_solicitante, 0, 10), CuadranteMensual::normalizar($s->turno_solicitante), $sol, $dest],
            [substr((string) $s->fecha_destinatario, 0, 10), CuadranteMensual::normalizar($s->turno_destinatario), $dest, $sol],
        ];
        $salida = [];
        foreach ($movimientos as [$fecha, $turno, $sale, $entra]) {
            if (! in_array($turno, ['dia', 'noche'], true) || ! $sale || ! $entra) {
                continue;
            }
            $ym = substr($fecha, 0, 7);
            $vistas[$ym] ??= app(CuadranteRepository::class)->vistaMensual((int) substr($ym, 0, 4), (int) substr($ym, 5, 2), Fechas::hoy());
            $col = collect($vistas[$ym]['columnas'])->firstWhere('fecha', $fecha);
            $t = $col['dotacion']['totales'][$turno] ?? ['disponibles' => 0, 'minimo' => $this->reglas->dotacionMinima($fecha, $turno), 'ausentes' => []];
            $antes = (int) $t['disponibles'];
            // Si el cambio ya está aplicado, el recuento actual ya es el «después».
            if ($s->estado === 'aprobada') {
                $salida[] = ['fecha' => $fecha, 'turno' => $turno, 'antes' => $antes, 'despues' => $antes, 'minimo' => (int) $t['minimo'],
                    'sale' => self::num($sale), 'entra' => self::num($entra), 'festivo' => $this->reglas->etiquetaDiaEspecial($fecha)];

                continue;
            }
            $saleContaba = ! collect($t['ausentes'])->contains(fn ($a) => (int) $a['policiaId'] === (int) $sale->id);
            $despues = $antes - ($saleContaba ? 1 : 0) + ($this->disponibleEse($entra, $fecha) ? 1 : 0);
            $salida[] = ['fecha' => $fecha, 'turno' => $turno, 'antes' => $antes, 'despues' => max(0, $despues), 'minimo' => (int) $t['minimo'],
                'sale' => self::num($sale), 'entra' => self::num($entra), 'festivo' => $this->reglas->etiquetaDiaEspecial($fecha)];
        }

        return $salida;
    }

    /**
     * El cambio visto por cada agente: qué cede, qué recibe y, mientras está pendiente, cómo queda su cuadrante alrededor
     * de esos días (2 antes y 2 después), con la dotación de los turnos y si hoy se podría aprobar.
     *
     * @return array{agentes: list<array{num: string, nombre: string, papel: string, cede: array{fecha: string, turno: string, festivo: ?string},
     *     recibe: array{fecha: string, turno: string, festivo: ?string}, tramos: list<list<array{fecha: string, antes: array{codigo: string, clase: string}, despues: array{codigo: string, clase: string}, cambia: bool}>>}>,
     *     dotacion: list<array<string, mixed>>, impedimento: ?string}
     */
    public function comoQueda(object $s): array
    {
        $sol = Policia::find($s->solicitante_id);
        $dest = Policia::find($s->destinatario_id);
        $pendiente = in_array($s->estado, ['pendiente_destinatario', 'pendiente_aprobaciones'], true);
        $lado = fn ($fecha, $turno): array => ['fecha' => substr((string) $fecha, 0, 10), 'turno' => (string) $turno,
            'festivo' => $this->reglas->etiquetaDiaEspecial(substr((string) $fecha, 0, 10))];
        $deSol = $lado($s->fecha_solicitante, $s->turno_solicitante);
        $deDest = $lado($s->fecha_destinatario, $s->turno_destinatario);
        $tramos = $pendiente && $deSol['fecha'] !== '' && $deDest['fecha'] !== '' ? self::tramosDe($deSol['fecha'], $deDest['fecha']) : [];
        $vistas = [];
        foreach (array_unique(array_map(fn (string $f) => substr($f, 0, 7), array_merge([], ...$tramos))) as $ym) {
            $vistas[$ym] = app(CuadranteRepository::class)->vistaMensual((int) substr($ym, 0, 4), (int) substr($ym, 5, 2), Fechas::hoy());
        }
        $agentes = [];
        foreach ([[$sol, 'quien lo pide', $deSol, $deDest], [$dest, 'compañero', $deDest, $deSol]] as [$p, $papel, $cede, $recibe]) {
            $agentes[] = ['num' => self::num($p), 'nombre' => (string) ($p?->nombre ?? ''), 'papel' => $papel, 'cede' => $cede, 'recibe' => $recibe,
                'tramos' => array_map(fn (array $fechas) => self::celdasDelTramo($vistas, (int) $p?->id, $fechas, $cede, $recibe), $tramos)];
        }
        $impedimento = null;
        if ($s->estado === 'pendiente_aprobaciones' && $sol && $dest) {
            try {
                $this->validarAplicacion($s, $sol, $dest);
            } catch (ErrorNegocio $e) {
                $impedimento = $e->getMessage();
            }
        }

        return ['agentes' => $agentes, 'dotacion' => $pendiente ? $this->dotacionSiSeAcepta($s, $vistas) : [], 'impedimento' => $impedimento];
    }

    /**
     * Los días que se enseñan: dos antes y dos después de cada fecha, en un solo tramo si las dos caen cerca.
     *
     * @return list<list<string>>
     */
    private static function tramosDe(string $f1, string $f2): array
    {
        [$ini, $fin] = $f1 <= $f2 ? [$f1, $f2] : [$f2, $f1];
        $dias = function (string $desde, string $hasta): array {
            $out = [];
            $ultimo = (new \DateTimeImmutable($hasta))->modify('+2 days');
            for ($d = (new \DateTimeImmutable($desde))->modify('-2 days'); $d <= $ultimo; $d = $d->modify('+1 day')) {
                $out[] = $d->format('Y-m-d');
            }

            return $out;
        };

        return (new \DateTimeImmutable($ini))->diff(new \DateTimeImmutable($fin))->days <= 4 ? [$dias($ini, $fin)] : [$dias($ini, $ini), $dias($fin, $fin)];
    }

    /**
     * Ese agente en esos días, ahora y con el cambio aplicado: el día que cede queda libre y el que recibe pasa a trabajarse.
     *
     * @param  array<string, array<string, mixed>>  $vistas
     * @param  list<string>  $fechas
     * @param  array{fecha: string, turno: string, festivo: ?string}  $cede
     * @param  array{fecha: string, turno: string, festivo: ?string}  $recibe
     * @return list<array{fecha: string, antes: array{codigo: string, clase: string}, despues: array{codigo: string, clase: string}, cambia: bool}>
     */
    private static function celdasDelTramo(array $vistas, int $pid, array $fechas, array $cede, array $recibe): array
    {
        $turno = CuadranteMensual::normalizar($recibe['turno']);
        $nuevo = [$cede['fecha'] => ['codigo' => 'L', 'clase' => 'celda-libre']];
        $nuevo[$recibe['fecha']] = ['codigo' => CuadranteMensual::codigo($turno), 'clase' => 'celda-'.$turno];
        $filas = array_map(fn (array $v) => collect($v['filas'])->firstWhere('policiaId', $pid), $vistas);

        return array_map(function (string $f) use ($filas, $nuevo): array {
            $c = $filas[substr($f, 0, 7)]['celdas'][(int) substr($f, 8, 2)] ?? null;
            $antes = ['codigo' => (string) ($c['codigo'] ?? '—'), 'clase' => (string) ($c['clase'] ?? 'celda-vacia')];

            return ['fecha' => $f, 'antes' => $antes, 'despues' => $nuevo[$f] ?? $antes, 'cambia' => isset($nuevo[$f])];
        }, $fechas);
    }

    /**
     * El cambio en dos bloques de texto, uno por agente, para las confirmaciones.
     *
     * @return array{string, string}
     */
    public static function frases(object $s, string $numSol, string $numDest): array
    {
        $dia = fn ($f, $t): string => Fechas::conDia(substr((string) $f, 0, 10)).' ('.($t === 'libre' ? 'libre' : Str::before(CuadranteMensual::labelTurno($t), ' (')).')';
        $deSol = $dia($s->fecha_solicitante, $s->turno_solicitante);
        $deDest = $dia($s->fecha_destinatario, $s->turno_destinatario);

        return ["Nº {$numSol}\nCede: {$deSol}\nRecibe: {$deDest}", "Nº {$numDest}\nCede: {$deDest}\nRecibe: {$deSol}"];
    }

    /**
     * Lo mismo en datos, para enseñarlo en Inicio, la bandeja y la lista (cambios/_lados).
     *
     * @return list<array{num: string, cede: array{fecha: string, turno: string}, recibe: array{fecha: string, turno: string}}>
     */
    public static function lados(object $s, string $numSol, string $numDest): array
    {
        $deSol = ['fecha' => substr((string) $s->fecha_solicitante, 0, 10), 'turno' => (string) $s->turno_solicitante];
        $deDest = ['fecha' => substr((string) $s->fecha_destinatario, 0, 10), 'turno' => (string) $s->turno_destinatario];

        return [['num' => $numSol, 'cede' => $deSol, 'recibe' => $deDest], ['num' => $numDest, 'cede' => $deDest, 'recibe' => $deSol]];
    }

    /** No está de baja, de vacaciones ni de permiso aprobados, ni de policía tutor esa fecha. */
    private function disponibleEse(Policia $p, string $fecha): bool
    {
        foreach (['app_solicitudes_baja', 'app_solicitudes_vacaciones', 'app_solicitudes_permiso'] as $tabla) {
            if (DB::table($tabla)->where('solicitante_id', $p->id)->where('estado', 'aprobada')->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->exists()) {
                return false;
            }
        }

        return ! DB::table('app_policia_tutor')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->exists();
    }

    private function diaLabel(string $f, ?string $t): string
    {
        return Fechas::conDia($f).' · '.($t === 'libre' ? 'Libre' : CuadranteMensual::labelTurno($t));
    }

    /** Líneas de detalle para Telegram. */
    private function detalle(object $s, ?string $papel = null): array
    {
        $sol = $this->diaLabel($s->fecha_solicitante, $s->turno_solicitante);
        $dest = $this->diaLabel($s->fecha_destinatario, $s->turno_destinatario);

        return match ($papel) {
            'solicitante' => ["📤 Cedes: {$sol}", "📥 Recibes: {$dest}"],
            'destinatario' => ["📤 Cedes: {$dest}", "📥 Recibes: {$sol}"],
            default => ["🔁 {$sol} ↔ {$dest}"],
        };
    }
}
