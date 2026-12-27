<?php

namespace App\Http\Controllers;

use App\Services\AvisosAemetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Avisos de AEMET de Inicio: ver los detalles en su web y marcarlos como leídos. */
class AvisoAemetController extends Controller
{
    /** A donde lleva la notificación: los avisos de la zona en la web de AEMET. */
    public function ver(): RedirectResponse
    {
        return redirect()->away(AvisosAemetService::WEB);
    }

    public function leido(Request $request, AvisosAemetService $svc, int $id): RedirectResponse
    {
        $svc->marcarLeido($request->user(), $id);

        return redirect()->route('dashboard')->with('status', 'Aviso de AEMET marcado como leído.');
    }
}
