<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\HojaHorasExtraService;
use App\Services\PendientesService;
use App\Services\ProlongacionService;
use App\Support\Ausencias;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\PestanasLista;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProlongacionController extends Controller
{
    public function __construct(private ProlongacionService $pro) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $veTodas = $u->gestionaCuadrante();
        $pestanas = self::pestanas($request, ProlongacionService::TABLA);
        $q = [
            'estado' => (string) $request->query('estado', 'all'),
            'desde' => (string) $request->query('desde', ''),
            'hasta' => (string) $request->query('hasta', ''),
            'texto' => trim((string) $request->query('texto', '')),
            'agente' => $veTodas && $pestanas->otros ? (string) $request->query('agente', 'all') : 'all',
        ];
        $f = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        $lista = DB::table(ProlongacionService::TABLA.' as s')->leftJoin('policias as p', 'p.id', '=', 's.solicitante_id')
            ->select('s.*', 'p.numero_interno')
            ->when($q['estado'] !== 'all' && isset(Ausencias::ESTADOS[$q['estado']]), fn ($w) => $w->where('s.estado', $q['estado']))
            ->when(! $pestanas->otros, fn ($w) => $w->where('s.solicitante_id', $u->id))
            ->when($pestanas->otros && ! $veTodas, fn ($w) => $w->where('s.solicitante_id', '!=', $u->id)
                ->where(fn ($w) => $w->whereIn('s.solicitante_id', $u->idsACargo())->orWhere('s.creado_por_id', $u->id)))
            ->when(is_numeric($q['agente']), fn ($w) => $w->where('s.solicitante_id', (int) $q['agente']))
            ->when($f($q['desde']), fn ($w) => $w->where('s.fecha', '>=', $q['desde']))
            ->when($f($q['hasta']), fn ($w) => $w->where('s.fecha', '<=', $q['hasta']))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('p.numero_interno', 'like', '%'.$q['texto'].'%')->orWhere('s.motivo', 'like', '%'.$q['texto'].'%')))
            ->orderByDesc('s.id')->paginate(10)->withQueryString();

        return view('prolongacion.index', ['lista' => $lista, 'paraLeer' => collect(app(PendientesService::class)->deMisAgentesParaLeer($request->user()))->where('tipo', 'prolongacion'), 'q' => $q, 'agentesFiltro' => $veTodas && $pestanas->otros ? self::agentesFiltro() : null, 'pestanas' => $pestanas, 'puedeAsignar' => $this->pro->puedeAsignar($request->user())]);
    }

    /** Además de lo suyo y lo de sus agentes, quien las asigna ve las que ha registrado para otros. */
    public static function pestanas(Request $request, string $tabla): PestanasLista
    {
        $u = $request->user();
        $registradas = ! $u->gestionaCuadrante() && DB::table($tabla)->where('creado_por_id', $u->id)->where('solicitante_id', '!=', $u->id)
            ->whereNotIn('solicitante_id', $u->idsACargo())->exists();

        return new PestanasLista($request, $u, $registradas ? 'De otros agentes' : PestanasLista::etiquetaDe($u));
    }

    /** Agentes activos para el filtro «Agente» (como listAgentesActivos). */
    public static function agentesFiltro()
    {
        return Policia::query()->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->sinCuentaAdmin()->get()->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    private function agentesAsignables()
    {
        return Policia::query()
            ->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->sinCuentaAdmin()->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    public function create(Request $request)
    {
        return view('prolongacion.form', ['modo' => 'nueva', 's' => null, 'agentes' => [], 'hoy' => Fechas::hoy(),
            'enPlazo' => $this->pro->turnosEnPlazo((int) $request->user()->id)]);
    }

    public function asignarForm(Request $request)
    {
        if (! $this->pro->puedeAsignar($request->user())) {
            return redirect()->route('prolongacion.index')->withErrors(['permiso' => 'No tienes permiso para asignar prolongaciones.']);
        }

        return view('prolongacion.form', ['modo' => 'asignar', 's' => null, 'agentes' => $this->agentesAsignables(), 'hoy' => Fechas::hoy()]);
    }

    /** Turnos de trabajo de un agente en una fecha. */
    public function turnos(Request $request)
    {
        $pid = $request->query('policia') ? (int) $request->query('policia') : (int) $request->user()->id;
        $f = (string) $request->query('fecha', '');
        $t = preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) && Fechas::anioPosible($f) ? Jornada::agenda($pid, $f) : [];

        return response()->json(['dia' => Fechas::conDia($f), 'turnos' => array_map(fn ($x) => [
            'value' => CuadranteMensual::normalizar($x), 'label' => CuadranteMensual::labelTurno($x),
            'inicio' => Jornada::intervalo($f, $x)[0]->format('H:i'), 'fin' => Jornada::intervalo($f, $x)[1]->format('H:i'),
        ], $t)]);
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'turno' => ['required', 'string', 'max:40'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'hora_fin' => ['required', 'date_format:H:i'],
            'motivo' => ['required', 'string', 'max:1000'],
            'policia_id' => ['nullable', 'integer'],
        ], ['hora_inicio.*' => 'Indica la hora de inicio.', 'hora_fin.*' => 'Indica la hora de fin.', 'turno.required' => 'Debes indicar el turno que se prolonga (día o tarde).']);
    }

    public function store(Request $request)
    {
        $d = $this->datos($request);
        $s = $this->pro->crear($request->user(), $d['fecha'], $d['turno'], $d['hora_inicio'], $d['hora_fin'], $d['motivo']);

        return redirect()->route('prolongacion.show', $s->id)->with('status', $s->estado === 'aprobada' ? 'Prolongación registrada y aprobada.' : 'Prolongación comunicada. Queda pendiente de aprobación.');
    }

    public function asignar(Request $request)
    {
        $d = $this->datos($request);
        $s = $this->pro->asignar($request->user(), (int) ($d['policia_id'] ?? 0), $d['fecha'], $d['turno'], $d['hora_inicio'], $d['hora_fin'], $d['motivo'],
            $request->boolean('cuenta_para_prioridad', true));

        return redirect()->route('prolongacion.show', $s->id)->with('status', 'Prolongación asignada.');
    }

    public function show(Request $request, int $id, HojaHorasExtraService $hojas)
    {
        $u = $request->user();
        $s = $this->pro->find($id) ?? abort(404);
        if (! $this->pro->puedeVer($u, $s)) {
            return redirect()->route('prolongacion.index')->withErrors(['permiso' => 'No tienes permiso para ver esta prolongación.']);
        }
        // Aprobada, el agente rellena su hoja de horas extra (la misma que en los turnos extra).
        $conHoja = HojaHorasExtraService::activa() && (int) $s->solicitante_id === (int) $u->id ? $hojas->asignacion('prolongacion', $id, (int) $u->id) : null;

        return view('prolongacion.show', [
            'conHoja' => $conHoja, 'hoja' => $conHoja ? $hojas->hojaDe('prolongacion', $id, (int) $u->id) : null,
            's' => $s, 'agente' => Policia::find($s->solicitante_id), 'creador' => Policia::find($s->creado_por_id),
            'puedeAprobar' => $this->pro->puedeAprobar($s, $u), 'puedeCancelar' => $this->pro->puedeCancelar($s, $u),
            'puedeEditar' => $this->pro->puedeEditar($s, $u), 'soloLee' => $u->soloLeeLasDe((int) $s->solicitante_id),
        ]);
    }

    public function edit(Request $request, int $id)
    {
        $s = $this->pro->find($id) ?? abort(404);
        if (! $this->pro->puedeEditar($s, $request->user())) {
            return redirect()->route('prolongacion.show', $id)->withErrors(['permiso' => 'No tienes permiso para editar esta prolongación.']);
        }

        return view('prolongacion.form', ['modo' => 'editar', 's' => $s, 'agentes' => [], 'hoy' => Fechas::hoy()]);
    }

    public function update(Request $request, int $id)
    {
        $d = $this->datos($request);
        $this->pro->editar($request->user(), $id, $d['fecha'], $d['turno'], $d['hora_inicio'], $d['hora_fin'], $d['motivo'],
            $request->has('cuenta_para_prioridad') ? $request->boolean('cuenta_para_prioridad') : null);

        return redirect()->route('prolongacion.show', $id)->with('status', 'Prolongación actualizada.');
    }

    public function aprobar(Request $request, int $id)
    {
        $cuenta = $request->boolean('cuenta_para_prioridad', true);

        return $this->accion(fn () => $this->pro->aprobar($request->user(), $id, $cuenta), $id,
            $cuenta ? 'Prolongación aprobada. Cuenta para las horas extra.' : 'Prolongación aprobada. No cuenta para las horas extra.');
    }

    public function rechazar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->pro->rechazar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Prolongación rechazada.');
    }

    public function cancelar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->pro->cancelar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Prolongación cancelada.');
    }

    private function accion(callable $fn, int $id, string $ok)
    {
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route('prolongacion.show', $id)->withErrors(['prolongacion' => $e->getMessage()]);
        }

        return redirect()->route('prolongacion.show', $id)->with('status', $ok);
    }
}
