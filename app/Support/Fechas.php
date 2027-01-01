<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

class Fechas
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    public const REVISA_ANIO = 'Revisa el año de la fecha.';

    /**
     * ¿El año de la fecha Y-m-d puede ser de verdad? Al escribir «2027» en un campo de fecha, el navegador pasa por los años
     * 0002, 0020 y 0202, que no hay que buscar en el cuadrante.
     */
    public static function anioPosible(string $iso): bool
    {
        $anio = (int) substr($iso, 0, 4);

        return $anio >= 2000 && $anio <= 2100;
    }

    /** Sin strtotime(): en un servidor de 32 bits falla con años anteriores a 1901 o posteriores a 2038. */
    private static function leer(string $iso): ?DateTimeImmutable
    {
        try {
            return new DateTimeImmutable(substr($iso, 0, 10));
        } catch (\Exception) {
            return null;
        }
    }

    public static function tz(): DateTimeZone
    {
        return new DateTimeZone(config('cuadrante.timezone', 'Europe/Madrid'));
    }

    public static function hoy(): string
    {
        return (new DateTimeImmutable('now', self::tz()))->format('Y-m-d');
    }

    /** 04/03/2027 */
    public static function corta(?string $iso): string
    {
        if (! $iso) {
            return '';
        }

        return self::leer($iso)?->format('d/m/Y') ?? $iso;
    }

    /** jueves 04/03/2027 */
    public static function conDia(?string $iso): string
    {
        if (! $iso) {
            return '';
        }
        $t = self::leer($iso);

        return $t ? self::DIAS[(int) $t->format('w')].' '.$t->format('d/m/Y') : $iso;
    }

    /** 0 = domingo … 6 = sábado */
    public static function diaSemana(string $iso): int
    {
        return (int) self::leer($iso)?->format('w');
    }

    /** Como inicioTurno(), pero null si el turno no tiene hora (un extra guardado sin su horario). */
    public static function inicioTurnoONull(string $fecha, ?string $turno): ?DateTimeImmutable
    {
        try {
            return self::inicioTurno($fecha, $turno);
        } catch (ErrorNegocio) {
            return null;
        }
    }

    /** Inicio real del turno (día 06:00, noche 18:00, extra@HH:MM-HH:MM) en hora local. */
    public static function inicioTurno(string $fecha, ?string $turno): DateTimeImmutable
    {
        $n = CuadranteMensual::normalizar($turno);
        if ($n === 'extra') {
            if (! preg_match('/^extra@(\d{2}:\d{2})-/', (string) $turno, $m)) {
                throw new ErrorNegocio('Turno extra sin hora de inicio.');
            }
            $hora = $m[1];
        } elseif ($h = CuadranteMensual::horario($turno)) {
            $hora = $h[0]; // día o tarde con horario a medida (ajuste manual)
        } else {
            $hora = $n === 'noche' ? '18:00' : '06:00';
        }

        return new DateTimeImmutable(substr($fecha, 0, 10).' '.$hora, self::tz());
    }

    /** Un instante guardado en la base (en UTC), en la hora de aquí. */
    public static function deBd(string $utc): DateTimeImmutable
    {
        return (new DateTimeImmutable($utc))->setTimezone(self::tz());
    }

    public static function fechaHora(DateTimeImmutable $d): string
    {
        return $d->format('d/m/Y, H:i:s');
    }
}
