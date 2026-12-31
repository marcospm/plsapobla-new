<?php

namespace App\Http\Middleware;

use App\Support\AvisoPendiente;
use App\Support\RegistroAcciones;
use App\Support\Reglas;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Cierra la sesión si pasan más horas de las fijadas en Configuraciones sin una petición (23 por defecto). */
class Inactividad
{
    public const CLAVE = 'ultimo_uso';

    public static function horas(): int
    {
        return app(Reglas::class)->horasInactividad();
    }

    public static function mensaje(): string
    {
        $h = self::horas();

        return 'La sesión ha expirado por inactividad (más de '.$h.' '.($h === 1 ? 'hora' : 'horas').' sin uso).';
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $ultimo = (int) $request->session()->get(self::CLAVE, 0);
        if ($ultimo > 0 && (time() - $ultimo) > self::horas() * 3600) {
            RegistroAcciones::sesionCerrada($request, $user, self::mensaje());
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => self::mensaje()], 401);
            }

            AvisoPendiente::recordar($request);
            // Al volver a entrar se abre lo que se quería ver (p. ej. un aviso tocado en el móvil).
            $login = $request->isMethod('GET') ? redirect()->guest(route('login')) : redirect()->route('login');

            return $login->withErrors(['username' => self::mensaje()]);
        }

        $request->session()->put(self::CLAVE, time());

        return $next($request);
    }
}
