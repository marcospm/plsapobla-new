<?php

namespace App\Http\Middleware;

use App\Services\HojaHorasExtraService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las pantallas de la hoja de horas extra solo se abren si está encendida en Configuraciones → Complementos. Apagada, tampoco
 * las abre el administrador: la hoja se rellena en papel. Lo guardado no se toca.
 */
class HojaHorasExtraActiva
{
    public const MENSAJE = 'La hoja de horas extra no se rellena en la app: se hace en papel, como siempre.';

    public function handle(Request $request, Closure $next): Response
    {
        if (HojaHorasExtraService::activa()) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            abort(403, self::MENSAJE);
        }

        return redirect()->route('dashboard')->withErrors(['hoja' => self::MENSAJE]);
    }
}
