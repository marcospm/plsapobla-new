<?php

namespace App\Support;

/**
 * Antigüedad entre agentes: el único cálculo que usa la app (prioridad de horas extra, turnos extra y municipales,
 * reparto, informes y vacaciones).
 *
 * 1. Si los dos tienen fecha de antigüedad y es distinta, es más antiguo el de la fecha anterior.
 * 2. Si a alguno de los dos le falta la fecha (o es la misma), es más antiguo el de número de agente más bajo.
 * 3. A igualdad, va delante quien no está en prácticas; y al final, por id.
 */
class Antiguedad
{
    /** Negativo si $a es más antiguo que $b, positivo si lo es $b. */
    public static function comparar(object $a, object $b): int
    {
        $fa = self::fecha($a);
        $fb = self::fecha($b);
        if ($fa !== null && $fb !== null && $fa !== $fb) {
            return $fa <=> $fb;
        }

        return [self::numero($a), self::enPracticas($a), (int) ($a->id ?? 0)]
            <=> [self::numero($b), self::enPracticas($b), (int) ($b->id ?? 0)];
    }

    /**
     * Por qué $este va detrás de $delante en antigüedad, o null si no es por la antigüedad (mismo número y prácticas).
     */
    public static function motivo(object $delante, object $este): ?string
    {
        $fe = self::fecha($este);
        $fd = self::fecha($delante);
        if ($fe !== null && $fd !== null && $fe !== $fd) {
            return 'por antigüedad ('.Fechas::corta($fe).' frente a '.Fechas::corta($fd).')';
        }
        if (self::numero($este) !== self::numero($delante)) {
            return $fe === null || $fd === null
                ? 'por el número de agente (a uno de los dos le falta la fecha de antigüedad)'
                : 'por el número de agente (misma fecha de antigüedad)';
        }
        if (self::enPracticas($este) !== self::enPracticas($delante)) {
            return 'porque está en prácticas';
        }

        return null;
    }

    /** Fecha de antigüedad Y-m-d, o null si no tiene. */
    public static function fecha(object $p): ?string
    {
        $f = substr(trim((string) ($p->fecha_antiguedad ?? '')), 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? $f : null;
    }

    /** Número de agente; sin número válido, detrás de todos. */
    public static function numero(object $p): int
    {
        $n = trim((string) ($p->numero_interno ?? ''));

        return ctype_digit($n) ? (int) $n : PHP_INT_MAX;
    }

    private static function enPracticas(object $p): int
    {
        return (bool) ($p->en_practicas ?? false) ? 1 : 0;
    }
}
