<?php

namespace App\Support;

use App\Models\Policia;
use Illuminate\Support\Facades\DB;

/**
 * Reglas comunes a AP, bajas, vacaciones y compensación
 * (conflictosService.js, coberturaService.js, jornadaService.js de la app original).
 */
class Ausencias
{
    public const ACTIVOS = ['pendiente_aprobacion', 'aprobada'];

    /**
     * El agente retira lo suyo mientras está pendiente sin tener que explicar por qué; cancelar lo de otro
     * o deshacer algo ya aprobado sí pide motivo (le llega al agente o a quien lo aprobó).
     */
    public static function pideMotivoCancelacion(object $s, Policia $u): bool
    {
        return ! ((int) $s->solicitante_id === (int) $u->id && $s->estado === 'pendiente_aprobacion');
    }

    public const ESTADOS = [
        'pendiente_aprobacion' => ['Pendiente de aprobación', 'badge-warning'],
        'aprobada' => ['Aprobada', 'badge-success'],
        'rechazada' => ['Rechazada', 'badge-danger'],
        'cancelada' => ['Cancelada', 'badge-secondary'],
    ];

    public function __construct(private Reglas $reglas) {}

    /** Turnos de trabajo (dia/noche/extra@…) que tiene el agente ese día en el cuadrante. */
    public function turnosTrabajo(int $policiaId, string $fecha): array
    {
        return DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $policiaId)
            ->where('d.fecha', $fecha)
            ->where('d.tipo', 'trabajo')
            ->whereNotNull('d.turno')
            ->orderBy('d.id')
            ->pluck('d.turno')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Próximos días en los que el agente tiene turno de trabajo, para elegirlos en los formularios
     * de petición (en un día libre no se pide nada).
     *
     * Con $inicioMinimo, un turno que empieza antes de ese instante no cuenta: el día solo sale
     * si queda algún turno que sí llega a tiempo (la antelación de un cambio de turno).
     * Con $clave ('ap', 'compensacion'…) tampoco salen los días en que se rechazaría: con un turno extra asignado o en Sant Antoni.
     *
     * @return list<array{fecha: string, corta: string, turnos: string}>
     */
    public function proximosDiasConTurno(int $policiaId, string $desde, ?string $hasta = null, int $max = 20, ?\DateTimeImmutable $inicioMinimo = null, ?string $clave = null): array
    {
        $hasta ??= date('Y-m-d', strtotime("{$desde} +90 days"));
        $conExtra = $clave === null ? [] : $this->diasConExtra($policiaId, $desde, $hasta);

        return DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $policiaId)
            ->whereBetween('d.fecha', [$desde, $hasta])
            ->where('d.tipo', 'trabajo')
            ->whereNotNull('d.turno')
            ->orderBy('d.fecha')
            ->get(['d.fecha', 'd.turno'])
            ->groupBy(fn ($d) => substr((string) $d->fecha, 0, 10))
            ->reject(fn ($g, $f) => in_array($f, $conExtra, true) || ($clave !== null && $this->avisoSantAntoni($clave, $f) !== null))
            ->map(function ($g, $f) use ($inicioMinimo) {
                $turnos = $g->pluck('turno')->unique()->filter(function ($t) use ($f, $inicioMinimo) {
                    if ($inicioMinimo === null) {
                        return true;
                    }
                    try {
                        return Fechas::inicioTurno($f, (string) $t) >= $inicioMinimo;
                    } catch (ErrorNegocio) {
                        return false;
                    }
                })->values();
                if ($turnos->isEmpty()) {
                    return null;
                }

                return ['fecha' => $f, 'corta' => mb_substr(Fechas::conDia($f), 0, 3).' '.date('d/m', strtotime($f)),
                    'turnos' => $turnos->map(fn ($t) => CuadranteMensual::codigo((string) $t))->unique()->implode('+')];
            })
            ->filter()
            ->take($max)
            ->values()
            ->all();
    }

    /**
     * Días con un turno extra asignado, de Sa Pobla o de otro municipio.
     *
     * @return list<string>
     */
    private function diasConExtra(int $pid, string $desde, string $hasta): array
    {
        $dias = DB::table('app_vacantes')->where('policia_asignado_id', $pid)->whereBetween('fecha', [$desde, $hasta])->pluck('fecha')->map(fn ($f) => substr((string) $f, 0, 10))->all();
        $municipales = DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
            ->where('i.policia_id', $pid)->where('i.estado', 'asignado')->where('t.activo', true)
            ->where('t.fecha_inicio', '<=', $hasta)->where('t.fecha_fin', '>=', $desde)->get(['t.fecha_inicio', 't.fecha_fin']);
        foreach ($municipales as $m) {
            $fin = min($hasta, substr((string) $m->fecha_fin, 0, 10));
            for ($f = max($desde, substr((string) $m->fecha_inicio, 0, 10)); $f <= $fin; $f = date('Y-m-d', strtotime("{$f} +1 day"))) {
                $dias[] = $f;
            }
        }

        return $dias;
    }

    /** Turno del cuadrante que coincide con el pedido (normalizado), o null. */
    public function turnoTrabajo(int $policiaId, string $fecha, string $turno): ?string
    {
        $want = CuadranteMensual::normalizar($turno);
        foreach ($this->turnosTrabajo($policiaId, $fecha) as $t) {
            if (CuadranteMensual::normalizar($t) === $want) {
                return $t;
            }
        }

        return null;
    }

    /** Agentes activos con turno de trabajo efectivo en fecha + turno. */
    public function agentesEnTurno(string $fecha, string $turno, array $excluir = []): array
    {
        $want = CuadranteMensual::normalizar($turno);
        if (! $want || $want === 'libre') {
            return [];
        }
        $rows = DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->where('d.fecha', $fecha)
            ->where('d.tipo', 'trabajo')
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->where(fn ($q) => $q->whereNull('p.activo')->orWhere('p.activo', true))
            ->get(['c.policia_id', 'd.turno']);

        $ids = [];
        foreach ($rows as $r) {
            if (CuadranteMensual::normalizar($r->turno) === $want && ! in_array((int) $r->policia_id, $excluir, true)) {
                $ids[(int) $r->policia_id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Conflictos de planificación (getConflictosSolicitud).
     *
     * @param  'ap'|'compensacion'|'baja'|'vacaciones'|'permiso'  $tipo
     * @param  array{apId?:int, bajaId?:int, vacacionesId?:int, compensacionId?:int, permisoId?:int}  $excluir
     */
    public function conflictos(string $tipo, int $pid, string $inicio, ?string $fin = null, array $excluir = []): array
    {
        $fin ??= $inicio;
        $activas = fn (string $tabla, ?int $idExcluir) => DB::table($tabla)
            ->where('solicitante_id', $pid)
            ->whereIn('estado', self::ACTIVOS)
            ->when($idExcluir, fn ($q) => $q->where('id', '!=', $idExcluir));

        $ap = $activas('app_solicitudes_ap', $excluir['apId'] ?? null)->whereBetween('fecha', [$inicio, $fin])->exists();
        $comp = $activas('app_solicitudes_compensacion', $excluir['compensacionId'] ?? null)->whereBetween('fecha', [$inicio, $fin])->exists();
        $baja = $activas('app_solicitudes_baja', $excluir['bajaId'] ?? null)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $inicio)->exists();
        $vac = $activas('app_solicitudes_vacaciones', $excluir['vacacionesId'] ?? null)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $inicio)->exists();
        $perm = $activas('app_solicitudes_permiso', $excluir['permisoId'] ?? null)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $inicio)->exists();

        $out = [];
        if (in_array($tipo, ['ap', 'compensacion'], true)) {
            $f = Fechas::corta($inicio);
            if ($ap) {
                $out[] = "Ya tienes un AP aprobado o pendiente el {$f}.";
            }
            if ($baja) {
                $out[] = "Ya tienes una baja el {$f}.";
            }
            if ($vac) {
                $out[] = "Ya tienes vacaciones aprobadas o pendientes el {$f}.";
            }
            if ($comp) {
                $out[] = "Ya tienes un día de compensación aprobado o pendiente el {$f}.";
            }
            if ($perm) {
                $out[] = "Ya tienes un permiso aprobado o pendiente el {$f}.";
            }
        } else {
            if ($ap) {
                $out[] = 'Ya tienes un AP aprobado o pendiente entre el '.Fechas::corta($inicio).' y el '.Fechas::corta($fin).'.';
            }
            if ($baja) {
                $out[] = 'Ya tienes una baja en esas fechas.';
            }
            if ($vac) {
                $out[] = 'Ya tienes vacaciones aprobadas o pendientes en esas fechas.';
            }
            if ($comp) {
                $out[] = 'Ya tienes un día de compensación aprobado o pendiente en esas fechas.';
            }
            if ($perm) {
                $out[] = 'Ya tienes un permiso aprobado o pendiente en esas fechas.';
            }
        }

        if ($tipo !== 'baja' && ($extra = $this->extraAsignado($pid, $inicio, $fin))) {
            $out[] = self::textoExtra($extra);
        }

        return $out;
    }

    /**
     * Primer turno extra asignado (de Sa Pobla o de otro municipio) que tiene el agente entre esas fechas: «el 12/03 (Día)».
     * Con él no se puede estar ausente: primero se le quita el extra. La baja no se mira: esa lo libera sola.
     */
    public function extraAsignado(int $pid, string $inicio, string $fin): ?string
    {
        $v = DB::table('app_vacantes')->where('policia_asignado_id', $pid)->whereBetween('fecha', [$inicio, $fin])->orderBy('fecha')->first(['fecha', 'turno']);
        if ($v) {
            return 'el '.Fechas::corta($v->fecha).' ('.CuadranteMensual::labelTurno($v->turno).')';
        }
        $m = DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
            ->where('i.policia_id', $pid)->where('i.estado', 'asignado')->where('t.activo', true)
            ->where('t.fecha_inicio', '<=', $fin)->where('t.fecha_fin', '>=', $inicio)->orderBy('t.fecha_inicio')->first(['t.fecha_inicio', 't.municipio']);

        return $m ? 'el '.Fechas::corta($m->fecha_inicio)." en {$m->municipio}" : null;
    }

    private static function textoExtra(string $extra): string
    {
        return "Ya tienes un turno extra asignado {$extra}. Primero lo tiene que quitar el administrador o un responsable del cuadrante.";
    }

    public function assertSinExtra(int $pid, string $inicio, string $fin): void
    {
        if ($extra = $this->extraAsignado($pid, $inicio, $fin)) {
            throw new ErrorNegocio(self::textoExtra($extra));
        }
    }

    /** @param  string|null  $deOtro  número del agente, si el aviso lo lee otra persona (quien le pone la ausencia) */
    public function assertSinConflictos(string $tipo, int $pid, string $inicio, ?string $fin = null, array $excluir = [], ?string $deOtro = null): void
    {
        $c = $this->conflictos($tipo, $pid, $inicio, $fin, $excluir);
        if ($c) {
            throw new ErrorNegocio($deOtro === null ? implode(' ', $c) : "Nº {$deOtro} ".str_replace(' Ya tienes ', ' También tiene ', lcfirst(preg_replace('/^Ya tienes /u', 'ya tiene ', implode(' ', $c)))));
        }
    }

    /** Ausencias que no se dan en Sant Antoni, y cómo se dicen. */
    private const FUERA_SANT_ANTONI = ['ap' => 'días de asuntos propios', 'compensacion' => 'días de compensación', 'vacaciones' => 'vacaciones'];

    /** Por qué no se puede pedir en esas fechas, si caen en Sant Antoni; null si se puede. */
    public function avisoSantAntoni(string $clave, string $inicio, ?string $fin = null): ?string
    {
        $sa = $this->reglas->santAntoni();
        $fin ??= $inicio;
        if (! isset(self::FUERA_SANT_ANTONI[$clave]) || ! $sa['inicio'] || ! $sa['fin'] || $inicio > $sa['fin'] || $fin < $sa['inicio']) {
            return null;
        }

        return 'No se pueden solicitar ni disfrutar '.self::FUERA_SANT_ANTONI[$clave].' durante Sant Antoni (del '.Fechas::corta($sa['inicio']).' al '.Fechas::corta($sa['fin']).').';
    }

    /** @param  'ap'|'compensacion'|'vacaciones'  $clave */
    public function assertFueraSantAntoni(string $clave, string $inicio, ?string $fin = null): void
    {
        if ($no = $this->avisoSantAntoni($clave, $inicio, $fin)) {
            throw new ErrorNegocio($no);
        }
    }

    /**
     * Antelación mínima y máxima en horas respecto al inicio real del turno. Sin mínimo ($minHoras null) no se mira
     * (urgencias que registra quien gestiona el cuadrante). $siNoLlega se añade al aviso del mínimo.
     */
    public function assertAntelacionVentana(string $fecha, string $turno, ?int $minHoras, ?int $maxHoras, string $etiqueta, string $siNoLlega = ''): void
    {
        $inicio = Fechas::inicioTurno($fecha, $turno);
        $ahora = new \DateTimeImmutable('now', Fechas::tz());
        if ($minHoras !== null && $inicio < $ahora->modify("+{$minHoras} hours")) {
            throw new ErrorNegocio("El {$etiqueta} debe solicitarse con al menos {$minHoras} horas de antelación (inicio del turno: ".Fechas::fechaHora($inicio).').'.($siNoLlega !== '' ? ' '.$siNoLlega : ''));
        }
        if ($maxHoras !== null && $inicio > $ahora->modify("+{$maxHoras} hours")) {
            throw new ErrorNegocio("El {$etiqueta} no puede solicitarse con más de ".round($maxHoras / 24)." días de antelación (máximo {$maxHoras} horas).");
        }
    }

    /** Siguiente id libre: como nextId() de la app original, sin chocar con filas ya creadas. */
    public function siguienteId(string $tabla, string $coleccion): int
    {
        $max = (int) DB::table($tabla)->max('id');

        return max($max + 1, $this->reglas->nextId($coleccion));
    }
}
