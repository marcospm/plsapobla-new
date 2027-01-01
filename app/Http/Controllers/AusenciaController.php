<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AusenciaService;
use App\Services\BajaService;
use App\Services\DiasCompensacionService;
use App\Services\PendientesService;
use App\Services\TipoPermisoService;
use App\Support\Ausencias;
use App\Support\CuadranteMensual;
use App\Support\Deshacer;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\PestanasLista;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pantallas comunes de AP, compensación y bajas: listado, nueva, detalle y acciones.
 * Cada hija define su servicio y sus textos en cfg().
 */
abstract class AusenciaController extends Controller
{
    abstract protected function servicio(): AusenciaService;

    /**
     * ruta (prefijo de nombres), modo (turno|rango), titulo, corto, nueva, clave (conflictos),
     * aplicada (texto del paso 3), y textos de los mensajes.
     */
    abstract protected function cfg(): array;

    abstract protected function crear(Policia $user, array $data): object;

    /** Línea bajo el título del listado (días que quedan…). */
    protected function resumen(Policia $user): ?string
    {
        return null;
    }

    /** Puede elegir el agente en «Nueva» (solicitud en nombre de otro): el administrador y los responsables del cuadrante. */
    protected function puedeElegirAgente(Policia $user): bool
    {
        return AusenciaService::puedePedirPorOtros($user);
    }

    /** Ve en el listado las solicitudes de todos: el administrador y los responsables del cuadrante. */
    protected function veTodas(Policia $user): bool
    {
        return $user->gestionaCuadrante();
    }

    /** La solicitud guarda un motivo (la búsqueda del listado también mira en él). Las vacaciones no tienen. */
    protected function tieneMotivo(): bool
    {
        return true;
    }

