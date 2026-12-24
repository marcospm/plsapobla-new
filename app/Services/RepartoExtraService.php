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
 * quien reparte elige un mes y se reparte por vueltas: en cada vuelta, los agentes en orden de prioridad
 * (horas, antigüedad, número, prácticas) reciben un turno de los suyos que siga libre y que puedan hacer
 * (se resalta el preferido, pero quien reparte puede elegir cualquiera de ellos).
 * Nadie recibe un segundo turno mientras otro con turnos posibles no haya recibido el primero.
 * Cada agente puede decir con cuántos turnos del mes se conforma: al llegar a ese número deja de tocarle.
 */
class RepartoExtraService
{
    public const PREFERENCIAS = 'app_turnos_extra_preferencias';

    public const MAXIMOS = 'app_turnos_extra_maximos';

    public function __construct(private TurnoExtraService $te) {}

    private static function ahora(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', Fechas::tz());
    }

    private static function clave(string $fecha, string $turno): string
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
     * Con cuántos turnos de ese mes se conforma cada agente (quien no lo ha dicho no sale: todos los que le toquen).
     *
     * @param  list<int>  $pids
     * @return array<int, int>
     */
    private function maximos(string $ym, array $pids): array
    {
        return $pids ? DB::table(self::MAXIMOS)->where('mes', $ym)->whereIn('policia_id', $pids)->pluck('maximo', 'policia_id')->map(fn ($n) => (int) $n)->all() : [];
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
     * Para cada mes de su lista: con cuántos turnos se conforma (null = todos los que le toquen), cuántos tiene ya
     * asignados (también cuentan) y hasta cuántos puede elegir.
     *
     * @param  iterable<array{g: array, orden: ?int}>  $lista  misTurnos()['lista']
     * @return array<string, array{quiere: ?int, asignados: int, tope: int}>
     */
    public function cuantosQuiere(Policia $u, iterable $lista): array
    {
        $porMes = collect($lista)->countBy(fn ($x) => substr($x['g']['fecha'], 0, 7));
        if ($porMes->isEmpty()) {
            return [];
        }
        $maximos = DB::table(self::MAXIMOS)->where('policia_id', $u->id)->whereIn('mes', $porMes->keys())->pluck('maximo', 'mes');
        $asignados = DB::table(TurnoExtraService::TABLA)->where('policia_asignado_id', $u->id)
            ->where('fecha', '>=', $porMes->keys()->min().'-01')->where('fecha', '<=', $porMes->keys()->max().'-31')
            ->pluck('fecha')->countBy(fn ($f) => substr((string) $f, 0, 7));

        return $porMes->map(function (int $apuntados, string $ym) use ($maximos, $asignados) {
            $ya = (int) ($asignados[$ym] ?? 0);

            return ['quiere' => isset($maximos[$ym]) ? (int) $maximos[$ym] : null, 'asignados' => $ya, 'tope' => $ya + $apuntados];
        })->all();
    }

    /**
     * Guarda con cuántos turnos de cada mes se conforma (vacío = todos los que le toquen). Solo los meses de su lista.
     *
     * @param  array<string, mixed>  $porMes  «2027-01» => número
     * @return array<string, ?int> los meses que han cambiado
     */
    public function guardarCuantosQuiere(Policia $u, array $porMes): array
    {
        $cambios = [];
        foreach ($this->cuantosQuiere($u, $this->misTurnos($u)['lista']) as $ym => $mes) {
            if (! array_key_exists($ym, $porMes)) {
                continue;
            }
            $n = is_scalar($porMes[$ym]) || $porMes[$ym] === null ? trim((string) $porMes[$ym]) : 'x';
            if ($n !== '' && (! ctype_digit($n) || (int) $n < 1 || (int) $n > 99)) {
                throw new ErrorNegocio('Elige con cuántos turnos te conformas, o «Todos los que me toquen».');
            }
            $quiere = $n === '' ? null : (int) $n;
            if ($quiere !== $mes['quiere']) {
                $cambios[$ym] = $quiere;
            }
        }
        if ($cambios) {
            ComoUsuario::run($u, function () use ($u, $cambios) {
                foreach ($cambios as $ym => $quiere) {
                    if ($quiere === null) {
                        DB::table(self::MAXIMOS)->where('policia_id', $u->id)->where('mes', $ym)->delete();
                    } else {
                        DB::table(self::MAXIMOS)->updateOrInsert(['policia_id' => $u->id, 'mes' => $ym], ['maximo' => $quiere, 'actualizado_en' => now()]);
                    }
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
     * @return array{apuntados: int, ids: list<int>, errores: list<string>}
     */
    public function apuntarseVarios(Policia $u, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (! $ids) {
            throw new ErrorNegocio('Marca al menos un turno para apuntarte.');
        }
        $ok = [];
        $errores = [];
        foreach ($ids as $id) {
            try {
                $this->te->inscribirse($u, $id);
                $ok[] = $id;
            } catch (ErrorNegocio $e) {
                $g = $this->te->grupo($id);
                $errores[] = ($g ? Fechas::corta($g['fecha']).' '.CuadranteMensual::labelTurno($g['turno']).': ' : '').$e->getMessage();
            }
        }

        return ['apuntados' => count($ok), 'ids' => $ok, 'errores' => $errores];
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

    /**
     * Estado del reparto de un mes: los agentes en el orden en que se les asigna, con sus turnos en el orden que
     * eligieron (el siguiente que le toca, los que se saltan con su motivo y los que esperan), y la próxima asignación.
     * Quien ya tiene los turnos con los que se conforma («completo») no entra en las vueltas: solo fuera de orden.
     *
     * @param  array<int, array<string, float>>|null  $stats  Prioridad::stats() de ese año, si ya se han leído
     * @return array{mes: string, nombre: string, anio: int, repartibles: Collection, enPlazo: Collection, agentes: list<array>, siguiente: ?array, stats: array, datos: ?AgendaAgentes}
     */
    public function estado(string $ym, ?array $stats = null): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            throw new ErrorNegocio('Mes no válido.');
        }
        $anio = (int) substr($ym, 0, 4);
        $grupos = $this->abiertas($ym);
        $repartibles = $grupos->filter(fn ($g) => self::plazoTerminado($g))->values();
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
        // Turnos de Sa Pobla de este mes ya asignados a cada uno (marcan en qué vuelta va).
        $asignados = DB::table(TurnoExtraService::TABLA)->whereNotNull('policia_asignado_id')
            ->where('fecha', '>=', "{$ym}-01")->where('fecha', '<=', (new DateTimeImmutable("{$ym}-01"))->format('Y-m-t'))
            ->orderBy('fecha')->get(['policia_asignado_id', 'fecha', 'turno'])->groupBy('policia_asignado_id');
        $ordenes = $this->ordenes(array_keys($porAgente));
        $maximos = $this->maximos($ym, array_keys($porAgente));

        // Cuadrantes y ausencias de todos los apuntados, leídos de una vez.
        $datos = $porAgente ? new AgendaAgentes(array_keys($porAgente), $repartibles->pluck('fecha')->all()) : null;

        $agentes = [];
        foreach ($porAgente as $pid => $gs) {
            $p = $policias[$pid];
            $opciones = [];
            $primera = null;
            $quiere = $maximos[$pid] ?? null;
            $completo = $quiere !== null && count($asignados[$pid] ?? []) >= $quiere;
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
                'quiere' => $quiere, 'completo' => $completo,
                'asignados' => collect($asignados[$pid] ?? [])->map(fn ($v) => ['fecha' => substr($v->fecha, 0, 10), 'turno' => (string) $v->turno])->values()->all()];
        }
        // Primero quienes pueden recibir un turno, por vueltas (menos turnos este mes) y en orden de prioridad.
        usort($agentes, function ($a, $b) use ($stats) {
            $pa = $a['primera'] !== null ? 0 : 1;
            $pb = $b['primera'] !== null ? 0 : 1;
            if ($pa !== $pb) {
                return $pa <=> $pb;
            }
            if ($pa === 0 && count($a['asignados']) !== count($b['asignados'])) {
                return count($a['asignados']) <=> count($b['asignados']);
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
            $siguiente = ['policia' => $primero['policia'], 'g' => $primero['primera'], 'turnos' => $turnos, 'vuelta' => count($primero['asignados']) + 1];
            unset($primero);
        }

        return ['mes' => $ym, 'nombre' => self::nombreMes($ym), 'anio' => $anio, 'repartibles' => $repartibles, 'enPlazo' => $enPlazo,
            'agentes' => $agentes, 'siguiente' => $siguiente, 'stats' => $stats, 'datos' => $datos];
    }

    /**
     * Al asignar un turno con el plazo terminado: tiene que ser para el agente al que le toca en el reparto del mes,
     * y uno de los suyos que pueda hacer (el preferido u otro).
     */
    public function assertEsElSiguiente(array $g, Policia $p): void
    {
        $ym = substr($g['fecha'], 0, 7);
        $estado = $this->estado($ym);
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
            throw new ErrorNegocio('Por el orden del reparto de '.self::nombreMes($ym)." ahora toca asignar un turno a Nº {$num}. Se reparte por vueltas, en orden de prioridad.");
        }
        if (! collect($sig['turnos'])->contains(fn ($t) => $t['fecha'] === $g['fecha'] && $t['turno'] === $g['turno'])) {
            throw new ErrorNegocio("Este turno no es uno de los que Nº {$num} puede recibir ahora en el reparto de ".self::nombreMes($ym).'.');
        }
    }
}
