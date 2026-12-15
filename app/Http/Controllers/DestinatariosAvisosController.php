<?php

namespace App\Http\Controllers;

use App\Support\DestinatariosAvisos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** El administrador elige quién recibe los avisos para aprobar de cada apartado (app y Telegram). */
class DestinatariosAvisosController extends Controller
{
    public function guardar(Request $request, string $apartado): RedirectResponse
    {
        abort_unless(isset(DestinatariosAvisos::APARTADOS[$apartado]), 404);
        $d = $request->validate(['app' => ['nullable', 'array'], 'app.*' => ['integer'], 'telegram' => ['nullable', 'array'], 'telegram.*' => ['integer']]);
        DestinatariosAvisos::guardar($request->user(), $apartado, ['app' => $d['app'] ?? [], 'telegram' => $d['telegram'] ?? []]);

        return redirect()->to(route(DestinatariosAvisos::APARTADOS[$apartado][1]).'#destinatarios-avisos')
            ->with('status', 'Guardado quién recibe los avisos para aprobar.')->with('destinatarios_guardados', $apartado);
    }
}
