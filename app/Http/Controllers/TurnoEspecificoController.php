<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\EspecialidadService;
use App\Services\HojaHorasExtraService;
use App\Services\PendientesService;
use App\Services\TurnoEspecificoService;
use App\Support\Ausencias;
use App\Support\ErrorNegocio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TurnoEspecificoController extends Controller
{
    public function __construct(private TurnoEspecificoService $svc, private EspecialidadService $esp) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $veTodas = $u->gestionaCuadrante();
        $pestanas = ProlongacionController::pestanas($request, TurnoEspecificoService::TABLA);
        $q = ['estado' => (string) $request->query('estado', 'all'), 'desde' => (string) $request->query('desde', ''), 'hasta' => (string) $request->query('hasta', ''), 'texto' => trim((string) $request->query('texto', '')),
            'agente' => $veTodas && $pestanas->otros ? (string) $request->query('agente', 'all') : 'all'];
        $f = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        $lista = DB::table(TurnoEspecificoService::TABLA.' as s')->leftJoin('policias as p', 'p.id', '=', 's.solicitante_id')->leftJoin('app_especialidades as e', 'e.id', '=', 's.especialidad_id')
            ->select('s.*', 'p.numero_interno', 'e.nombre as esp_nombre')
            ->when($q['estado'] !== 'all' && isset(Ausencias::ESTADOS[$q['estado']]), fn ($w) => $w->where('s.estado', $q['estado']))
            ->when(! $pestanas->otros, fn ($w) => $w->where('s.solicitante_id', $u->id))
            ->when($pestanas->otros && ! $veTodas, fn ($w) => $w->where('s.solicitante_id', '!=', $u->id)
                ->where(fn ($w) => $w->whereIn('s.solicitante_id', $u->idsACargo())->orWhere('s.creado_por_id', $u->id)))
            ->when(is_numeric($q['agente']), fn ($w) => $w->where('s.solicitante_id', (int) $q['agente']))
            ->when($f($q['desde']), fn ($w) => $w->where('s.fecha', '>=', $q['desde']))
            ->when($f($q['hasta']), fn ($w) => $w->where('s.fecha', '<=', $q['hasta']))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('p.numero_interno', 'like', '%'.$q['texto'].'%')->orWhere('e.nombre', 'like', '%'.$q['texto'].'%')->orWhere('s.motivo', 'like', '%'.$q['texto'].'%')))
            ->orderByDesc('s.id')->paginate(10)->withQueryString();

        return view('turnos-especificos.index', ['lista' => $lista, 'paraLeer' => collect(app(PendientesService::class)->deMisAgentesParaLeer($u))->where('tipo', 'turnos-especificos'), 'q' => $q,
            'agentesFiltro' => $veTodas && $pestanas->otros ? ProlongacionController::agentesFiltro() : null, 'pestanas' => $pestanas, 'puedeAdminEsp' => $u->isAdmin(), 'puedeAsignar' => $this->svc->puedeAsignar($u), 'puedeComunicar' => $this->esp->dePolicia((int) $u->id)->isNotEmpty()]);
    }

    private function agentes()
    {
        return Policia::query()->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->whereIn('id', DB::table('app_especialidades_asignacion')->select('policia_id'))->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    public function create(Request $request)
    {
        $mias = $this->esp->dePolicia((int) $request->user()->id);
        if ($mias->isEmpty()) {
            return redirect()->route('turnos-especificos.index')->withErrors(['esp' => 'No tienes ninguna especialidad asignada. Pide al administrador que te la asigne.']);
        }

        return view('turnos-especificos.form', ['modo' => 'nuevo', 's' => null, 'especialidades' => $mias, 'agentes' => [], 'mapa' => [],
            'enPlazo' => $this->svc->diasEnPlazo((int) $request->user()->id)]);
    }

    public function asignarForm(Request $request)
    {
        $u = $request->user();
        if (! $this->svc->puedeAsignar($u)) {
            return redirect()->route('turnos-especificos.index')->withErrors(['permiso' => 'No tienes permiso para asignar servicios especiales.']);
        }
        $agentes = $this->agentes();
        $mapa = DB::table('app_especialidades_asignacion')->whereIn('policia_id', $agentes->pluck('id'))->get()->groupBy('policia_id')->map(fn ($g) => $g->pluck('especialidad_id')->all())->all();

        return view('turnos-especificos.form', ['modo' => 'asignar', 's' => null, 'especialidades' => $this->esp->todas(true), 'agentes' => $agentes, 'mapa' => $mapa]);
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'], 'especialidad_id' => ['required', 'integer'],
            'hora_inicio' => ['required', 'date_format:H:i'], 'hora_fin' => ['required', 'date_format:H:i'],
            'motivo' => ['nullable', 'string', 'max:1000'], 'policia_id' => ['nullable', 'integer'],
        ], ['hora_inicio.*' => 'Indica la hora de inicio.', 'hora_fin.*' => 'Indica la hora de fin.', 'especialidad_id.required' => 'Selecciona la especialidad.']);
    }

    public function store(Request $request)
    {
        $d = $this->datos($request);
        $s = $this->svc->crear($request->user(), $d['fecha'], (int) $d['especialidad_id'], $d['hora_inicio'], $d['hora_fin'], $d['motivo'] ?? '');

        return redirect()->route('turnos-especificos.show', $s->id)->with('status', $s->estado === 'aprobada' ? 'Horas registradas y aprobadas.' : 'Horas comunicadas. Quedan pendientes de aprobación.');
    }

    public function asignar(Request $request)
    {
        $d = $this->datos($request);
        $s = $this->svc->asignar($request->user(), (int) ($d['policia_id'] ?? 0), $d['fecha'], (int) $d['especialidad_id'], $d['hora_inicio'], $d['hora_fin'], $d['motivo'] ?? '');

        return redirect()->route('turnos-especificos.show', $s->id)->with('status', 'Servicio especial asignado.');
    }

    public function show(Request $request, int $id, HojaHorasExtraService $hojas)
    {
        $u = $request->user();
        $s = $this->svc->find($id) ?? abort(404);
        if (! $this->svc->puedeVer($s, $u)) {
            return redirect()->route('turnos-especificos.index')->withErrors(['permiso' => 'No tienes permiso para ver estas horas.']);
        }
        // Aprobado, el agente rellena su hoja de horas extra (la misma que en los turnos extra).
        $conHoja = HojaHorasExtraService::activa() && (int) $s->solicitante_id === (int) $u->id ? $hojas->asignacion('especifico', $id, (int) $u->id) : null;

        return view('turnos-especificos.show', ['s' => $s, 'esp' => $this->svc->nombreEsp((int) $s->especialidad_id), 'agente' => Policia::find($s->solicitante_id), 'creador' => Policia::find($s->creado_por_id),
            'conHoja' => $conHoja, 'hoja' => $conHoja ? $hojas->hojaDe('especifico', $id, (int) $u->id) : null,
            'puedeAprobar' => $this->svc->puedeAprobar($s, $u), 'puedeCancelar' => $this->svc->puedeCancelar($s, $u), 'puedeEditar' => $this->svc->puedeEditar($s, $u),
            'soloLee' => $u->soloLeeLasDe((int) $s->solicitante_id)]);
    }

    public function edit(Request $request, int $id)
    {
        $s = $this->svc->find($id) ?? abort(404);
        if (! $this->svc->puedeEditar($s, $request->user())) {
            return redirect()->route('turnos-especificos.show', $id)->withErrors(['permiso' => 'No tienes permiso para editar este servicio especial.']);
        }

        return view('turnos-especificos.form', ['modo' => 'editar', 's' => $s, 'especialidades' => $this->esp->dePolicia((int) $s->solicitante_id), 'agentes' => [], 'mapa' => []]);
    }

    public function update(Request $request, int $id)
    {
        $d = $this->datos($request);
        $this->svc->editar($request->user(), $id, $d['fecha'], (int) $d['especialidad_id'], $d['hora_inicio'], $d['hora_fin'], $d['motivo'] ?? '');

        return redirect()->route('turnos-especificos.show', $id)->with('status', 'Servicio especial actualizado.');
    }

    public function aprobar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->svc->aprobar($request->user(), $id), $id, 'Servicio especial aprobado.');
    }

    public function rechazar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->svc->rechazar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Servicio especial rechazado.');
    }

    public function cancelar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->svc->cancelar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Servicio especial cancelado.');
    }

    private function accion(callable $fn, int $id, string $ok)
    {
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route('turnos-especificos.show', $id)->withErrors(['te' => $e->getMessage()])->withInput();
        }

        return redirect()->route('turnos-especificos.show', $id)->with('status', $ok);
    }
}
