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
 * se ordenan y se reparten con las mismas reglas. Los de otro municipio solo se distinguen por su nombre.
 *
 * Todo va por periodos de inscripción (PeriodosExtraService): los turnos cuyo plazo acaba el mismo día. El agente se apunta a
 * los que quiere y ordena por preferencia los de cada periodo, en una lista para cada uno. Cuando termina, se reparten los de
 * ese periodo, sean del mes que sean, de uno en uno (solo se separan por años, porque las horas se cuentan por año): le toca
 * siempre al primero en orden de prioridad (menos horas, antigüedad, número, prácticas), que recibe un turno de los suyos que
 * siga libre y que pueda hacer (se resalta el preferido, pero quien reparte puede elegir cualquiera de ellos). Cada turno suma
 * sus horas y se vuelve a ordenar; los turnos que ya tenía solo cuentan por sus horas.
 * Cada agente dice, en cada periodo, con cuántos de los suyos se conforma: al llegar a ese número deja de tocarle. Si se
 * apunta a más, vuelve a decirlo (empezarRonda()). Terminado el plazo ya no puede cambiar ni el orden ni el número.
 */
class RepartoExtraService
{
    public const PREFERENCIAS = 'app_turnos_extra_preferencias';

    /** Una fila por agente y periodo en el que ha contestado con cuántos se conforma; «maximo» 0 = todos los que le toquen. */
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

    /** ¿Puede el agente cambiar todavía su orden y su número? Hasta que acaba el plazo; los turnos que no tienen, siempre. */
    private static function editable(array $g): bool
    {
        return TurnoExtraService::plazoAbierto($g['limite']);
    }

