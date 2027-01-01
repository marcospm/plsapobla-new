<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AusenciaService;
use App\Services\VacacionesService;
use App\Support\AnioCupo;
use App\Support\Ausencias;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VacacionesController extends AusenciaController
{
    public function __construct(private VacacionesService $vac) {}

    /** Las vacaciones no llevan motivo: la búsqueda del listado es solo por número o nombre. */
    protected function tieneMotivo(): bool
    {
        return false;
    }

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
            'anio' => 'Año de las vacaciones', 'sinMotivo' => true, 'eliminar' => true, 'periodo' => true,
            'eligeAgente' => 'Si eliges a otro agente, las vacaciones quedan aprobadas y aplicadas al guardarlas (con las mismas reglas que si las pidiera él) y se le avisa.',
            'variosPeriodos' => 'Pon un día suelto o un tramo (desde–hasta). Si quieres más durante el año, añádelos aquí y se envían todos de una vez.',
        ];
    }

    protected function resumen(Policia $user): ?string
    {
        $anio = (int) substr(Fechas::hoy(), 0, 4);

        $quedan = fn (int $y) => "<strong>{$this->vac->diasRestantes($user, $y)}</strong> de {$this->vac->maxDiasAnuales($user, $y)}";
        $partes = AnioCupo::conCupo($anio) ? ["Cuota anual: te quedan {$quedan($anio)} días en {$anio}"] : [];
        // A final de año ya se planifican las del siguiente: se enseñan los dos saldos.
        if ((int) substr(Fechas::hoy(), 5, 2) >= 10) {
            $sig = $anio + 1;
            $partes[] = $partes ? "{$quedan($sig)} en {$sig}" : "Cuota anual: te quedan {$quedan($sig)} días en {$sig}";
        }

        $sin = AnioCupo::anioSinCupo();

        return ($partes ? implode(' · ', $partes).'. ' : '').'Se puede pedir un solo día.'.(! $sin ? '' : ($user->gestionaCuadrante()
            ? " Si gastas días de {$sin}, elige ese año al pedirlos."
            : " Si te quedan de {$sin}, habla con el administrador o un responsable del cuadrante."));
    }

    /** Con policia_id de otro agente, en su nombre (lo comprueba el servicio: admin o responsable del cuadrante). */
    protected function crear(Policia $user, array $data): object
    {
        $agenteId = (int) ($data['policia_id'] ?? 0);
        $anio = isset($data['anio']) ? (int) $data['anio'] : null;
        if ($agenteId > 0 && $agenteId !== (int) $user->id) {
            return $this->vac->crearEnNombreDe($user, $agenteId, $data['fecha_inicio'], $data['fecha_fin'], $anio);
        }

        return $this->vac->crear($user, $data['fecha_inicio'], $data['fecha_fin'], $anio);
    }

    /**
     * Varios días o tramos de una vez (periodos[n][inicio|fin|anio]): una solicitud por tramo.
     * Con un solo tramo (o con fecha_inicio/fecha_fin) va como siempre. Con policia_id de otro agente, en su nombre.
     */
    public function store(Request $request)
    {
        if (! is_array($request->input('periodos'))) {
            return parent::store($request);
        }
        $agenteId = (int) $request->input('policia_id', 0);
        try {
            $creadas = $agenteId > 0 && $agenteId !== (int) $request->user()->id
                ? $this->vac->crearEnNombreDeVarios($request->user(), $agenteId, $request->input('periodos'))
                : $this->vac->crearVarios($request->user(), $request->input('periodos'));
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }
        if (count($creadas) === 1) {
            $s = $creadas[0];

            return redirect()->route('vacaciones.show', $s->id)->with('status', $s->estado === 'aprobada' ? $this->cfg()['creadaAprobada'] : $this->cfg()['creada']);
        }
        $pendientes = count(array_filter($creadas, fn ($s) => $s->estado === 'pendiente_aprobacion'));

        return redirect()->route('vacaciones.index')->with('status', count($creadas).' tramos de vacaciones enviados de una vez'
            .($pendientes ? '. Quedan pendientes de aprobación (cada tramo se aprueba por separado).' : ' y aprobados.'));
    }

    /** Además de los conflictos, el desglose de días del periodo. Quien planifica puede mirarlo para otro agente (policia_id). */
    public function turnos(Request $request, Ausencias $ausencias)
    {
        $ini = (string) $request->query('fecha', '');
        $fin = (string) $request->query('hasta', $ini);
        $pid = (int) $request->user()->id;
        if ((int) $request->query('policia_id') > 0 && VacacionesService::puedePlanificar($request->user())) {
            $pid = (int) $request->query('policia_id');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini)) {
            return response()->json(['turnos' => [], 'dia' => '', 'conflictos' => [], 'periodo' => null]);
        }
        $fin = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin) && $fin >= $ini ? $fin : $ini;
        if (! Fechas::anioPosible($ini) || ! Fechas::anioPosible($fin)) {
            return response()->json(['turnos' => [], 'dia' => '', 'conflictos' => [], 'periodo' => ['ok' => false, 'lineas' => [], 'servicios' => 0, 'mensaje' => Fechas::REVISA_ANIO]]);
        }

        $anios = $this->aniosPara($request, $pid, $ini);
        $periodo = $this->vac->describirPeriodo($pid, $ini, $fin);
        if (! $anios && $periodo['ok']) {
            $periodo = ['ok' => false, 'mensaje' => VacacionesService::avisoSoloGestion((int) substr($ini, 0, 4))] + $periodo;
        }

        return response()->json([
            'dia' => Fechas::conDia($ini),
            'turnos' => [],
            'conflictos' => [...self::conflictosPara($request, $pid, $ausencias->conflictos('vacaciones', $pid, $ini, $fin, $this->excluirAlEditar($request))),
                ...array_filter([$ausencias->avisoSantAntoni('vacaciones', $ini, $fin)])],
            'periodo' => $periodo,
            'anios' => $anios,
            'saldos' => $this->saldosPara($request, $pid, $ini),
        ]);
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
            return redirect()->route('vacaciones.show', $id)->withErrors(['solicitud' => 'Solo se pueden editar unas vacaciones pendientes. Las ya resueltas no se editan: cancélalas (con el motivo) y pídelas de nuevo con las fechas buenas.']);
        }

        return view('ausencias.nueva', ['cfg' => ['nueva' => 'Editar vacaciones'] + $this->cfg(), 'hoy' => Fechas::hoy(), 's' => $s]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d'],
            'anio' => ['nullable', 'integer'],
        ]);
        try {
            $this->vac->editar($request->user(), $id, $data['fecha_inicio'], $data['fecha_fin'], anio: isset($data['anio']) ? (int) $data['anio'] : null);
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
            'aprobadas' => VacacionesService::disfrutadasEn($anio)->where('estado', 'aprobada')->count(),
            'agentes' => Policia::query()
                ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
                ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
                ->sinCuentaAdmin()
                ->get()->sortBy(fn ($p) => [is_numeric($p->numero_interno) ? (int) $p->numero_interno : PHP_INT_MAX, (string) $p->nombre])->values(),
            'hoy' => Fechas::hoy(),
        ]);
    }

    /**
     * El admin o un responsable del cuadrante introduce uno o varios días o tramos de un agente (periodos[n][inicio|fin],
     * o fecha_inicio/fecha_fin). Avisar al agente es opcional (avisar=1); sin marcarlo, no se le avisa.
     */
    public function planificacionStore(Request $request)
    {
        $varios = is_array($request->input('periodos'));
        $data = $request->validate([
            'policia_id' => ['required', 'integer'],
            'fecha_inicio' => [$varios ? 'nullable' : 'required', 'date_format:Y-m-d'],
            'fecha_fin' => [$varios ? 'nullable' : 'required', 'date_format:Y-m-d'],
            'periodos' => ['nullable', 'array', 'max:'.VacacionesService::MAX_PERIODOS],
        ], ['policia_id.required' => 'Elige el agente.', 'periodos.max' => 'Como máximo '.VacacionesService::MAX_PERIODOS.' días o tramos de una vez.']);
        $periodos = $varios ? $request->input('periodos') : [['inicio' => $data['fecha_inicio'], 'fin' => $data['fecha_fin']]];
        // Sin el campo (envíos antiguos) se avisa como siempre; desde el formulario, solo si se marca.
        $avisar = $request->has('avisar_enviado') ? $request->boolean('avisar') : true;
        try {
            $creadas = $this->vac->crearEnNombreDeVarios($request->user(), (int) $data['policia_id'], $periodos, $avisar);
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }
        $s = $creadas[0];
        $n = count($creadas);
        $que = $n === 1 ? 'Vacaciones introducidas' : "{$n} tramos de vacaciones introducidos";
        $mensaje = $s->estado === 'aprobada'
            ? $que.', aprobados y aplicados en el cuadrante. '.($avisar ? 'Se ha avisado al agente.' : 'No se ha avisado al agente: díselo tú.')
            : $que.'. Quedan pendientes: como son tuyas, apruébalas tú mismo cuando quieras.';

        return redirect()->route('vacaciones.planificacion', ['anio' => substr($s->fecha_inicio, 0, 4)])
            ->with('status', $n === 1 && $s->estado === 'aprobada' ? str_replace(', aprobados y aplicados', ', aprobadas y aplicadas', $mensaje) : $mensaje)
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
        $volver = redirect()->route('vacaciones.planificacion', ['anio' => substr($s->fecha_inicio, 0, 4), 'comprobar' => 1]);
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
