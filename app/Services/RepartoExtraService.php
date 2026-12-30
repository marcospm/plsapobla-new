<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AgendaAgentes;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Prioridad;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turnos extra publicados con antelación (por ejemplo, todo febrero a mediados de enero), de Sa Pobla y de otros municipios:
 * se ordenan y se reparten todos juntos y con las mismas reglas. Los de otro municipio solo se distinguen por su nombre.
 *
 * El agente se apunta a los que quiere y los ordena por preferencia en una sola lista. Cuando termina el plazo,
 * se reparten todos juntos, sean del mes que sean, de uno en uno (solo se separan por años, porque las horas se cuentan por
 * año): le toca siempre al primero en orden de prioridad (menos horas,
 * antigüedad, número, prácticas), que recibe un turno de los suyos que siga libre y que pueda hacer (se resalta el
 * preferido, pero quien reparte puede elegir cualquiera de ellos). Cada turno suma sus horas y se vuelve a ordenar; los
 * turnos que ya tenía solo cuentan por sus horas.
 * Cada agente dice con cuántos de los que tiene por repartir se conforma: al llegar a ese número deja de tocarle. Si se
 * apunta a más, vuelve a decirlo (empezarRonda()).
 */
class RepartoExtraService
{
    public const PREFERENCIAS = 'app_turnos_extra_preferencias';

    /** Una fila por agente que ha contestado con cuántos se conforma; «maximo» 0 = todos los que le toquen. */
    public const MAXIMOS = 'app_turnos_extra_maximos';

    public function __construct(private TurnoExtraService $te, private TurnoMunicipalService $mun) {}

    private static function ahora(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', Fechas::tz());
    }

    public static function clave(string $fecha, string $turno): string
    {
        return $fecha.'|'.$turno;
    }

    // ---------------------------------------------------------------- lo que cambia según el municipio

    /** La convocatoria de su «rep»: el de una plaza de Sa Pobla o, en negativo, el de un turno de otro municipio. */
    public function grupo(int $rep): ?array
    {
        return $rep < 0 ? $this->mun->grupo(-$rep) : $this->te->grupo($rep);
    }

    /** ¿Puede el agente hacer ese turno? Ver TurnoExtraService::validar(). */
    public function validar(array $g, ?Policia $p, ?AgendaAgentes $datos = null): array
    {
        return $g['municipal'] ? $this->mun->validar($g['municipal'], $p, $datos) : $this->te->validar($g['fecha'], $g['turno'], $p, $datos);
    }

    /** La agenda como si el agente ya tuviera ese turno (no se guarda nada). */
    public static function conTurno(AgendaAgentes $datos, int $pid, array $g): AgendaAgentes
    {
        return $g['municipal'] ? $datos->conMunicipal($pid, $g['municipal']) : $datos->conTurno($pid, $g['fecha'], $g['turno']);
    }

    /** Horas que suma ese turno. */
    public static function horas(array $g): float
    {
        return $g['municipal'] ? Prioridad::horasMunicipal($g['municipal']) : Prioridad::horasExtraLocal($g['turno']);
    }

    /** «Tarde (18:00–06:00)» o, si no es de Sa Pobla, «Extra 10:00–14:00 en Muro». */
    public static function nombreTurno(array $g): string
    {
        return CuadranteMensual::labelTurno($g['turno']).(($g['municipio'] ?? null) ? " en {$g['municipio']}" : '');
    }

    /** «sábado 06/02/2027» o, si dura varios días, «06/02/2027 – 07/02/2027». */
    public static function cuando(array $g): string
    {
        $fin = $g['fechaFin'] ?? $g['fecha'];

        return $fin === $g['fecha'] ? Fechas::conDia($g['fecha']) : Fechas::corta($g['fecha']).' – '.Fechas::corta($fin);
    }

