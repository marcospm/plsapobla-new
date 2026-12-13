<?php

namespace App\Http\Middleware;

use App\Support\Reglas;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Cierra la sesión si pasan más minutos de los fijados en Configuraciones sin una petición (5 por defecto). */
class Inactividad
{
    public const CLAVE = 'ultimo_uso';

    public static function minutos(): int
    {
        return app(Reglas::class)->minutosInactividad();
    }

    public static function mensaje(): string
    {
        $m = self::minutos();

        return 'La sesión ha expirado por inactividad (más de '.$m.' '.($m === 1 ? 'minuto' : 'minutos').' sin uso).';
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $ultimo = (int) $request->session()->get(self::CLAVE, 0);
        if ($ultimo > 0 && (time() - $ultimo) > self::minutos() * 60) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => self::mensaje()], 401);
            }

            return redirect()->route('login')->withErrors(['username' => self::mensaje()]);
        }

        $request->session()->put(self::CLAVE, time());

        return $next($request);
    }
}
