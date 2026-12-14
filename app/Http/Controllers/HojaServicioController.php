<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\HojaServicioService;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HojaServicioController extends Controller
{
    public function __construct(private HojaServicioService $svc) {}

    public function index(Request $request)
    {
        $q = DB::table(HojaServicioService::TABLA)->orderByDesc('fecha')->orderByDesc('turno')->orderByDesc('id');
        if ($m = $request->query('mes')) {
            if (preg_match('/^\d{4}-\d{2}$/', $m)) {
                $q->whereBetween('fecha', ["{$m}-01", date('Y-m-t', strtotime("{$m}-01"))]);
            }
        }

        return view('hojas-servicio.index', ['lista' => $q->paginate(30)->withQueryString(), 'mes' => $m, 'hoy' => Fechas::hoy(), 'nums' => Policia::pluck('numero_interno', 'id'),
            'puedePlanificar' => HojaServicioService::puedePlanificar($request->user())]);
    }

    /** Planificar: cargar los turnos de un rango de fechas y prever órdenes o instrucciones en los marcados. */
    public function planificar(Request $request)
    {
        abort_unless(HojaServicioService::puedePlanificar($request->user()), 403);
        $hoy = Fechas::hoy();
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) && strtotime((string) $v) ? (string) $v : null;
        $desde = $fecha($request->query('desde')) ?? $hoy;
        $hasta = $fecha($request->query('hasta')) ?? date('Y-m-d', strtotime("{$desde} +13 days"));
        $aviso = null;
        if ($hasta < $desde) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        $tope = date('Y-m-d', strtotime($desde.' +'.(HojaServicioService::MAX_DIAS_PLAN - 1).' days'));
        if ($hasta > $tope) {
            $hasta = $tope;
            $aviso = 'Se cargan como máximo '.HojaServicioService::MAX_DIAS_PLAN.' días de una vez: se ha recortado hasta el '.Fechas::corta($hasta).'.';
        }

        return view('hojas-servicio.planificar', ['desde' => $desde, 'hasta' => $hasta, 'aviso' => $aviso, 'turnos' => $this->svc->turnosEntre($desde, $hasta),
            'catalogo' => DB::table('ordenes_servicio')->orderByDesc('fecha')->orderByDesc('id')->limit(200)->get(['id', 'titulo', 'fecha']),
            'marcados' => (array) $request->old('turnos', [])]);
    }

    public function prever(Request $request)
    {
        $d = $request->validate(['turnos' => ['required', 'array', 'max:'.(HojaServicioService::MAX_DIAS_PLAN * 2)], 'turnos.*' => ['string'],
            'orden_ids' => ['nullable', 'array', 'max:50'], 'orden_ids.*' => ['integer'],
            'instrucciones' => ['nullable', 'array', 'max:20'], 'instrucciones.*' => ['nullable', 'string', 'max:2000'],
            'desde' => ['nullable', 'string'], 'hasta' => ['nullable', 'string']],
            ['turnos.required' => 'Marca al menos un turno.', 'instrucciones.*.max' => 'Cada instrucción puede tener como máximo 2000 caracteres.'],
            ['turnos' => 'turnos', 'orden_ids' => 'órdenes de servicio', 'instrucciones' => 'instrucciones']);
        $turnos = count($d['turnos']);
        $r = $this->svc->prever($request->user(), array_values($d['turnos']), array_values($d['orden_ids'] ?? []), array_values($d['instrucciones'] ?? []));
        $msg = 'Asignado a '.$turnos.' turno'.($turnos === 1 ? '' : 's').'.';
        if ($r['nuevos'] < $r['posibles']) {
            $msg .= ' '.($r['posibles'] - $r['nuevos']).' ya estaba'.($r['posibles'] - $r['nuevos'] === 1 ? '' : 'n').' asignado'.($r['posibles'] - $r['nuevos'] === 1 ? '' : 's').' y no se ha repetido.';
        }

        return redirect()->route('hojas-servicio.planificar', ['desde' => $d['desde'] ?? null, 'hasta' => $d['hasta'] ?? null])->with('status', $msg);
    }

    public function quitarPrevista(Request $request, int $prevista)
    {
        $this->svc->quitarPrevista($request->user(), $prevista);

        return redirect()->route('hojas-servicio.planificar', ['desde' => $request->input('desde'), 'hasta' => $request->input('hasta')])->with('status', 'Quitado de ese turno.');
    }

    public function store(Request $request)
    {
        $d = $request->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'turno' => ['required', 'in:dia,noche']], [], ['fecha' => 'fecha', 'turno' => 'turno']);
        $existia = DB::table(HojaServicioService::TABLA)->where('fecha', $d['fecha'])->where('turno', $d['turno'])->value('id');
        $id = $this->svc->crear($request->user(), $d['fecha'], $d['turno']);

        return redirect()->route('hojas-servicio.edit', $id)->with('status', $existia ? 'Ya existía una hoja para ese día y turno: la tienes abierta para seguir rellenándola.' : 'Hoja creada con los agentes de turno según el cuadrante.');
    }

    private function vista(Request $request, int $id, bool $editar)
    {
        $h = $this->svc->find($id) ?? abort(404);
        $u = $request->user();
        $enHoja = collect(HojaServicioService::json($h->agentes))->pluck('policiaId')->all();
        $candidatos = $editar ? Policia::where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where('activo', true)
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->whereNotIn('id', $enHoja ?: [0])->orderByRaw('numero_interno')->get(['id', 'numero_interno', 'nombre']) : collect();

        return view('hojas-servicio.show', ['h' => $h, 'editar' => $editar, 'agentes' => HojaServicioService::json($h->agentes),
            'servicios' => HojaServicioService::json($h->servicios) ?: HojaServicioService::serviciosVacios(), 'ordenes' => HojaServicioService::json($h->ordenes_ejecutadas),
            'catalogo' => DB::table('ordenes_servicio')->orderByDesc('fecha')->limit(100)->get(['id', 'titulo', 'fecha']),
            'previstas' => $this->svc->previstas(substr($h->fecha, 0, 10), $h->turno),
            'deTurno' => $this->svc->estaDeTurno((int) $u->id, $h), 'faltan' => $editar ? $this->svc->deTurno(substr($h->fecha, 0, 10), $h->turno)->whereNotIn('id', $enHoja)->count() : 0,
            'candidatos' => $candidatos, 'puedeEliminar' => $this->svc->puedeEliminar($h, $u), 'nums' => Policia::pluck('numero_interno', 'id')]);
    }

    public function show(Request $request, int $id)
    {
        return $this->vista($request, $id, false);
    }

    public function edit(Request $request, int $id)
    {
        return $this->vista($request, $id, true);
    }

    public function update(Request $request, int $id)
    {
        $d = ['servicios' => (array) $request->input('servicios', []), 'ordenes' => array_values((array) $request->input('ordenes', [])), 'notas' => (string) $request->input('notas', '')];
        if ($request->has('firma_presente')) {
            $d['firmar'] = $request->boolean('firmar');
        }
        $this->svc->guardar($request->user(), $id, $d, $request->input('version'));

        return redirect()->route('hojas-servicio.edit', $id)->with('status', 'Hoja guardada. Cualquier compañero puede seguir editándola.');
    }

    public function agentes(Request $request, int $id)
    {
        $accion = (string) $request->input('accion');
        abort_unless(in_array($accion, ['anadir', 'quitar', 'sincronizar'], true), 422);
        $this->svc->agentes($request->user(), $id, $accion, $request->integer('policia_id') ?: null);

        return redirect()->route('hojas-servicio.edit', $id)->with('status', ['anadir' => 'Agente añadido.', 'quitar' => 'Agente quitado.', 'sincronizar' => 'Agentes del cuadrante incorporados.'][$accion]);
    }

    public function destroy(Request $request, int $id)
    {
        $this->svc->eliminar($request->user(), $id);

        return redirect()->route('hojas-servicio.index')->with('status', 'Hoja de servicio eliminada.');
    }
}
