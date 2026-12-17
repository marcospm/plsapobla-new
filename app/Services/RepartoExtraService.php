<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Prioridad;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turnos extra de Sa Pobla publicados con antelación (por ejemplo, todo febrero a mediados de enero).
 *
 * El agente se apunta a los que quiere y los ordena por preferencia en una sola lista. Cuando termina el plazo,
 * quien reparte elige un mes y se reparte por vueltas: en cada vuelta, los agentes en orden de prioridad
 * (horas, antigüedad, número, prácticas) reciben su turno preferido que siga libre y que puedan hacer.
 * Nadie recibe un segundo turno mientras otro con turnos posibles no haya recibido el primero.
 */
class RepartoExtraService
{
    public const PREFERENCIAS = 'app_turnos_extra_preferencias';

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

    // ---------------------------------------------------------------- el agente

    /**
     * Lo que ve el agente: los turnos abiertos (con el motivo si no puede apuntarse) y su lista de preferencia.
     *
     * @return array{abiertos: list<array{g: array, apuntado: bool, puede: bool, motivo: ?string, mes: string}>, lista: list<array{g: array, orden: ?int, plazoTerminado: bool}>, meses: array<string, string>}
     */
    public function misTurnos(Policia $u): array
    {
        $pid = (int) $u->id;
        $abiertas = $this->abiertas();
        $abiertos = [];
        $mios = collect();
        foreach ($abiertas as $g) {
            if ($g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === $pid)) {
                continue;
            }
            $apuntado = $this->te->estaInscrito($g, $pid);
            if ($apuntado) {
                $mios->push($g);
            }
            if (! TurnoExtraService::plazoAbierto($g['limite'])) {
                continue;
            }
            $val = $apuntado ? ['ok' => true] : $this->te->validar($g['fecha'], $g['turno'], $u);
            $abiertos[] = ['g' => $g, 'apuntado' => $apuntado, 'puede' => $val['ok'], 'motivo' => $val['ok'] ? null : $val['motivo'], 'mes' => substr($g['fecha'], 0, 7)];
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
     */
    public function guardarOrden(Policia $u, array $numeros): int
    {
        $pid = (int) $u->id;
        $mios = collect($this->misTurnos($u)['lista'])->keyBy(fn ($x) => (int) $x['g']['rep']);
        $filas = [];
        $pos = 0;
        foreach ($numeros as $rep => $n) {
            $x = $mios[(int) $rep] ?? null;
            if (! $x) {
                continue; // ya asignado, cubierto o no apuntado: no se cambia
            }
            $n = trim((string) $n);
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
     *
     * @return array{mes: string, nombre: string, anio: int, repartibles: Collection, enPlazo: Collection, agentes: list<array>, siguiente: ?array, stats: array}
     */
    public function estado(string $ym): array
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $ym)) {
            throw new ErrorNegocio('Mes no válido.');
        }
        $anio = (int) substr($ym, 0, 4);
        $grupos = $this->abiertas($ym);
        $repartibles = $grupos->filter(fn ($g) => self::plazoTerminado($g))->values();
        $enPlazo = $grupos->reject(fn ($g) => self::plazoTerminado($g))->values();
        $stats = Prioridad::stats($anio);

        // Quién está apuntado a qué (solo turnos que ya se pueden repartir).
        $porAgente = [];
        $policias = [];
        foreach ($repartibles as $g) {
            foreach ($this->te->inscritos($g) as $i) {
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

        $agentes = [];
        foreach ($porAgente as $pid => $gs) {
            $p = $policias[$pid];
            $opciones = [];
            $primera = null;
            foreach ($this->enSuOrden($pid, collect($gs), $ordenes) as $x) {
                if ($primera !== null) {
                    $opciones[] = $x + ['estado' => 'espera', 'motivo' => null];

                    continue;
                }
                $val = $this->te->validar($x['g']['fecha'], $x['g']['turno'], $p);
                if ($val['ok']) {
                    $primera = $x['g'];
                    $opciones[] = $x + ['estado' => 'siguiente', 'motivo' => null];
                } else {
                    $opciones[] = $x + ['estado' => 'salta', 'motivo' => $val['motivo']];
                }
            }
            $agentes[] = ['policia' => $p, 'stats' => $stats[$pid] ?? Prioridad::vacio(), 'opciones' => $opciones, 'primera' => $primera,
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
        $primero = $agentes[0] ?? null;
        $siguiente = $primero && $primero['primera'] !== null ? ['policia' => $primero['policia'], 'g' => $primero['primera'], 'vuelta' => count($primero['asignados']) + 1] : null;

        return ['mes' => $ym, 'nombre' => self::nombreMes($ym), 'anio' => $anio, 'repartibles' => $repartibles, 'enPlazo' => $enPlazo,
            'agentes' => $agentes, 'siguiente' => $siguiente, 'stats' => $stats];
    }

    /**
     * Reparto completo del mes, siguiendo exactamente el mismo orden que el uno a uno.
     * Con $aplicar = false es una vista previa: se asigna dentro de una transacción que se deshace y sin avisar a nadie.
     * Con $aplicar = true asigna de verdad (con sus avisos) hasta que no queda nadie o falla una asignación.
     *
     * @return array{pasos: list<array{vuelta: int, policiaId: int, numero: string, nombre: string, fecha: string, turno: string, horas: float}>, error: ?string, sinCubrir: list<array{fecha: string, turno: string, libres: ?int}>}
     */
    public function repartoCompleto(Policia $u, string $ym, bool $aplicar): array
    {
        if (! $this->te->puedeAsignar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable de turnos extra pueden repartir.');
        }
        $pasos = [];
        $error = null;
        $sinCubrir = [];
        $repartir = function () use ($u, $ym, &$pasos, &$error, &$sinCubrir) {
            for ($i = 0; $i < 500; $i++) {
                $sig = $this->estado($ym)['siguiente'];
                if (! $sig) {
                    break;
                }
                $p = $sig['policia'];
                try {
                    $this->te->asignar($u, (int) $sig['g']['rep'], (int) $p->id);
                } catch (ErrorNegocio $e) {
                    $error = 'Se ha parado en Nº '.($p->numero_interno ?: $p->id).' ('.Fechas::corta($sig['g']['fecha']).' '.CuadranteMensual::labelTurno($sig['g']['turno']).'): '.$e->getMessage();
                    break;
                }
                $pasos[] = ['vuelta' => (int) $sig['vuelta'], 'policiaId' => (int) $p->id, 'numero' => (string) ($p->numero_interno ?: $p->id), 'nombre' => (string) $p->nombre,
                    'fecha' => $sig['g']['fecha'], 'turno' => (string) $sig['g']['turno'], 'horas' => Prioridad::horasExtraLocal((string) $sig['g']['turno'])];
            }
            foreach ($this->estado($ym)['repartibles'] as $g) {
                $sinCubrir[] = ['fecha' => $g['fecha'], 'turno' => (string) $g['turno'], 'libres' => $g['sinLimite'] ? null : $g['pendientes']->count()];
            }
        };

        if ($aplicar) {
            $repartir();
            if ($pasos) {
                try {
                    DB::table('app_auditoria')->insert(['accion' => 'reparto_completo', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
                        'resumen' => 'Reparto completo de '.self::nombreMes($ym).': '.count($pasos).' turnos asignados',
                        'detalle' => collect($pasos)->map(fn ($x) => 'Nº '.$x['numero'].' · '.Fechas::corta($x['fecha']).' '.CuadranteMensual::labelTurno($x['turno']))->implode("\n"),
                        'canal' => 'app']);
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            return ['pasos' => $pasos, 'error' => $error, 'sinCubrir' => $sinCubrir];
        }

        $this->te->simulando = true;
        DB::beginTransaction();
        try {
            $repartir();
        } finally {
            DB::rollBack();
            $this->te->simulando = false;
        }

        return ['pasos' => $pasos, 'error' => $error, 'sinCubrir' => $sinCubrir];
    }

    /** Al asignar un turno con el plazo terminado: tiene que ser exactamente la siguiente asignación del reparto del mes. */
    public function assertEsElSiguiente(array $g, Policia $p): void
    {
        $ym = substr($g['fecha'], 0, 7);
        $sig = $this->estado($ym)['siguiente'];
        if (! $sig) {
            throw new ErrorNegocio('En el reparto de '.self::nombreMes($ym).' no queda nadie con turnos que pueda hacer.');
        }
        if ((int) $sig['policia']->id !== (int) $p->id || $sig['g']['fecha'] !== $g['fecha'] || $sig['g']['turno'] !== $g['turno']) {
            $num = $sig['policia']->numero_interno ?: $sig['policia']->id;
            throw new ErrorNegocio('Por el orden del reparto de '.self::nombreMes($ym)." ahora toca asignar a Nº {$num} su turno "
                .CuadranteMensual::labelTurno($sig['g']['turno']).' del '.Fechas::corta($sig['g']['fecha']).'. Se reparte por vueltas: primero el turno preferido de cada agente, en orden de prioridad.');
        }
    }
}
