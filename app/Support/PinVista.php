<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * PIN de las consultas sin sesión (PIN_VISTA): el cuadrante (/vista) y las farmacias de guardia (/farmacias). Es el
 * mismo para las dos: al ponerlo en una, el dispositivo ya tiene abierta la otra.
 */
class PinVista
{
    /** Horas que se recuerda el PIN desde que se pone. */
    public const HORAS = 12;

    /** Cookie que recuerda el PIN en el dispositivo: «hasta cuándo|huella». */
    private const COOKIE = 'vista_pin';

    /** Huella del PIN actual: si se cambia PIN_VISTA, los dispositivos lo vuelven a pedir. */
    private static function huella(): string
    {
        return hash_hmac('sha256', (string) config('cuadrante.pin_vista'), (string) config('app.key'));
    }

    /** Sin PIN configurado o con sesión iniciada se entra; si no, el dispositivo tiene que haber puesto el PIN. */
    public static function desbloqueado(Request $request): bool
    {
        if ((string) config('cuadrante.pin_vista') === '' || $request->user()) {
            return true;
        }

        // La hora va en la cookie (cifrada): las guardadas antes de que caducara no la llevan y ya no valen.
        [$hasta, $huella] = array_pad(explode('|', (string) $request->cookie(self::COOKIE, ''), 2), 2, '');

        return (int) $hasta > now()->timestamp && hash_equals(self::huella(), $huella);
    }

    /** Comprueba el PIN enviado, lo recuerda en este dispositivo durante HORAS y vuelve a $destino. */
    public static function comprobar(Request $request, string $destino): RedirectResponse
    {
        $pin = trim((string) $request->input('pin', ''));
        $correcto = (string) config('cuadrante.pin_vista');
        if ($correcto === '') {
            return redirect($destino);
        }
        if ($pin === '' || ! hash_equals($correcto, $pin)) {
            return redirect($destino)->withErrors(['pin' => 'PIN incorrecto.']);
        }

        return redirect($destino)->withCookie(cookie(self::COOKIE,
            now()->addHours(self::HORAS)->timestamp.'|'.self::huella(), 60 * self::HORAS));
    }
}
