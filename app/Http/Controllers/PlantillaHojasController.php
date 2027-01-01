<?php

namespace App\Http\Controllers;

use App\Services\HojaServicioService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Partes de servicio en blanco para imprimir, mientras no se rellenen en la app. Solo admin (la ruta lleva rol:admin) y
 * aunque las hojas de servicio estén desactivadas.
 */
class PlantillaHojasController extends Controller
{
    public function __construct(private HojaServicioService $hojas) {}

    public function index(Request $request): View
    {
        [$desde, $hasta, $aviso] = HojaServicioService::rangoPedido($request->query('desde'), $request->query('hasta'));

        return view('hojas-servicio.plantilla', ['desde' => $desde, 'hasta' => $hasta, 'aviso' => $aviso, 'turnos' => $this->hojas->turnosEntre($desde, $hasta)]);
    }

    public function imprimir(Request $request): View
    {
        $partes = $this->hojas->partesEnBlanco(array_slice(array_filter((array) $request->query('turnos', []), 'is_string'), 0, HojaServicioService::MAX_DIAS_PLAN * 2));
        if (! $partes) {
            throw new ErrorNegocio('Marca al menos un turno para imprimir.');
        }
        usort($partes, fn (array $a, array $b) => [$a['fecha'], $a['turno']] <=> [$b['fecha'], $b['turno']]);

        return view('hojas-servicio.plantilla-imprimir', ['partes' => $partes, 'hoy' => Fechas::hoy()]);
    }
}
