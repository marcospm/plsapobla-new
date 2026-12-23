<?php

namespace App\Support;

/**
 * Año del que se gastan los días de AP y de vacaciones: el de la fecha o el anterior (hay quien arrastra días).
 * Los años anteriores al primero con cupo (config app.primer_anio_con_cupo) no están informatizados: la app no sabe
 * cuántos días le quedan a cada uno, así que no los comprueba ni los enseña.
 */
class AnioCupo
{
    public const SIN_CUPO = 'sin cupo en la app';

    public static function conCupo(int $anio): bool
    {
        return $anio >= (int) config('app.primer_anio_con_cupo', 2027);
    }

    /**
     * Años que se pueden elegir para $fecha: el de la fecha y el anterior. Sin fecha, el año en curso y el siguiente.
     *
     * @return list<int>
     */
    public static function posibles(?string $fecha = null): array
    {
        if ($fecha && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $y = (int) substr($fecha, 0, 4);

            return array_values(array_filter([$y - 1, $y], fn (int $a) => $a >= self::arrastrado() || $a === $y));
        }
        $y = (int) substr(Fechas::hoy(), 0, 4);

        return [$y, $y + 1];
    }

    /** Año elegido para $fecha: el indicado si es válido; si no se indica, el de la fecha. $que: «los AP», «las vacaciones». */
    public static function para(string $fecha, ?int $anio, string $que): int
    {
        $y = (int) substr($fecha, 0, 4);
        if ($anio === null || $anio === 0) {
            return $y;
        }
        if (! in_array($anio, self::posibles($fecha), true)) {
            throw new ErrorNegocio('El año de '.$que.' tiene que ser '.implode(' o ', self::posibles($fecha)).'.');
        }

        return $anio;
    }

    /** «2026 (sin cupo en la app)», «2027 (le quedan 5)» o, sin saber de quién son los días, «2027». */
    public static function etiqueta(int $anio, ?int $quedan = null, bool $propio = false): string
    {
        if (! self::conCupo($anio)) {
            return $anio.' ('.self::SIN_CUPO.')';
        }

        return $quedan === null ? (string) $anio : $anio.' ('.self::quedan($quedan, $propio).')';
    }

    /** «te quedan 5», «le queda 1». */
    public static function quedan(int $dias, bool $propio): string
    {
        return ($propio ? 'te' : 'le').($dias === 1 ? ' queda 1' : " quedan {$dias}");
    }

    /** «4 gastados», «1 gastado». */
    public static function gastados(int $dias): string
    {
        return $dias.($dias === 1 ? ' gastado' : ' gastados');
    }

    /** Primer año del que un agente puede pedir días con cupo: el actual o, si aún no lo lleva, el primero que sí. */
    public static function primero(): int
    {
        return max((int) substr(Fechas::hoy(), 0, 4), (int) config('app.primer_anio_con_cupo', 2027));
    }

    /** El año anterior al primero con cupo (2026): de él solo cuentan los AP pendientes anotados en cada ficha. */
    public static function arrastrado(): int
    {
        return (int) config('app.primer_anio_con_cupo', 2027) - 1;
    }

    /** El año en curso o el anterior, si la app no lleva su cupo; si los dos lo llevan, null. */
    public static function anioSinCupo(): ?int
    {
        $y = (int) substr(Fechas::hoy(), 0, 4);
        $sin = self::conCupo($y) ? $y - 1 : $y;

        return self::conCupo($sin) ? null : $sin;
    }
}
