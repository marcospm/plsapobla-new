<?php

namespace App\Support;

use App\Models\Policia;

/**
 * «Relació hores extres Policia Local»: la hoja mensual que se cuelga en el tablón, en catalán como el original.
 * Tres columnas con un recuadro por agente (OF. los oficiales, CP. los policías) y una línea por turno.
 */
class RelacionHorasExtra
{
    private const COLUMNAS = 3;

    private const MESES = ['gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre'];

    private const MESES_CORTOS = ['gen', 'feb', 'març', 'abr', 'maig', 'juny', 'jul', 'ag', 'set', 'oct', 'nov', 'des'];

    private const PREFIJOS = ['Subinspector' => 'SI', 'Oficial' => 'OF'];

    /** Lo que se hizo (FIRA…) o, si solo cubría una ausencia o no se escribió nada, el turno. */
    public static function tornLocal(string $turno, string $motivo): string
    {
        if ($motivo !== '' && ! preg_match('/^(cubrir|cobertura|ap$|baja$|vacaciones$)/iu', $motivo)) {
            return mb_strtoupper($motivo);
        }

        return match (CuadranteMensual::normalizar($turno)) {
            'dia' => 'DIA',
            'noche' => 'HORABAIXA',
            default => preg_match('/@(\d{2}:\d{2}-\d{2}:\d{2})$/', $turno, $m) ? $m[1] : 'EXTRA',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $agentes  los de ReporteService::resumen()
     * @return array{titulo: string, columnas: list<list<list<array{agente: string, dia: string, torn: string, horas: float}>>>}
     */
    public static function hoja(array $agentes, ?string $desde, ?string $hasta): array
    {
        $policias = Policia::query()->whereIn('id', array_column($agentes, 'pid'))->get()->keyBy('id');
        $orden = function (array $a) use ($policias): array {
            $p = $policias[$a['pid']] ?? null;
            $rango = array_search($p?->categoria, array_keys(self::PREFIJOS), true);

            return [$rango === false ? count(self::PREFIJOS) : $rango, (int) $p?->numero_interno, $a['pid']];
        };
        usort($agentes, fn (array $a, array $b) => $orden($a) <=> $orden($b));

        $fechas = collect($agentes)->flatMap(fn (array $a) => $a['lineas'])->flatMap(fn (array $l) => [$l['ini'], $l['fin']]);
        $conAnio = $fechas->map(fn (string $f) => substr($f, 0, 4))->unique()->count() > 1;
        $bloques = array_map(function (array $a) use ($policias, $conAnio): array {
            $p = $policias[$a['pid']] ?? null;
            $agente = (self::PREFIJOS[$p?->categoria] ?? 'CP').'.'.($p?->numero_interno ?: ($p?->username ?: $a['pid']));

            return collect($a['lineas'])->sortBy('ini')->map(fn (array $l) => ['agente' => $agente, 'torn' => $l['torn'], 'horas' => (float) $l['horas'],
                'dia' => self::dia($l['ini'], $conAnio).($l['fin'] !== $l['ini'] ? ' a '.self::dia($l['fin'], $conAnio) : '')])->values()->all();
        }, $agentes);

        return ['titulo' => 'RELACIÓ HORES EXTRES POLICIA LOCAL'.self::periodo($desde, $hasta), 'columnas' => self::repartir($bloques)];
    }

    private static function dia(string $fecha, bool $conAnio): string
    {
        return substr($fecha, 8, 2).'-'.self::MESES_CORTOS[(int) substr($fecha, 5, 2) - 1].($conAnio ? '-'.substr($fecha, 2, 2) : '');
    }

    /** « MES DE NOVEMBRE 2026» si se ha filtrado un mes entero; si no, las fechas. */
    private static function periodo(?string $desde, ?string $hasta): string
    {
        if ($desde && $hasta && str_ends_with($desde, '-01') && $hasta === date('Y-m-t', strtotime($desde))) {
            $mes = self::MESES[(int) substr($desde, 5, 2) - 1];

            return mb_strtoupper(' mes '.(preg_match('/^[ao]/', $mes) ? "d'" : 'de ').$mes).' '.substr($desde, 0, 4);
        }

        return ($desde ? ' DES DE '.Fechas::corta($desde) : '').($hasta ? ' FINS A '.Fechas::corta($hasta) : '');
    }

    /**
     * Reparte los recuadros, en orden y sin partirlos, en columnas lo más igualadas posible.
     *
     * @param  list<list<array<string, mixed>>>  $bloques
     * @return list<list<list<array<string, mixed>>>>
     */
    private static function repartir(array $bloques): array
    {
        $altos = array_map(fn (array $b) => count($b) + 1, $bloques);
        for ($tope = max([1, ...$altos]); ; $tope++) {
            $columnas = [[]];
            $alto = 0;
            foreach ($bloques as $i => $bloque) {
                if ($alto + $altos[$i] > $tope) {
                    $columnas[] = [];
                    $alto = 0;
                }
                $columnas[array_key_last($columnas)][] = $bloque;
                $alto += $altos[$i];
            }
            if (count($columnas) <= self::COLUMNAS) {
                return $columnas;
            }
        }
    }
}
