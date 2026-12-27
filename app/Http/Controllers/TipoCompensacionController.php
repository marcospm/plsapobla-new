<?php

namespace App\Http\Controllers;

use App\Services\TipoCompensacionService;
use App\Support\ErrorNegocio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tipos de compensación: los gestionan el administrador y los responsables del cuadrante (lo comprueba el servicio). */
class TipoCompensacionController extends Controller
{
    public function __construct(private TipoCompensacionService $tipos) {}

    public function index(Request $request): View
    {
        abort_unless(TipoCompensacionService::puedeGestionar($request->user()), 403);

        return view('compensacion.tipos', ['tipos' => $this->tipos->todos()]);
    }

    public function guardar(Request $request, ?int $id = null): RedirectResponse
    {
        $d = $request->validate(['nombre' => ['required', 'string', 'max:120']], ['nombre.required' => 'Indica el nombre del tipo de compensación.']);
        try {
            $this->tipos->guardar($request->user(), $id, $d['nombre']);
        } catch (ErrorNegocio $e) {
            // Al renombrar no se devuelve lo escrito: saldría en «Nuevo tipo».
            return ($id ? back() : back()->withInput())->withErrors(['tipo' => $e->getMessage()]);
        }

        return redirect()->route('compensacion.tipos')->with('status', $id ? 'Nombre cambiado.' : 'Tipo de compensación creado.');
    }

    public function eliminar(Request $request, int $id): RedirectResponse
    {
        try {
            $this->tipos->eliminar($request->user(), $id);
        } catch (ErrorNegocio $e) {
            return back()->withErrors(['tipo' => $e->getMessage()]);
        }

        return redirect()->route('compensacion.tipos')->with('status', 'Tipo de compensación eliminado.');
    }
}
