<?php

namespace App\Http\Controllers;

use App\Services\CalendarioExternoService;
use App\Services\CuadranteEnCalendarioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

    /** Crea el enlace privado para ver «Mi cuadrante» en Google Calendar o en el iPhone. */
    public function propioCrear(Request $request): RedirectResponse
    {
        abort_unless(CalendarioExternoService::activo(), 404);
        CuadranteEnCalendarioService::crear((int) $request->user()->id);

        return $this->volver('mi-propio')->with('status', 'Enlace creado. Sigue los pasos de Google Calendar o del iPhone.');
    }

    public function propioBorrar(Request $request): RedirectResponse
    {
        CuadranteEnCalendarioService::borrar((int) $request->user()->id);

        return $this->volver('mi-propio')->with('status', 'Enlace borrado: tu cuadrante deja de actualizarse en los calendarios donde lo hayas puesto. Quítalo también allí.');
    }

    /** El calendario que leen Google y Apple, sin sesión: solo con el enlace del agente. */
    public function propio(string $token, CuadranteEnCalendarioService $cuadrante): Response
    {
        $agente = CuadranteEnCalendarioService::agenteDe($token) ?? abort(404);

        return response($cuadrante->ics($agente), 200, ['Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="mi-cuadrante.ics"', 'Cache-Control' => 'no-store, no-cache, must-revalidate', 'X-Robots-Tag' => 'noindex']);
    }

    private function volver(?string $apartado = null): RedirectResponse
    {
        $pagina = redirect()->route('cuadrante', ['mine' => 1, 'google' => 1]);

        return $apartado ? $pagina->withFragment($apartado) : $pagina;
    }
}
