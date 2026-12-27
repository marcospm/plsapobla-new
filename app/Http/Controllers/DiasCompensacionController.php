<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\CompensacionService;
use App\Services\DiasCompensacionService;
use App\Services\HojaHorasExtraService;
use App\Services\ReporteCompensacionService;
use App\Services\TipoCompensacionService;
use App\Support\Ausencias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Cuenta de días de compensación: cada agente ve la suya; el administrador y los responsables del cuadrante, la de todos,
 * y desde ahí añaden o quitan días y deciden los de las hojas de horas extra.
 */
class DiasCompensacionController extends Controller
{
    public function __construct(private DiasCompensacionService $svc, private CompensacionService $comp, private ReporteCompensacionService $reporte) {}

    public function index(Request $request): View
    {
        $u = $request->user();
        $gestor = $this->svc->puedeGestionar($u);
        $elegido = $gestor ? $request->integer('policia') : (int) $u->id;
        $agente = $elegido ? Policia::find($elegido) : null;
        if ($agente) {
            return view('compensacion.historial', ['reporte' => $this->reporte, 'conceptos' => $this->reporte->resumen($this->reporte->lineas(null, (int) $agente->id, null, null)), 'tipos' => TipoCompensacionService::nombres() + TipoCompensacionService::SALDO_INICIAL, 'horasPorDia' => intdiv($this->svc->minutosDia(), 60), 'agente' => $agente, 'gestor' => $gestor, 'saldo' => $this->comp->saldo($agente), 'movimientos' => $this->svc->movimientos((int) $agente->id),
                'disfrutados' => DB::table(CompensacionService::TABLA)->where('solicitante_id', $agente->id)->whereIn('estado', Ausencias::ACTIVOS)->orderByDesc('fecha')->get()]);
        }
        $usados = DB::table(CompensacionService::TABLA)->whereIn('estado', Ausencias::ACTIVOS)->groupBy('solicitante_id')->selectRaw('solicitante_id, count(*) as n')->pluck('n', 'solicitante_id');
        $agentes = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->sinCuentaAdmin()
            ->get()->sortBy(fn (Policia $p) => [is_numeric($p->numero_interno) ? (int) $p->numero_interno : PHP_INT_MAX, (string) $p->nombre])->values();
        $hojas = $this->svc->hojasPendientes()->map(fn (object $h) => (object) ['h' => $h, 'd' => HojaHorasExtraService::datos($h), 'sinTurno' => ! app(HojaHorasExtraService::class)->asignacion($h->origen, (int) $h->referencia_id, (int) $h->policia_id)]);

        $porExtras = $this->svc->porHorasExtra($hojas->map(fn (object $x) => (int) $x->h->policia_id)->unique()->values()->all());

        // Desde el cuadrante, con el agente ya elegido y el día al que volver.
        $fecha = (string) old('volver_fecha', $request->query('fecha', ''));

        return view('compensacion.dias', ['tipos' => TipoCompensacionService::nombres(), 'para' => $request->integer('para'), 'volverFecha' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : null, 'horasPorDia' => intdiv($this->svc->minutosDia(), 60), 'agentes' => $agentes, 'usados' => $usados, 'hojas' => $hojas, 'porExtras' => $porExtras, 'minutosDia' => $this->svc->minutosDia(), 'nums' => Policia::whereIn('id', $hojas->pluck('h.policia_id'))->get()->keyBy('id')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['policia_id' => ['required', 'integer'], 'dias' => ['nullable', 'integer'], 'horas' => ['nullable', 'string', 'max:8'], 'operacion' => ['required', 'in:sumar,quitar'], 'origen' => ['required', 'string'], 'motivo' => ['required', 'string', 'max:500'], 'volver_fecha' => ['nullable', 'date_format:Y-m-d']],
            ['policia_id.required' => 'Elige un agente.', 'motivo.required' => 'Escribe el motivo: es lo que verá el agente.']);
        $signo = $d['operacion'] === 'quitar' ? -1 : 1;
        $this->svc->anadir($request->user(), (int) $d['policia_id'], $signo * abs((int) ($d['dias'] ?? 0)), $signo * DiasCompensacionService::aMinutos($d['horas'] ?? ''), $d['origen'], $d['motivo']);

        $destino = empty($d['volver_fecha']) ? redirect()->route('compensacion.dias') : redirect()->route('cuadrantes.ajuste', ['policia' => (int) $d['policia_id'], 'fecha' => $d['volver_fecha']]);

        return $destino->with('status', ($signo > 0 ? 'Compensación añadida' : 'Compensación quitada').'. Se ha avisado al agente.');
    }

    public function hoja(Request $request, int $hoja): RedirectResponse
    {
        $d = $request->validate(['dias' => ['required_without:horas', 'nullable', 'integer'], 'horas' => ['nullable', 'string', 'max:8'], 'motivo' => ['nullable', 'string', 'max:500']],
            ['dias.required_without' => 'Indica cuántos días u horas le corresponden (0 si nada).']);
        $minutos = DiasCompensacionService::aMinutos($d['horas'] ?? '');
        $this->svc->gestionarHoja($request->user(), $hoja, (int) ($d['dias'] ?? 0), $minutos, (string) ($d['motivo'] ?? ''));

        return back()->with('status', (int) ($d['dias'] ?? 0) || $minutos ? 'Compensación añadida a su cuenta. Se ha avisado al agente.' : 'Guardado: no le corresponde nada. Se ha avisado al agente.');
    }

    public function anular(Request $request, int $movimiento): RedirectResponse
    {
        $this->svc->anular($request->user(), $movimiento);

        return back()->with('status', 'Apunte anulado. Si venía de una hoja de horas extra, vuelve a estar pendiente.');
    }
}
