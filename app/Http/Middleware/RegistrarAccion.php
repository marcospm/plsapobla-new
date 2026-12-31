<?php

namespace App\Http\Middleware;

use App\Support\AccionesAuditoria;
use App\Support\RegistroAcciones;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Guarda en Auditoría cada acción de los agentes, salga bien o se rechace. */
class RegistrarAccion
{
    public function handle(Request $request, Closure $next): Response
    {
        $clave = AccionesAuditoria::clave($request);
        if ($clave === null) {
            return $next($request);
        }
        $registro = RegistroAcciones::empezar($request, $clave);
        $respuesta = $next($request);
        $registro?->terminar($request, $respuesta);

        return $respuesta;
    }
}
