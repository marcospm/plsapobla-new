<?php

namespace App\Http\Controllers;

use App\Services\CalendarioExternoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Complemento «Mis calendarios» (Google y Apple) de «Mi cuadrante»: conectar, actualizar y desconectar los calendarios del agente.
 * Solo si está encendido en Configuraciones (si no, 404).
 */
class CalendarioExternoController extends Controller
{
    public function store(Request $request, CalendarioExternoService $calendarios): RedirectResponse
    {
        abort_unless(CalendarioExternoService::activo(), 404);
        $d = $request->validate([
            'calendario_url' => ['required', 'string', 'max:500'],
            'calendario_nombre' => ['nullable', 'string', 'max:60'],
        ], ['calendario_url.required' => 'Pega el enlace de tu calendario.', 'calendario_url.max' => 'Esa dirección es demasiado larga.']);
        try {
            $n = $calendarios->conectar((int) $request->user()->id, (string) ($d['calendario_nombre'] ?? ''), $d['calendario_url']);
        } catch (RuntimeException $e) {
            return $this->volver()->withErrors(['calendario_url' => $e->getMessage()])->withInput($request->only('calendario_nombre'));
        }

        return $this->volver()->with('status', "Conectado: {$n} ".($n === 1 ? 'evento' : 'eventos').' entre hace dos meses y dentro de un año.');
    }

    /** «Actualizar ahora»: vuelve a leer todos sus calendarios. */
    public function actualizar(Request $request, CalendarioExternoService $calendarios): RedirectResponse
    {
        abort_unless(CalendarioExternoService::activo(), 404);
        $calendarios->actualizarSiToca((int) $request->user()->id, true);

        return $this->volver()->with('status', 'Calendarios actualizados.');
    }

    /** Lo pide «Mi cuadrante» ya abierto si la copia tiene más de media hora: así el agente no espera a Google ni a Apple. */
    public function renovar(Request $request, CalendarioExternoService $calendarios): JsonResponse
    {
        abort_unless(CalendarioExternoService::activo(), 404);

        return response()->json(['cambios' => $calendarios->actualizarSiToca((int) $request->user()->id)]);
    }

    /** Desconectar: borra la dirección y la copia de los eventos. */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $borrados = DB::table(CalendarioExternoService::TABLA)->where('id', $id)->where('policia_id', (int) $request->user()->id)->delete();
        abort_unless($borrados > 0, 404);

        return $this->volver()->with('status', 'Calendario desconectado: sus eventos ya no salen en tu cuadrante.');
    }

    private function volver(): RedirectResponse
    {
        return redirect()->route('cuadrante', ['mine' => 1, 'google' => 1]);
    }
}
