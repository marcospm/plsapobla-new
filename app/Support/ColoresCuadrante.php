<?php

namespace App\Support;

use App\Models\Policia;
use Illuminate\Support\Facades\DB;

/**
 * Colores del cuadrante de cada agente: elige el fondo de cada elemento de la leyenda (día, tarde, libre…) y la app
 * pinta con él su cuadrante, el general y el de Inicio. Solo lo ve él. Sin elegir, los colores de siempre (app.css).
 * El texto (oscuro o blanco, según el fondo) y el borde (el fondo oscurecido) se calculan para que se lea bien.
 */
class ColoresCuadrante
{
    /** Clave => [variable CSS (--cuad-{var}-bg), nombre, color de siempre]. */
    public const ELEMENTOS = [
        'dia' => ['manana', 'Día', '#fde68a'],
        'tarde' => ['noche', 'Tarde', '#93c5fd'],
        'extra' => ['extra', 'Extra', '#f87171'],
        'libre' => ['libre', 'Libre', '#d9f99d'],
        'vacaciones' => ['vacaciones', 'Vacaciones', '#d946ef'],
        'ap' => ['ap', 'Asuntos propios', '#c4b5fd'],
        'compensacion' => ['compensacion', 'Compensación', '#5eead4'],
        'baja' => ['baja', 'Baja', '#fda4af'],
        'permiso' => ['permiso', 'Permiso', '#fb923c'],
        'tutor' => ['tutor', 'Policía tutor', '#15803d'],
    ];

    /** ¿Sale «Policía tutor» en la leyenda? Si el agente es policía tutor o hay días de tutor registrados. */
    public static function hayTutor(?Policia $p): bool
    {
        return ($p && in_array('ROLE_POLICIA_TUTOR', $p->roles(), true)) || DB::table('app_policia_tutor')->exists();
    }

    /**
     * Colores elegidos por el agente (solo los válidos y distintos del de siempre).
     *
     * @return array<string, string>
     */
    public static function elegidos(?Policia $p): array
    {
        $guardados = json_decode((string) ($p?->colores_cuadrante ?? ''), true);
        if (! is_array($guardados)) {
            return [];
        }
        $out = [];
        foreach (self::ELEMENTOS as $clave => [, , $defecto]) {
            $color = self::normalizar($guardados[$clave] ?? null);
            if ($color !== null && $color !== $defecto) {
                $out[$clave] = $color;
            }
        }

        return $out;
    }

    /** Color que ve el agente para un elemento. */
    public static function color(?Policia $p, string $clave): string
    {
        return self::elegidos($p)[$clave] ?? self::ELEMENTOS[$clave][2];
    }

    /** «#RGB» o «#rrggbb» en minúsculas de 6 cifras; null si no es un color. */
    public static function normalizar(mixed $color): ?string
    {
        $c = strtolower(trim((string) $color));
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $c, $m)) {
            return "#{$m[1]}{$m[1]}{$m[2]}{$m[2]}{$m[3]}{$m[3]}";
        }

        return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : null;
    }

    /** Guarda un color (null = volver al de siempre) y devuelve los elegidos. */
    public static function guardar(Policia $p, string $clave, ?string $color): array
    {
        $elegidos = self::elegidos($p);
        $color = self::normalizar($color);
        if ($color === null || $color === self::ELEMENTOS[$clave][2]) {
            unset($elegidos[$clave]);
        } else {
            $elegidos[$clave] = $color;
        }
        $p->forceFill(['colores_cuadrante' => $elegidos ? json_encode($elegidos) : null])->save();

        return $elegidos;
    }

    /** Reglas CSS con los colores del agente (vacío si usa los de siempre). */
    public static function css(?Policia $p): string
    {
        $reglas = '';
        foreach (self::elegidos($p) as $clave => $fondo) {
            $var = self::ELEMENTOS[$clave][0];
            $reglas .= "--cuad-{$var}-bg:{$fondo};--cuad-{$var}-text:".self::texto($fondo).";--cuad-{$var}-border:".self::oscurecer($fondo, 0.3).';';
        }

        return $reglas === '' ? '' : ":root{{$reglas}}";
    }

    /** Texto oscuro sobre fondos claros y blanco sobre los oscuros. */
    public static function texto(string $fondo): string
    {
        [$r, $g, $b] = self::rgb($fondo);
        $lineal = fn (int $c) => ($v = $c / 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        $luz = 0.2126 * $lineal($r) + 0.7152 * $lineal($g) + 0.0722 * $lineal($b);

        return $luz > 0.18 ? '#111111' : '#ffffff';
    }

    private static function oscurecer(string $fondo, float $cuanto): string
    {
        return '#'.implode('', array_map(fn (int $c) => sprintf('%02x', (int) round($c * (1 - $cuanto))), self::rgb($fondo)));
    }

    /** @return array{0: int, 1: int, 2: int} */
    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }
}
