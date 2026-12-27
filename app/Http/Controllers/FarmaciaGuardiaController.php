<?php

namespace App\Http\Controllers;

use App\Services\FarmaciasGuardiaService;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Farmacias de guardia: al entrar, las de hoy en el municipio de Configuraciones; se puede cambiar el día y el municipio. */
class FarmaciaGuardiaController extends Controller
{
    public function index(Request $request, FarmaciasGuardiaService $svc, Reglas $reglas): View
    {
        $hoy = Fechas::hoy();
        $fecha = $request->string('fecha')->toString();
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $fecha = $hoy;
        }
        $municipio = $request->string('municipio')->toString();
        if (! FarmaciasGuardiaService::municipioValido($municipio)) {
            $municipio = $reglas->municipioFarmacias();
        }

        return view('farmacias-guardia', [
            'fecha' => $fecha, 'hoy' => $hoy, 'municipio' => $municipio,
            'servicios' => $svc->delDia($municipio, $fecha),
            'ahora' => $fecha === $hoy ? $svc->ahora($municipio) : [],
            'enlace' => FarmaciasGuardiaService::enlace($municipio, $fecha),
        ]);
    }
}
