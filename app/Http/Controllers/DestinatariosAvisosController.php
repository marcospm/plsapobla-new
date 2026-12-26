<?php

namespace App\Http\Controllers;

use App\Support\DestinatariosAvisos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** El administrador elige quién recibe los avisos para aprobar de cada apartado. */
class DestinatariosAvisosController extends Controller
{
    public function guardar(Request $request, string $apartado): RedirectResponse
    {
        abort_unless(isset(DestinatariosAvisos::APARTADOS[$apartado]), 404);
        $d = $request->validate(['app' => ['nullable', 'array'], 'app.*' => ['integer']]);
        DestinatariosAvisos::guardar($request->user(), $apartado, ['app' => $d['app'] ?? []]);

        return redirect()->to(route(DestinatariosAvisos::APARTADOS[$apartado][1]).'#destinatarios-avisos')
            ->with('status', 'Guardado quién recibe los avisos para aprobar.')->with('destinatarios_guardados', $apartado);
    }
}
