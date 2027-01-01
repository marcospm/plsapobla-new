<?php

namespace App\Http\Controllers;

use App\Services\CopiaBaseService;
use App\Support\ErrorNegocio;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

/** Copias de la base de datos en Google Drive: las últimas y hacer una ahora. Solo admin (la ruta lleva rol:admin). */
class CopiaBaseController extends Controller
{
    public function index(CopiaBaseService $copias): View
    {
        return view('copias-base', ['copias' => $copias->ultimas(), 'faltan' => CopiaBaseService::faltan()]);
    }

    public function hacer(CopiaBaseService $copias): RedirectResponse
    {
        if (PHP_SAPI !== 'cli') {
            set_time_limit(300);
        }
        try {
            $c = $copias->hacer();
        } catch (Throwable $e) {
            report($e);
            throw new ErrorNegocio('No se ha podido hacer la copia. '.CopiaBaseService::motivo($e));
        }

        return redirect()->route('copias-base')->with('status', "Copia guardada en Google Drive: {$c['archivo']}.".($c['detalle'] === null ? '' : ' El cuadrante en PDF no se ha podido guardar: '.$c['detalle']));
    }
}
