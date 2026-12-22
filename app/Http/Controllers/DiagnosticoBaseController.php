<?php

namespace App\Http\Controllers;

use App\Services\DiagnosticoBaseService;
use Illuminate\Http\Response;

/** Tiempos de conexión y consulta con MySQL. Solo admin (la ruta lleva rol:admin). */
class DiagnosticoBaseController extends Controller
{
    public function __invoke(DiagnosticoBaseService $diagnostico): Response
    {
        return response()->view('diagnostico-base', ['filas' => $diagnostico->medir()])->header('Cache-Control', 'no-store');
    }
}