    /**
     * Qué lugar ocupa cada turno pendiente en la lista del agente de su periodo: 1, 2, 3… sin huecos, aunque ya le hayan dado
     * otros o se haya quitado de alguno. Sin ordenar, null.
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
        $periodos = $abiertas->pluck('periodo', 'clave');
        $ordenes = [];
        $van = [];
        foreach (DB::table(self::PREFERENCIAS)->whereIn('policia_id', $pids)->whereNotNull('orden')->orderBy('orden')->orderBy('fecha')->orderBy('turno')->get() as $r) {
            $pid = (int) $r->policia_id;
            $clave = self::clave(substr($r->fecha, 0, 10), (string) $r->turno);
            if (array_key_exists($pid, $pendientes[$clave] ?? [])) { // sin fecha de apuntarse también vale
                $ordenes["{$pid}|{$clave}"] = $van["{$pid}|{$periodos[$clave]}"] = ($van["{$pid}|{$periodos[$clave]}"] ?? 0) + 1;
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
     * Con cuántos turnos de ese periodo se conforma cada agente (quien no lo ha dicho, o los quiere todos, no sale).
     *
     * @param  list<int>  $pids
     * @return array<int, object{maximo: int, actualizado_en: ?string}>
     */
    private function maximos(array $pids, int $periodo): array
    {
        return $pids ? DB::table(self::MAXIMOS)->where('periodo_id', $periodo)->where('maximo', '>', 0)->whereIn('policia_id', $pids)->get()->keyBy('policia_id')->all() : [];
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
     * Turnos que le falta ordenar, en todas sus listas con el plazo abierto. En una con un solo turno no hay nada que ordenar.
     *
     * @param  iterable<array{g: array, orden: ?int}>  $lista  misTurnos()['lista'] o la de un periodo
     */
    public static function sinOrdenar(iterable $lista): int
    {
        return (int) collect($lista)->filter(fn ($x) => self::editable($x['g']))->groupBy(fn ($x) => $x['g']['periodo'])
            ->sum(fn (Collection $suyos) => $suyos->count() > 1 ? $suyos->whereNull('orden')->count() : 0);
    }

    /**
     * Turnos ya asignados a cada agente en el reparto de ese periodo.
     *
     * @param  list<int>  $pids
     * @return Collection<int, Collection<int, object>> por agente
     */
    private function asignadosDe(array $pids, int $periodo): Collection
    {
        return $this->asignadosEn($pids, [$periodo])[$periodo] ?? collect();
    }

    /**
     * Lo mismo, de varios periodos de una vez.
     *
     * @param  list<int>  $pids
     * @param  list<int>  $periodos
     * @return Collection<int, Collection<int, Collection<int, object>>> por periodo y agente
     */
    private function asignadosEn(array $pids, array $periodos): Collection
    {
        // Sin plazo (periodo 0) no es un reparto que acabe: solo cuentan los que quedan por hacer.
        return $pids && $periodos ? DB::table(TurnoExtraService::TABLA)->whereIn('policia_asignado_id', $pids)->whereIn('periodo_id', $periodos)
            ->where(fn ($q) => $q->where('periodo_id', '!=', 0)->orWhere('fecha', '>=', Fechas::hoy()))
            ->get(['policia_asignado_id', 'fecha', 'turno', 'asignado_en', 'periodo_id'])
            ->concat($this->mun->asignadosA($pids, $periodos))->sortBy('fecha')->values()
            ->groupBy(['periodo_id', 'policia_asignado_id']) : collect();
    }

    /**
     * De los turnos de su lista de un periodo: si ha contestado, con cuántos se conforma (null = todos los que le toquen), cuántos
     * le han asignado desde que lo dijo, cuántos tenía de antes (no cuentan), hasta cuántos puede elegir y si todavía puede. Null
     * si no tiene ninguno.
     *
     * @param  iterable<array{g: array, orden: ?int}>  $lista  la de ese periodo; si hay de varios, cuenta el del primero
     * @param  array{fila: ?object, asignados: Collection<int, object>}|null  $leido  su fila de MAXIMOS y lo que tiene asignado en ese periodo, si ya se han leído
     * @return array{contestado: bool, quiere: ?int, asignados: int, antes: int, tope: int, editable: bool}|null
     */
    public function cuantosQuiere(Policia $u, iterable $lista, ?array $leido = null): ?array
    {
        $lista = collect($lista);
        if ($lista->isEmpty()) {
            return null;
        }
        $periodo = $lista->first()['g']['periodo'];
        $lista = $lista->filter(fn ($x) => $x['g']['periodo'] === $periodo);
        $pid = (int) $u->id;
        $fila = $leido ? $leido['fila'] : DB::table(self::MAXIMOS)->where('policia_id', $pid)->where('periodo_id', $periodo)->first();
        $quiere = (int) ($fila->maximo ?? 0) ?: null;
        $asignados = $leido ? $leido['asignados'] : $this->asignadosDe([$pid], $periodo)[$pid] ?? collect();
        $ya = $quiere ? self::cuentan($asignados, $fila) : 0;

        return ['contestado' => $fila !== null, 'quiere' => $quiere, 'asignados' => $ya, 'antes' => $asignados->count() - $ya, 'tope' => $ya + $lista->count(),
            'editable' => $lista->contains(fn ($x) => self::editable($x['g']))];
    }

    /**
     * ¿Tiene más de un turno en ese periodo y le falta decir con cuántos se conforma (aunque sea «todos»), estando a tiempo?
     *
     * @param  array{contestado: bool, tope: int, editable: bool}|null  $cuantos  cuantosQuiere()
     */
    public static function sinContestar(?array $cuantos): bool
    {
        return $cuantos !== null && $cuantos['editable'] && ! $cuantos['contestado'] && $cuantos['tope'] > 1;
    }

    /**
     * Sus listas, una por periodo, de la que antes acaba a la última; los turnos sin plazo, al final.
     *
     * @param  iterable<array{g: array, orden: ?int}>  $lista  misTurnos()['lista'] o miLista()
     * @return list<array{periodo: int, limite: ?string, diaPrevisto: ?string, abierto: bool, lista: Collection<int, array{g: array, orden: ?int}>, cuantos: array<string, mixed>, sinOrdenar: int, sinContestar: bool}>
     */
    public function porPeriodo(Policia $u, iterable $lista): array
    {
        $antes = PeriodosExtraService::cerradosAntes(collect($lista)->map(fn ($x) => $x['g']['periodo']));
        $pid = (int) $u->id;
        $periodos = collect($lista)->map(fn ($x) => (int) $x['g']['periodo'])->unique()->values()->all();
        $filas = $periodos ? DB::table(self::MAXIMOS)->where('policia_id', $pid)->whereIn('periodo_id', $periodos)->get()->keyBy('periodo_id') : collect();
        $asignados = $this->asignadosEn([$pid], $periodos);

        return collect($lista)->groupBy(fn ($x) => $x['g']['periodo'])->map(function (Collection $suyos, int $periodo) use ($u, $pid, $antes, $filas, $asignados) {
            $cuantos = $this->cuantosQuiere($u, $suyos, ['fila' => $filas[$periodo] ?? null, 'asignados' => $asignados[$periodo][$pid] ?? collect()]);

            return ['periodo' => $periodo, 'limite' => $suyos->max(fn ($x) => $x['g']['limite']), 'diaPrevisto' => $antes[$periodo] ?? null, 'abierto' => $cuantos['editable'], 'lista' => $suyos->values(),
                'cuantos' => $cuantos, 'sinOrdenar' => self::sinOrdenar($suyos), 'sinContestar' => self::sinContestar($cuantos)];
        })->sortBy(fn (array $p) => $p['limite'] ?? '9999')->values()->all();
    }

    /**
     * Agentes a los que les falta decir con cuántos se conforman: apuntados a más de un turno del mismo periodo y sin contestar.
     *
     * @param  Collection<int, array<string, mixed>>  $grupos  abiertas()
     * @return array<int, list<int>> por periodo
     */
    public function faltanPorContestar(Collection $grupos): array
    {
        $agentes = $this->te->agentesApuntados($grupos)->filter(fn (Policia $p) => $p->activo && ! $p->esCuentaAdmin());
        $contestado = DB::table(self::MAXIMOS)->whereIn('periodo_id', $grupos->pluck('periodo')->unique())->get(['policia_id', 'periodo_id'])->groupBy('periodo_id');

        return $grupos->groupBy('periodo')->map(fn (Collection $gs, int $periodo) => $gs->flatMap(fn ($g) => $this->te->inscritos($g, $agentes)->map(fn ($i) => (int) $i->policia->id))
            ->countBy()->filter(fn (int $n) => $n > 1)->keys()->diff(($contestado[$periodo] ?? collect())->pluck('policia_id'))->values()->all())->filter()->all();
    }

    /**
     * Al apuntarse a más turnos después de haber contestado: aviso para que vuelva a hacerlo (null si no hace falta).
     *
     * @param  bool  $ronda  lo que ha devuelto inscribirse()
     * @param  list<int>  $reps  los turnos a los que se acaba de apuntar: solo se avisa de su plazo
     */
    public function avisoNumero(Policia $u, bool $ronda, array $reps): ?string
    {
        $plazos = $ronda ? array_map(fn (int $rep) => $this->grupo($rep)['periodo'] ?? null, $reps) : [];
        $faltan = $ronda ? collect($this->porPeriodo($u, $this->miLista($u)))->where('sinContestar', true)->whereIn('periodo', $plazos) : collect();

        return $faltan->isEmpty() ? null : $faltan->map(fn (array $p) => 'Vuelve a decir con cuántos turnos te conformas '.PeriodosExtraService::del($p['limite']).": ahora estás apuntado a {$p['cuantos']['tope']}.")->implode(' ');
    }

    /**
     * Guarda con cuántos de sus turnos de un periodo se conforma («todos» = todos los que le toquen; vacío = sin contestar, no
     * cambia nada). Solo mientras el plazo está abierto.
     * «actualizado_en» es desde cuándo se cuenta (la primera vez que contesta en cada ronda, empezarRonda()): cambiar el número no lo mueve, y lo que ya le ha tocado sigue contando.
     *
     * @param  mixed  $n  número o «todos»
     * @param  int|null  $periodo  null: el único que tiene
     * @return array{quiere: ?int}|null lo que queda guardado (null = todos), o null si no cambia
     */
    public function guardarCuantosQuiere(Policia $u, mixed $n, ?int $periodo = null): ?array
    {
        $n = is_scalar($n) || $n === null ? trim((string) $n) : 'x';
        $suyos = $n === '' ? collect() : collect($this->porPeriodo($u, $this->miLista($u)));
        if ($periodo === null && $suyos->count() > 1) {
            throw new ErrorNegocio('Tienes turnos de varios plazos: di con cuántos te conformas en cada uno.');
        }
        $suyo = $periodo === null ? $suyos->first() : $suyos->firstWhere('periodo', $periodo);
        if ($suyo === null) {
            return null;
        }
        $cuantos = $suyo['cuantos'];
        if ($n !== 'todos' && (! ctype_digit($n) || (int) $n < 1 || (int) $n > 99)) {
            throw new ErrorNegocio('Elige con cuántos turnos te conformas, o «Todos los que me toquen».');
        }
        $quiere = $n === 'todos' ? null : (int) $n;
        if ($cuantos['contestado'] && $quiere === $cuantos['quiere']) {
            return null;
        }
        if (! $cuantos['editable']) {
            throw new ErrorNegocio('Ese plazo ya ha terminado: ya no puedes cambiar con cuántos turnos te conformas.');
        }
        // Pasar de «todos» a un número empieza a contar ahora.
        $fila = ['maximo' => (int) $quiere] + ($cuantos['quiere'] === null ? ['actualizado_en' => now()] : []);
        ComoUsuario::run($u, fn () => DB::table(self::MAXIMOS)->updateOrInsert(['policia_id' => $u->id, 'periodo_id' => $suyo['periodo']], $fila));

        return ['quiere' => $quiere];
    }

    /**
     * Lo que ve el agente: los turnos abiertos (con quién se ha apuntado y el motivo si él no puede) y sus turnos en el orden que
     * ha puesto dentro de cada periodo (porPeriodo() los separa).
     *
     * @param  Collection<int, array<string, mixed>>|null  $abiertas  abiertas(), si ya se han leído
     * @return array{abiertos: list<array{g: array, apuntado: bool, puede: bool, motivo: ?string, mes: string, inscritos: list<int>}>, lista: list<array{g: array, orden: ?int, plazoTerminado: bool}>, meses: array<string, string>}
     */
    public function misTurnos(Policia $u, ?Collection $abiertas = null): array
    {
        $pid = (int) $u->id;
        $abiertas ??= $this->abiertas();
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
     * Avisos en los turnos a los que está apuntado y que no podría hacer: porque choca con otro de su lista (solo le pueden
     * dar uno) o porque ya no cabe con lo que tiene. Con las mismas reglas que el reparto. Solo avisa.
     *
     * @param  iterable<array{g: array, orden: ?int}>  $lista  misTurnos()['lista']
     * @return array<int, array{titulo: string, texto: string}> por «rep»
     */
    public function choques(Policia $u, iterable $lista): array
    {
        $grupos = collect($lista)->pluck('g')->values();
        if ($grupos->isEmpty()) {
            return [];
        }
        $pid = (int) $u->id;
        $datos = new AgendaAgentes([$pid], self::fechasDe($grupos));
        $avisos = [];
        $pueden = [];
        foreach ($grupos as $g) {
            $val = $this->validar($g, $u, $datos);
            if ($val['ok']) {
                $pueden[] = $g;
            } else {
                $avisos[(int) $g['rep']] = ['titulo' => 'Ya no te puede tocar', 'texto' => $val['porque'].' No hace falta que te quites.', 'periodo' => $g['periodo']];
            }
        }
        $avisos = array_map(fn (array $a) => ['titulo' => $a['titulo'], 'texto' => $a['texto']
            .(collect($pueden)->contains(fn ($g) => $g['periodo'] === $a['periodo']) ? ' En el reparto se salta y cuentan los demás turnos de esa lista.' : '')], $avisos);

        $chocan = [];
        foreach ($pueden as $i => $uno) {
            $conUno = null;
            foreach (array_slice($pueden, $i + 1) as $otro) {
                if (! self::cerca($uno, $otro)) {
                    continue;
                }
                $conUno ??= self::conTurno($datos, $pid, $uno);
                $val = $this->validar($otro, $u, $conUno);
                if (! $val['ok']) {
                    $razon = self::razonCorta($val['porque']);
                    $chocan[(int) $uno['rep']][] = ['g' => $otro, 'razon' => $razon];
                    $chocan[(int) $otro['rep']][] = ['g' => $uno, 'razon' => $razon];
                }
            }
        }
        foreach ($pueden as $g) {
            $otros = collect($chocan[(int) $g['rep']] ?? []);
            if ($otros->isEmpty()) {
                continue;
            }
            $nombre = fn (array $x) => 'el del '.self::cuando($x['g']).', '.self::nombreTurno($x['g']);
            $texto = $otros->count() === 1
                ? 'No puedes hacer este turno y '.$nombre($otros[0]).($otros[0]['razon'] ? ": {$otros[0]['razon']}" : '').'.'
                : 'Si te toca uno de estos, ya no te puede tocar este: '.$otros->map(fn (array $x) => $nombre($x).($x['razon'] ? " ({$x['razon']})" : ''))->implode('; ').'.';
            $avisos[(int) $g['rep']] = ['titulo' => $otros->count() === 1 ? 'Solo te puede tocar uno de los dos' : 'No puedes hacerlo junto con otros de tu lista',
                'texto' => $texto.self::queHacer($g, $otros->pluck('g'))];
        }

        return $avisos;
    }

    /**
     * Qué puede hacer el agente con un turno que choca con otros. Solo se ordenan entre sí los del mismo plazo, y mientras está
     * abierto; los de plazos distintos se reparten aparte, primero los del que antes acaba.
     *
     * @param  array<string, mixed>  $g
     * @param  Collection<int, array<string, mixed>>  $otros  los turnos con los que choca
     */
    private static function queHacer(array $g, Collection $otros): string
    {
        [$mismoPlazo, $otroPlazo] = $otros->partition(fn (array $x) => $x['periodo'] === $g['periodo']);
        $texto = $mismoPlazo->isNotEmpty() && self::editable($g) ? ' Pon delante el que prefieras.' : '';
        if ($otroPlazo->isEmpty()) {
            return $texto;
        }
        if ($otros->count() > 1) {
            return $texto.' Los de plazos distintos se reparten por separado: te quedas con el que te toque antes. Si uno que te interesa menos se reparte antes, quítate de ese.';
        }
        $esteAntes = ($g['limite'] ?? '9999') < ($otroPlazo->first()['limite'] ?? '9999');

        return ' Son de plazos distintos y se reparten por separado: te quedas con el que te toque antes. '.($esteAntes
            ? 'Este se suele repartir primero: si prefieres el otro, quítate de este.'
            : 'El otro se suele repartir primero: si prefieres este, quítate del otro.').' Piénsalo bien: si te quitas, puede que no te toque ninguno.';
    }

    /** De la razón de validar(), solo qué pasaría («serían 24 h seguidas»), sin repetir con qué turno. */
    private static function razonCorta(string $porque): ?string
    {
        return preg_match('/serían [^.]*? seguidas|solo habría .*? de descanso|las horas se pisan/iu', $porque, $m) ? lcfirst($m[0]) : null;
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
     * Guarda el orden de preferencia del agente en cada periodo. Recibe el número que ha puesto a cada turno (vacío = sin ordenar);
     * se guarda como 1, 2, 3… en ese orden. Los turnos ya asignados o cubiertos no se tocan. Solo con el plazo abierto y, con más
     * de un turno en ese periodo, después de decir con cuántos se conforma.
     *
     * @param  array<int|string, mixed>  $numeros  «rep» del turno => número
     * @param  bool  $talCual  «Sí, guardar este orden»: vale el orden en que llegan, de arriba abajo
     */
    public function guardarOrden(Policia $u, array $numeros, bool $talCual = false): int
    {
        $pid = (int) $u->id;
        $periodos = $this->porPeriodo($u, $this->miLista($u));
        $filas = [];
        foreach ($periodos as $p) {
            $mios = $p['lista']->keyBy(fn ($x) => (int) $x['g']['rep']);
            $suyos = array_intersect_key($numeros, $mios->all()); // sin los ya asignados, cubiertos o a los que no está apuntado
            if (! $suyos) {
                continue;
            }
            if (! $p['abierto']) {
                throw new ErrorNegocio('Ese plazo ya ha terminado: ya no puedes cambiar el orden de sus turnos.');
            }
            if ($p['sinContestar']) {
                throw new ErrorNegocio('Antes de guardar el orden, di con cuántos turnos te conformas: elige un número o «Todos los que me toquen».');
            }
            $delPeriodo = [];
            foreach ($suyos as $rep => $n) {
                $pos = count($delPeriodo);
                $n = $talCual ? (string) ($pos + 1) : trim((string) $n);
                if ($n !== '' && (! ctype_digit($n) || (int) $n < 1 || (int) $n > 999)) {
                    throw new ErrorNegocio('El orden de cada turno debe ser un número (1 = el que más te interesa) o quedar vacío.');
                }
                $delPeriodo[] = ['g' => $mios[(int) $rep]['g'], 'n' => $n === '' ? null : (int) $n, 'pos' => $pos];
            }
            usort($delPeriodo, fn ($a, $b) => [$a['n'] === null ? 1 : 0, $a['n'] ?? 0, $a['pos']] <=> [$b['n'] === null ? 1 : 0, $b['n'] ?? 0, $b['pos']]);
            foreach ($delPeriodo as $i => $f) {
                $filas[] = ['g' => $f['g'], 'orden' => $f['n'] === null ? null : $i + 1];
            }
        }
        ComoUsuario::run($u, function () use ($filas, $pid) {
            foreach ($filas as $f) {
                DB::table(self::PREFERENCIAS)->updateOrInsert(
                    ['policia_id' => $pid, 'fecha' => $f['g']['fecha'], 'turno' => $f['g']['claveTurno']],
                    ['orden' => $f['orden'], 'actualizado_en' => now()],
                );
            }
        });

        return count($filas);
    }

    /**
     * Al apuntarse a otro turno empieza otra ronda en ese periodo: el número que había dicho era para los que tenía entonces, así
     * que se borra y tiene que volver a decirlo. Lo de los demás periodos y el orden de preferencia no se tocan.
     */
    public function empezarRonda(int $pid, int $periodo): bool
    {
        return DB::table(self::MAXIMOS)->where('policia_id', $pid)->where('periodo_id', $periodo)->delete() > 0;
    }

    /** ¿Tiene ya los turnos de ese periodo con los que se conforma? */
    public function tieneLosQueQueria(int $pid, int $periodo): bool
    {
        $maximos = $this->maximos([$pid], $periodo);

        return $maximos && self::cuentan($this->asignadosDe([$pid], $periodo)[$pid] ?? [], $maximos[$pid]) >= (int) $maximos[$pid]->maximo;
    }

    /**
     * Cómo está la lista de cada apuntado a los turnos de un periodo, para guardarla cuando se cierra. Null si no queda ninguno.
     *
     * @return array{turnos: list<string>, agentes: list<array{policiaId: int, num: string, contestado: bool, quiere: ?int, lista: list<array{turno: string, orden: ?int}>}>}|null
     */
    public function copiaDe(int $periodo): ?array
    {
        $grupos = $this->abiertas()->where('periodo', $periodo)->values();
        if ($grupos->isEmpty()) {
            return null;
        }
        $agentes = $this->te->agentesApuntados($grupos)->sortBy(fn (Policia $p) => $p->etiqueta(), SORT_NATURAL);
        $ordenes = $this->ordenes($agentes->keys()->all(), $grupos);
        $numeros = DB::table(self::MAXIMOS)->where('periodo_id', $periodo)->pluck('maximo', 'policia_id');

        return ['turnos' => $grupos->map(fn ($g) => self::turnoCorto($g))->all(),
            'agentes' => $agentes->map(fn (Policia $p, int $pid) => ['policiaId' => $pid, 'num' => $p->etiqueta(), 'contestado' => isset($numeros[$pid]), 'quiere' => (int) ($numeros[$pid] ?? 0) ?: null,
                'lista' => $this->enSuOrden($pid, $grupos->filter(fn ($g) => array_key_exists($pid, TurnoExtraService::apuntados($g))), $ordenes)
                    ->map(fn ($x) => ['turno' => self::turnoCorto($x['g']), 'orden' => $x['orden']])->all()])->values()->all()];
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
     * lleguen para todos; «ok» si alcanzan. Es una orientación: no reparte ni reserva nada. Cada periodo se mira por separado,
     * como se reparte.
     *
     * @param  Collection<int, array<string, mixed>>  $grupos  abiertas()
     * @return array<int, array{nivel: string, faltan: int, noPueden: int}> con las mismas claves que $grupos
     */
    public function cobertura(Collection $grupos): array
    {
        $porPeriodo = $grupos->groupBy('periodo', preserveKeys: true);
        $periodos = $porPeriodo->keys()->map(fn ($p) => (int) $p)->all();
        $agentes = $this->te->agentesApuntados($grupos)->reject(fn ($p) => $p->esCuentaAdmin());
        $pids = $agentes->keys()->map(fn ($i) => (int) $i)->all();
        $datos = $pids ? new AgendaAgentes($pids, self::fechasDe($grupos)) : null;
        $maximos = $pids ? DB::table(self::MAXIMOS)->whereIn('periodo_id', $periodos)->where('maximo', '>', 0)->whereIn('policia_id', $pids)->get() : collect();
        $asignados = $this->asignadosEn($maximos->pluck('policia_id')->unique()->values()->all(), $maximos->pluck('periodo_id')->unique()->values()->all());
        $maximos = $maximos->groupBy('periodo_id');

        $out = [];
        foreach ($porPeriodo as $periodo => $gs) {
            $out += $this->coberturaDelPeriodo($gs, $agentes, $datos, ($maximos[$periodo] ?? collect())->keyBy('policia_id')->all(), $asignados[$periodo] ?? collect());
        }

        return $out;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $grupos  del mismo periodo
     * @param  Collection<int, Policia>  $agentes  los apuntados a los turnos abiertos
     * @param  AgendaAgentes|null  $datos  la de todos ellos
     * @param  array<int, object>  $maximos  como maximos()
     * @param  Collection<int, Collection<int, object>>  $asignados  como asignadosDe()
     * @return array<int, array{nivel: string, faltan: int, noPueden: int}>
     */
    private function coberturaDelPeriodo(Collection $grupos, Collection $agentes, ?AgendaAgentes $datos, array $maximos, Collection $asignados): array
    {
        // Cuántos turnos más quiere cada uno (quien no lo ha dicho no sale: todos).
        $hueco = [];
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
     * Repartos que se pueden hacer ya: uno por periodo terminado (y por año, porque las horas empiezan de cero cada 1 de enero),
     * empezando por el que antes acabó; los turnos sin plazo, al final.
     *
     * @param  Collection<int, array<string, mixed>>|null  $abiertas  abiertas(), si ya se han leído
     * @return list<array{periodo: int, anio: int, limite: ?string, diaPrevisto: ?string, turnos: int, nombre: string}>
     */
    public function repartos(?Collection $abiertas = null): array
    {
        $terminados = ($abiertas ?? $this->abiertas())->filter(fn ($g) => self::plazoTerminado($g));
        $antes = PeriodosExtraService::cerradosAntes($terminados->pluck('periodo'));

        return $terminados->groupBy(fn ($g) => $g['periodo'].'|'.substr($g['fecha'], 0, 4))
            ->map(fn (Collection $gs) => ['periodo' => $gs->first()['periodo'], 'anio' => (int) substr($gs->first()['fecha'], 0, 4), 'limite' => $gs->max('limite'), 'diaPrevisto' => $antes[$gs->first()['periodo']] ?? null,
                'turnos' => $gs->count(), 'nombre' => self::nombreMeses($gs)])
            ->sortBy(fn (array $r) => [$r['limite'] ?? '9999', $r['periodo'], $r['anio']])->values()->all();
    }

    /**
     * El reparto pedido o, si no se pide o ya no queda nada en él, el primero (de ese año, si lo hay).
     *
     * @param  list<array{periodo: int, anio: int}>  $repartos  repartos()
     * @return array{periodo: int, anio: int, limite: ?string, turnos: int, nombre: string}|null
     */
    public static function elegido(array $repartos, ?int $anio, ?int $periodo): ?array
    {
        $delAnio = collect($repartos)->when($anio, fn ($r) => $r->where('anio', $anio));

        return ($periodo === null ? null : $delAnio->firstWhere('periodo', $periodo)) ?? $delAnio->first() ?? $repartos[0] ?? null;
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
     * Estado del reparto de un periodo terminado (sus turnos de un año, sean del mes que sean): los agentes en el orden en que se les asigna, con sus turnos en el orden que
     * eligieron (el siguiente que le toca, los que se saltan con su motivo y los que esperan), y la próxima asignación.
     * Quien ya tiene los turnos con los que se conforma («completo») no entra en el orden: solo fuera de él.
     *
     * @param  array<int, array<string, float>>|null  $stats  Prioridad::stats() de ese año, si ya se han leído
     * @param  array<string, int>  $enBlanco  «fecha|turno» => plazas que quien reparte deja sin asignar en la propuesta
     * @param  int|null  $periodo  null: el que antes acabó de los de ese año
     * @return array{nombre: string, anio: int, periodo: int, limite: ?string, repartibles: Collection, enPlazo: Collection, agentes: list<array>, siguiente: ?array, stats: array, datos: ?AgendaAgentes}
     */
    public function estado(int $anio, ?array $stats = null, array $enBlanco = [], ?int $periodo = null): array
    {
        $grupos = $this->abiertas();
        $periodo ??= collect($this->repartos($grupos))->firstWhere('anio', $anio)['periodo'] ?? 0;
        $delPeriodo = $grupos->filter(fn ($g) => $g['periodo'] === $periodo && (int) substr($g['fecha'], 0, 4) === $anio && self::plazoTerminado($g));
        $repartibles = $delPeriodo->reject(fn ($g) => ($n = $enBlanco[$g['clave']] ?? 0) && $this->plazasPorRepartir($g) <= $n)->values();
        $enPlazo = $grupos->reject(fn ($g) => self::plazoTerminado($g))->values();
        $stats ??= Prioridad::stats($anio);

        // Quién está apuntado a qué (solo turnos que ya se pueden repartir).
        $porAgente = [];
        $policias = [];
        $apuntados = $this->te->agentesApuntados($repartibles);
        foreach ($repartibles as $g) {
            foreach ($this->te->inscritos($g, $apuntados) as $i) {
                $p = $i->policia;
                if (! $p->activo || $p->esCuentaAdmin()) {
                    continue;
                }
                $policias[(int) $p->id] = $p;
                $porAgente[(int) $p->id][] = $g;
            }
        }
        $ordenes = $this->ordenes(array_keys($porAgente), $grupos);
        $maximos = $this->maximos(array_keys($porAgente), $periodo);
        $asignados = $this->asignadosDe(array_keys($porAgente), $periodo);
        $contestado = DB::table(self::MAXIMOS)->where('periodo_id', $periodo)->whereIn('policia_id', array_keys($porAgente))->pluck('policia_id')->flip();

        // Cuadrantes y ausencias de todos los apuntados, leídos de una vez.
        $datos = $porAgente ? new AgendaAgentes(array_keys($porAgente), self::fechasDe($repartibles)) : null;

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
                // Solo los de este reparto: los que cuentan para su número o, si no lo ha dicho, todos los del periodo.
                'asignados' => collect($asignados[$pid] ?? [])->filter(fn ($v) => $quiere === null || self::cuentan([$v], $maximos[$pid]) > 0)->map(fn ($v) => ['fecha' => substr($v->fecha, 0, 10), 'turno' => (string) $v->turno, 'municipio' => $v->municipio ?? null])->values()->all()];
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

        return ['nombre' => self::nombreMeses($repartibles) ?: (string) $anio, 'anio' => $anio, 'periodo' => $periodo, 'limite' => $delPeriodo->max('limite'),
            'repartibles' => $repartibles, 'enPlazo' => $enPlazo, 'agentes' => $agentes, 'siguiente' => $siguiente, 'stats' => $stats, 'datos' => $datos, 'abiertas' => $grupos];
    }

    /**
     * Para la ficha de un turno: qué puesto ocupa en la lista de cada apuntado, entre los que le quedan
     * pendientes del mismo periodo. Con uno solo es su primero; sin ordenar, «puesto» es null. Solo informa: no cambia a quién le toca.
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
        $abiertas = ($abiertas ?? $this->abiertas())->where('periodo', $g['periodo'])->values();
        $agentes = $this->te->agentesApuntados($abiertas);
        $deCada = $abiertas->map(fn ($x) => ['g' => $x, 'pids' => $this->te->inscritos($x, $agentes)->map(fn ($i) => (int) $i->policia->id)->all()]);
        $ordenes = $this->ordenes($pids, $abiertas);
        $maximos = $this->maximos($pids, $g['periodo']);
        $asignados = $this->asignadosDe(array_keys($maximos), $g['periodo']);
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
     * o porque con ese ya llega a los que quería. Solo los de este reparto. Solo avisa.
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
        $avisos = [];
        foreach ($estado['agentes'] as $a) {
            $p = $a['policia'];
            $pid = (int) $p->id;
            $suyos = collect($a['opciones'])->where('estado', '!=', 'salta')->map(fn ($o) => ['g' => $o['g'], 'orden' => $o['orden']])
                ->sortBy(fn ($x) => $x['orden'] ?? PHP_INT_MAX)->values();
            $llega = ! $a['completo'] && $a['quiere'] !== null && $a['quiere'] <= $a['tiene'] + 1;
            foreach ($suyos as $este) {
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
                    ." (su {$x['orden']}.ª opción)");
                $resto = $pierde->count() - $nombres->count();
                $cortos = $pierde->take(2)->map(fn ($x) => self::turnoCorto($x['g'])." (su {$x['orden']}.ª opción)");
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
     * todos, no avisa. Solo informa: no cambia a quién le toca.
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
     * Agentes que aún no tienen ningún turno de este reparto, con los que puede hacer cada uno, y las plazas libres de cada turno.
     *
     * @param  array<string, mixed>  $estado  estado()
     * @return array{puede: array<int, list<string>>, plazas: array<string, int>, conTurno: array<int, true>}
     */
    public function sinTurnoTodavia(array $estado): array
    {
        $agentes = collect($estado['agentes'])->reject(fn ($a) => $a['completo'])->keyBy(fn ($a) => (int) $a['policia']->id);
        $conTurno = $this->asignadosDe($agentes->keys()->all(), $estado['periodo'])->map(fn () => true)->all();
        $plazas = [];
        $puede = $agentes->keys()->reject(fn ($pid) => isset($conTurno[$pid]))->mapWithKeys(fn ($pid) => [$pid => []])->all();
        foreach ($estado['repartibles'] as $g) {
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

            return ['motivo' => $motivoFueraDeOrden, 'tocaba' => $this->estado((int) substr($g['fecha'], 0, 4), null, $enBlanco, $g['periodo'])['siguiente']['policia'] ?? null];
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
        $estado = $this->estado((int) substr($g['fecha'], 0, 4), null, $enBlanco, $g['periodo']);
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
