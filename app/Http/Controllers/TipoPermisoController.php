<?php

namespace App\Http\Controllers;

use App\Services\TipoPermisoService;
use App\Support\ErrorNegocio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tipos de permiso: los gestionan el administrador y los responsables del cuadrante (lo comprueba el servicio). */
class TipoPermisoController extends Controller
{
    public function __construct(private TipoPermisoService $tipos) {}

    public function index(Request $request): View
    {
        abort_unless(TipoPermisoService::puedeGestionar($request->user()), 403);

        return view('permisos.tipos', ['tipos' => $this->tipos->todos()]);
    }

    public function guardar(Request $request, ?int $id = null): RedirectResponse
    {
        $d = $request->validate(['nombre' => ['required', 'string', 'max:120']], ['nombre.required' => 'Indica el nombre del tipo de permiso.']);
        try {
            $this->tipos->guardar($request->user(), $id, $d['nombre']);
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['tipo' => $e->getMessage()]);
        }

        return redirect()->route('permisos.tipos')->with('status', $id ? 'Nombre cambiado.' : 'Tipo de permiso creado.');
    }

    public function eliminar(Request $request, int $id): RedirectResponse
    {
        try {
            $this->tipos->eliminar($request->user(), $id);
        } catch (ErrorNegocio $e) {
            return back()->withErrors(['tipo' => $e->getMessage()]);
        }

        return redirect()->route('permisos.tipos')->with('status', 'Tipo de permiso eliminado.');
    }
}