    /** Agentes activos de la plantilla, sin la cuenta técnica «admin», por número. */
    protected function plantilla()
    {
        return Policia::query()
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->sinCuentaAdmin()
            ->get()->sortBy(fn ($p) => [is_numeric($p->numero_interno) ? (int) $p->numero_interno : PHP_INT_MAX, (string) $p->nombre])->values();
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $cfg = $this->cfg();
        $svc = $this->servicio();
        $rango = $cfg['modo'] === 'rango';
        $q = [
            'estado' => (string) $request->query('estado', 'all'),
            'desde' => (string) $request->query('desde', ''),
            'hasta' => (string) $request->query('hasta', ''),
            'texto' => trim((string) $request->query('texto', '')),
            // Permisos: filtrar por tipo de permiso.
            'tipo' => ! empty($cfg['permiso']) && ctype_digit((string) $request->query('tipo', '')) ? (string) $request->query('tipo') : '',
        ];
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        $pestanas = new PestanasLista($request, $user, PestanasLista::etiquetaDe($user));

        $qBase = DB::table($svc::TABLA.' as s')
            ->leftJoin('policias as p', 'p.id', '=', 's.solicitante_id')
            ->select('s.*', 'p.numero_interno', 'p.nombre')
            ->when(! $this->veTodas($user), fn ($w) => $w->whereIn('s.solicitante_id', [(int) $user->id, ...$user->idsACargo()]))
            ->when($q['estado'] !== 'all' && isset(Ausencias::ESTADOS[$q['estado']]), fn ($w) => $w->where('s.estado', $q['estado']))
            ->when($fecha($q['desde']), fn ($w) => $w->where($rango ? 's.fecha_fin' : 's.fecha', '>=', $q['desde']))
            ->when($fecha($q['hasta']), fn ($w) => $w->where($rango ? 's.fecha_inicio' : 's.fecha', '<=', $q['hasta']))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w
                ->where('p.numero_interno', 'like', '%'.$q['texto'].'%')
                ->orWhere('p.nombre', 'like', '%'.$q['texto'].'%')
                ->when($this->tieneMotivo(), fn ($w) => $w->orWhere('s.motivo', 'like', '%'.$q['texto'].'%'))))
            ->when($q['tipo'] !== '', fn ($w) => $w->where('s.tipo_permiso_id', (int) $q['tipo']))
            ->orderByDesc('s.id');
        // La lista, según la pestaña. Lo de arriba sale en las dos: es lo que está por hacer o por leer.
        $lista = (clone $qBase)->when(! $pestanas->otros, fn ($w) => $w->where('s.solicitante_id', $user->id))
            ->when($pestanas->otros && ! $this->veTodas($user), fn ($w) => $w->where('s.solicitante_id', '!=', $user->id));

        // Arriba, lo que espera tu aprobación (sin el paso del compañero de un cambio de turno).
        $pendientes = collect();
        if ($cfg['flujoAprobacion'] ?? false) {
            $pendientes = (clone $qBase)->where('s.estado', 'pendiente_aprobacion')->orderByDesc('s.id')->get()
                ->filter(fn ($s) => $svc->puedeAprobar($s, $user))->values();
        }
        // El responsable de unos agentes ve arriba lo que han pedido, falta aprobar y no ha marcado como leído.
        $sinLeer = collect(app(PendientesService::class)->deMisAgentesParaLeer($user))->where('tipo', $cfg['ruta'])->pluck('id');
        $paraLeer = $sinLeer->isEmpty() ? collect() : (clone $qBase)->whereIn('s.id', $sinLeer)->get();
        if ($pestanas->otros) {
            $lista->whereNotIn('s.id', $pendientes->concat($paraLeer)->pluck('id'));
        }
        $lista = $lista->paginate(10)->withQueryString();

        return view('ausencias.index', [
            'lista' => $lista, 'pendientes' => $pendientes, 'paraLeer' => $paraLeer, 'pestanas' => $pestanas, 'q' => $q, 'cfg' => $cfg, 'resumen' => $this->resumen($user),
            'tiposFiltro' => ! empty($cfg['permiso']) ? TipoPermisoService::nombres() : null,
            // Compensación: quien la gestiona abre desde aquí la cuenta de cualquier agente.
            'agentesCompensacion' => $cfg['ruta'] === 'compensacion' && app(DiasCompensacionService::class)->puedeGestionar($user) ? $this->plantilla() : null,
        ]);
    }

    public function create(Request $request)
    {
        // ?fecha=AAAA-MM-DD (p. ej. desde un día de «Mi cuadrante») deja la fecha puesta.
        $fecha = (string) $request->query('fecha', '');

        $cfg = $this->cfg();

        return view('ausencias.nueva', ['cfg' => $cfg, 'hoy' => Fechas::hoy(), 's' => null,
            'fechaInicial' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : '',
            'agentes' => $this->puedeElegirAgente($request->user()) ? $this->plantilla() : null,
            'diasConTurno' => app(Ausencias::class)->proximosDiasConTurno((int) $request->user()->id, Fechas::hoy(), $cfg['fechaMax'] ?? null, 20, $cfg['inicioMinimo'] ?? null, $cfg['clave'])]);
    }

    /** Turnos de trabajo del día y avisos de conflicto (formulario de nueva solicitud). */
    public function turnos(Request $request, Ausencias $ausencias)
    {
        $fecha = (string) $request->query('fecha', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! Fechas::anioPosible($fecha)) {
            return response()->json(['turnos' => [], 'dia' => '', 'conflictos' => []]);
        }
        $uid = (int) $request->user()->id;
        if ((int) $request->query('policia_id') > 0 && $this->puedeElegirAgente($request->user())) {
            $uid = (int) $request->query('policia_id');
        }
        $hasta = (string) $request->query('hasta', '');
        $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) && $hasta >= $fecha && Fechas::anioPosible($hasta) ? $hasta : null;

        return response()->json([
            'dia' => Fechas::conDia($fecha),
            'turnos' => array_map(fn ($t) => ['value' => $t, 'label' => CuadranteMensual::labelTurno($t)], $ausencias->turnosTrabajo($uid, $fecha)),
            'conflictos' => [...self::conflictosPara($request, $uid, $ausencias->conflictos($this->cfg()['clave'], $uid, $fecha, $hasta, $this->excluirAlEditar($request))),
                ...array_filter([$ausencias->avisoSantAntoni($this->cfg()['clave'], $fecha, $hasta)])],
            'anios' => $this->aniosPara($request, $uid, $fecha),
            'saldos' => $this->saldosPara($request, $uid, $fecha),
        ]);
    }

    /**
     * Años de los que se pueden gastar los días (AP y vacaciones; en los AP, el que toca) con lo que le queda al agente en cada uno.
     *
     * @return list<array{anio: int, texto: string}>
     */
    protected function aniosPara(Request $request, int $uid, string $fecha): array
    {
        $agente = isset($this->cfg()['anio']) ? Policia::find($uid) : null;
        if (! $agente) {
            return [];
        }
        $opciones = $this->servicio()->opcionesPara($request->user(), $agente, $fecha, (int) $request->query('excluir') ?: null);

        return array_map(fn (int $y, string $texto) => ['anio' => $y, 'texto' => $texto], array_keys($opciones), $opciones);
    }

    /**
     * Lo que le queda al agente de cada año (AP y vacaciones), solo informativo.
     *
     * @return list<array{anio: int, texto: string, toca: bool}>
     */
    protected function saldosPara(Request $request, int $uid, string $fecha): array
    {
        $agente = isset($this->cfg()['anio']) ? Policia::find($uid) : null;

        return $agente ? $this->servicio()->saldos($request->user(), $agente, $fecha, (int) $request->query('excluir') ?: null) : [];
    }

    /** Tus días gastados y los que te quedan de cada año (AP y vacaciones). Los de todos están en Gestión de policías. */
    public function diasPorAnio(Request $request)
    {
        return view('ausencias.dias-por-anio', ['cfg' => $this->cfg(), 'dias' => $this->servicio()->diasPorAnio($request->user())]);
    }

    /** El administrador o un responsable del cuadrante cambia el año del que gasta días un AP o unas vacaciones (también aprobados). */
    public function cambiarAnio(Request $request, int $id)
    {
        $anio = (int) $request->validate(['anio' => ['required', 'integer']])['anio'];

        return $this->accion(fn () => $this->servicio()->cambiarAnio($request->user(), $id, $anio), $id, "Año cambiado a {$anio}.");
    }

    /**
     * Con otro agente elegido, los conflictos hablan de él («Nº 104: ya tiene…») y no de quien rellena el formulario.
     *
     * @param  list<string>  $conflictos
     * @return list<string>
     */
    protected static function conflictosPara(Request $request, int $uid, array $conflictos): array
    {
        if ($uid === (int) $request->user()->id) {
            return $conflictos;
        }
        $etiqueta = Policia::find($uid)?->etiqueta() ?? (string) $uid;

        return array_map(fn (string $c) => 'Nº '.$etiqueta.': '.AusenciaService::enTercera($c), $conflictos);
    }

    /**
     * Al editar, la propia solicitud no sale como conflicto (?excluir=id).
     *
     * @return array<string, int>
     */
    protected function excluirAlEditar(Request $request): array
    {
        $id = (int) $request->query('excluir');

        return $id > 0 ? [$this->cfg()['excluir'] => $id] : [];
    }

    /** Editar una solicitud pendiente: la suya el agente; cualquiera, el admin y los responsables del cuadrante. */
    public function edit(Request $request, int $id)
    {
        $cfg = $this->cfg();
        $s = $this->servicio()->find($id) ?? abort(404);
        if (! $this->servicio()->puedeEditar($s, $request->user())) {
            return redirect()->route($cfg['ruta'].'.show', $id)->withErrors(['solicitud' => 'Solo se puede editar una solicitud pendiente. Si ya está resuelta, cancélala y pide otra.']);
        }

        return view('ausencias.nueva', ['cfg' => ['nueva' => 'Editar solicitud de '.$cfg['corto']] + $cfg, 'hoy' => Fechas::hoy(), 's' => $s]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'turno' => ['required', 'string', 'max:40'],
            'motivo' => [$this->cfg()['motivoObligatorio'] ?? true ? 'required' : 'nullable', 'string', 'max:1000'],
        ], ['turno.required' => 'Indica un día y turno de trabajo válidos.']);
        $svc = $this->servicio();
        if (! method_exists($svc, 'editar')) {
            abort(404);
        }
        try {
            $svc->editar($request->user(), $id, $data['fecha'], $data['turno'], (string) ($data['motivo'] ?? ''));
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route($this->cfg()['ruta'].'.show', $id)->with('status', 'Solicitud actualizada. Sigue pendiente de aprobación.');
    }

    public function store(Request $request)
    {
        $rango = $this->cfg()['modo'] === 'rango';
        $data = $request->validate(['policia_id' => ['nullable', 'integer']] + ($rango ? [
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d'],
            'motivo' => [($this->cfg()['sinMotivo'] ?? false) ? 'nullable' : 'required', 'string', 'max:1000'],
            'anio' => ['nullable', 'integer'],
        ] : [
            'fecha' => ['required', 'date_format:Y-m-d'],
            'turno' => ['required', 'string', 'max:40'],
            'motivo' => [$this->cfg()['motivoObligatorio'] ?? true ? 'required' : 'nullable', 'string', 'max:1000'],
        ]), ['turno.required' => 'Indica un día y turno de trabajo válidos.']);

        try {
            $s = $this->crear($request->user(), $data);
        } catch (ErrorNegocio $e) {
            if ($e->solicitudId) {
                return redirect()->route($this->cfg()['ruta'].'.show', $e->solicitudId)->withErrors(['solicitud' => $e->getMessage()]);
            }

            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route($this->cfg()['ruta'].'.show', $s->id)
            ->with('status', $s->estado === 'aprobada' ? $this->cfg()['creadaAprobada'] : $this->cfg()['creada']);
    }

    public function show(Request $request, int $id, Ausencias $ausencias)
    {
        $user = $request->user();
        $cfg = $this->cfg();
        $svc = $this->servicio();
        $s = $svc->find($id) ?? abort(404);
        if (! $svc->puedeVer($user, (int) $s->solicitante_id)) {
            return redirect()->route($cfg['ruta'].'.index')->withErrors(['solicitud' => 'No tienes permiso para ver esta solicitud.']);
        }
        $puedeAprobar = $svc->puedeAprobar($s, $user);
        $rango = $cfg['modo'] === 'rango';
        $excluir = [$cfg['excluir'] => $id];
        $avisos = $puedeAprobar
            ? $ausencias->conflictos($cfg['clave'], (int) $s->solicitante_id,
                substr($rango ? $s->fecha_inicio : $s->fecha, 0, 10), $rango ? substr($s->fecha_fin, 0, 10) : null, $excluir)
            : [];
        $diaEspecial = $puedeAprobar && $cfg['clave'] === 'ap' ? app(Reglas::class)->etiquetaDiaEspecial((string) $s->fecha) : null;
        if ($diaEspecial) {
            array_unshift($avisos, app(Reglas::class)->avisoDiaEspecial((string) $s->fecha));
        }

        // AP y vacaciones: de qué año son los días que gasta y a cuál lo puede cambiar quien gestiona el cuadrante.
        $agente = Policia::find($s->solicitante_id);
        $anio = isset($cfg['anio']) ? $svc->anioDe($s) : null;
        if ($anio && $puedeAprobar && ($sinCupo = $svc->avisoSinCupo($s))) {
            $avisos[] = $sinCupo;
        }
        $cambiaAnio = $anio && $agente && $user->gestionaCuadrante() && in_array($s->estado, ['pendiente_aprobacion', 'aprobada'], true);

        return view('ausencias.show', [
            'anio' => $anio,
            'aniosElegibles' => $cambiaAnio ? $svc->opcionesAnio($agente, substr((string) ($rango ? $s->fecha_inicio : $s->fecha), 0, 10), (int) $agente->id === (int) $user->id, $id, true) : [],
            's' => $s,
            'cfg' => $cfg,
            'agente' => $agente,
            'puedeAprobar' => $puedeAprobar,
            'soloLee' => $user->soloLeeLasDe((int) $s->solicitante_id),
            'puedeCancelar' => $svc->puedeCancelar($s, $user),
            'puedeEditar' => $svc->puedeEditar($s, $user),
            'avisos' => $avisos,
            'diaEspecial' => $diaEspecial,
        ]);
    }

    public function aprobar(Request $request, int $id)
    {
        $respuesta = $this->accion(fn () => $this->servicio()->aprobar($request->user(), $id), $id, $this->cfg()['aprobada']);
        $s = $this->servicio()->find($id);
        if ($s && $s->estado === 'aprobada' && $this->servicio()->puedeCancelar($s, $request->user())) {
            $respuesta->with('deshacer', Deshacer::datos(route($this->cfg()['ruta'].'.cancelar', $id), ['motivo' => Deshacer::MOTIVO],
                '¿Deshacer la aprobación? La solicitud quedará cancelada y el cuadrante volverá a como estaba. Se avisará al agente.'.($this->cfg()['ruta'] === 'bajas' ? ' '.BajaService::AL_DESHACER : '')));
        }

        return $respuesta;
    }

    public function rechazar(Request $request, int $id)
    {
        $motivo = (string) $request->input('motivo', '');

        return $this->accion(fn () => $this->servicio()->rechazar($request->user(), $id, $motivo), $id, 'Solicitud rechazada.');
    }

    public function cancelar(Request $request, int $id)
    {
        $motivo = (string) $request->input('motivo', '');

        return $this->accion(fn () => $this->servicio()->cancelar($request->user(), $id, $motivo), $id, 'Solicitud cancelada.', true);
    }

    protected function accion(callable $fn, int $id, string $ok, bool $alListado = false)
    {
        $ruta = $this->cfg()['ruta'];
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route("{$ruta}.show", $id)->withErrors(['solicitud' => $e->getMessage()]);
        }

        return $alListado
            ? redirect()->route("{$ruta}.index")->with('status', $ok)
            : redirect()->route("{$ruta}.show", $id)->with('status', $ok);
    }
}