    /**
     * Asigna una plaza al agente en el orden del reparto (o fuera de él, con su motivo).
     *
     * @param  array<string, int>  $enBlanco  como en estado()
     */
    public function asignar(Policia $u, int $rep, int $pid, ?string $motivoFueraDeOrden = null, array $enBlanco = []): void
    {
        if ($rep > 0) {
            $this->te->asignar($u, $rep, $pid, motivoFueraDeOrden: $motivoFueraDeOrden, enBlanco: $enBlanco);

            return;
        }
        $this->mun->asignar($u, $this->mun->inscripcionDe(-$rep, $pid), $motivoFueraDeOrden, $enBlanco);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $grupos
     * @return list<string> todos los días de esos turnos
     */
    private static function fechasDe(Collection $grupos): array
    {
        return $grupos->pluck('fecha')->concat($grupos->pluck('fechaFin'))->unique()->values()->all();
    }

    /** ¿Están tan cerca que uno puede no dejar hacer el otro? La jornada solo mira los días de alrededor. */
    private static function cerca(array $uno, array $otro): bool
    {
        return max(strtotime($uno['fecha']) - strtotime($otro['fechaFin']), strtotime($otro['fecha']) - strtotime($uno['fechaFin'])) <= 3 * 86400;
    }

    /** Nombre del mes «febrero 2027» a partir de «2027-02». */
    public static function nombreMes(string $ym): string
    {
        return (CuadranteMensual::MESES[(int) substr($ym, 5, 2)] ?? $ym).' '.substr($ym, 0, 4);
    }

    /**
     * De qué meses son esos turnos: «enero 2027», «enero y febrero 2027»…
     *
     * @param  iterable<array{fecha: string}>  $grupos
     */
    public static function nombreMeses(iterable $grupos): string
    {
        $porAnio = collect($grupos)->map(fn (array $g) => substr($g['fecha'], 0, 7))->unique()->sort()->groupBy(fn (string $ym) => substr($ym, 0, 4));

        return $porAnio->map(fn (Collection $meses, $anio) => $meses->map(fn (string $ym) => CuadranteMensual::MESES[(int) substr($ym, 5, 2)])->join(', ', ' y ')." {$anio}")->join(', ', ' y ');
    }

    /**
     * Convocatorias que aún no han empezado y tienen plazas libres, ordenadas por fecha y hora.
     *
     * @return Collection<int, array>
     */
    public function abiertas(): Collection
    {
        $ahora = self::ahora();
        $desde = $ahora->modify('-1 day')->format('Y-m-d');

        return DB::table(TurnoExtraService::TABLA)->where('fecha', '>=', $desde)->orderBy('fecha')->orderBy('id')->get()
            ->groupBy(fn ($v) => self::clave(substr($v->fecha, 0, 10), (string) $v->turno))
            ->map(fn ($filas) => $this->te->armar($filas->values()))->values()->concat($this->mun->convocados($desde))
            ->filter(function ($g) use ($ahora) {
                if ($g['estado'] !== 'abierto') {
                    return false;
                }
                // Un turno mal guardado (extra sin horario) no se ofrece, pero no rompe la lista del agente.
                $inicio = Fechas::inicioTurnoONull($g['fecha'], $g['turno']);
                if ($inicio === null) {
                    Log::warning('Turno extra sin horario: no se ofrece', ['fecha' => $g['fecha'], 'turno' => $g['claveTurno']]);

                    return false;
                }

                return $inicio > $ahora;
            })
            ->sortBy(fn ($g) => Fechas::inicioTurno($g['fecha'], $g['turno'])->format('Y-m-d H:i'))
            ->values();
    }

    /**
     * Aviso «se acerca y sigue sin asignar»: los turnos de hoy a los días elegidos en
     * Configuraciones → Turnos extra (10 por defecto; 0 = no avisar), una línea por día.
     *
     * @param  iterable<array<string, mixed>>  $turnos  abiertas(), o filas con «fecha» y «turno»
     * @return list<array{dias: int, turnos: int, texto: string}>
     */
    public static function cercanosSinAsignar(iterable $turnos): array
    {
        $hoy = new DateTimeImmutable(Fechas::hoy());
        $limite = app(Reglas::class)->turnosExtra()['diasAvisoSinAsignar'];
        if ($limite === 0) {
            return [];
        }

        return collect($turnos)->groupBy('fecha')->sortKeys()
            ->map(function (Collection $delDia, string $fecha) use ($hoy) {
                $dias = (int) $hoy->diff(new DateTimeImmutable($fecha))->format('%r%a');
                $cuando = match (true) {
                    $dias <= 0 => 'Hoy',
                    $dias === 1 => 'Mañana',
                    default => "En {$dias} días",
                };
                $n = $delDia->count();
                $labels = $delDia->map(fn ($t) => self::nombreTurno($t))->implode(' y ');

                return ['dias' => $dias, 'turnos' => $n, 'texto' => "{$cuando} (".Fechas::conDia($fecha).') tienes '.($n === 1 ? '1 turno' : "{$n} turnos")." sin asignar: {$labels}"];
            })
            ->filter(fn (array $d) => $d['dias'] <= $limite)->values()->all();
    }

    /** ¿Ha terminado el plazo para apuntarse? (los antiguos sin plazo se pueden repartir ya). */
    public static function plazoTerminado(array $g): bool
    {
        return $g['limite'] === null || ! TurnoExtraService::plazoAbierto($g['limite']);
    }

    /**
     * Qué lugar ocupa cada turno pendiente en la lista del agente: 1, 2, 3… sin huecos, aunque ya le hayan dado otros o se haya
     * quitado de alguno. Sin ordenar, null.
     *
     * @param  Collection<int, array>  $abiertas  abiertas()
     * @return array<string, ?int> «agente|fecha|turno» => lugar
     */
    private function ordenes(array $pids, Collection $abiertas): array
    {
        if (! $pids) {
            return [];
        }

        $pendientes = $abiertas->mapWithKeys(fn ($g) => [$g['clave'] => TurnoExtraService::apuntados($g)])->all();
        $ordenes = [];
        $van = [];
        foreach (DB::table(self::PREFERENCIAS)->whereIn('policia_id', $pids)->whereNotNull('orden')->orderBy('orden')->orderBy('fecha')->orderBy('turno')->get() as $r) {
            $pid = (int) $r->policia_id;
            $clave = self::clave(substr($r->fecha, 0, 10), (string) $r->turno);
            if (array_key_exists($pid, $pendientes[$clave] ?? [])) { // sin fecha de apuntarse también vale
                $ordenes["{$pid}|{$clave}"] = $van[$pid] = ($van[$pid] ?? 0) + 1;
            }
        }

        return $ordenes;
    }

    /**
     * Ordena los turnos de un agente: primero los que ha ordenado (1.º, 2.º…), después los que no, por fecha.
     *
     * @param  Collection<int, array>  $grupos
     * @return Collection<int, array{g: array, orden: ?int}>
     */
    private function enSuOrden(int $pid, Collection $grupos, array $ordenes): Collection
    {
        return $grupos->map(fn ($g) => ['g' => $g, 'orden' => $ordenes[$pid.'|'.$g['clave']] ?? null])
            ->sortBy(fn ($x) => [$x['orden'] === null ? 1 : 0, $x['orden'] ?? 0, Fechas::inicioTurno($x['g']['fecha'], $x['g']['turno'])->format('Y-m-d H:i')])
            ->values();
    }

    /**
     * Con cuántos turnos se conforma cada agente (quien no lo ha dicho, o los quiere todos, no sale).
     *
     * @param  list<int>  $pids
     * @return array<int, object{maximo: int, actualizado_en: ?string}>
     */
    private function maximos(array $pids): array
    {
        return $pids ? DB::table(self::MAXIMOS)->where('maximo', '>', 0)->whereIn('policia_id', $pids)->get()->keyBy('policia_id')->all() : [];
    }

    /**
     * Cuántos de esos turnos asignados cuentan para el número que eligió: los asignados desde que lo eligió.
     *
     * @param  iterable<object{asignado_en: ?string}>  $asignados
     * @param  object{actualizado_en: ?string}  $maximo  fila de MAXIMOS
     */
    private static function cuentan(iterable $asignados, object $maximo): int
    {
        return collect($asignados)->filter(fn ($v) => $v->asignado_en !== null && $v->asignado_en >= (string) $maximo->actualizado_en)->count();
    }

    // ---------------------------------------------------------------- el agente

    /**
     * Turnos de su lista que le falta ordenar. Con uno solo no hay nada que ordenar.
     *
     * @param  iterable<array{g: array, orden: ?int}>  $lista  misTurnos()['lista']
     */
    public static function sinOrdenar(iterable $lista): int
    {
        $lista = collect($lista);

        return $lista->count() > 1 ? $lista->whereNull('orden')->count() : 0;
    }

    /**
     * Turnos ya asignados a cada agente que le quedan por hacer, y los asignados desde que dijo su número (aunque ya los haya hecho).
     *
     * @param  list<int>  $pids
     * @param  array<int, object{maximo: int, actualizado_en: ?string}>  $maximos
     * @return Collection<int, Collection<int, object>> por agente
     */
    private function asignadosDe(array $pids, array $maximos): Collection
    {
        $hoy = Fechas::hoy();
        $desde = collect($maximos)->min('actualizado_en');

        return $pids ? DB::table(TurnoExtraService::TABLA)->whereIn('policia_asignado_id', $pids)
            ->where(fn ($q) => $q->where('fecha', '>=', $hoy)->when($desde, fn ($w) => $w->orWhere('asignado_en', '>=', $desde)))
            ->get(['policia_asignado_id', 'fecha', 'turno', 'asignado_en'])
            ->concat($this->mun->asignadosA($pids, $hoy, $desde))->sortBy('fecha')->values()
            ->filter(fn ($v) => substr((string) $v->fecha, 0, 10) >= $hoy || (isset($maximos[(int) $v->policia_asignado_id]) && self::cuentan([$v], $maximos[(int) $v->policia_asignado_id])))
            ->groupBy('policia_asignado_id') : collect();
    }

    /**
     * De los turnos de su lista: si ha contestado, con cuántos se conforma (null = todos los que le toquen), cuántos le han
     * asignado desde que lo dijo, cuántos tenía de antes (no cuentan) y hasta cuántos puede elegir. Null si no tiene ninguno.
     *
     * @param  iterable<array{g: array, orden: ?int}>  $lista  misTurnos()['lista']
     * @return array{contestado: bool, quiere: ?int, asignados: int, antes: int, tope: int}|null
     */
    public function cuantosQuiere(Policia $u, iterable $lista): ?array
    {
        $apuntados = collect($lista)->count();
        if (! $apuntados) {
            return null;
        }
        $pid = (int) $u->id;
        $fila = DB::table(self::MAXIMOS)->where('policia_id', $pid)->first();
        $quiere = (int) ($fila->maximo ?? 0) ?: null;
        $asignados = $this->asignadosDe([$pid], $quiere ? [$pid => $fila] : [])[$pid] ?? collect();
        $ya = $quiere ? self::cuentan($asignados, $fila) : 0;

        return ['contestado' => $fila !== null, 'quiere' => $quiere, 'asignados' => $ya, 'antes' => $asignados->count() - $ya, 'tope' => $ya + $apuntados];
    }

    /**
     * ¿Tiene más de un turno por repartir y le falta decir con cuántos se conforma (aunque sea «todos»)?
     *
     * @param  array{contestado: bool, tope: int}|null  $cuantos  cuantosQuiere()
     */
    public static function sinContestar(?array $cuantos): bool
    {
        return $cuantos !== null && ! $cuantos['contestado'] && $cuantos['tope'] > 1;
    }

    /**
     * Agentes a los que les falta decir con cuántos se conforman: apuntados a más de uno de esos turnos y sin contestar.
     *
     * @param  Collection<int, array<string, mixed>>  $grupos  abiertas()
     * @return list<int>
     */
    public function faltanPorContestar(Collection $grupos): array
    {
        $agentes = $this->te->agentesApuntados($grupos)->filter(fn (Policia $p) => $p->activo && ! $p->esCuentaAdmin());
        $varios = $grupos->flatMap(fn ($g) => $this->te->inscritos($g, $agentes)->map(fn ($i) => (int) $i->policia->id))
            ->countBy()->filter(fn (int $n) => $n > 1)->keys();

        return $varios->isEmpty() ? [] : $varios->diff(DB::table(self::MAXIMOS)->whereIn('policia_id', $varios)->pluck('policia_id'))->values()->all();
    }

    /**
     * Al apuntarse a más turnos después de haber contestado: aviso para que vuelva a hacerlo (null si no hace falta).
     *
     * @param  bool  $ronda  lo que ha devuelto inscribirse()
     */
    public function avisoNumero(Policia $u, bool $ronda): ?string
    {
        $cuantos = $ronda ? $this->cuantosQuiere($u, $this->misTurnos($u)['lista']) : null;

        return self::sinContestar($cuantos)
            ? "Vuelve a decir con cuántos turnos te conformas: ahora estás apuntado a {$cuantos['tope']} que están por repartir."
            : null;
    }

    /**
     * Guarda con cuántos de sus turnos por repartir se conforma («todos» = todos los que le toquen; vacío = sin contestar, no
     * cambia nada).
     * «actualizado_en» es desde cuándo se cuenta (la primera vez que contesta en cada ronda, empezarRonda()): cambiar el número no lo mueve, y lo que ya le ha tocado sigue contando.
     *
     * @param  mixed  $n  número o «todos»
     * @return array{quiere: ?int}|null lo que queda guardado (null = todos), o null si no cambia
     */
    public function guardarCuantosQuiere(Policia $u, mixed $n): ?array
    {
        $n = is_scalar($n) || $n === null ? trim((string) $n) : 'x';
        $cuantos = $n === '' ? null : $this->cuantosQuiere($u, $this->misTurnos($u)['lista']);
        if ($cuantos === null) {
            return null;
        }
        if ($n !== 'todos' && (! ctype_digit($n) || (int) $n < 1 || (int) $n > 99)) {
            throw new ErrorNegocio('Elige con cuántos turnos te conformas, o «Todos los que me toquen».');
        }
        $quiere = $n === 'todos' ? null : (int) $n;
        if ($cuantos['contestado'] && $quiere === $cuantos['quiere']) {
            return null;
        }
        // Pasar de «todos» a un número empieza a contar ahora.
        $fila = ['maximo' => (int) $quiere] + ($cuantos['quiere'] === null ? ['actualizado_en' => now()] : []);
        ComoUsuario::run($u, fn () => DB::table(self::MAXIMOS)->updateOrInsert(['policia_id' => $u->id], $fila));

        return ['quiere' => $quiere];
    }

    /**
     * Lo que ve el agente: los turnos abiertos (con quién se ha apuntado y el motivo si él no puede) y su lista de preferencia.
     *
     * @return array{abiertos: list<array{g: array, apuntado: bool, puede: bool, motivo: ?string, mes: string, inscritos: list<int>}>, lista: list<array{g: array, orden: ?int, plazoTerminado: bool}>, meses: array<string, string>}
     */
    public function misTurnos(Policia $u): array
    {
        $pid = (int) $u->id;
        $abiertas = $this->abiertas();
        $datos = $abiertas->isEmpty() ? null : new AgendaAgentes([$pid], self::fechasDe($abiertas));
        $agentes = $this->te->agentesApuntados($abiertas);
        $abiertos = [];
        $mios = collect();
        foreach ($abiertas as $g) {
            if ($g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === $pid)) {
                continue;
            }
            $inscritos = $this->te->inscritos($g, $agentes)->map(fn ($i) => (int) $i->policia->id)->all();
            $apuntado = in_array($pid, $inscritos, true);
            if ($apuntado) {
                $mios->push($g);
            }
            if (! TurnoExtraService::plazoAbierto($g['limite'])) {
                continue;
            }
            $val = match (true) {
                $apuntado => ['ok' => true],
                in_array($pid, $g['rechazados'] ?? [], true) => ['ok' => false, 'porque' => 'Tu inscripción a este turno fue rechazada.'],
                default => $this->validar($g, $u, $datos),
            };
            $abiertos[] = ['g' => $g, 'apuntado' => $apuntado, 'puede' => $val['ok'], 'porque' => $val['ok'] ? null : $val['porque'], 'mes' => substr($g['fecha'], 0, 7), 'inscritos' => $inscritos];
        }
        $lista = $this->enSuOrden($pid, $mios, $this->ordenes([$pid], $abiertas))
            ->map(fn ($x) => $x + ['plazoTerminado' => self::plazoTerminado($x['g'])])->all();
        $meses = collect($abiertos)->pluck('mes')->unique()->sort()->mapWithKeys(fn ($m) => [$m => self::nombreMes($m)])->all();

        return ['abiertos' => $abiertos, 'lista' => $lista, 'meses' => $meses];
    }

