<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\ReporteCompensacionService;
use App\Services\ReporteService;
use App\Services\ReporteSolicitudesService;
use App\Services\TipoPermisoService;
use App\Support\Csv;
use App\Support\Fechas;
use App\Support\RelacionHorasExtra;
use Illuminate\Http\Request;

class ReporteController extends Controller
{
    public function __construct(private ReporteService $svc) {}

    public function index()
    {
        return view('reportes.index', ['tipos' => ReporteService::TIPOS, 'verSolicitudes' => ReporteSolicitudesService::puedeVer(request()->user())]);
    }

    private static function fecha(?string $v): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? $v : null;
    }

    public function ver(Request $request, string $tipo)
    {
        abort_unless(isset(ReporteService::TIPOS[$tipo]), 404);
        $desde = self::fecha($request->query('desde'));
        $hasta = self::fecha($request->query('hasta'));
        // Turnos extra, servicios especiales y prolongaciones van en el mismo reporte: por defecto, todo.
        $todas = array_keys(ReporteService::CLASES_EXTRA);
        $clases = $tipo === 'turnos-extra' ? (array_values(array_intersect($todas, (array) $request->query('tipos', $todas))) ?: $todas) : $todas;
        $filtroClases = $clases === $todas ? [] : ['tipos' => $clases];
        $partidas = $this->svc->partidas($tipo, $desde, $hasta, $clases);
        if ($request->query('formato') === 'csv') {
            $nums = Policia::pluck('numero_interno', 'id');

            // En horas extra, además, de qué son y, en las prolongaciones, si contaban para las horas extra.
            $extra = $tipo === 'turnos-extra';

            return Csv::descargar('reporte-'.$tipo.'-'.date('Y-m-d'), ['Fecha', 'Lugar', 'Detalle', 'Horario', 'Horas', 'Agentes', ...($extra ? ['Tipo', 'Cuenta para horas extra'] : [])],
                array_map(fn ($p) => [$p['fecha'], $p['lugar'], $p['detalle'], $p['horario'], (float) $p['horas'],
                    collect($p['agentes'])->map(fn ($id) => 'Nº '.($nums[$id] ?? $id))->implode(', '), ...($extra ? [ReporteService::CLASES_EXTRA[$p['clase']], isset($p['cuentaExtra']) ? ($p['cuentaExtra'] ? 'Sí' : 'No') : ''] : [])], $partidas));
        }
        $resumen = null;
        $sel = null;
        if ($request->has('generar')) {
            $sel = array_map('strval', (array) $request->query('sel', []));
            $elegidas = array_values(array_filter($partidas, fn ($p) => in_array($p['id'], $sel, true)));
            if (! $elegidas) {
                return redirect()->route('reportes.ver', [$tipo] + $request->only('desde', 'hasta') + $filtroClases)->withErrors(['sel' => 'Selecciona al menos una línea para generar el reporte.']);
            }
            $resumen = $this->svc->resumen($elegidas);
        }
        // Las horas extra salen resumidas (la hoja mensual del tablón) si no se pide el detallado.
        $resumido = $resumen && $tipo === 'turnos-extra' && $request->query('modo') !== 'detallado';

        return view('reportes.ver', ['resumido' => $resumido, 'relacion' => $resumido ? RelacionHorasExtra::hoja($resumen['agentes'], $desde, $hasta) : null, 'clases' => $clases, 'filtroClases' => $filtroClases, 'periodos' => ReporteService::periodos(Fechas::hoy()),
            'tipo' => $tipo, 'titulo' => ReporteService::TIPOS[$tipo][0], 'partidas' => $partidas, 'resumen' => $resumen,
            'sel' => $sel, 'desde' => $desde, 'hasta' => $hasta, 'nums' => Policia::pluck('numero_interno', 'id')]);
    }

    /** Permisos, ausencias y cambios: AP, vacaciones, cambios, compensación y bajas, con filtros y resumen por agente. */
    public function solicitudes(Request $request, ReporteSolicitudesService $svc)
    {
        abort_unless(ReporteSolicitudesService::puedeVer($request->user()), 403);
        $todos = array_keys(ReporteSolicitudesService::TIPOS);
        $tipos = array_values(array_intersect($todos, (array) $request->query('tipos', $todos))) ?: $todos;
        $agente = (int) $request->query('agente') ?: null;
        $estado = isset(ReporteSolicitudesService::ESTADOS[$request->query('estado')]) ? $request->query('estado') : null;
        $desde = self::fecha($request->query('desde'));
        $hasta = self::fecha($request->query('hasta'));
        // De los permisos, qué tipos (por defecto todos; si se marcan todos, es como no filtrar).
        $tiposPermiso = TipoPermisoService::nombres();
        $todosPermiso = array_map('intval', array_keys($tiposPermiso));
        $permisoElegidos = array_values(array_intersect($todosPermiso, array_map('intval', (array) $request->query('ptipos', $todosPermiso)))) ?: $todosPermiso;
        $filtroPermiso = in_array('permisos', $tipos, true) && count($permisoElegidos) < count($todosPermiso) ? $permisoElegidos : null;
        $filtros = array_filter(['tipos' => $tipos === $todos ? null : $tipos, 'ptipos' => $filtroPermiso, 'agente' => $agente, 'estado' => $estado, 'desde' => $desde, 'hasta' => $hasta]);
        $lineas = $svc->lineas($tipos, $agente, $estado, $desde, $hasta, $filtroPermiso);
        $nums = Policia::pluck('numero_interno', 'id');

        if ($request->query('formato') === 'csv') {
            return Csv::descargar('reporte-permisos-ausencias-cambios-'.date('Y-m-d'), ['Tipo', 'Fecha', 'Año', 'Agente(s)', 'Detalle', 'Estado', 'Días'],
                array_map(fn ($l) => [$l['tipoLabel'], $l['fecha'], $l['anio'] ?? '', collect($l['agentes'])->map(fn ($id) => 'Nº '.($nums[$id] ?? $id))->implode(', '),
                    $l['detalle'], $l['estadoLabel'], $l['dias'] ?? ''], $lineas));
        }
        $resumen = null;
        $sel = null;
        if ($request->has('generar')) {
            $sel = array_map('strval', (array) $request->query('sel', []));
            $elegidas = array_values(array_filter($lineas, fn ($l) => in_array($l['id'], $sel, true)));
            if (! $elegidas) {
                return redirect()->route('reportes.solicitudes', $filtros)->withErrors(['sel' => 'Selecciona al menos una línea para generar el reporte.']);
            }
            $resumen = $svc->resumen($elegidas);
        }
        $agentes = Policia::where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->sinCuentaAdmin()
            ->get(['id', 'numero_interno', 'nombre', 'username'])->sortBy(fn ($p) => [(int) $p->numero_interno, (string) $p->numero_interno])->values();

        return view('reportes.solicitudes', ['lineas' => $lineas, 'resumen' => $resumen, 'sel' => $sel, 'tipos' => $tipos, 'agente' => $agente,
            'estado' => $estado, 'desde' => $desde, 'hasta' => $hasta, 'filtros' => $filtros, 'nums' => $nums, 'agentes' => $agentes,
            'tiposPermiso' => $tiposPermiso, 'permisoElegidos' => $permisoElegidos]);
    }

    /** Compensación dada a cada agente, por tipo (formación, horas extra…). */
    public function compensacion(Request $request, ReporteCompensacionService $svc)
    {
        abort_unless(ReporteCompensacionService::puedeVer($request->user()), 403);
        $tipos = ReporteCompensacionService::tipos();
        $todos = array_map('strval', array_keys($tipos));
        $elegidos = array_values(array_intersect($todos, (array) $request->query('tipos', $todos))) ?: $todos;
        $filtroTipos = count($elegidos) < count($todos) ? $elegidos : null;
        $agente = (int) $request->query('agente') ?: null;
        $desde = self::fecha($request->query('desde'));
        $hasta = self::fecha($request->query('hasta'));
        $lineas = $svc->lineas($filtroTipos, $agente, $desde, $hasta);
        $todosAgentes = Policia::query()->get();
        $etiquetas = $todosAgentes->mapWithKeys(fn (Policia $p) => [(int) $p->id => $p->etiqueta()])->all();
        if ($request->query('formato') === 'csv') {
            return Csv::descargar('reporte-compensacion-por-tipo-'.date('Y-m-d'), ['Fecha', 'Agente', 'Tipo', 'Días', 'Horas', 'Motivo', 'Lo puso'],
                array_map(fn (array $l) => [$l['fecha'], $etiquetas[$l['agente']] ?? $l['agente'], $l['tipoLabel'], $l['dias'], $l['minutos'] / 60.0, $l['motivo'], $l['autor']], $lineas));
        }

        return view('reportes.compensacion', ['svc' => $svc, 'tipos' => $tipos, 'elegidos' => $elegidos, 'agente' => $agente, 'desde' => $desde, 'hasta' => $hasta,
            'filtros' => array_filter(['tipos' => $filtroTipos, 'agente' => $agente, 'desde' => $desde, 'hasta' => $hasta]), 'lineas' => $lineas, 'resumen' => $svc->resumen($lineas), 'etiquetas' => $etiquetas,
            'agentes' => $todosAgentes->reject(fn (Policia $p) => $p->eliminado || $p->esCuentaAdmin())->sortBy(fn (Policia $p) => [(int) $p->numero_interno, (string) $p->numero_interno])->values()]);
    }

    public function balance(Request $request)
    {
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? $request->query('mes') : null;
        $cat = in_array($request->query('cat'), ['Policía', 'Oficial'], true) ? $request->query('cat') : 'all';
        $q = trim((string) $request->query('q'));
        // Año natural (la prioridad se cuenta por año). Por defecto, el actual; se puede elegir el siguiente o el anterior.
        $actual = (int) substr(Fechas::hoy(), 0, 4);
        $anios = [$actual - 1, $actual, $actual + 1];
        $anio = in_array((int) $request->query('anio'), $anios, true) ? (int) $request->query('anio') : $actual;
        if ($mes) {
            $anio = (int) substr($mes, 0, 4);
        }

        $balance = $this->svc->balance($mes, $q, $cat, $anio);
        if ($request->query('formato') === 'csv') {
            return Csv::descargar('balance-'.($mes ?: $anio), ['Prioridad', 'Nº', 'Nombre', 'Categoría', 'Turnos extra (h)', 'Otro municipio (h)', 'Prolongaciones (h)', 'Servicios especiales (h)', 'Total (h)'],
                array_map(fn ($r) => [$r['prioridad'], $r['p']->numero_interno, $r['p']->nombre, $r['p']->categoria,
                    (float) $r['s']['extra'], (float) $r['s']['mun'], (float) $r['s']['prol'], (float) $r['s']['esp'], (float) $r['s']['total']], $balance['filas']));
        }

        return view('reportes.balance', $balance + ['mes' => $mes, 'cat' => $cat, 'q' => $q, 'anio' => $anio, 'anios' => array_values(array_unique([...$anios, $anio]))]);
    }
}
