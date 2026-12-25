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
 * Turnos extra de Sa Pobla publicados con antelación (por ejemplo, todo febrero a mediados de enero).
 *
 * El agente se apunta a los que quiere y los ordena por preferencia en una sola lista. Cuando termina el plazo,
 * quien reparte elige un mes y se asigna de uno en uno: le toca siempre al primero en orden de prioridad (menos horas,
 * antigüedad, número, prácticas), que recibe un turno de los suyos que siga libre y que pueda hacer (se resalta el
 * preferido, pero quien reparte puede elegir cualquiera de ellos). Cada turno suma sus horas y se vuelve a ordenar; los
 * turnos que ya tenía solo cuentan por sus horas.
 * Cada agente dice con cuántos turnos del mes se conforma: al llegar a ese número deja de tocarle.
 * Cuando ya tiene los que quería o los suyos se han repartido todos, al apuntarse a otros vuelve a decirlo (empezarRonda()).
 */
class RepartoExtraService
{
    public const PREFERENCIAS = 'app_turnos_extra_preferencias';

    /** Una fila por agente y mes que ha contestado con cuántos se conforma; «maximo» 0 = todos los que le toquen. */
    public const MAXIMOS = 'app_turnos_extra_maximos';

    public function __construct(private TurnoExtraService $te) {}

    private static function ahora(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', Fechas::tz());
    }

    public static function clave(string $fecha, string $turno): string
    {
        return $fecha.'|'.$turno;
    }

    /** Nombre del mes «febrero 2027» a partir de «2027-02». */
    public static function nombreMes(string $ym): string
    {
        return (CuadranteMensual::MESES[(int) substr($ym, 5, 2)] ?? $ym).' '.substr($ym, 0, 4);
    }

