<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\CambioTurnoService;
use App\Services\PendientesService;
use App\Support\Ausencias;
use App\Support\Deshacer;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\PestanasLista;
use App\Support\Reglas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CambioController extends Controller
{
    public function __construct(private CambioTurnoService $cambios) {}

    private function base(Request $request, bool $historial = false)
    {
        $u = $request->user();
        $q = [
            'estado' => (string) $request->query('estado', 'all'),
            'desde' => (string) $request->query('desde', ''),
            'hasta' => (string) $request->query('hasta', ''),
            'texto' => trim((string) $request->query('texto', '')),
            'policia' => (string) $request->query('policia', 'all'),
        ];
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);

        $query = DB::table(CambioTurnoService::TABLA.' as s')
            ->leftJoin('policias as ps', 'ps.id', '=', 's.solicitante_id')
            ->leftJoin('policias as pd', 'pd.id', '=', 's.destinatario_id')
            ->select('s.*', 'ps.numero_interno as num_sol', 'ps.grupo as grupo_sol', 'pd.numero_interno as num_dest', 'pd.grupo as grupo_dest')
            ->when(! $u->gestionaCuadrante() && ! $u->isSupervisor(), fn ($w) => $w->where(fn ($w) => $w
                ->where('s.solicitante_id', $u->id)->orWhere('s.destinatario_id', $u->id)))
            ->when($q['estado'] !== 'all' && isset(CambioTurnoService::ESTADOS[$q['estado']]), fn ($w) => $w->where('s.estado', $q['estado']))
            ->when($historial && is_numeric($q['policia']), fn ($w) => $w->where(fn ($w) => $w->where('s.solicitante_id', (int) $q['policia'])->orWhere('s.destinatario_id', (int) $q['policia'])))
            ->when($fecha($q['desde']), fn ($w) => $w->where(fn ($w) => $w->where('s.fecha_solicitante', '>=', $q['desde'])->orWhere('s.fecha_destinatario', '>=', $q['desde'])))
            ->when($fecha($q['hasta']), fn ($w) => $w->where(fn ($w) => $w->where('s.fecha_solicitante', '<=', $q['hasta'])->orWhere('s.fecha_destinatario', '<=', $q['hasta'])))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w
                ->where('ps.numero_interno', 'like', '%'.$q['texto'].'%')->orWhere('pd.numero_interno', 'like', '%'.$q['texto'].'%')
                ->orWhere('ps.nombre', 'like', '%'.$q['texto'].'%')->orWhere('pd.nombre', 'like', '%'.$q['texto'].'%')->orWhereRaw('cast(s.id as char) = ?', [$q['texto']])
                ->orWhere('s.motivo', 'like', '%'.$q['texto'].'%')));

        return [$u, $q, $query];
    }

    public function index(Request $request)
    {
        [$u, $q, $query] = $this->base($request);
        $pestanas = new PestanasLista($request, $u, $u->gestionaCuadrante() || $u->isSupervisor() ? 'De todos' : null);
        // Debajo de la lista, lo que espera una acción tuya (aceptar como compañero o aprobar como administrador o responsable del cuadrante).
        $pendientesMios = (clone $query)->whereIn('s.estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])->orderByDesc('s.id')->get()
            ->filter(fn ($s) => $this->cambios->puedeAceptar($s, $u) || $this->cambios->puedeAprobar($s, $u))->values();
        // Al supervisor, también los que esperan aprobación y no ha marcado como leídos.
        $sinLeer = array_column(app(PendientesService::class)->cambiosParaLeer($u), 'id');
        $paraLeer = $sinLeer ? (clone $query)->whereIn('s.id', $sinLeer)->orderByDesc('s.id')->get() : collect();
        // La lista, según la pestaña, sin lo que ya está abajo. En la suya, primero lo que ha pedido y sigue en marcha.
        $abajo = $pestanas->otros ? $pendientesMios->concat($paraLeer) : $pendientesMios->where('solicitante_id', '!=', $u->id);
        $lista = $query->whereNotIn('s.id', $abajo->pluck('id'))
            ->when(! $pestanas->otros, fn ($w) => $w->where(fn ($w) => $w->where('s.solicitante_id', $u->id)->orWhere('s.destinatario_id', $u->id))
                ->orderByRaw("case when s.estado in ('pendiente_destinatario', 'pendiente_aprobaciones') then 0 else 1 end"))
            ->orderByDesc('s.id')->paginate(10)->withQueryString();

        return view('cambios.index', ['lista' => $lista, 'pendientes' => $pendientesMios, 'paraLeer' => $paraLeer, 'pestanas' => $pestanas, 'q' => $q, 'historial' => false, 'agentes' => [],
            'puedeManual' => CambioTurnoService::puedeCambiarAMano($u)]);
    }

    public function historial(Request $request)
    {
        [, $q, $query] = $this->base($request, true);
        $agentes = Policia::query()->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();

        return view('cambios.index', ['lista' => $query->orderByDesc('s.id')->paginate(10)->withQueryString(),
            'pendientes' => collect(), 'paraLeer' => collect(), 'q' => $q, 'historial' => true, 'agentes' => $agentes, 'total' => DB::table(CambioTurnoService::TABLA)->count()]);
    }

    public function create(Request $request)
    {
        $u = $request->user();
        $agentes = Policia::query()->where('id', '!=', $u->id)
            ->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->sinCuentaAdmin()->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();

        $fecha = (string) $request->query('fecha', '');
        $limite = $this->cambios->limiteAntelacion();
        $minFecha = $limite->format('Y-m-d');

        return view('cambios.nueva', ['agentes' => $agentes, 'horas' => $this->cambios->horasAntelacion(),
            'requiereResponsable' => $this->cambios->requiereAprobacionResponsable(),
            'minFecha' => $minFecha,
            'fechaInicial' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) && $fecha >= $minFecha ? $fecha : '',
            'diasConTurno' => app(Ausencias::class)->proximosDiasConTurno((int) $u->id, Fechas::hoy(), null, 20, $limite)]);
    }

    /** Asignaciones de un agente en una fecha (yo o el compañero elegido). Con «por» (extra o normal), solo las que se pueden cambiar por un turno así. */
    public function asignaciones(Request $request)
    {
        $pid = $request->query('policia') ? (int) $request->query('policia') : (int) $request->user()->id;
        $fecha = (string) $request->query('fecha', '');

        $porExtra = match ($request->query('por')) {
            'extra' => true,
            'normal' => false,
            default => null,
        };

        return response()->json($this->cambios->asignacionesEnPlazo($pid, $fecha, $porExtra) + ['dia' => Fechas::conDia($fecha),
            'festivo' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? app(Reglas::class)->etiquetaDiaEspecial($fecha) : null]);
    }

    /** Intercambios factibles con el turno que el agente quiere ceder (cada día con su festivo o evento, si lo es). */
    public function sugerencias(Request $request)
    {
        $r = $this->cambios->sugerir(
            $request->user(),
            (string) $request->query('fecha', ''),
            (string) $request->query('turno', ''),
        );
        if (! empty($r['items'])) {
            $reglas = app(Reglas::class);
            $r['items'] = array_map(fn ($it) => $it + ['festivo' => $reglas->etiquetaDiaEspecial(substr((string) ($it['fecha'] ?? ''), 0, 10))], $r['items']);
        }

        return response()->json($r);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'destinatario_id' => ['required', 'integer'],
            'fecha_solicitante' => ['required', 'date_format:Y-m-d'],
            'turno_solicitante' => ['required', 'string', 'max:40'],
            'fecha_destinatario' => ['required', 'date_format:Y-m-d'],
            'turno_destinatario' => ['required', 'string', 'max:40'],
            'motivo' => ['nullable', 'string', 'max:1000'],
        ], [
            'turno_solicitante.required' => 'Elige tu turno de ese día.',
            'turno_destinatario.required' => 'Elige el turno de tu compañero.',
        ]);
        $s = $this->cambios->crear($request->user(), (int) $d['destinatario_id'], $d['fecha_solicitante'], $d['turno_solicitante'],
            $d['fecha_destinatario'], $d['turno_destinatario'], (string) ($d['motivo'] ?? ''));

        return redirect()->route('cambios.show', $s->id)->with('status', 'Solicitud de cambio enviada a tu compañero.');
    }

    /** Formulario del cambio a mano entre dos agentes (admin y responsables del cuadrante). */
    public function manual(Request $request)
    {
        if (! CambioTurnoService::puedeCambiarAMano($request->user())) {
            return redirect()->route('cambios.index')->withErrors(['permiso' => 'Solo el administrador o un responsable del cuadrante puede hacer un cambio de turno a mano.']);
        }
        $limite = $this->cambios->limiteAntelacion();

        return view('cambios.manual', ['agentes' => $this->plantilla(), 'horas' => $this->cambios->horasAntelacion(), 'minFecha' => $limite->format('Y-m-d')]);
    }

    /** @return array{solicitante_id: int, destinatario_id: int, fecha_solicitante: string, turno_solicitante: string, fecha_destinatario: string, turno_destinatario: string, motivo: ?string} */
    private function datosManual(Request $request): array
    {
        return $request->validate([
            'solicitante_id' => ['required', 'integer'],
            'destinatario_id' => ['required', 'integer'],
            'fecha_solicitante' => ['required', 'date_format:Y-m-d'],
            'turno_solicitante' => ['required', 'string', 'max:40'],
            'fecha_destinatario' => ['required', 'date_format:Y-m-d'],
            'turno_destinatario' => ['required', 'string', 'max:40'],
            'motivo' => ['nullable', 'string', 'max:1000'],
        ], [
            'solicitante_id.required' => 'Elige el primer agente.',
            'destinatario_id.required' => 'Elige el segundo agente.',
            'turno_solicitante.required' => 'Elige el turno del primer agente.',
            'turno_destinatario.required' => 'Elige el turno del segundo agente.',
        ]);
    }

    /** Comprueba el cambio con todas las reglas y enseña la pantalla «¿Confirmas el cambio?» (aún no se guarda nada). */
    public function revisarManual(Request $request)
    {
        $d = $this->datosManual($request);
        try {
            [, , $tipo] = $this->cambios->comprobarManual($request->user(), (int) $d['solicitante_id'], (int) $d['destinatario_id'],
                $d['fecha_solicitante'], $d['turno_solicitante'], $d['fecha_destinatario'], $d['turno_destinatario']);
        } catch (ErrorNegocio $e) {
            return redirect()->route('cambios.manual')->withInput()->withErrors(['cambio' => $e->getMessage()]);
        }

        return view('cambios.confirmar-manual', ['d' => $d,
            'queda' => $this->cambios->comoQueda((object) (['id' => 0, 'tipo' => $tipo, 'estado' => 'pendiente_aprobaciones'] + $d))]);
    }

    /** Confirmado: se vuelve a comprobar todo y queda aprobado y aplicado en el cuadrante. */
    public function storeManual(Request $request)
    {
        $d = $this->datosManual($request);
        try {
            $s = $this->cambios->registrarManual($request->user(), (int) $d['solicitante_id'], (int) $d['destinatario_id'],
                $d['fecha_solicitante'], $d['turno_solicitante'], $d['fecha_destinatario'], $d['turno_destinatario'], (string) ($d['motivo'] ?? ''));
        } catch (ErrorNegocio $e) {
            return redirect()->route('cambios.manual')->withInput()->withErrors(['cambio' => $e->getMessage()]);
        }

        return $this->conDeshacer(redirect()->route('cambios.show', $s->id)->with('status', 'Cambio de turno hecho, aprobado y aplicado en el cuadrante. Se ha avisado a los dos agentes.'), $request, (int) $s->id);
    }

    /** Agentes activos de la plantilla, sin la cuenta técnica «admin», por número. */
    private function plantilla()
    {
        return Policia::query()
            ->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->sinCuentaAdmin()->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    public function show(Request $request, int $id)
    {
        $u = $request->user();
        $s = $this->cambios->find($id) ?? abort(404);
        if (! $this->cambios->puedeVer($u, $s)) {
            return redirect()->route('cambios.index')->withErrors(['permiso' => 'No tienes permiso para ver esta solicitud.']);
        }

        $interesado = in_array((int) $u->id, [(int) $s->solicitante_id, (int) $s->destinatario_id], true);
        $pendiente = in_array($s->estado, ['pendiente_destinatario', 'pendiente_aprobaciones'], true);
        $reglas = app(Reglas::class);

        return view('cambios.show', [
            's' => $s, 'sol' => Policia::find($s->solicitante_id), 'dest' => Policia::find($s->destinatario_id),
            'queda' => $this->cambios->comoQueda($s),
            // Quien aprueba (o lo mira sin ser parte del cambio) ve también cómo quedará la dotación y si cumple las reglas.
            'veDotacion' => $pendiente && ($this->cambios->puedeAprobar($s, $u) || ! $interesado), 'soloLee' => $this->cambios->soloLee($s, $u),
            'festivoSol' => $reglas->etiquetaDiaEspecial(substr((string) $s->fecha_solicitante, 0, 10)),
            'festivoDest' => $reglas->etiquetaDiaEspecial(substr((string) $s->fecha_destinatario, 0, 10)),            'aprobador' => $s->aprobacion_supervisor_solicitante_por_id ? Policia::find($s->aprobacion_supervisor_solicitante_por_id) : null,
            'rechazador' => $s->rechazada_por_id ? Policia::find($s->rechazada_por_id) : null,
            'cancelador' => ($s->cancelada_por_id ?? null) ? Policia::find($s->cancelada_por_id) : null,
            'registrador' => ($s->registrado_por_id ?? null) ? Policia::find($s->registrado_por_id) : null,
            'puedeAceptar' => $this->cambios->puedeAceptar($s, $u), 'puedeAprobar' => $this->cambios->puedeAprobar($s, $u),
            'puedeRechazar' => $this->cambios->puedeRechazar($s, $u), 'puedeCancelar' => $this->cambios->puedeCancelar($s, $u),
            'requiereResponsable' => $this->cambios->requiereAprobacionResponsable(),
        ]);
    }

    public function aceptar(Request $request, int $id)
    {
        $estado = null;
        $r = $this->accion(function () use ($request, $id, &$estado) {
            $estado = $this->cambios->aceptar($request->user(), $id)->estado;
        }, $id, 'Has aceptado el cambio. Falta que lo apruebe el administrador o un responsable del cuadrante.');
        if ($estado === 'aprobada') {
            return $this->conDeshacer($r->with('status', 'Has aceptado el cambio y ya está aprobado y aplicado en el cuadrante.'), $request, $id);
        }
        $s = $estado ? $this->cambios->find($id) : null;

        return $s && $this->cambios->puedeAprobar($s, $request->user())
            ? $r->with('status', 'Has aceptado el cambio como agente. Como responsable del cuadrante, ahora puedes aprobarlo con «Aprobar y aplicar».')
            : $r;
    }

    public function aprobar(Request $request, int $id)
    {
        return $this->conDeshacer($this->accion(fn () => $this->cambios->aprobar($request->user(), $id), $id, 'Cambio aprobado y aplicado en el cuadrante.'), $request, $id);
    }

    /** Añade «Deshacer» al mensaje si el cambio quedó aplicado y este usuario puede deshacerlo. */
    private function conDeshacer(RedirectResponse $r, Request $request, int $id): RedirectResponse
    {
        $s = $this->cambios->find($id);
        if ($s && $s->estado === 'aprobada' && $this->cambios->puedeCancelar($s, $request->user())) {
            $r->with('deshacer', Deshacer::datos(route('cambios.cancelar', $id), ['motivo' => Deshacer::MOTIVO],
                '¿Deshacer el cambio? El cuadrante volverá a como estaba.'));
        }

        return $r;
    }

    public function rechazar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->cambios->rechazar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Cambio rechazado.');
    }

    public function cancelar(Request $request, int $id)
    {
        $deshecho = false;
        $r = $this->accion(function () use ($request, $id, &$deshecho) {
            $deshecho = (bool) $this->cambios->cancelar($request->user(), $id)->deshecha;
        }, $id, 'Solicitud cancelada.');

        return $deshecho ? $r->with('status', 'Cambio deshecho: el cuadrante ha vuelto a como estaba.') : $r;
    }

    private function accion(callable $fn, int $id, string $ok)
    {
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route('cambios.show', $id)->withErrors(['cambio' => $e->getMessage()]);
        }

        return redirect()->route('cambios.show', $id)->with('status', $ok);
    }
}
