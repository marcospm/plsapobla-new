<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AusenciaService;
use App\Services\VacacionesService;
use App\Support\Ausencias;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class VacacionesController extends AusenciaController
{
    public function __construct(private VacacionesService $vac) {}

    protected function servicio(): AusenciaService
    {
        return $this->vac;
    }

    protected function cfg(): array
    {
        return [
            'ruta' => 'vacaciones', 'modo' => 'rango', 'clave' => 'vacaciones', 'excluir' => 'vacacionesId',
            'titulo' => 'Vacaciones', 'corto' => 'Vacaciones', 'nueva' => 'Solicitar vacaciones',
            'flujoAprobacion' => true,
            'boton' => 'Pedir vacaciones', 'aplicada' => 'Si se aprueba, los servicios del periodo se marcan como vacaciones',
            'creada' => 'Solicitud de vacaciones enviada. Queda pendiente de aprobación.', 'creadaAprobada' => 'Vacaciones creadas y aprobadas.',
            'aprobada' => 'Vacaciones aprobadas y aplicadas.', 'confirmarAprobar' => '¿Aprobar estas vacaciones? Se aplicarán en el cuadrante.',
            'confirmarCancelarAprobada' => '¿Cancelar las vacaciones aprobadas? Se restaurarán los turnos de trabajo.',
            'sinMotivo' => true, 'eliminar' => true, 'periodo' => true,
        ];
    }

    protected function resumen(Policia $user): ?string
    {
        $anio = (int) substr(Fechas::hoy(), 0, 4);

        $txt = "Cuota anual: te quedan <strong>{$this->vac->diasRestantes($user, $anio)}</strong> de {$this->vac->maxDiasAnuales($user, $anio)} días en {$anio}";
        // A final de año ya se planifican las del siguiente: se enseñan los dos saldos.
        if ((int) substr(Fechas::hoy(), 5, 2) >= 10) {
            $sig = $anio + 1;
            $txt .= " · <strong>{$this->vac->diasRestantes($user, $sig)}</strong> de {$this->vac->maxDiasAnuales($user, $sig)} en {$sig}";
        }

        return $txt.'. Se puede pedir un solo día.';
    }

    protected function crear(Policia $user, array $data): object
    {
        return $this->vac->crear($user, $data['fecha_inicio'], $data['fecha_fin']);
    }

    /** Además de los conflictos, el desglose de días del periodo. */
    public function turnos(Request $request, Ausencias $ausencias)
    {
        $res = parent::turnos($request, $ausencias)->getData(true);
        $ini = (string) $request->query('fecha', '');
        $fin = (string) $request->query('hasta', $ini);
        $res['periodo'] = preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini)
            ? $this->vac->describirPeriodo((int) $request->user()->id, $ini, $fin)
            : null;

        return response()->json($res);
    }

    public function show(Request $request, int $id, Ausencias $ausencias)
    {
        $vista = parent::show($request, $id, $ausencias);
        if ($vista instanceof View && ($s = $this->vac->find($id))) {
            $vista->with('prioridad', $this->vac->prioridad($s));
        }

        return $vista;
    }

    public function edit(Request $request, int $id)
    {
        $s = $this->vac->find($id) ?? abort(404);
        if (! $this->vac->puedeEditar($s, $request->user())) {
            return redirect()->route('vacaciones.show', $id)->withErrors(['solicitud' => 'Las vacaciones aprobadas no se editan: cancélalas (con el motivo) y créalas de nuevo con las fechas buenas.']);
        }

        return view('ausencias.nueva', ['cfg' => ['nueva' => 'Editar vacaciones'] + $this->cfg(), 'hoy' => Fechas::hoy(), 's' => $s]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d'],
        ]);
        try {
            $this->vac->editar($request->user(), $id, $data['fecha_inicio'], $data['fecha_fin']);
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route('vacaciones.show', $id)->with('status', 'Solicitud actualizada.');
    }

    /**
     * Planificación: el admin o un responsable del cuadrante introduce las vacaciones de todos,
     * las comprueba contra las reglas por orden de prioridad y las resuelve una a una.
     */
    public function planificacion(Request $request)
    {
        $user = $request->user();
        if (! VacacionesService::puedePlanificar($user)) {
            return redirect()->route('vacaciones.index')->withErrors(['solicitud' => 'Solo el administrador o un responsable del cuadrante puede planificar las vacaciones de todos.']);
        }
        $anio = (int) $request->query('anio', VacacionesService::anioPlanificacion());
        $anio = $anio >= 2000 && $anio <= 2100 ? $anio : VacacionesService::anioPlanificacion();
        $comprobar = $request->boolean('comprobar');

        return view('vacaciones.planificacion', [
            'anio' => $anio,
            'comprobar' => $comprobar,
            'filas' => $this->vac->planificar($anio, $comprobar),
            'aprobadas' => DB::table(VacacionesService::TABLA)->where('anio', $anio)->where('estado', 'aprobada')->count(),
            'agentes' => Policia::query()
                ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
                ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
                ->whereRaw("lower(coalesce(username,'')) <> 'admin'")
                ->get()->sortBy(fn ($p) => [is_numeric($p->numero_interno) ? (int) $p->numero_interno : PHP_INT_MAX, (string) $p->nombre])->values(),
            'hoy' => Fechas::hoy(),
        ]);
    }

    public function planificacionStore(Request $request)
    {
        $data = $request->validate([
            'policia_id' => ['required', 'integer'],
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d'],
        ], ['policia_id.required' => 'Elige el agente.']);
        try {
            $s = $this->vac->crearEnNombreDe($request->user(), (int) $data['policia_id'], $data['fecha_inicio'], $data['fecha_fin']);
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route('vacaciones.planificacion', ['anio' => $s->anio])
            ->with('status', $s->estado === 'aprobada' ? 'Vacaciones introducidas, aprobadas y aplicadas en el cuadrante. Se ha avisado al agente.' : 'Vacaciones introducidas. Las tuyas quedan pendientes de que las apruebe otro.')
            ->withInput($request->only('policia_id'));
    }

    public function planificacionAprobar(Request $request, int $id)
    {
        return $this->resolverPlanificacion($request, $id, fn () => $this->vac->aprobar($request->user(), $id), 'Vacaciones aprobadas y aplicadas.');
    }

    public function planificacionRechazar(Request $request, int $id)
    {
        $motivo = (string) $request->input('motivo', '');

        return $this->resolverPlanificacion($request, $id, fn () => $this->vac->rechazar($request->user(), $id, $motivo), 'Solicitud rechazada. Se ha avisado al agente para que introduzca otras fechas.');
    }

    /** Resuelve una solicitud desde la planificación y vuelve a la propuesta recalculada. */
    private function resolverPlanificacion(Request $request, int $id, callable $fn, string $ok)
    {
        $s = $this->vac->find($id) ?? abort(404);
        $volver = redirect()->route('vacaciones.planificacion', ['anio' => $s->anio, 'comprobar' => 1]);
        if (! VacacionesService::puedePlanificar($request->user())) {
            return $volver->withErrors(['solicitud' => 'Solo el administrador o un responsable del cuadrante puede planificar las vacaciones de todos.']);
        }
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['solicitud' => $e->getMessage()]);
        }

        return $volver->with('status', $ok);
    }

    public function destroy(Request $request, int $id)
    {
        try {
            $this->vac->eliminar($request->user(), $id);
        } catch (ErrorNegocio $e) {
            return redirect()->route('vacaciones.show', $id)->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route('vacaciones.index')->with('status', 'Solicitud eliminada.');
    }
}
