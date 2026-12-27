<?php

namespace App\Http\Controllers;

use App\Services\AvisosAemetService;
use Illuminate\Http\RedirectResponse;

/** A donde lleva la notificación de un aviso de AEMET: los de la zona de sa Pobla en su web. */
class AvisoAemetController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        return redirect()->away(AvisosAemetService::WEB);
    }
}
