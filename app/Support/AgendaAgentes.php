<?php

namespace App\Support;

use App\Models\Policia;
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

    /** @var Collection<int, Collection<int, object>>|null */
    private ?Collection $servicios = null;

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

    /**
     * La misma agenda como si el agente ya tuviera asignado ese turno de otro municipio (no se guarda nada).
     *
     * @param  object  $turno  fila de turnos_municipales
     */
    public function conMunicipal(int $pid, object $turno): self
    {
        $this->leerServicios();
        $copia = clone $this;
        $copia->servicios = $this->servicios->collect()->put($pid, ($this->servicios[$pid] ?? collect())->concat([(object) ['tipo' => 'municipal', 'id' => (int) $turno->id,
            'policia_id' => $pid, 'fecha_inicio' => $turno->fecha_inicio, 'fecha_fin' => $turno->fecha_fin, 'hora_inicio' => $turno->hora_inicio, 'hora_fin' => $turno->hora_fin, 'municipio' => $turno->municipio]]));

        return $copia;
    }

    /**
     * La misma agenda como si ese día el agente tuviera solo esos turnos (no se guarda nada).
     *
     * @param  list<string>  $turnos  con su horario, como agenda()
     */
    public function conDia(int $pid, string $fecha, array $turnos): self
    {
        $this->delDia($pid, $fecha);
        $copia = clone $this;
        $copia->dias = $this->dias->collect()->put($pid.'|'.$fecha, collect($turnos)->map(fn (string $t) => (object) ['policia_id' => $pid, 'fecha' => $fecha, 'tipo' => 'trabajo', 'turno' => $t, 'hora_inicio' => null, 'hora_fin' => null])->values());

        return $copia;
    }

    /** La misma agenda sin las horas de policía tutor: van dentro del turno del agente, no se pisan con él. */
    public function sinTutor(): self
    {
        $this->leerServicios();
        $copia = clone $this;
        $copia->servicios = $this->servicios->map(fn (Collection $s) => $s->where('tipo', '!=', 'tutor')->values());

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

    /**
     * Por qué otro servicio que no sale como turno en el cuadrante (sus horas de policía tutor, un turno extra asignado en
     * otro municipio, un servicio especial o una prolongación) no deja hacer ese turno, con las reglas de cualquier jornada:
     * no se pisan y, si entre los dos no queda el descanso mínimo, son una sola jornada, que no puede pasar del máximo de
     * horas de principio a fin. Null si encajan.
     *
     * @param  array{string, int}|null  $salvo  tipo e id de lo que se está comprobando (municipal, especial o prolongacion): no choca consigo mismo
     * @param  bool  $conCuadrante  mira también los turnos del cuadrante (para lo que no pasa por Jornada::assertAlAnadir())
     * @param  bool  $soloSiSePisan  para lo que ya se ha hecho: se registra aunque no haya dejado el descanso
     * @return array{tutor: bool, motivo: string}|null
     */
    public function choque(int $pid, string $fecha, string $turno, ?array $salvo = null, bool $conCuadrante = false, bool $soloSiSePisan = false): ?array
    {
        [$inicio, $fin] = Jornada::intervalo($fecha, $turno);
        $reglas = null;
        foreach ([-1, 0, 1] as $n) {
            $dia = (new DateTimeImmutable($fecha))->modify("{$n} day")->format('Y-m-d');
            $servicios = $this->otrosServicios($pid, $dia);
            if ($conCuadrante) {
                foreach ($this->agenda($pid, $dia) as $t) {
                    $servicios[] = ['tipo' => 'cuadrante', 'id' => 0, 'que' => 'turno en el cuadrante', 'turno' => $t];
                }
            }
            foreach ($servicios as $s) {
                if ($salvo === [$s['tipo'], $s['id']]) {
                    continue;
                }
                $reglas ??= app(Reglas::class)->jornada($inicio);
                [$entra, $sale] = Jornada::intervalo($dia, $s['turno']);
                $horas = fn (int $segundos) => str_replace('.', ',', (string) round($segundos / 3600, 1)).' h';
                $descanso = max($inicio->getTimestamp() - $sale->getTimestamp(), $entra->getTimestamp() - $fin->getTimestamp());
                $seguidas = max($sale, $fin)->getTimestamp() - min($entra, $inicio)->getTimestamp();
                $noCabe = ! $soloSiSePisan && $seguidas > $reglas['maxHoras'] * 3600;
                $porque = match (true) {
                    $descanso < 0 => 'las horas se pisan',
                    $descanso === 0 && $noCabe => 'serían '.$horas($seguidas)." seguidas y el máximo son {$reglas['maxHoras']} h",
                    $descanso < $reglas['minHorasDescanso'] * 3600 && $noCabe => 'solo habría '.$horas($descanso)." de descanso y hacen falta {$reglas['minHorasDescanso']} h",
                    default => null,
                };
                if ($porque) {
                    return ['tutor' => $s['tipo'] === 'tutor', 'motivo' => "{$s['que']} el ".Fechas::corta($dia).' de '.$entra->format('H:i').' a '.$sale->format('H:i').": {$porque}"];
                }
            }
        }

        return null;
    }

    /**
     * Lo que no se puede hacer ni por urgencia («Asignar igualmente»): estar en dos servicios a la vez. El descanso y las
     * horas máximas sí se pueden saltar. Null si se puede.
     *
     * @param  array{string, int}|null  $salvo  ver choque()
     */
    public function imposible(int $pid, string $fecha, string $turno, ?array $salvo = null): ?string
    {
        $choque = $this->choque($pid, $fecha, $turno, $salvo, true, true);

        return $choque ? ($choque['tutor'] ? 'Es ' : 'Tiene ').$choque['motivo'] : null;
    }

    /** ¿Juntaría Día y Tarde el mismo día (24 h seguidas)? Para no ponerlo sin que nadie lo decida. */
    public function juntaDiaYTarde(int $pid, string $fecha, string $turno): bool
    {
        [$inicio, $fin] = Jornada::intervalo($fecha, $turno);
        $delDia = $this->agenda($pid, $fecha);
        foreach ($this->otrosServicios($pid, $fecha) as $s) {
            $delDia[] = $s['turno'];
        }
        [$inicio, $fin] = self::seguidas($inicio, $fin, array_map(fn (string $t) => Jornada::intervalo($fecha, $t), $delDia));

        return $fin->getTimestamp() - $inicio->getTimestamp() >= 24 * 3600;
    }

    /**
     * De cuándo a cuándo trabaja sin parar si a esas horas se les juntan las que empiezan o acaban justo ahí.
     *
     * @param  list<array{0: DateTimeImmutable, 1: DateTimeImmutable}>  $tramos  los demás turnos, como Jornada::intervalo()
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    private static function seguidas(DateTimeImmutable $inicio, DateTimeImmutable $fin, array $tramos): array
    {
        do {
            $crece = false;
            foreach ($tramos as [$entra, $sale]) {
                if ($sale->getTimestamp() === $inicio->getTimestamp()) {
                    [$inicio, $crece] = [$entra, true];
                } elseif ($entra->getTimestamp() === $fin->getTimestamp()) {
                    [$fin, $crece] = [$sale, true];
                }
            }
        } while ($crece);

        return [$inicio, $fin];
    }

    /** Horas que haría sin parar con ese turno, contando lo que tiene pegado antes y después. */
    public function horasSeguidas(int $pid, string $fecha, string $turno): float
    {
        [$inicio, $fin] = Jornada::intervalo($fecha, $turno);
        $tramos = [];
        foreach ([-1, 0, 1] as $n) {
            $dia = (new DateTimeImmutable($fecha))->modify("{$n} day")->format('Y-m-d');
            foreach ([...$this->agenda($pid, $dia), ...array_column($this->otrosServicios($pid, $dia), 'turno')] as $t) {
                $tramos[] = Jornada::intervalo($dia, $t);
            }
        }
        [$inicio, $fin] = self::seguidas($inicio, $fin, $tramos);

        return ($fin->getTimestamp() - $inicio->getTimestamp()) / 3600;
    }

    /**
     * Por qué ese turno no cabe con lo demás que tiene el agente (se pisa, descanso, horas máximas) y si se puede poner
     * igualmente. Null si cabe.
     *
     * @return array{motivo: string, forzable: bool}|null
     */
    public function motivoNoCabe(Policia $p, string $fecha, string $turno): ?array
    {
        $pid = (int) $p->id;
        if ($motivo = $this->imposible($pid, $fecha, $turno)) {
            return ['motivo' => $motivo, 'forzable' => false];
        }
        if ($choque = $this->choque($pid, $fecha, $turno)) {
            return ['motivo' => ($choque['tutor'] ? 'Es ' : 'Tiene ').$choque['motivo'], 'forzable' => true];
        }
        try {
            Jornada::assertAlAnadir($p, $fecha, $turno, $this);
        } catch (ErrorNegocio $e) {
            return ['motivo' => ucfirst(rtrim((string) preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage()), '.')), 'forzable' => true];
        }

        return null;
    }

    /** Unas horas sueltas no caben en un día en que el agente está ausente. */
    public static function assertPresente(Policia $p, bool $propia, string $fecha): void
    {
        if ($ausencia = (new self([(int) $p->id], [$fecha]))->ausencia((int) $p->id, $fecha)) {
            throw new ErrorNegocio('El '.Fechas::corta($fecha).($propia ? ' estás' : ' Nº '.($p->numero_interno ?: $p->id).' está')." de {$ausencia}.");
        }
    }

    /**
     * Unas horas sueltas (servicio especial o prolongación) no se pueden pisar con ningún otro servicio del agente.
     *
     * @param  array{string, int}|null  $salvo  ver choque()
     */
    public static function assertCabe(Policia $p, bool $propia, string $fecha, string $desde, string $hasta, ?array $salvo, bool $soloSiSePisan): void
    {
        $choque = (new self([(int) $p->id], [$fecha]))->choque((int) $p->id, $fecha, "extra@{$desde}-{$hasta}", $salvo, true, $soloSiSePisan);
        if ($choque) {
            throw new ErrorNegocio(($propia ? ($choque['tutor'] ? 'Eres ' : 'Tienes ') : 'Nº '.($p->numero_interno ?: $p->id).($choque['tutor'] ? ' es ' : ' tiene ')).$choque['motivo'].'.');
        }
    }

    /** Lee de una vez los servicios de todos los agentes que no salen como turno en el cuadrante. */
    private function leerServicios(): void
    {
        if ($this->servicios === null) {
            $pids = array_keys($this->pids);
            $deUnDia = fn (string $tipo, string $tabla, string $fecha) => DB::table($tabla)->whereIn('solicitante_id', $pids)->whereIn('estado', Ausencias::ACTIVOS)
                ->whereNotNull('hora_inicio')->whereBetween($fecha, [$this->desde, $this->hasta])
                ->selectRaw("'{$tipo}' as tipo, id, solicitante_id as policia_id, {$fecha} as fecha_inicio, {$fecha} as fecha_fin, hora_inicio, hora_fin, null as municipio");
            $this->servicios = DB::table('app_policia_tutor')->whereIn('policia_id', $pids)
                ->where('fecha_inicio', '<=', $this->hasta)->where('fecha_fin', '>=', $this->desde)
                ->selectRaw("'tutor' as tipo, id, policia_id, fecha_inicio, fecha_fin, hora_inicio, hora_fin, null as municipio")
                ->unionAll(DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
                    ->whereIn('i.policia_id', $pids)->where('i.estado', 'asignado')
                    ->where('t.fecha_inicio', '<=', $this->hasta)->where('t.fecha_fin', '>=', $this->desde)
                    ->selectRaw("'municipal' as tipo, t.id, i.policia_id, t.fecha_inicio, t.fecha_fin, t.hora_inicio, t.hora_fin, t.municipio"))
                ->unionAll($deUnDia('especial', 'app_solicitudes_turno_especifico', 'fecha'))
                ->unionAll($deUnDia('prolongacion', 'app_solicitudes_prolongacion', 'dia_inicio'))
                ->get()->groupBy('policia_id');
        }
    }

    /** @return list<array{tipo: string, id: int, que: string, turno: string}> */
    private function otrosServicios(int $pid, string $dia): array
    {
        $this->leerServicios();

        return ($this->servicios[$pid] ?? collect())->filter(fn ($s) => $s->tipo === 'municipal' ? in_array($dia, Prioridad::diasMunicipal($s), true)
            : substr($s->fecha_inicio, 0, 10) <= $dia && substr($s->fecha_fin, 0, 10) >= $dia)
            ->map(fn ($s) => ['tipo' => $s->tipo, 'id' => (int) $s->id, 'turno' => 'extra@'.substr($s->hora_inicio, 0, 5).'-'.substr($s->hora_fin, 0, 5), 'que' => match ($s->tipo) {
                'tutor' => 'policía tutor', 'municipal' => "un turno extra en {$s->municipio}", 'especial' => 'un servicio especial', default => 'una prolongación',
            }])->values()->all();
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