    /**
     * Solo su lista de preferencia (la misma de misTurnos), sin comprobar a qué turnos se puede apuntar.
     *
     * @return list<array{g: array, orden: ?int}>
     */
    public function miLista(Policia $u): array
    {
        $pid = (int) $u->id;
        $abiertas = $this->abiertas();
        if ($abiertas->isEmpty()) {
            return [];
        }
        $agentes = $this->te->agentesApuntados($abiertas);
        $mios = $abiertas->filter(fn (array $g) => ! $g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === $pid)
            && $this->te->inscritos($g, $agentes)->contains(fn ($i) => (int) $i->policia->id === $pid))->values();

        return $this->enSuOrden($pid, $mios, $this->ordenes([$pid], $abiertas))->values()->all();
    }

    /**
     * Se apunta a varios turnos de una vez. Los nuevos van al final de su lista, sin ordenar.
     *
     * @param  list<int>  $ids  «rep» de cada turno
     * @return array{apuntados: int, ids: list<int>, errores: list<string>, ronda: bool}
     */
    public function apuntarseVarios(Policia $u, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            throw new ErrorNegocio('Marca al menos un turno para apuntarte.');
        }
        $ok = [];
        $errores = [];
        $ronda = false;
        foreach ($ids as $id) {
            try {
                $ronda = ($id < 0 ? $this->mun->inscribirse($u, -$id) : $this->te->inscribirse($u, $id)) || $ronda;
                $ok[] = $id;
            } catch (ErrorNegocio $e) {
                $g = $this->grupo($id);
                $errores[] = ($g ? Fechas::corta($g['fecha']).' '.self::nombreTurno($g).': ' : '').$e->getMessage();
            }
        }

        return ['apuntados' => count($ok), 'ids' => $ok, 'errores' => $errores, 'ronda' => $ronda];
    }

    /**
     * Guarda el orden de preferencia del agente. Recibe el número que ha puesto a cada turno (vacío = sin ordenar);
     * se guarda como 1, 2, 3… en ese orden. Los turnos ya asignados o cubiertos no se tocan.
     * Con más de un turno, antes tiene que haber dicho con cuántos se conforma.
     *
     * @param  array<int|string, mixed>  $numeros  «rep» del turno => número
     * @param  bool  $talCual  «Sí, guardar este orden»: vale el orden en que llegan, de arriba abajo
     */
    public function guardarOrden(Policia $u, array $numeros, bool $talCual = false): int
    {
        $pid = (int) $u->id;
        $lista = $this->misTurnos($u)['lista'];
        if (self::sinContestar($this->cuantosQuiere($u, $lista))) {
            throw new ErrorNegocio('Antes de guardar el orden, di con cuántos turnos te conformas: elige un número o «Todos los que me toquen».');
        }
        $mios = collect($lista)->keyBy(fn ($x) => (int) $x['g']['rep']);
        $filas = [];
        $pos = 0;
        foreach ($numeros as $rep => $n) {
            $x = $mios[(int) $rep] ?? null;
            if (! $x) {
                continue; // ya asignado, cubierto o no apuntado: no se cambia
            }
            $n = $talCual ? (string) ($pos + 1) : trim((string) $n);
            if ($n !== '' && (! ctype_digit($n) || (int) $n < 1 || (int) $n > 999)) {
                throw new ErrorNegocio('El orden de cada turno debe ser un número (1 = el que más te interesa) o quedar vacío.');
            }
            $filas[] = ['g' => $x['g'], 'n' => $n === '' ? null : (int) $n, 'pos' => $pos++];
        }
        usort($filas, fn ($a, $b) => [$a['n'] === null ? 1 : 0, $a['n'] ?? 0, $a['pos']] <=> [$b['n'] === null ? 1 : 0, $b['n'] ?? 0, $b['pos']]);
        ComoUsuario::run($u, function () use ($filas, $pid) {
            $orden = 0;
            foreach ($filas as $f) {
                DB::table(self::PREFERENCIAS)->updateOrInsert(
                    ['policia_id' => $pid, 'fecha' => $f['g']['fecha'], 'turno' => $f['g']['claveTurno']],
                    ['orden' => $f['n'] === null ? null : ++$orden, 'actualizado_en' => now()],
                );
            }
        });

        return count($filas);
    }

    /**
     * Al apuntarse a otro turno empieza otra ronda: el número que había dicho era para los que tenía entonces, así que se borra
     * y tiene que volver a decirlo. El orden de preferencia no se borra nunca.
     */
    public function empezarRonda(int $pid): bool
    {
        return DB::table(self::MAXIMOS)->where('policia_id', $pid)->delete() > 0;
    }

    /** ¿Tiene ya los turnos con los que se conforma? */
    public function tieneLosQueQueria(int $pid): bool
    {
        $maximos = $this->maximos([$pid]);

        return $maximos && self::cuentan($this->asignadosDe([$pid], $maximos)[$pid] ?? [], $maximos[$pid]) >= (int) $maximos[$pid]->maximo;
    }

    // ---------------------------------------------------------------- quién puede

    /**
     * Toda la plantilla ante un turno abierto, para quien gestiona: los que pueden apuntarse, por orden de prioridad, y
     * los que no, con la razón.
     *
     * @param  array<string, mixed>  $g
     * @return array{pueden: list<array{policia: Policia, apuntado: bool, horas: float}>, no: list<array{policia: Policia, apuntado: bool, motivo: string}>}
     */
    public function quienPuede(array $g): array
    {
        $agentes = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->sinCuentaAdmin()->get()->keyBy(fn ($p) => (int) $p->id);
        $datos = new AgendaAgentes($agentes->keys()->all(), [$g['fecha'], $g['fechaFin']]);
        $stats = Prioridad::stats((int) substr($g['fecha'], 0, 4));
        $apuntados = $this->te->inscritos($g)->map(fn ($i) => (int) $i->policia->id)->all();
        $asignados = $g['asignadas']->map(fn ($v) => (int) $v->policia_asignado_id)->all();
        $pueden = [];
        $no = [];
        foreach ($agentes as $pid => $p) {
            $val = $this->validar($g, $p, $datos);
            $motivo = match (true) {
                in_array($pid, $asignados, true) => 'Ya tiene asignado este turno extra',
                ! $val['ok'] => $val['motivo'],
                in_array($pid, $g['rechazados'] ?? [], true) => 'Se rechazó su inscripción a este turno',
                default => null,
            };
            $fila = ['policia' => $p, 'apuntado' => in_array($pid, $apuntados, true)];
            if ($motivo === null) {
                $pueden[] = $fila + ['horas' => (float) ($stats[$pid] ?? Prioridad::vacio())['total']];
            } else {
                $no[] = $fila + ['motivo' => $motivo];
            }
        }

        return ['pueden' => array_values(Prioridad::ordenar($pueden, $stats, fn ($f) => $f['policia'])),
            'no' => collect($no)->sortBy(fn ($f) => (string) $f['policia']->numero_interno, SORT_NATURAL)->values()->all()];
    }

    // ---------------------------------------------------------------- ¿hay gente suficiente?

    /**
     * Señal de cada turno abierto para quien gestiona: «falta» si no hay bastantes apuntados que puedan hacerlo; «justo»
     * si los hay, pero también cuentan para otros turnos (incompatibles, o más de los que quieren) y puede que no
     * lleguen para todos; «ok» si alcanzan. Es una orientación: no reparte ni reserva nada.
     *
     * @param  Collection<int, array<string, mixed>>  $grupos  abiertas()
     * @return array<int, array{nivel: string, faltan: int, noPueden: int}> con las mismas claves que $grupos
     */
    public function cobertura(Collection $grupos): array
    {
        if ($grupos->isEmpty()) {
            return [];
        }
        $agentes = $this->te->agentesApuntados($grupos)->reject(fn ($p) => $p->esCuentaAdmin());
        $pids = $agentes->keys()->map(fn ($i) => (int) $i)->all();
        $datos = $pids ? new AgendaAgentes($pids, self::fechasDe($grupos)) : null;

        // Cuántos turnos más quiere cada uno (quien no lo ha dicho no sale: todos).
        $hueco = [];
        $maximos = $this->maximos($pids);
        $asignados = $this->asignadosDe(array_keys($maximos), $maximos);
        foreach ($maximos as $pid => $m) {
            $hueco[$pid] = (int) $m->maximo - self::cuentan($asignados[$pid] ?? [], $m);
        }

        $pueden = [];
        $necesita = [];
        $out = [];
        foreach ($grupos as $k => $g) {
            $apuntados = $this->te->inscritos($g, $agentes)->map(fn ($i) => (int) $i->policia->id);
            $pueden[$k] = $apuntados->filter(fn ($pid) => ($hueco[$pid] ?? 1) > 0
                && $this->validar($g, $agentes[$pid], $datos)['ok'])->values()->all();
            // Sin límite de plazas: basta con que vaya alguien.
            $necesita[$k] = $g['sinLimite'] ? ($g['asignadas']->isEmpty() ? 1 : 0) : $g['pendientes']->count();
            $faltan = max(0, $necesita[$k] - count($pueden[$k]));
            $out[$k] = ['nivel' => $faltan ? 'falta' : 'ok', 'faltan' => $faltan, 'noPueden' => $apuntados->count() - count($pueden[$k])];
        }

        // Un reparto de prueba: primero los turnos con menos gente de sobra, y en cada uno quien menos turnos tiene más.
        $en = array_count_values(array_merge(...array_values($pueden)));
        $claves = array_keys($pueden);
        usort($claves, fn ($a, $b) => [count($pueden[$a]) - $necesita[$a], $a] <=> [count($pueden[$b]) - $necesita[$b], $b]);
        $van = [];
        $sinCubrir = [];
        $sinRepartir = $datos;
        foreach ($claves as $k) {
            $van[$k] = [];
            $orden = $pueden[$k];
            usort($orden, fn ($a, $b) => [$en[$a], $a] <=> [$en[$b], $b]);
            foreach ($orden as $pid) {
                if (count($van[$k]) >= $necesita[$k]) {
                    break;
                }
                if (($hueco[$pid] ?? 1) < 1 || ! $this->validar($grupos[$k], $agentes[$pid], $datos)['ok']) {
                    continue;
                }
                $van[$k][] = $pid;
                $datos = self::conTurno($datos, $pid, $grupos[$k]);
                if (isset($hueco[$pid])) {
                    $hueco[$pid]--;
                }
            }
            if ($out[$k]['nivel'] === 'ok' && count($van[$k]) < $necesita[$k]) {
                $sinCubrir[] = $k;
            }
        }
        // El que se queda corto y los que se han llevado a su gente (el agente no puede con los dos, o ya no quiere
        // más): cualquiera de ellos puede ser el que falle.
        $compiten = function (int $pid, array $uno, array $otro) use ($hueco, $agentes, $sinRepartir): bool {
            return ($hueco[$pid] ?? 1) < 1
                || ! $this->validar($uno, $agentes[$pid], self::conTurno($sinRepartir, $pid, $otro))['ok'];
        };
        foreach ($sinCubrir as $k) {
            $out[$k]['nivel'] = 'justo';
            foreach ($van as $otro => $quienes) {
                if ($out[$otro]['nivel'] === 'ok' && collect($quienes)->intersect($pueden[$k])->contains(fn ($pid) => $compiten($pid, $grupos[$k], $grupos[$otro]))) {
                    $out[$otro]['nivel'] = 'justo';
                }
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- el reparto
    /**
     * Años con turnos extra por repartir o con el plazo aún abierto: cada uno se reparte con las horas de su año.
     *
     * @return array<int, array{turnos: int, repartibles: int, enPlazo: int}>
     */
    public function anios(): array
    {
        return $this->abiertas()->groupBy(fn ($g) => (int) substr($g['fecha'], 0, 4))->sortKeys()
            ->map(fn ($gs) => ['turnos' => $gs->count(),
                'repartibles' => $gs->filter(fn ($g) => self::plazoTerminado($g))->count(),
                'enPlazo' => $gs->reject(fn ($g) => self::plazoTerminado($g))->count()])->all();
    }

    /** Plazas de un turno que se pueden repartir ahora: las libres o, sin límite, una por apuntado. */
    public function plazasPorRepartir(array $g): int
    {
        return $g['sinLimite']
            ? $this->te->inscritos($g)->filter(fn ($i) => $i->policia->activo && ! $i->policia->esCuentaAdmin())->count()
            : $g['pendientes']->count();
    }

    /**
     * En qué puesto va el agente, por horas y antigüedad, entre los apuntados a cada turno abierto (o iría, si se apunta).
     *
     * @param  list<array{g: array, apuntado: bool, puede: bool, mes: string, inscritos: list<int>}>  $abiertos  misTurnos()['abiertos']
     * @return array<int, array{puesto: int, de: int}> por «rep» del turno
     */
    public function puestos(Policia $u, array $abiertos): array
    {
        $ids = collect($abiertos)->flatMap(fn ($a) => $a['inscritos'])->push((int) $u->id)->unique();
        $agentes = Policia::query()->whereIn('id', $ids)->where('activo', true)->sinCuentaAdmin()->get()->keyBy('id');
        $stats = collect($abiertos)->map(fn ($a) => (int) substr($a['mes'], 0, 4))->unique()->mapWithKeys(fn (int $anio) => [$anio => Prioridad::stats($anio)]);
        $out = [];
        foreach ($abiertos as $a) {
            $otros = $agentes->only($a['inscritos'])->reject(fn (Policia $p) => (int) $p->id === (int) $u->id);
            if (! $a['puede'] || (! $a['apuntado'] && $otros->isEmpty())) {
                continue;
            }
            $delante = $otros->filter(fn (Policia $p) => Prioridad::comparar($p, $u, $stats[(int) substr($a['mes'], 0, 4)]) < 0)->count();
            $out[(int) $a['g']['rep']] = ['puesto' => $delante + 1, 'de' => $otros->count() + 1];
        }

        return $out;
    }

    /**
     * Estado del reparto de los turnos de un año con el plazo terminado, sean del mes que sean: los agentes en el orden en que se les asigna, con sus turnos en el orden que
     * eligieron (el siguiente que le toca, los que se saltan con su motivo y los que esperan), y la próxima asignación.
     * Quien ya tiene los turnos con los que se conforma («completo») no entra en el orden: solo fuera de él.
     *
     * @param  array<int, array<string, float>>|null  $stats  Prioridad::stats() de ese año, si ya se han leído
     * @param  array<string, int>  $enBlanco  «fecha|turno» => plazas que quien reparte deja sin asignar en la propuesta
     *                                        «enPlazo» son todos los que siguen abiertos, también los de otro año: el número de cada agente vale para todos.
     * @return array{nombre: string, anio: int, repartibles: Collection, enPlazo: Collection, agentes: list<array>, siguiente: ?array, stats: array, datos: ?AgendaAgentes, ordenes: array<string, ?int>}
     */
    public function estado(int $anio, ?array $stats = null, array $enBlanco = []): array
    {
        $grupos = $this->abiertas();
        $repartibles = $grupos->filter(fn ($g) => (int) substr($g['fecha'], 0, 4) === $anio && self::plazoTerminado($g))
            ->reject(fn ($g) => ($n = $enBlanco[$g['clave']] ?? 0) && $this->plazasPorRepartir($g) <= $n)->values();
        $enPlazo = $grupos->reject(fn ($g) => self::plazoTerminado($g))->values();
        $stats ??= Prioridad::stats($anio);

        // Quién está apuntado a qué (solo turnos que ya se pueden repartir).
        $porAgente = [];
        $policias = [];
        $apuntadoEn = [];
        $apuntados = $this->te->agentesApuntados($repartibles);
        foreach ($repartibles as $g) {
            foreach ($this->te->inscritos($g, $apuntados) as $i) {
                $p = $i->policia;
                if (! $p->activo || $p->esCuentaAdmin()) {
                    continue;
                }
                $policias[(int) $p->id] = $p;
                $apuntadoEn[(int) $p->id] = min($apuntadoEn[(int) $p->id] ?? PHP_INT_MAX, $i->inscritoEn ? (int) strtotime($i->inscritoEn) : PHP_INT_MAX);
                $porAgente[(int) $p->id][] = $g;
            }
        }
        $ordenes = $this->ordenes(array_keys($porAgente), $grupos);
        $maximos = $this->maximos(array_keys($porAgente));
        $asignados = $this->asignadosDe(array_keys($porAgente), $maximos);
        $contestado = DB::table(self::MAXIMOS)->whereIn('policia_id', array_keys($porAgente))->pluck('policia_id')->flip();

        // Cuadrantes y ausencias de todos los apuntados, leídos de una vez.
        $datos = $porAgente ? new AgendaAgentes(array_keys($porAgente), self::fechasDe($grupos)) : null;

        $agentes = [];
        foreach ($porAgente as $pid => $gs) {
            $p = $policias[$pid];
            $opciones = [];
            $primera = null;
            $quiere = isset($maximos[$pid]) ? (int) $maximos[$pid]->maximo : null;
            $tiene = $quiere === null ? 0 : self::cuentan($asignados[$pid] ?? [], $maximos[$pid]);
            $completo = $quiere !== null && $tiene >= $quiere;
            foreach ($this->enSuOrden($pid, collect($gs), $ordenes) as $x) {
                if ($primera !== null) {
                    $opciones[] = $x + ['estado' => 'espera', 'motivo' => null];

                    continue;
                }
                $val = $this->validar($x['g'], $p, $datos);
                if ($val['ok'] && $completo) {
                    $opciones[] = $x + ['estado' => 'posible', 'motivo' => null];
                } elseif ($val['ok']) {
                    $primera = $x['g'];
                    $opciones[] = $x + ['estado' => 'siguiente', 'motivo' => null];
                } else {
                    $opciones[] = $x + ['estado' => 'salta', 'motivo' => $val['motivo']];
                }
            }
            $agentes[] = ['policia' => $p, 'stats' => $stats[$pid] ?? Prioridad::vacio(), 'opciones' => $opciones, 'primera' => $primera,
                'quiere' => $quiere, 'tiene' => $tiene, 'completo' => $completo, 'sinContestar' => count($gs) > 1 && ! $contestado->has($pid),
                // Solo los de este reparto: los que cuentan para su número o, si no lo ha dicho, los asignados después de apuntarse.
                'asignados' => collect($asignados[$pid] ?? [])->filter(fn ($v) => $quiere !== null ? self::cuentan([$v], $maximos[$pid]) > 0 : $v->asignado_en !== null && strtotime($v->asignado_en) >= $apuntadoEn[$pid])->map(fn ($v) => ['fecha' => substr($v->fecha, 0, 10), 'turno' => (string) $v->turno, 'municipio' => $v->municipio ?? null])->values()->all()];
        }
        // Primero quienes pueden recibir un turno, en orden de prioridad.
        [$reciben, $resto] = collect($agentes)->partition(fn ($a) => $a['primera'] !== null);
        $agentes = [...Prioridad::ordenar($reciben, $stats, fn ($a) => $a['policia']), ...Prioridad::ordenar($resto, $stats, fn ($a) => $a['policia'])];
        $siguiente = null;
        if (($agentes[0]['primera'] ?? null) !== null) {
            // Al agente que le toca se le puede asignar cualquiera de sus turnos que pueda hacer, no solo el preferido.
            $primero = &$agentes[0];
            $turnos = [];
            foreach ($primero['opciones'] as &$o) {
                if ($o['estado'] === 'espera') {
                    $val = $this->validar($o['g'], $primero['policia'], $datos);
                    $o = $val['ok'] ? ['estado' => 'posible'] + $o : ['estado' => 'salta', 'motivo' => $val['motivo']] + $o;
                }
                if (in_array($o['estado'], ['siguiente', 'posible'], true)) {
                    $turnos[] = $o['g'];
                }
            }
            unset($o);
            $siguiente = ['policia' => $primero['policia'], 'g' => $primero['primera'], 'turnos' => $turnos];
            unset($primero);
        }

        return ['nombre' => self::nombreMeses($repartibles) ?: (string) $anio, 'anio' => $anio, 'repartibles' => $repartibles, 'enPlazo' => $enPlazo,
            'agentes' => $agentes, 'siguiente' => $siguiente, 'stats' => $stats, 'datos' => $datos, 'ordenes' => $ordenes, 'abiertas' => $grupos];
    }

    /**
     * Qué pasa si esos turnos se reparten sin esperar a los que siguen en plazo: qué apuntados prefieren uno de los que se
     * quedan para después y qué arriesgan (primero, los que se quedarían sin él). Solo informa. Null si no queda ninguno abierto.
     *
     * @param  Collection<int, array<string, mixed>>  $abiertas  abiertas()
     * @param  list<string>  $claves  «clave» de los que se reparten antes
     * @return array{turnos: int, hasta: string, agentes: list<string>}|null
     */
    public function siSeRepartenAparte(Collection $abiertas, array $claves): ?array
    {
        [$antes, $resto] = $abiertas->partition(fn ($g) => in_array($g['clave'], $claves, true));
        $despues = $resto->reject(fn ($g) => self::plazoTerminado($g));
        if ($antes->isEmpty() || $despues->isEmpty()) {
            return null;
        }
        $agentes = $this->te->agentesApuntados($antes)->filter(fn (Policia $p) => $p->activo && ! $p->esCuentaAdmin())->sortBy('numero_interno', SORT_NATURAL);
        $pids = $agentes->keys()->map(fn ($i) => (int) $i)->all();
        $ordenes = $this->ordenes($pids, $abiertas);
        $maximos = $this->maximos($pids);
        $asignados = $this->asignadosDe(array_keys($maximos), $maximos);
        $datos = $pids ? new AgendaAgentes($pids, self::fechasDe($abiertas)) : null;

        $pierden = []; // se quedarían sin él
        $bajan = []; // solo perderían puesto
        foreach ($agentes as $pid => $p) {
            $quedan = isset($maximos[$pid]) ? (int) $maximos[$pid]->maximo - self::cuentan($asignados[$pid] ?? [], $maximos[$pid]) : null;
            if ($quedan !== null && $quedan < 1) {
                continue; // ya tiene los que quería
            }
            $suyos = fn (Collection $grupos) => $this->enSuOrden((int) $pid, $grupos->filter(fn ($g) => array_key_exists($pid, TurnoExtraService::apuntados($g)) && $this->validar($g, $p, $datos)['ok']), $ordenes);
            $primero = $suyos($antes);
            $prefiere = $suyos($despues)->first();
            $peores = $primero->filter(fn ($x) => $x['orden'] === null || $x['orden'] > ($prefiere['orden'] ?? PHP_INT_MAX));
            if (($prefiere['orden'] ?? null) === null || $peores->isEmpty()) {
                continue; // no ha dicho que prefiera uno de los que se quedan
            }
            $choca = $peores->first(fn ($x) => self::cerca($prefiere['g'], $x['g']) && ! $this->validar($prefiere['g'], $p, self::conTurno($datos, (int) $pid, $x['g']))['ok']);
            $llega = $quedan !== null && $quedan <= $peores->count();
            $linea = 'Nº '.($p->numero_interno ?: $p->username).' prefiere el '.self::turnoCorto($prefiere['g'])." (su {$prefiere['orden']}.ª opción). ".match (true) {
                $llega => ($quedan === 1 ? 'Si antes le toca otro turno' : "Si antes le tocan otros {$quedan} turnos").', ya tendrá los que quiere y se quedará sin él.',
                $choca !== null => 'Si antes le toca el '.self::turnoCorto($choca['g']).', no podrá hacer los dos y se quedará sin él.',
                default => 'Si antes le toca otro turno, bajará en el orden y se lo puede llevar otro agente.',
            };
            if ($llega || $choca !== null) {
                $pierden[] = $linea;
            } else {
                $bajan[] = $linea;
            }
        }

        return ['turnos' => $despues->count(), 'agentes' => [...$pierden, ...$bajan],
            'hasta' => (new DateTimeImmutable($despues->max('limite')))->setTimezone(Fechas::tz())->format('d/m \a \l\a\s H:i')];
    }

    /**
     * siSeRepartenAparte() en texto, para la pregunta de cerrar el plazo.
     *
     * @param  array{turnos: int, hasta: string, agentes: list<string>}|null  $aparte
     */
    public static function avisoAlCerrar(?array $aparte): string
    {
        if ($aparte === null) {
            return '';
        }
        $texto = "\n\nOJO: ".($aparte['turnos'] === 1 ? 'queda 1 turno abierto' : "quedan {$aparte['turnos']} turnos abiertos")." hasta el {$aparte['hasta']}. ";
        if (! $aparte['agentes']) {
            return $texto.'De momento no cambia nada: ningún apuntado ha dicho que prefiera uno de esos.';
        }
        $lineas = array_slice($aparte['agentes'], 0, 6);
        $mas = count($aparte['agentes']) - count($lineas);

        return $texto."Lo más justo es repartirlos a la vez: cancela y, en «Cambiar plazo», pon a todos el mismo.\n\nSi repartes por separado, a estos agentes puede no tocarles el turno que prefieren:\n\n· ".implode("\n\n· ", $lineas)
            .($mas ? "\n\n· Y a ".($mas === 1 ? '1 agente más' : "{$mas} agentes más").' le puede pasar algo parecido.' : '');
    }

    /**
     * Para la ficha de un turno: qué puesto ocupa en la lista de cada apuntado, entre los que le quedan
     * pendientes. Con uno solo es su primero; sin ordenar, «puesto» es null. Solo informa: no cambia a quién le toca.
     *
     * @param  array<string, mixed>  $g  turno abierto
     * @param  Collection<int, array<string, mixed>>|null  $abiertas  abiertas(), si ya se han leído
     * @return array<int, array{puesto: ?int, de: int, antes: list<string>, completo: bool}> por agente
     */
    public function preferenciasEn(array $g, ?Collection $abiertas = null): array
    {
        $clave = $g['clave'];
        $pids = $this->te->inscritos($g)->map(fn ($i) => (int) $i->policia->id)->all();
        if (! $pids) {
            return [];
        }
        $abiertas ??= $this->abiertas();
        $agentes = $this->te->agentesApuntados($abiertas);
        $deCada = $abiertas->map(fn ($x) => ['g' => $x, 'pids' => $this->te->inscritos($x, $agentes)->map(fn ($i) => (int) $i->policia->id)->all()]);
        $ordenes = $this->ordenes($pids, $abiertas);
        $maximos = $this->maximos($pids);
        $asignados = $this->asignadosDe(array_keys($maximos), $maximos);
        $corto = fn (array $x) => substr(Fechas::corta($x['fecha']), 0, 5).' '.(['dia' => 'Día', 'noche' => 'Tarde'][$x['turno']] ?? CuadranteMensual::labelTurno($x['turno'])).($x['municipio'] ? " en {$x['municipio']}" : '');
        $out = [];
        foreach ($pids as $pid) {
            $suyos = $this->enSuOrden($pid, $deCada->filter(fn ($x) => in_array($pid, $x['pids'], true))->pluck('g')->values(), $ordenes);
            $i = $suyos->search(fn ($x) => $x['g']['clave'] === $clave);
            if ($i === false) {
                continue;
            }
            $puesto = $suyos->count() === 1 || $suyos[$i]['orden'] !== null ? $i + 1 : null;
            $out[$pid] = ['puesto' => $puesto, 'de' => $suyos->count(),
                'antes' => $suyos->take($i)->filter(fn ($x) => $x['orden'] !== null)->map(fn ($x) => $corto($x['g']))->values()->all(),
                'completo' => isset($maximos[$pid]) && self::cuentan($asignados[$pid] ?? [], $maximos[$pid]) >= (int) $maximos[$pid]->maximo];
        }

        return $out;
    }

    /**
     * Aviso de la ficha cuando quien va delante en el orden de prioridad prefiere otros turnos y a otro apuntado este le interesa más.
     *
     * @param  Collection<int, object>  $candidatos  TurnoExtraService::candidatos(), por orden de prioridad
     * @param  array<int, array{puesto: ?int, de: int, antes: list<string>, completo: bool}>  $preferencias  preferenciasEn()
     */
    public static function avisoPreferencias(Collection $candidatos, array $preferencias): ?string
    {
        $cuentan = $candidatos->filter(fn ($c) => $c->ok && isset($preferencias[(int) $c->policia->id]) && ! $preferencias[(int) $c->policia->id]['completo'])->values();
        $puesto = fn ($c) => $preferencias[(int) $c->policia->id]['puesto'] ?? PHP_INT_MAX;
        $num = fn ($c) => 'Nº '.($c->policia->numero_interno ?: $c->policia->id);
        $delante = $cuentan->first();
        $otro = $cuentan->sortBy($puesto)->first();
        if (! $delante || $puesto($otro) >= $puesto($delante)) {
            return null;
        }

        return "{$num($delante)} va delante en el orden de prioridad, pero ".($puesto($delante) === PHP_INT_MAX ? 'no ha ordenado este turno' : "este turno es su {$puesto($delante)}.ª opción").". Para {$num($otro)} es la {$puesto($otro)}.ª.";
    }

    /**
     * Turnos que el agente prefiere y se quedaría sin poder tener si se le da otro de los suyos: porque son incompatibles,
     * o porque con ese ya llega a los que quería. Cuentan también los de su lista que siguen en plazo. Solo avisa.
     *
     * @param  array<string, mixed>  $estado  estado()
     * @param  string|null  $solo  «clave» de un turno: solo si se da ese turno
     * @return array<string, array{texto: string, detalle: string, corto: string}> «agente|fecha|turno» del turno que se daría => aviso («detalle», bajo su propio título)
     */
    public function pierdeSiSeLeDa(array $estado, ?string $solo = null): array
    {
        $datos = $estado['datos'];
        if (! $datos) {
            return [];
        }
        $enPlazo = $estado['enPlazo']->map(fn ($g) => ['g' => $g, 'pids' => $this->te->inscritos($g)->map(fn ($i) => (int) $i->policia->id)->all()]);
        $ordenes = $estado['ordenes'];
        $avisos = [];
        foreach ($estado['agentes'] as $a) {
            $p = $a['policia'];
            $pid = (int) $p->id;
            $suyos = collect($a['opciones'])->where('estado', '!=', 'salta')->map(fn ($o) => ['g' => $o['g'], 'orden' => $o['orden'], 'enPlazo' => false])
                ->concat($enPlazo->filter(fn ($x) => in_array($pid, $x['pids'], true))
                    ->map(fn ($x) => ['g' => $x['g'], 'orden' => $ordenes[$pid.'|'.$x['g']['clave']] ?? null, 'enPlazo' => true]))
                ->sortBy(fn ($x) => $x['orden'] ?? PHP_INT_MAX)->values();
            $llega = ! $a['completo'] && $a['quiere'] !== null && $a['quiere'] <= $a['tiene'] + 1;
            foreach ($suyos->where('enPlazo', false) as $este) {
                $clave = $este['g']['clave'];
                if ($solo !== null && $clave !== $solo) {
                    continue;
                }
                $pierde = $suyos->filter(function ($otro) use ($este, $llega, $p, $pid, $datos) {
                    if ($otro['orden'] === null || ($este['orden'] !== null && $otro['orden'] >= $este['orden'])) {
                        return false; // no ha dicho que lo prefiera
                    }
                    if ((! $llega && ! self::cerca($otro['g'], $este['g'])) || ! $this->validar($otro['g'], $p, $datos)['ok']) {
                        return false; // no se estorban, o ya no lo podía hacer
                    }

                    return $llega || ! $this->validar($otro['g'], $p, self::conTurno($datos, $pid, $este['g']))['ok'];
                })->values();
                if ($pierde->isEmpty()) {
                    continue;
                }
                $nombres = $pierde->take(2)->map(fn ($x) => 'el '.Fechas::conDia($x['g']['fecha']).' · '.self::nombreTurno($x['g'])
                    ." (su {$x['orden']}.ª opción".($x['enPlazo'] ? ', todavía en plazo)' : ')'));
                $resto = $pierde->count() - $nombres->count();
                $cortos = $pierde->take(2)->map(fn ($x) => self::turnoCorto($x['g'])." (su {$x['orden']}.ª opción".($x['enPlazo'] ? ', todavía en plazo)' : ')'));
                $avisos[$pid.'|'.$clave] = [
                    'texto' => 'Si le das este ('.($este['orden'] === null ? 'sin ordenar' : "su {$este['orden']}.ª opción").'), ya no podrá tener '.$nombres->implode($resto ? ', ' : ' ni ').($resto ? " ni {$resto} más" : '').', que prefiere.',
                    'detalle' => ($llega ? 'Con este ya tendría los que quiere' : 'No puede hacer los dos').': se quedaría sin el '.$cortos->implode($resto ? ', el ' : ' y el ').($resto ? " y {$resto} más" : '').', que prefiere.',
                    'corto' => 'perdería el '.Fechas::corta($pierde[0]['g']['fecha'])." (su {$pierde[0]['orden']}.ª opción)".($pierde->count() > 1 ? ' y '.($pierde->count() - 1).' más' : '').', que prefiere',
                ];
            }
        }

        return $avisos;
    }

    /**
     * Turnos del agente al que le toca que, si se le dan, dejan sin ninguno de este reparto a otro que podría tener uno.
     * Compara cuántos agentes pueden acabar con al menos un turno dando ese y sin darlo; si no hay forma de que lo tengan
     * todos, no avisa. Cuentan también los turnos en plazo a los que están apuntados. Solo informa: no cambia a quién le toca.
     *
     * @param  array<string, mixed>  $estado  estado()
     * @return array<string, string> «fecha|turno» => aviso
     */
    public function dejaSinNinguno(array $estado): array
    {
        $sig = $estado['siguiente'];
        if (! $sig || count($estado['agentes']) < 2) {
            return [];
        }
        $sigPid = (int) $sig['policia']->id;
        $agentes = collect($estado['agentes'])->keyBy(fn ($a) => (int) $a['policia']->id);
        ['puede' => $puede, 'plazas' => $plazas, 'conTurno' => $conTurno] = $this->sinTurnoTodavia($estado);
        $otros = array_diff_key($puede, [$sigPid => true]);
        $mejor = self::cuantosConTurno($puede, $plazas);
        $num = fn (int $pid) => 'Nº '.($agentes[$pid]['policia']->numero_interno ?: $pid);

        $dejan = [];
        foreach ($sig['turnos'] as $g) {
            $clave = $g['clave'];
            $quedan = $g['sinLimite'] ? $plazas : [$clave => $plazas[$clave] - 1] + $plazas;
            $con = self::cuantosConTurno($otros, $quedan);
            $pierden = $mejor - $con - (isset($conTurno[$sigPid]) ? 0 : 1);
            if ($pierden > 0) {
                // Los que pueden ser quien se quede fuera: sin contar con ellos, los demás tienen los mismos turnos.
                $fuera = array_values(array_filter(array_keys($otros), fn ($pid) => self::cuantosConTurno(array_diff_key($otros, [$pid => true]), $quedan) === $con));
                $dejan[$clave] = ['fuera' => collect($fuera)->map($num)->sort(SORT_NATURAL)->values()->all(), 'pierden' => $pierden];
            }
        }

        // Los que se le pueden dar sin dejar a nadie sin turno.
        $libres = collect($sig['turnos'])->reject(fn ($g) => isset($dejan[$g['clave']]))
            ->map(fn ($g) => self::turnoCorto($g))->values();

        return array_map(function (array $d) use ($num, $sigPid, $conTurno, $libres): string {
            $ultimo = count($d['fuera']) > 1 ? array_pop($d['fuera']) : null;
            $seguros = count($d['fuera']) + ($ultimo === null ? 0 : 1) <= $d['pierden'];
            $quien = implode(', ', $d['fuera']).($ultimo === null ? '' : ($seguros ? ' y ' : ' o ').$ultimo);
            $verbo = $ultimo !== null && $seguros ? 'se quedan' : 'se queda';

            return (isset($conTurno[$sigPid]) ? "{$num($sigPid)} ya tiene un turno de este reparto y " : '')
                ."{$quien} {$verbo} sin ninguno."
                .($libres->isEmpty() ? '' : " A {$num($sigPid)} le puedes dar el ".$libres->take(2)->implode(' o el ').'.');
        }, $dejan);
    }

    /**
     * Agentes que aún no tienen ningún turno de este reparto, con los que puede hacer cada uno (también los que siguen en
     * plazo), y las plazas libres de cada turno.
     *
     * @param  array<string, mixed>  $estado  estado()
     * @return array{puede: array<int, list<string>>, plazas: array<string, int>, conTurno: array<int, true>}
     */
    public function sinTurnoTodavia(array $estado): array
    {
        $agentes = collect($estado['agentes'])->reject(fn ($a) => $a['completo'])->keyBy(fn ($a) => (int) $a['policia']->id);
        $conTurno = $this->tienenDeEsteReparto($agentes->keys()->all(), $estado['repartibles']);
        $plazas = [];
        $puede = $agentes->keys()->reject(fn ($pid) => isset($conTurno[$pid]))->mapWithKeys(fn ($pid) => [$pid => []])->all();
        foreach ([...$estado['repartibles'], ...$estado['enPlazo']] as $g) {
            $clave = $g['clave'];
            $plazas[$clave] = $g['sinLimite'] ? PHP_INT_MAX : $g['pendientes']->count();
            foreach (array_keys(TurnoExtraService::apuntados($g)) as $pid) {
                if (isset($puede[$pid]) && $this->validar($g, $agentes[$pid]['policia'], $estado['datos'])['ok']) {
                    $puede[$pid][] = $clave;
                }
            }
        }

        return ['puede' => array_filter($puede), 'plazas' => $plazas, 'conTurno' => $conTurno];
    }

    /** «viernes 23/04 · Tarde» (y « en Muro» si no es de Sa Pobla), para los avisos del reparto. */
    public static function turnoCorto(array $g): string
    {
        return explode(' ', Fechas::conDia($g['fecha']))[0].' '.substr(Fechas::corta($g['fecha']), 0, 5).' · '
            .(['dia' => 'Día', 'noche' => 'Tarde'][$g['turno']] ?? CuadranteMensual::labelTurno($g['turno'])).($g['municipio'] ? " en {$g['municipio']}" : '');
    }

    /**
     * Agentes que ya tienen algún turno de este reparto: asignado después de apuntarse a los que quedan por repartir.
     *
     * @param  list<int>  $pids
     * @param  Collection<int, array<string, mixed>>  $repartibles
     * @return array<int, true>
     */
    private function tienenDeEsteReparto(array $pids, Collection $repartibles): array
    {
        $desde = [];
        foreach ($repartibles as $g) {
            foreach (TurnoExtraService::apuntados($g) as $pid => $en) {
                $desde[$pid] = min($desde[$pid] ?? PHP_INT_MAX, $en ? (int) strtotime($en) : PHP_INT_MAX);
            }
        }

        return DB::table(TurnoExtraService::TABLA)->whereIn('policia_asignado_id', $pids)->whereNotNull('asignado_en')
            ->where('asignado_en', '>=', now()->subYear())->get(['policia_asignado_id', 'asignado_en'])
            ->concat($this->mun->asignadosA($pids, null, now()->subYear()->format('Y-m-d H:i:s')))
            ->filter(fn ($v) => strtotime($v->asignado_en) >= ($desde[(int) $v->policia_asignado_id] ?? PHP_INT_MAX))
            ->mapWithKeys(fn ($v) => [(int) $v->policia_asignado_id => true])->all();
    }

    /**
     * Cuántos de esos agentes pueden tener un turno cada uno, repartiendo las plazas de la mejor manera (emparejamiento máximo).
     *
     * @param  array<int, list<string>>  $puede  turnos que puede hacer cada agente
     * @param  array<string, int>  $plazas  plazas libres de cada turno
     */
    public static function cuantosConTurno(array $puede, array $plazas): int
    {
        $van = [];
        $colocar = function (int $pid, array &$vistos) use (&$colocar, &$van, $puede, $plazas): bool {
            foreach ($puede[$pid] as $clave) {
                if (isset($vistos[$clave])) {
                    continue;
                }
                $vistos[$clave] = true;
                if (count($van[$clave] ?? []) < $plazas[$clave]) {
                    $van[$clave][] = $pid;

                    return true;
                }
                foreach ($van[$clave] ?? [] as $i => $otro) {
                    if ($colocar($otro, $vistos)) {
                        $van[$clave][$i] = $pid;

                        return true;
                    }
                }
            }

            return false;
        };
        $n = 0;
        foreach (array_keys($puede) as $pid) {
            $vistos = [];
            $n += $colocar($pid, $vistos) ? 1 : 0;
        }

        return $n;
    }

    /**
     * Comprueba, al asignar, que le toca a ese agente. Saltarse el orden exige un motivo, que queda registrado.
     *
     * @param  array<string, int>  $enBlanco  como en estado()
     * @return array{motivo: string, tocaba: ?Policia}|null null si le toca a él
     */
    public function comprobarOrden(array $g, Policia $p, string $motivoFueraDeOrden, array $enBlanco = []): ?array
    {
        try {
            $this->assertEsElSiguiente($g, $p, $enBlanco);
        } catch (ErrorNegocio $e) {
            if ($motivoFueraDeOrden === '') {
                throw new ErrorNegocio($e->getMessage().' Para asignárselo igualmente, usa «Asignar fuera de orden» e indica el motivo.');
            }
            if (mb_strlen($motivoFueraDeOrden) < 10) {
                throw new ErrorNegocio('Explica el motivo de asignarlo fuera de orden (al menos 10 caracteres).');
            }

            return ['motivo' => $motivoFueraDeOrden, 'tocaba' => $this->estado((int) substr($g['fecha'], 0, 4), null, $enBlanco)['siguiente']['policia'] ?? null];
        }

        return null;
    }

    /**
     * Al asignar un turno con el plazo terminado: tiene que ser para el agente al que le toca en el reparto,
     * y uno de los suyos que pueda hacer (el preferido u otro).
     *
     * @param  array<string, int>  $enBlanco  como en estado()
     */
    private function assertEsElSiguiente(array $g, Policia $p, array $enBlanco = []): void
    {
        $estado = $this->estado((int) substr($g['fecha'], 0, 4), null, $enBlanco);
        $suyo = collect($estado['agentes'])->first(fn ($a) => (int) $a['policia']->id === (int) $p->id);
        if ($suyo && $suyo['completo']) {
            throw new ErrorNegocio('Nº '.($p->numero_interno ?: $p->id)." ya tiene los turnos que quería ({$suyo['quiere']}).");
        }
        $sig = $estado['siguiente'];
        if (! $sig) {
            throw new ErrorNegocio('En el reparto no queda nadie con turnos que pueda hacer.');
        }
        $num = $sig['policia']->numero_interno ?: $sig['policia']->id;
        if ((int) $sig['policia']->id !== (int) $p->id) {
            throw new ErrorNegocio("Por el orden del reparto ahora toca asignar un turno a Nº {$num}. Va primero quien tiene menos horas y, si empatan, más antigüedad.");
        }
        if (! collect($sig['turnos'])->contains(fn ($t) => $t['clave'] === $g['clave'])) {
            throw new ErrorNegocio("Este turno no es uno de los que Nº {$num} puede recibir ahora en el reparto.");
        }
    }
}
