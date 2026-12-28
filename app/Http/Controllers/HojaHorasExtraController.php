<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\DiasCompensacionService;
use App\Services\HojaHorasExtraService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HojaHorasExtraController extends Controller
{
    public function __construct(private HojaHorasExtraService $svc) {}

    /** Mis hojas: una por cada turno extra asignado, servicio especial aprobado y prolongación aprobada. */
    public function index(Request $request)
    {
        $u = $request->user();
        $asig = $this->svc->asignaciones((int) $u->id);
        $hojas = DB::table(HojaHorasExtraService::TABLA)->where('policia_id', $u->id)->get()->keyBy(fn ($h) => "{$h->origen}|{$h->referencia_id}");

        return view('hojas-horas-extra.index', ['asig' => $asig, 'hojas' => $hojas, 'gestor' => $this->svc->puedeGestionar($u),
            'pendientes' => $this->svc->puedeGestionar($u) ? DB::table(HojaHorasExtraService::TABLA)->where('estado', 'enviada')->count() : 0]);
    }

    /** Hojas enviadas (para quien gestiona turnos extra). */
    public function pendientes(Request $request)
    {
        if (! $this->svc->puedeGestionar($request->user())) {
            return redirect()->route('hojas.index')->withErrors(['permiso' => 'No tienes permiso para ver las hojas enviadas.']);
        }
        $estado = $request->query('estado') === 'procesada' ? 'procesada' : 'enviada';
        $lista = DB::table(HojaHorasExtraService::TABLA)->where('estado', $estado)->orderByDesc('fecha')->paginate(20)->withQueryString();

        return view('hojas-horas-extra.pendientes', ['gestionaDias' => app(DiasCompensacionService::class)->puedeGestionar($request->user()), 'lista' => $lista, 'estado' => $estado, 'nums' => Policia::pluck('numero_interno', 'id'), 'corrige' => $request->user()->gestionaCuadrante()]);
    }

    public function form(Request $request, string $origen, int $ref)
    {
        $u = $request->user();
        $a = $this->svc->asignacion($origen, $ref, (int) $u->id);
        if (! $a) {
            return redirect()->route('hojas.index')->withErrors(['hoja' => 'Esa asignación ya no existe o no es tuya.']);
        }
        if (! HojaHorasExtraService::rellenable($a)) {
            return redirect()->route('hojas.index')->withErrors(['hoja' => HojaHorasExtraService::motivoTodaviaNo($a)]);
        }
        $h = $this->svc->hojaDe($origen, $ref, (int) $u->id);
        if ($h && $this->svc->puedeCorregirProcesada($h, $u)) {
            return redirect()->route('hojas.editar', $h->id);
        }
        if ($h?->estado === 'procesada') {
            return redirect()->route('hojas.show', $h->id)->withErrors(['hoja' => 'Esta hoja ya está procesada: solo la puede corregir el administrador o un responsable del cuadrante.']);
        }

        $d = $h ? HojaHorasExtraService::datos($h) : $this->svc->inicial($a, $u);
        // Sin procesar, se corrige ya con las opciones de ahora.
        $d['opcio'] = HojaHorasExtraService::OPCIONES_DE_ANTES[$d['opcio'] ?? ''] ?? $d['opcio'] ?? '';

        return view('hojas-horas-extra.form', ['procesada' => false, 'a' => $a, 'h' => $h, 'd' => $d]);
    }

    public function guardar(Request $request, string $origen, int $ref)
    {
        $enviar = $request->input('accion') === 'enviar';
        $h = $this->svc->guardar($request->user(), $origen, $ref, $request->input('d', []), $enviar);

        return redirect()->route($enviar ? 'hojas.show' : 'hojas.form', $enviar ? $h->id : [$origen, $ref])
            ->with('status', $enviar ? 'Hoja enviada. Ya se puede imprimir o descargar en PDF.' : 'Borrador guardado.');
    }

    public function show(Request $request, int $id)
    {
        $h = $this->svc->find($id) ?? abort(404);
        abort_unless($this->svc->puedeVer($h, $request->user()), 403);

        $a = (int) $h->policia_id === (int) $request->user()->id ? $this->svc->asignacion($h->origen, (int) $h->referencia_id, (int) $h->policia_id) : null;

        $dias = app(DiasCompensacionService::class);

        return view('hojas-horas-extra.show', ['h' => $h, 'gestionaDias' => $dias->puedeGestionar($request->user()), 'minutosDia' => $dias->minutosDia(), 'porExtras' => $dias->porHorasExtra([(int) $h->policia_id])[(int) $h->policia_id], 'sinTurno' => ! $this->svc->asignacion($h->origen, (int) $h->referencia_id, (int) $h->policia_id), 'apunte' => $h->compensacion === 'gestionada' ? $dias->deHoja($id) : null, 'corregible' => $a && $h->estado !== 'procesada' && HojaHorasExtraService::rellenable($a),
            'cancelable' => $this->svc->puedeCancelarEnvio($h, $request->user()), 'corrigeProcesada' => $this->svc->puedeCorregirProcesada($h, $request->user()),
            'd' => HojaHorasExtraService::datos($h), 'gestor' => $this->svc->puedeGestionar($request->user()), 'agente' => Policia::find($h->policia_id)]);
    }

    /** El agente cancela el envío de una hoja que aún no se ha procesado. */
    public function cancelar(Request $request, int $id)
    {
        $this->svc->cancelarEnvio($request->user(), $id);

        return redirect()->route('hojas.index')->with('status', 'Envío cancelado. La hoja vuelve a estar en borrador: la puedes cambiar y enviar otra vez.');
    }

    /** Una hoja procesada la corrige el administrador o un responsable del cuadrante. */
    public function editar(Request $request, int $id)
    {
        $h = $this->svc->find($id) ?? abort(404);
        if (! $this->svc->puedeCorregirProcesada($h, $request->user())) {
            return redirect()->route('hojas.index')->withErrors(['permiso' => 'Solo el administrador o un responsable del cuadrante puede corregir una hoja procesada.']);
        }

        return view('hojas-horas-extra.form', ['procesada' => true, 'a' => (array) $h, 'h' => $h, 'd' => HojaHorasExtraService::datos($h), 'agente' => Policia::find($h->policia_id)]);
    }

    public function corregir(Request $request, int $id)
    {
        $this->svc->corregirProcesada($request->user(), $id, $request->input('d', []));

        return redirect()->route('hojas.show', $id)->with('status', 'Hoja corregida. Sigue procesada.');
    }

    public function procesar(Request $request, int $id)
    {
        $h = $this->svc->procesar($request->user(), $id);
        if ($h->compensacion === 'pendiente' && app(DiasCompensacionService::class)->puedeGestionar($request->user())) {
            return redirect()->to(route('hojas.show', $id).'#compensacion-hoja')->with('status', 'Hoja procesada. Falta decidir sus días de compensación.');
        }

        return redirect()->route('hojas.pendientes')->with('status', 'Hoja marcada como procesada.');
    }
}
