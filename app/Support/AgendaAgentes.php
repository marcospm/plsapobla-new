<?php

namespace App\Support;

use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cuadrante y ausencias de varios agentes alrededor de unas fechas, leídos de una vez: comprobar si cada apuntado puede
 * hacer un turno extra no necesita una consulta por agente y día. Cada tabla se lee la primera vez que hace falta y no
 * se vuelve a leer, así que se crea una para cada comprobación y no se guarda (al asignar se mira siempre lo último).
 */
class AgendaAgentes
{
    /** Días a cada lado: la jornada mira dos antes y dos después, y el día vecino de cada uno. */
    private const MARGEN = 3;

    /** @var array<int, true> */
    private array $pids;

    private string $desde;

    private string $hasta;

    /** @var Collection<string, Collection<int, object>>|null */
    private ?Collection $dias = null;

    /** @var array<string, Collection<int, Collection<int, object>>> */
    private array $solicitudes = [];

    /** @var Collection<int, Collection<int, object>>|null */
    private ?Collection $cuadrantes = null;

    /**
     * @param  list<int>  $pids
     * @param  non-empty-list<string>  $fechas  días de los turnos que se van a comprobar (Y-m-d)
     */
    public function __construct(array $pids, array $fechas)
    {
        $this->pids = array_fill_keys(array_map('intval', $pids), true);
        $this->desde = (new DateTimeImmutable(min($fechas)))->modify('-'.self::MARGEN.' day')->format('Y-m-d');
        $this->hasta = (new DateTimeImmutable(max($fechas)))->modify('+'.self::MARGEN.' day')->format('Y-m-d');
    }

    /** ¿Tiene lo necesario para comprobar un turno de este agente ese día? */
    public function cubre(int $pid, string $fecha): bool
    {
        return isset($this->pids[$pid])
            && (new DateTimeImmutable($fecha))->modify('-'.self::MARGEN.' day')->format('Y-m-d') >= $this->desde
            && (new DateTimeImmutable($fecha))->modify('+'.self::MARGEN.' day')->format('Y-m-d') <= $this->hasta;
    }

    /** @return Collection<int, object> */
    private function delDia(int $pid, string $fecha): Collection
    {
        $this->dias ??= DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->whereIn('c.policia_id', array_keys($this->pids))->whereBetween('d.fecha', [$this->desde, $this->hasta])->orderBy('d.id')
            ->get(['c.policia_id', 'd.fecha', 'd.tipo', 'd.turno', 'd.hora_inicio', 'd.hora_fin'])
            ->groupBy(fn ($d) => $d->policia_id.'|'.substr($d->fecha, 0, 10));

        return $this->dias[$pid.'|'.$fecha] ?? collect();
    }

    /** La misma agenda como si el agente ya tuviera también ese turno (no se guarda nada). */
    public function conTurno(int $pid, string $fecha, string $turno): self
    {
        $dia = $this->delDia($pid, $fecha);
        $copia = clone $this;
        $copia->dias = $this->dias->collect()->put($pid.'|'.$fecha, $dia->concat([(object) ['policia_id' => $pid, 'fecha' => $fecha, 'tipo' => 'trabajo', 'turno' => $turno, 'hora_inicio' => null, 'hora_fin' => null]]));

        return $copia;
    }

    /** @return Collection<int, object> */
    private function trabajo(int $pid, string $fecha): Collection
    {
        return $this->delDia($pid, $fecha)->filter(fn ($d) => $d->tipo === 'trabajo' && $d->turno !== null && $d->turno !== 'libre')->values();
    }

    /**
     * Como Jornada::turnosTrabajo().
     *
     * @return list<string>
     */
    public function turnosTrabajo(int $pid, string $fecha): array
    {
        return $this->trabajo($pid, $fecha)->pluck('turno')->all();
    }

    /**
     * Como Jornada::agenda().
     *
     * @return list<string>
     */
    public function agenda(int $pid, string $fecha): array
    {
        return $this->trabajo($pid, $fecha)->map(fn ($d) => CuadranteMensual::conHorario($d->turno, $d->hora_inicio, $d->hora_fin))->all();
    }

    /** Ausencia (en el cuadrante, aprobada o pendiente) que impide trabajar ese día. */
    public function ausencia(int $pid, string $fecha): ?string
    {
        $txt = ['ap' => 'AP', 'baja' => 'baja', 'vacaciones' => 'vacaciones', 'compensacion' => 'compensación', 'permiso' => 'permiso'];
        if ($dia = $this->delDia($pid, $fecha)->first(fn ($d) => isset($txt[$d->tipo]))) {
            return $txt[$dia->tipo];
        }
        foreach (['app_solicitudes_baja' => 'baja', 'app_solicitudes_vacaciones' => 'vacaciones', 'app_solicitudes_permiso' => 'permiso'] as $tabla => $label) {
            $this->solicitudes[$tabla] ??= DB::table($tabla)->whereIn('solicitante_id', array_keys($this->pids))->whereIn('estado', Ausencias::ACTIVOS)
                ->where('fecha_inicio', '<=', $this->hasta)->where('fecha_fin', '>=', $this->desde)
                ->get(['solicitante_id', 'fecha_inicio', 'fecha_fin'])->groupBy('solicitante_id');
            if (self::enFecha($this->solicitudes[$tabla][$pid] ?? collect(), $fecha)) {
                return $label;
            }
        }

        return null;
    }

    /** Cuadrante del agente vigente ese día. */
    public function cuadrante(int $pid, string $fecha): ?int
    {
        $this->cuadrantes ??= DB::table('app_cuadrantes')->whereIn('policia_id', array_keys($this->pids))
            ->where('fecha_inicio', '<=', $this->hasta)->where('fecha_fin', '>=', $this->desde)->orderBy('id')
            ->get(['id', 'policia_id', 'fecha_inicio', 'fecha_fin'])->groupBy('policia_id');
        $cuadrante = self::enFecha($this->cuadrantes[$pid] ?? collect(), $fecha);

        return $cuadrante ? (int) $cuadrante->id : null;
    }

    /** @param  Collection<int, object>  $periodos */
    private static function enFecha(Collection $periodos, string $fecha): ?object
    {
        return $periodos->first(fn ($p) => substr($p->fecha_inicio, 0, 10) <= $fecha && substr($p->fecha_fin, 0, 10) >= $fecha);
    }
}
