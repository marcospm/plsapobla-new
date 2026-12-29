<?php

namespace App\Support;

use App\Services\TurnoExtraService;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Jornada y descanso (jornadaService.js): bloque ≤ jornada máxima (16 h, Art. 1), bloques seguidos ≤ jornada máxima,
 * descanso mínimo (11 h) entre jornadas y sin 24 h encadenadas (día + noche o noche → día).
 */
class Jornada
{
    private const TOQUE = 2;

    /** Jornada máxima seguida en segundos (Configuraciones → Jornada; 16 h por defecto, Art. 1). */
    private static function maxJornada(?DateTimeImmutable $momento = null): int
    {
        return app(Reglas::class)->jornada($momento)['maxHoras'] * 3600;
    }

    /** Descanso mínimo entre jornadas en segundos (11 h por defecto). */
    private static function minDescanso(?DateTimeImmutable $momento = null): int
    {
        return app(Reglas::class)->jornada($momento)['minHorasDescanso'] * 3600;
    }

    /** Turnos de trabajo del agente ese día según el cuadrante. */
    public static function turnosTrabajo(int $pid, string $fecha): array
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $fecha)->where('d.tipo', 'trabajo')
            ->whereNotNull('d.turno')->where('d.turno', '!=', 'libre')->orderBy('d.id')->pluck('d.turno')->all();
    }

    /**
     * Turnos de trabajo del agente ese día con su horario real: el día o la tarde con horario a medida
     * (ajuste manual) salen como «noche@14:00-18:00». Para comprobar jornada y descansos.
     *
     * @return list<string>
     */
    public static function agenda(int $pid, string $fecha): array
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $fecha)->where('d.tipo', 'trabajo')
            ->whereNotNull('d.turno')->where('d.turno', '!=', 'libre')->orderBy('d.id')->get(['d.turno', 'd.hora_inicio', 'd.hora_fin'])
            ->map(fn ($d) => CuadranteMensual::conHorario($d->turno, $d->hora_inicio, $d->hora_fin))->all();
    }

    /** [inicio, fin] reales del turno (la noche y algunos extra cruzan medianoche). */
    public static function intervalo(string $fecha, string $turno): array
    {
        $ini = Fechas::inicioTurno($fecha, $turno);
        $n = CuadranteMensual::normalizar($turno);
        if ($n === 'extra') {
            if (! preg_match('/^extra@\d{2}:\d{2}-(\d{2}:\d{2})$/', $turno, $m)) {
                throw new ErrorNegocio('Turno extra sin horas.');
            }
            $fin = new DateTimeImmutable(substr($fecha, 0, 10).' '.$m[1], Fechas::tz());
            if ($fin <= $ini) {
                $fin = $fin->modify('+1 day');
            }
        } elseif ($h = CuadranteMensual::horario($turno)) {
            // Día o tarde con horario a medida (ajuste manual del cuadrante).
            $fin = new DateTimeImmutable(substr($fecha, 0, 10).' '.$h[1], Fechas::tz());
            if ($fin <= $ini) {
                $fin = $fin->modify('+1 day');
            }
        } elseif ($n === 'noche') {
            $fin = (new DateTimeImmutable(substr($fecha, 0, 10).' 06:00', Fechas::tz()))->modify('+1 day');
        } else {
            $fin = new DateTimeImmutable(substr($fecha, 0, 10).' 18:00', Fechas::tz());
        }

        return [$ini, $fin, $fecha, $turno];
    }

    private static function sumar(string $f, int $n): string
    {
        return (new DateTimeImmutable($f))->modify(($n >= 0 ? '+' : '')."{$n} day")->format('Y-m-d');
    }

    private static function duracion(int $s): string
    {
        $min = intdiv(max(0, $s), 60);
        $h = intdiv($min, 60);
        $m = $min % 60;

        return $h <= 0 ? "{$m} min" : ($m === 0 ? "{$h} h" : "{$h} h {$m} min");
    }

    /** «la Tarde (18:00–06:00) del jueves 11/02/2027» */
    private static function describir(array $b): string
    {
        $label = CuadranteMensual::labelTurno($b[3]);

        return match (CuadranteMensual::normalizar($b[3])) {
            'noche' => "la {$label}",
            'extra' => 'el turno extra '.str_replace('Extra ', '', $label),
            default => "el {$label}",
        }.' del '.Fechas::conDia($b[2]);
    }

    /**
     * Los turnos con los que choca el que se quiere añadir; si no se añade ninguno (o no es el que falla), todos.
     *
     * @param  non-empty-list<array{0: ?DateTimeImmutable, 1: ?DateTimeImmutable, 2: string, 3: string}>  $turnos
     * @param  array{string, string}|null  $nuevo  [fecha, turno]
     */
    private static function conCuales(array $turnos, ?array $nuevo): string
    {
        $otros = array_filter($turnos, fn (array $b) => [$b[2], $b[3]] !== $nuevo);

        return implode(' y ', array_map(self::describir(...), $otros ?: $turnos));
    }

    /**
     * @param  non-empty-list<array{0: DateTimeImmutable, 1: DateTimeImmutable, 2: string, 3: string}>  $turnos  uno detrás de otro
     * @param  array{string, string}|null  $nuevo  [fecha, turno]
     */
    private static function demasiadasSeguidas(int $total, int $max, array $turnos, ?array $nuevo): string
    {
        return 'serían '.self::duracion($total).' seguidas con '.self::conCuales($turnos, $nuevo).', y el máximo son '.self::duracion($max).'.';
    }

    /**
     * @param  array{0: DateTimeImmutable, 1: DateTimeImmutable, 2: string, 3: string}  $antes
     * @param  array{0: DateTimeImmutable, 1: DateTimeImmutable, 2: string, 3: string}  $despues
     * @param  array{string, string}|null  $nuevo  [fecha, turno]
     */
    private static function pocoDescanso(int $descanso, int $minimo, array $antes, array $despues, ?array $nuevo): string
    {
        return 'solo habría '.self::duracion($descanso).' de descanso '.match ($nuevo) {
            [$antes[2], $antes[3]] => 'antes de '.self::describir($despues),
            [$despues[2], $despues[3]] => 'después de '.self::describir($antes),
            default => 'entre '.self::describir($antes).' y '.self::describir($despues),
        }.', y hacen falta '.self::duracion($minimo).'.';
    }

    /**
     * Valida la agenda de un agente en unas fechas con los turnos que devuelve $turnos($fecha).
     *
     * @param  callable(string): string[]  $turnos
     * @param  array{string, string}|null  $nuevo  [fecha, turno] del que se quiere añadir: la razón solo dice con cuál choca
     */
    public static function assertAgenda(string $quien, array $fechas, callable $turnos, ?array $nuevo = null): void
    {
        sort($fechas);
        $bloques = [];
        foreach ($fechas as $f) {
            foreach ($turnos($f) as $t) {
                if ($t && $t !== 'libre') {
                    $bloques[] = self::intervalo($f, $t);
                }
            }
        }
        usort($bloques, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $cadena = [];
        $cerrar = function () use (&$cadena, $quien, $nuevo) {
            if (count($cadena) >= 2) {
                $total = $cadena[count($cadena) - 1][1]->getTimestamp() - $cadena[0][0]->getTimestamp();
                if ($total > ($max = self::maxJornada($cadena[0][0])) + 1) {
                    throw new ErrorNegocio("Nº {$quien}: ".self::demasiadasSeguidas($total, $max, $cadena, $nuevo));
                }
            }
            $cadena = [];
        };

        foreach ($bloques as $i => $cur) {
            $dur = $cur[1]->getTimestamp() - $cur[0]->getTimestamp();
            if ($dur > ($max = self::maxJornada($cur[0])) + 1) {
                throw new ErrorNegocio("Nº {$quien}: ".self::describir($cur).' dura '.self::duracion($dur).', y el máximo son '.self::duracion($max).'.');
            }
            if ($i === 0) {
                $cadena = [$cur];

                continue;
            }
            $prev = $bloques[$i - 1];
            $solape = $prev[1]->getTimestamp() - $cur[0]->getTimestamp();
            if ($solape > self::TOQUE) {
                throw new ErrorNegocio("Nº {$quien}: ".($nuevo ? 'las horas se pisan con ' : 'se pisan ').self::conCuales([$prev, $cur], $nuevo).'.');
            }
            if ($solape >= -self::TOQUE) {
                $cadena[] = $cur;
                $total = $cur[1]->getTimestamp() - $cadena[0][0]->getTimestamp();
                if ($total > ($max = self::maxJornada($cadena[0][0])) + 1) {
                    throw new ErrorNegocio("Nº {$quien}: ".self::demasiadasSeguidas($total, $max, $cadena, $nuevo));
                }

                continue;
            }
            $cerrar();
            $descanso = $cur[0]->getTimestamp() - $prev[1]->getTimestamp();
            if ($descanso < ($minimo = self::minDescanso($cur[0])) - 1) {
                throw new ErrorNegocio("Nº {$quien}: ".self::pocoDescanso($descanso, $minimo, $prev, $cur, $nuevo));
            }
            $cadena = [$cur];
        }
        $cerrar();

        // 24 h encadenadas: día + noche el mismo día, o noche → día siguiente (los extras no cuentan, ni los turnos
        // con horario a medida: para esos ya se han comprobado arriba las horas reales).
        foreach ($fechas as $f) {
            $norm = fn ($x) => array_map([CuadranteMensual::class, 'normalizar'], array_filter($turnos($x), fn ($t) => ! str_contains((string) $t, '@')));
            $hoy = $norm($f);
            if (in_array('dia', $hoy, true) && in_array('noche', $hoy, true)) {
                throw new ErrorNegocio("Nº {$quien}: serían 24 h seguidas con ".self::conCuales([[null, null, $f, 'dia'], [null, null, $f, 'noche']], $nuevo).'.');
            }
            $manana = self::sumar($f, 1);
            if (in_array('noche', $hoy, true) && in_array('dia', $norm($manana), true)) {
                throw new ErrorNegocio("Nº {$quien}: serían 24 h seguidas con ".self::conCuales([[null, null, $f, 'noche'], [null, null, $manana, 'dia']], $nuevo).'.');
            }
            $ayer = self::sumar($f, -1);
            if (in_array('dia', $hoy, true) && in_array('noche', $norm($ayer), true)) {
                throw new ErrorNegocio("Nº {$quien}: serían 24 h seguidas con ".self::conCuales([[null, null, $ayer, 'noche'], [null, null, $f, 'dia']], $nuevo).'.');
            }
        }
    }

    /** Simula el cuadrante tras un intercambio (o cobertura) y valida a los dos agentes. */
    public static function assertTrasCambio(object $sol, object $dest, string $fSol, string $tSol, ?string $fDest, ?string $tDest, bool $cobertura = false): void
    {
        // Las horas extra que tenga además ese día no se ceden: siguen contando.
        $extras = fn (int $pid, string $f) => TurnoExtraService::asignadosEl($pid, $f)->keys()->diff([$pid === (int) $sol->id ? $tSol : $tDest])->all();
        $overlay = [];
        $poner = function (int $pid, string $f, array $t) use (&$overlay, $extras) {
            $overlay["{$pid}|{$f}"] = array_values(array_filter([...$extras($pid, $f), ...$t], fn ($x) => $x && $x !== 'libre'));
        };
        if ($cobertura) {
            $poner((int) $sol->id, $fSol, []);
            $poner((int) $dest->id, $fSol, [$tSol]);
        } else {
            $poner((int) $sol->id, $fSol, []);
            $poner((int) $sol->id, $fDest, [$tDest]);
            $poner((int) $dest->id, $fDest, []);
            $poner((int) $dest->id, $fSol, [$tSol]);
        }
        foreach ([$sol, $dest] as $p) {
            $fechas = [self::sumar($fSol, -1), $fSol, self::sumar($fSol, 1)];
            if (! $cobertura) {
                array_push($fechas, self::sumar($fDest, -1), $fDest, self::sumar($fDest, 1));
            }
            $pid = (int) $p->id;
            self::assertAgenda((string) ($p->numero_interno ?: $p->id), array_values(array_unique($fechas)),
                fn ($f) => $overlay["{$pid}|{$f}"] ?? self::agenda($pid, $f));
        }
    }

    /**
     * Añadir un bloque (p. ej. turno extra) a la agenda del agente.
     *
     * @param  AgendaAgentes|null  $datos  cuadrante ya leído (si no, se leen aquí sus días de una vez)
     */
    public static function assertAlAnadir(object $p, string $fecha, string $turno, ?AgendaAgentes $datos = null): void
    {
        $pid = (int) $p->id;
        $datos = $datos?->cubre($pid, $fecha) ? $datos : new AgendaAgentes([$pid], [$fecha]);
        $fechas = [self::sumar($fecha, -2), self::sumar($fecha, -1), $fecha, self::sumar($fecha, 1), self::sumar($fecha, 2)];
        self::assertAgenda((string) ($p->numero_interno ?: $p->id), $fechas,
            fn ($f) => $f === $fecha ? [...$datos->agenda($pid, $f), $turno] : $datos->agenda($pid, $f), [$fecha, $turno]);
    }
}