    /**
     * Convocatorias de Sa Pobla que aún no han empezado y tienen plazas libres, ordenadas por fecha y hora.
     *
     * @return Collection<int, array>
     */
    public function abiertas(?string $mes = null): Collection
    {
        $ahora = self::ahora();
        $q = DB::table(TurnoExtraService::TABLA)->where('fecha', '>=', $ahora->modify('-1 day')->format('Y-m-d'));
        if ($mes) {
            $q->where('fecha', '>=', "{$mes}-01")->where('fecha', '<=', (new DateTimeImmutable("{$mes}-01"))->format('Y-m-t'));
        }

        return $q->orderBy('fecha')->orderBy('id')->get()
            ->groupBy(fn ($v) => self::clave(substr($v->fecha, 0, 10), (string) $v->turno))
            ->map(fn ($filas) => $this->te->armar($filas->values()))
            ->filter(function ($g) use ($ahora) {
                if ($g['estado'] !== 'abierto') {
                    return false;
                }
                // Un turno mal guardado (extra sin horario) no se ofrece, pero no rompe la lista del agente.
                $inicio = Fechas::inicioTurnoONull($g['fecha'], $g['turno']);
                if ($inicio === null) {
                    Log::warning('Turno extra sin horario: no se ofrece', ['fecha' => $g['fecha'], 'turno' => $g['turno']]);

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
                $labels = $delDia->map(fn ($t) => CuadranteMensual::labelTurno($t['turno']))->implode(' y ');

                return ['dias' => $dias, 'turnos' => $n, 'texto' => "{$cuando} (".Fechas::conDia($fecha).') tienes '.($n === 1 ? '1 turno' : "{$n} turnos")." sin asignar: {$labels}"];
            })
            ->filter(fn (array $d) => $d['dias'] <= $limite)->values()->all();
    }

    /** ¿Ha terminado el plazo para apuntarse? (los antiguos sin plazo se pueden repartir ya). */
    public static function plazoTerminado(array $g): bool
    {
        return $g['limite'] === null || ! TurnoExtraService::plazoAbierto($g['limite']);
    }

    /** @return array<string, ?int> orden de cada turno («fecha|turno») para el agente */
    private function ordenes(array $pids): array
    {
        if (! $pids) {
            return [];
        }

        return DB::table(self::PREFERENCIAS)->whereIn('policia_id', $pids)->get()
            ->mapWithKeys(fn ($r) => [$r->policia_id.'|'.self::clave(substr($r->fecha, 0, 10), (string) $r->turno) => $r->orden === null ? null : (int) $r->orden])->all();
    }

    /**
     * Ordena los turnos de un agente: primero los que ha ordenado (1.º, 2.º…), después los que no, por fecha.
     *
     * @param  Collection<int, array>  $grupos
     * @return Collection<int, array{g: array, orden: ?int}>
     */
    private function enSuOrden(int $pid, Collection $grupos, array $ordenes): Collection
    {
        return $grupos->map(fn ($g) => ['g' => $g, 'orden' => $ordenes[$pid.'|'.self::clave($g['fecha'], $g['turno'])] ?? null])
            ->sortBy(fn ($x) => [$x['orden'] === null ? 1 : 0, $x['orden'] ?? 0, Fechas::inicioTurno($x['g']['fecha'], $x['g']['turno'])->format('Y-m-d H:i')])
            ->values();
    }

    /**
     * Con cuántos turnos de ese mes se conforma cada agente (quien no lo ha dicho, o los quiere todos, no sale).
     *
     * @param  list<int>  $pids
     * @return array<int, object{maximo: int, actualizado_en: ?string}>
     */
    private function maximos(string $ym, array $pids): array
    {
        return $pids ? DB::table(self::MAXIMOS)->where('mes', $ym)->where('maximo', '>', 0)->whereIn('policia_id', $pids)->get()->keyBy('policia_id')->all() : [];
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
     * Turnos de su lista que le falta ordenar. Un mes con un solo turno no hay nada que ordenar.
     *
     * @param  iterable<array{g: array, orden: ?int}>  $lista  misTurnos()['lista']
     */
    public static function sinOrdenar(iterable $lista): int
    {
        return collect($lista)->groupBy(fn ($x) => substr($x['g']['fecha'], 0, 7))->filter(fn ($delMes) => $delMes->count() > 1)
            ->sum(fn ($delMes) => $delMes->whereNull('orden')->count());
    }

    /**
     * Para cada mes de su lista: si ha contestado, con cuántos turnos se conforma (null = todos los que le toquen),
     * cuántos le han asignado desde que lo dijo, cuántos tenía de antes (no cuentan) y hasta cuántos puede elegir.
     *
     * @param  iterable<array{g: array, orden: ?int}>  $lista  misTurnos()['lista']
     * @return array<string, array{contestado: bool, quiere: ?int, asignados: int, antes: int, tope: int}>
     */
    public function cuantosQuiere(Policia $u, iterable $lista): array
    {
        $porMes = collect($lista)->countBy(fn ($x) => substr($x['g']['fecha'], 0, 7));
        if ($porMes->isEmpty()) {
            return [];
        }
        $maximos = DB::table(self::MAXIMOS)->where('policia_id', $u->id)->whereIn('mes', $porMes->keys())->get()->keyBy('mes');
        $asignados = DB::table(TurnoExtraService::TABLA)->where('policia_asignado_id', $u->id)
            ->where('fecha', '>=', $porMes->keys()->min().'-01')->where('fecha', '<=', $porMes->keys()->max().'-31')
            ->get(['fecha', 'asignado_en'])->groupBy(fn ($v) => substr((string) $v->fecha, 0, 7));

        return $porMes->map(function (int $apuntados, string $ym) use ($maximos, $asignados) {
            $delMes = $asignados[$ym] ?? collect();
            $quiere = (int) ($maximos[$ym]->maximo ?? 0) ?: null;
            $ya = $quiere ? self::cuentan($delMes, $maximos[$ym]) : 0;

            return ['contestado' => isset($maximos[$ym]), 'quiere' => $quiere, 'asignados' => $ya, 'antes' => $delMes->count() - $ya, 'tope' => $ya + $apuntados];
        })->all();
    }

    /**
     * Meses con más de un turno en su lista en los que le falta decir con cuántos se conforma (aunque sea «todos»).
     *
     * @param  array<string, array{contestado: bool, tope: int}>  $cuantos  cuantosQuiere()
     * @return list<string>
     */
    public static function sinContestar(array $cuantos): array
    {
        return array_keys(array_filter($cuantos, fn (array $c) => ! $c['contestado'] && $c['tope'] > 1));
    }

    /**
     * Al apuntarse a más turnos: aviso para que revise el número que tiene puesto o, si es una ronda nueva, para que vuelva
     * a contestar (null si no hay nada que revisar).
     *
     * @param  list<int>  $ids  plazas a las que se acaba de apuntar
     * @param  bool  $ronda  lo que ha devuelto inscribirse()
     */
    public function avisoNumero(Policia $u, array $ids, bool $ronda = false): ?string
    {
        $meses = DB::table(TurnoExtraService::TABLA)->whereIn('id', $ids)->pluck('fecha')->map(fn ($f) => substr((string) $f, 0, 7))->unique();
        $textos = [];
        $cuantos = $this->cuantosQuiere($u, $this->misTurnos($u)['lista']);
        if ($ronda && ($nuevos = collect(self::sinContestar($cuantos))->filter(fn (string $ym) => $meses->contains($ym)))->isNotEmpty()) {
            return 'Vuelve a decir con cuántos turnos de '.$nuevos->map(self::nombreMes(...))->implode(' y ').' te conformas: ya se han repartido los que tenías o ya te han tocado los que querías.';
        }
        foreach ($cuantos as $ym => $c) {
            if ($c['quiere'] === null || ! $meses->contains($ym)) {
                continue;
            }
            $texto = 'Tienes puesto que te conformas con '.($c['quiere'] === 1 ? '1 turno' : "{$c['quiere']} turnos").' en '.self::nombreMes($ym).'.';
            $tiene = $c['asignados'] + $c['antes'];
            $mas = min($c['quiere'], $c['tope']) - $c['asignados'];
            if ($tiene && $mas > 0) {
                $texto .= " Ya tienes {$tiene} ".($tiene === 1 ? 'asignado' : 'asignados').' ese mes y, con ese número, te '.($mas === 1 ? 'puede tocar 1 más.' : "pueden tocar hasta {$mas} más.");
            }
            $textos[] = $texto;
        }

        return $textos ? implode(' ', $textos).' Quizá te interesa cambiarlo.' : null;
    }

    /**
     * Guarda con cuántos turnos de cada mes se conforma («todos» = todos los que le toquen; vacío = sin contestar, no
     * cambia nada). Solo los meses de su lista.
     * «actualizado_en» es desde cuándo se cuenta (la primera vez que contesta en cada ronda, empezarRonda()): cambiar el número no lo mueve, y lo que ya le ha tocado sigue contando.
     *
     * @param  array<string, mixed>  $porMes  «2027-01» => número o «todos»
     * @return array<string, ?int> los meses que han cambiado (null = todos)
     */
    public function guardarCuantosQuiere(Policia $u, array $porMes): array
    {
        $cambios = [];
        $filas = [];
        foreach ($this->cuantosQuiere($u, $this->misTurnos($u)['lista']) as $ym => $mes) {
            if (! array_key_exists($ym, $porMes)) {
                continue;
            }
            $n = is_scalar($porMes[$ym]) || $porMes[$ym] === null ? trim((string) $porMes[$ym]) : 'x';
            if ($n === '') {
                continue;
            }
            if ($n !== 'todos' && (! ctype_digit($n) || (int) $n < 1 || (int) $n > 99)) {
                throw new ErrorNegocio('Elige con cuántos turnos te conformas, o «Todos los que me toquen».');
            }
            $quiere = $n === 'todos' ? null : (int) $n;
            if (! $mes['contestado'] || $quiere !== $mes['quiere']) {
                $cambios[$ym] = $quiere;
                // Pasar de «todos» a un número empieza a contar ahora.
                $filas[$ym] = ['maximo' => (int) $quiere] + ($mes['quiere'] === null ? ['actualizado_en' => now()] : []);
            }
        }
        if ($filas) {
            ComoUsuario::run($u, function () use ($u, $filas) {
                foreach ($filas as $ym => $fila) {
                    DB::table(self::MAXIMOS)->updateOrInsert(['policia_id' => $u->id, 'mes' => $ym], $fila);
                }
            });
        }

        return $cambios;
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
        $datos = $abiertas->isEmpty() ? null : new AgendaAgentes([$pid], $abiertas->pluck('fecha')->all());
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
            $val = $apuntado ? ['ok' => true] : $this->te->validar($g['fecha'], $g['turno'], $u, $datos);
            $abiertos[] = ['g' => $g, 'apuntado' => $apuntado, 'puede' => $val['ok'], 'motivo' => $val['ok'] ? null : $val['motivo'], 'mes' => substr($g['fecha'], 0, 7), 'inscritos' => $inscritos];
        }
        $lista = $this->enSuOrden($pid, $mios, $this->ordenes([$pid]))
            ->map(fn ($x) => $x + ['plazoTerminado' => self::plazoTerminado($x['g'])])->all();
        $meses = collect($abiertos)->pluck('mes')->unique()->sort()->mapWithKeys(fn ($m) => [$m => self::nombreMes($m)])->all();

        return ['abiertos' => $abiertos, 'lista' => $lista, 'meses' => $meses];
    }

    /**
     * Se apunta a varios turnos de una vez. Los nuevos van al final de su lista, sin ordenar.
     *
     * @param  list<int>  $ids  plaza representativa de cada turno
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
                $ronda = $this->te->inscribirse($u, $id) || $ronda;
                $ok[] = $id;
            } catch (ErrorNegocio $e) {
                $g = $this->te->grupo($id);
                $errores[] = ($g ? Fechas::corta($g['fecha']).' '.CuadranteMensual::labelTurno($g['turno']).': ' : '').$e->getMessage();
            }
        }

        return ['apuntados' => count($ok), 'ids' => $ok, 'errores' => $errores, 'ronda' => $ronda];
    }

    /**
     * Guarda el orden de preferencia del agente. Recibe el número que ha puesto a cada turno (vacío = sin ordenar);
     * se guarda como 1, 2, 3… en ese orden. Los turnos ya asignados o cubiertos no se tocan.
     *
     * @param  array<int|string, mixed>  $numeros  plaza representativa => número
     * @param  bool  $talCual  «Sí, guardar este orden»: vale el orden en que llegan, de arriba abajo en cada mes
     */
    public function guardarOrden(Policia $u, array $numeros, bool $talCual = false): int
    {
        $pid = (int) $u->id;
        $mios = collect($this->misTurnos($u)['lista'])->keyBy(fn ($x) => (int) $x['g']['rep']);
        $filas = [];
        $pos = 0;
        $enMes = [];
        foreach ($numeros as $rep => $n) {
            $x = $mios[(int) $rep] ?? null;
            if (! $x) {
                continue; // ya asignado, cubierto o no apuntado: no se cambia
            }
            $ym = substr($x['g']['fecha'], 0, 7);
            $n = $talCual ? (string) ($enMes[$ym] = ($enMes[$ym] ?? 0) + 1) : trim((string) $n);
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
                    ['policia_id' => $pid, 'fecha' => $f['g']['fecha'], 'turno' => $f['g']['turno']],
                    ['orden' => $f['n'] === null ? null : ++$orden, 'actualizado_en' => now()],
                );
            }
        });

        return count($filas);
    }

    /**
     * Al apuntarse a otro turno del mes: si ya tiene los que quería o los suyos ya se han repartido todos, empieza otra
     * ronda y tiene que volver a decir con cuántos se conforma (se borra el número). Si le queda alguno por repartir, el
     * número se conserva. El orden de preferencia no se borra nunca. Se llama antes de guardar la inscripción.
     */
    public function empezarRonda(int $pid, string $fecha): bool
    {
        $ym = substr($fecha, 0, 7);
        $fila = DB::table(self::MAXIMOS)->where('policia_id', $pid)->where('mes', $ym);
        if (! $fila->exists()) {
            return false;
        }
        if (! $this->tieneLosQueQueria($pid, $ym) && $this->abiertas($ym)->contains(fn (array $g) => $this->te->estaInscrito($g, $pid))) {
            return false;
        }

        return $fila->delete() > 0;
    }

    /** ¿Tiene ya los turnos de ese mes con los que se conforma? */
    public function tieneLosQueQueria(int $pid, string $ym): bool
    {
        $maximo = $this->maximos($ym, [$pid])[$pid] ?? null;

        return $maximo && self::cuentan(DB::table(TurnoExtraService::TABLA)->where('policia_asignado_id', $pid)
            ->where('fecha', '>=', "{$ym}-01")->where('fecha', '<=', "{$ym}-31")->get(['asignado_en']), $maximo) >= (int) $maximo->maximo;
    }

    // ---------------------------------------------------------------- ¿hay gente suficiente?

    /**
     * Señal de cada turno abierto para quien gestiona: «falta» si no hay bastantes apuntados que puedan hacerlo; «justo»
     * si los hay, pero también cuentan para otros turnos (incompatibles, o más de los que quieren ese mes) y puede que no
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
        $agentes = $this->te->agentesApuntados($grupos)->reject(fn ($p) => strtolower((string) $p->username) === 'admin');
        $pids = $agentes->keys()->map(fn ($i) => (int) $i)->all();
        $datos = $pids ? new AgendaAgentes($pids, $grupos->pluck('fecha')->all()) : null;

        // Cuántos turnos más quiere cada uno en cada mes (quien no lo ha dicho no sale: todos).
        $hueco = [];
        if ($pids) {
            $asignados = DB::table(TurnoExtraService::TABLA)->whereIn('policia_asignado_id', $pids)
                ->where('fecha', '>=', substr($grupos->min('fecha'), 0, 7).'-01')->where('fecha', '<=', substr($grupos->max('fecha'), 0, 7).'-31')
                ->get(['policia_asignado_id', 'fecha', 'asignado_en'])->groupBy(fn ($v) => $v->policia_asignado_id.'|'.substr($v->fecha, 0, 7));
            foreach (DB::table(self::MAXIMOS)->where('maximo', '>', 0)->whereIn('policia_id', $pids)->get(['policia_id', 'mes', 'maximo', 'actualizado_en']) as $m) {
                $hueco["{$m->policia_id}|{$m->mes}"] = (int) $m->maximo - self::cuentan($asignados["{$m->policia_id}|{$m->mes}"] ?? [], $m);
            }
        }

        $pueden = [];
        $necesita = [];
        $out = [];
        foreach ($grupos as $k => $g) {
            $apuntados = $this->te->inscritos($g, $agentes)->map(fn ($i) => (int) $i->policia->id);
            $pueden[$k] = $apuntados->filter(fn ($pid) => ($hueco[$pid.'|'.substr($g['fecha'], 0, 7)] ?? 1) > 0
                && $this->te->validar($g['fecha'], $g['turno'], $agentes[$pid], $datos)['ok'])->values()->all();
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
            ['fecha' => $fecha, 'turno' => $turno] = $grupos[$k];
            $van[$k] = [];
            $orden = $pueden[$k];
            usort($orden, fn ($a, $b) => [$en[$a], $a] <=> [$en[$b], $b]);
            foreach ($orden as $pid) {
                if (count($van[$k]) >= $necesita[$k]) {
                    break;
                }
                $mes = $pid.'|'.substr($fecha, 0, 7);
                if (($hueco[$mes] ?? 1) < 1 || ! $this->te->validar($fecha, $turno, $agentes[$pid], $datos)['ok']) {
                    continue;
                }
                $van[$k][] = $pid;
                $datos = $datos->conTurno($pid, $fecha, $turno);
                if (isset($hueco[$mes])) {
                    $hueco[$mes]--;
                }
            }
            if ($out[$k]['nivel'] === 'ok' && count($van[$k]) < $necesita[$k]) {
                $sinCubrir[] = $k;
            }
        }
        // El que se queda corto y los que se han llevado a su gente (el agente no puede con los dos, o ya no quiere más
        // ese mes): cualquiera de ellos puede ser el que falle.
        $compiten = function (int $pid, array $uno, array $otro) use ($hueco, $agentes, $sinRepartir): bool {
            $mes = substr($uno['fecha'], 0, 7);

            return ($mes === substr($otro['fecha'], 0, 7) && ($hueco["{$pid}|{$mes}"] ?? 1) < 1)
                || ! $this->te->validar($uno['fecha'], $uno['turno'], $agentes[$pid], $sinRepartir->conTurno($pid, $otro['fecha'], $otro['turno']))['ok'];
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
     * Meses con turnos extra de Sa Pobla por repartir o con el plazo aún abierto.
     *
     * @return array<string, array{nombre: string, turnos: int, repartibles: int, enPlazo: int}>
     */
    public function meses(): array
    {
        return $this->abiertas()->groupBy(fn ($g) => substr($g['fecha'], 0, 7))->sortKeys()
            ->map(fn ($gs, $ym) => ['nombre' => self::nombreMes($ym), 'turnos' => $gs->count(),
                'repartibles' => $gs->filter(fn ($g) => self::plazoTerminado($g))->count(),
                'enPlazo' => $gs->reject(fn ($g) => self::plazoTerminado($g))->count()])->all();
    }

    /** Plazas de un turno que se pueden repartir ahora: las libres o, sin límite, una por apuntado. */
    public function plazasPorRepartir(array $g): int
    {
        return $g['sinLimite']
            ? $this->te->inscritos($g)->filter(fn ($i) => $i->policia->activo && strtolower((string) $i->policia->username) !== 'admin')->count()
            : $g['pendientes']->count();
    }

    /**
     * En qué puesto va el agente, por horas y antigüedad, entre los apuntados a cada turno abierto (o iría, si se apunta).
     *
     * @param  list<array{g: array, apuntado: bool, puede: bool, mes: string, inscritos: list<int>}>  $abiertos  misTurnos()['abiertos']
     * @return array<int, array{puesto: int, de: int}> por plaza representativa
     */
    public function puestos(Policia $u, array $abiertos): array
    {
        $ids = collect($abiertos)->flatMap(fn ($a) => $a['inscritos'])->push((int) $u->id)->unique();
        $agentes = Policia::query()->whereIn('id', $ids)->where('activo', true)->where('username', '!=', 'admin')->get()->keyBy('id');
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
     * Estado del reparto de un mes: los agentes en el orden en que se les asigna, con sus turnos en el orden que
     * eligieron (el siguiente que le toca, los que se saltan con su motivo y los que esperan), y la próxima asignación.
     * Quien ya tiene los turnos con los que se conforma («completo») no entra en el orden: solo fuera de él.
     *
     * @param  array<int, array<string, float>>|null  $stats  Prioridad::stats() de ese año, si ya se han leído
     * @param  array<string, int>  $enBlanco  «fecha|turno» => plazas que quien reparte deja sin asignar en la propuesta
     * @return array{mes: string, nombre: string, anio: int, repartibles: Collection, enPlazo: Collection, agentes: list<array>, siguiente: ?array, stats: array, datos: ?AgendaAgentes}
     */
    public function estado(string $ym, ?array $stats = null, array $enBlanco = []): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            throw new ErrorNegocio('Mes no válido.');
        }
        $anio = (int) substr($ym, 0, 4);
        $grupos = $this->abiertas($ym);
        $repartibles = $grupos->filter(fn ($g) => self::plazoTerminado($g))
            ->reject(fn ($g) => ($n = $enBlanco[self::clave($g['fecha'], $g['turno'])] ?? 0) && $this->plazasPorRepartir($g) <= $n)->values();
        $enPlazo = $grupos->reject(fn ($g) => self::plazoTerminado($g))->values();
        $stats ??= Prioridad::stats($anio);

        // Quién está apuntado a qué (solo turnos que ya se pueden repartir).
        $porAgente = [];
        $policias = [];
        $apuntados = $this->te->agentesApuntados($repartibles);
        foreach ($repartibles as $g) {
            foreach ($this->te->inscritos($g, $apuntados) as $i) {
                $p = $i->policia;
                if (! $p->activo || strtolower((string) $p->username) === 'admin') {
                    continue;
                }
                $policias[(int) $p->id] = $p;
                $porAgente[(int) $p->id][] = $g;
            }
        }
        // Turnos de Sa Pobla de este mes ya asignados a cada uno.
        $asignados = DB::table(TurnoExtraService::TABLA)->whereNotNull('policia_asignado_id')
            ->where('fecha', '>=', "{$ym}-01")->where('fecha', '<=', (new DateTimeImmutable("{$ym}-01"))->format('Y-m-t'))
            ->orderBy('fecha')->get(['policia_asignado_id', 'fecha', 'turno', 'asignado_en'])->groupBy('policia_asignado_id');
        $ordenes = $this->ordenes(array_keys($porAgente));
        $maximos = $this->maximos($ym, array_keys($porAgente));
        $contestado = DB::table(self::MAXIMOS)->where('mes', $ym)->whereIn('policia_id', array_keys($porAgente))->pluck('policia_id')->flip();

        // Cuadrantes y ausencias de todos los apuntados, leídos de una vez.
        $datos = $porAgente ? new AgendaAgentes(array_keys($porAgente), $grupos->pluck('fecha')->all()) : null;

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
                $val = $this->te->validar($x['g']['fecha'], $x['g']['turno'], $p, $datos);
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
                'asignados' => collect($asignados[$pid] ?? [])->map(fn ($v) => ['fecha' => substr($v->fecha, 0, 10), 'turno' => (string) $v->turno])->values()->all()];
        }
        // Primero quienes pueden recibir un turno, en orden de prioridad.
        usort($agentes, function ($a, $b) use ($stats) {
            $pa = $a['primera'] !== null ? 0 : 1;
            $pb = $b['primera'] !== null ? 0 : 1;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }

            return Prioridad::comparar($a['policia'], $b['policia'], $stats);
        });
        $siguiente = null;
        if (($agentes[0]['primera'] ?? null) !== null) {
            // Al agente que le toca se le puede asignar cualquiera de sus turnos que pueda hacer, no solo el preferido.
            $primero = &$agentes[0];
            $turnos = [];
            foreach ($primero['opciones'] as &$o) {
                if ($o['estado'] === 'espera') {
                    $val = $this->te->validar($o['g']['fecha'], $o['g']['turno'], $primero['policia'], $datos);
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

        return ['mes' => $ym, 'nombre' => self::nombreMes($ym), 'anio' => $anio, 'repartibles' => $repartibles, 'enPlazo' => $enPlazo,
            'agentes' => $agentes, 'siguiente' => $siguiente, 'stats' => $stats, 'datos' => $datos];
    }

    /**
     * Para la ficha de un turno: qué puesto ocupa en la lista de cada apuntado, entre los que le quedan pendientes ese
     * mes. Con uno solo es su primero; sin ordenar, «puesto» es null. Solo informa: no cambia a quién le toca.
     *
     * @param  array<string, mixed>  $g  turno abierto
     * @return array<int, array{puesto: ?int, de: int, antes: list<string>, completo: bool}> por agente
     */
    public function preferenciasEn(array $g): array
    {
        $ym = substr($g['fecha'], 0, 7);
        $clave = self::clave($g['fecha'], $g['turno']);
        $pids = $this->te->inscritos($g)->map(fn ($i) => (int) $i->policia->id)->all();
        if (! $pids) {
            return [];
        }
        $delMes = $this->abiertas($ym);
        $agentes = $this->te->agentesApuntados($delMes);
        $deCada = $delMes->map(fn ($x) => ['g' => $x, 'pids' => $this->te->inscritos($x, $agentes)->map(fn ($i) => (int) $i->policia->id)->all()]);
        $ordenes = $this->ordenes($pids);
        $maximos = $this->maximos($ym, $pids);
        $asignados = $maximos ? DB::table(TurnoExtraService::TABLA)->whereIn('policia_asignado_id', array_keys($maximos))
            ->where('fecha', '>=', "{$ym}-01")->where('fecha', '<=', "{$ym}-31")->get(['policia_asignado_id', 'asignado_en'])->groupBy('policia_asignado_id') : collect();
        $corto = fn (array $x) => substr(Fechas::corta($x['fecha']), 0, 5).' '.(['dia' => 'Día', 'noche' => 'Tarde'][$x['turno']] ?? CuadranteMensual::labelTurno($x['turno']));
        $out = [];
        foreach ($pids as $pid) {
            $suyos = $this->enSuOrden($pid, $deCada->filter(fn ($x) => in_array($pid, $x['pids'], true))->pluck('g')->values(), $ordenes);
            $i = $suyos->search(fn ($x) => self::clave($x['g']['fecha'], $x['g']['turno']) === $clave);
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
     * @param  string|null  $solo  «fecha|turno»: solo si se da ese turno
     * @return array<string, array{texto: string, corto: string}> «agente|fecha|turno» del turno que se daría => aviso
     */
    public function pierdeSiSeLeDa(array $estado, ?string $solo = null): array
    {
        $datos = $estado['datos'];
        if (! $datos) {
            return [];
        }
        $enPlazo = $estado['enPlazo']->map(fn ($g) => ['g' => $g, 'pids' => $this->te->inscritos($g)->map(fn ($i) => (int) $i->policia->id)->all()]);
        $ordenes = $this->ordenes(collect($estado['agentes'])->map(fn ($a) => (int) $a['policia']->id)->all());
        $avisos = [];
        foreach ($estado['agentes'] as $a) {
            $p = $a['policia'];
            $pid = (int) $p->id;
            $suyos = collect($a['opciones'])->where('estado', '!=', 'salta')->map(fn ($o) => ['g' => $o['g'], 'orden' => $o['orden'], 'enPlazo' => false])
                ->concat($enPlazo->filter(fn ($x) => in_array($pid, $x['pids'], true))
                    ->map(fn ($x) => ['g' => $x['g'], 'orden' => $ordenes[$pid.'|'.self::clave($x['g']['fecha'], $x['g']['turno'])] ?? null, 'enPlazo' => true]))
                ->sortBy(fn ($x) => $x['orden'] ?? PHP_INT_MAX)->values();
            $llega = ! $a['completo'] && $a['quiere'] !== null && $a['quiere'] <= $a['tiene'] + 1;
            foreach ($suyos->where('enPlazo', false) as $este) {
                $clave = self::clave($este['g']['fecha'], $este['g']['turno']);
                if ($solo !== null && $clave !== $solo) {
                    continue;
                }
                $pierde = $suyos->filter(function ($otro) use ($este, $llega, $p, $pid, $datos) {
                    if ($otro['orden'] === null || ($este['orden'] !== null && $otro['orden'] >= $este['orden'])) {
                        return false; // no ha dicho que lo prefiera
                    }
                    // La jornada solo mira los días de alrededor: los demás no se estorban.
                    $cerca = abs((new DateTimeImmutable($otro['g']['fecha']))->diff(new DateTimeImmutable($este['g']['fecha']))->days) <= 3;
                    if ((! $llega && ! $cerca) || ! $this->te->validar($otro['g']['fecha'], $otro['g']['turno'], $p, $datos)['ok']) {
                        return false; // no se estorban, o ya no lo podía hacer
                    }

                    return $llega || ! $this->te->validar($otro['g']['fecha'], $otro['g']['turno'], $p, $datos->conTurno($pid, $este['g']['fecha'], $este['g']['turno']))['ok'];
                })->values();
                if ($pierde->isEmpty()) {
                    continue;
                }
                $nombres = $pierde->take(2)->map(fn ($x) => 'el '.Fechas::conDia($x['g']['fecha']).' · '.CuadranteMensual::labelTurno($x['g']['turno'])
                    ." (su {$x['orden']}.ª opción".($x['enPlazo'] ? ', todavía en plazo)' : ')'));
                $resto = $pierde->count() - $nombres->count();
                $avisos[$pid.'|'.$clave] = [
                    'texto' => 'Si le das este ('.($este['orden'] === null ? 'sin ordenar' : "su {$este['orden']}.ª opción").'), ya no podrá tener '.$nombres->implode($resto ? ', ' : ' ni ').($resto ? " ni {$resto} más" : '').', que prefiere.',
                    'corto' => 'perdería el '.Fechas::corta($pierde[0]['g']['fecha'])." (su {$pierde[0]['orden']}.ª opción)".($pierde->count() > 1 ? ' y '.($pierde->count() - 1).' más' : '').', que prefiere',
                ];
            }
        }

        return $avisos;
    }

    /**
     * Al asignar un turno con el plazo terminado: tiene que ser para el agente al que le toca en el reparto del mes,
     * y uno de los suyos que pueda hacer (el preferido u otro).
     *
     * @param  array<string, int>  $enBlanco  como en estado()
     */
    public function assertEsElSiguiente(array $g, Policia $p, array $enBlanco = []): void
    {
        $ym = substr($g['fecha'], 0, 7);
        $estado = $this->estado($ym, null, $enBlanco);
        $suyo = collect($estado['agentes'])->first(fn ($a) => (int) $a['policia']->id === (int) $p->id);
        if ($suyo && $suyo['completo']) {
            throw new ErrorNegocio('Nº '.($p->numero_interno ?: $p->id).' ya tiene los turnos que quería en '.self::nombreMes($ym)." ({$suyo['quiere']}).");
        }
        $sig = $estado['siguiente'];
        if (! $sig) {
            throw new ErrorNegocio('En el reparto de '.self::nombreMes($ym).' no queda nadie con turnos que pueda hacer.');
        }
        $num = $sig['policia']->numero_interno ?: $sig['policia']->id;
        if ((int) $sig['policia']->id !== (int) $p->id) {
            throw new ErrorNegocio('Por el orden del reparto de '.self::nombreMes($ym)." ahora toca asignar un turno a Nº {$num}. Va primero quien tiene menos horas y, si empatan, más antigüedad.");
        }
        if (! collect($sig['turnos'])->contains(fn ($t) => $t['fecha'] === $g['fecha'] && $t['turno'] === $g['turno'])) {
            throw new ErrorNegocio("Este turno no es uno de los que Nº {$num} puede recibir ahora en el reparto de ".self::nombreMes($ym).'.');
        }
    }
}
