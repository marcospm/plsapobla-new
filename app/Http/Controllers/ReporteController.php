<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\ReporteService;
use App\Support\Csv;
use App\Support\Fechas;
use Illuminate\Http\Request;

class ReporteController extends Controller
{
    public function __construct(private ReporteService $svc) {}

    public function index()
    {
        return view('reportes.index', ['tipos' => ReporteService::TIPOS]);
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
        $partidas = $this->svc->partidas($tipo, $desde, $hasta);
        if ($request->query('formato') === 'csv') {
            $nums = Policia::pluck('numero_interno', 'id');

            // En las prolongaciones, además, si contaban para las horas extra.
            $prol = $tipo === 'prolongacion';

            return Csv::descargar('reporte-'.$tipo.'-'.date('Y-m-d'), ['Fecha', 'Lugar', 'Detalle', 'Horario', 'Horas', 'Agentes', ...($prol ? ['Cuenta para horas extra'] : [])],
                array_map(fn ($p) => [$p['fecha'], $p['lugar'], $p['detalle'], $p['horario'], (float) $p['horas'],
                    collect($p['agentes'])->map(fn ($id) => 'Nº '.($nums[$id] ?? $id))->implode(', '), ...($prol ? [($p['cuentaExtra'] ?? false) ? 'Sí' : 'No'] : [])], $partidas));
        }
        $resumen = null;
        $sel = null;
        if ($request->has('generar')) {
            $sel = array_map('strval', (array) $request->query('sel', []));
            $elegidas = array_values(array_filter($partidas, fn ($p) => in_array($p['id'], $sel, true)));
            if (! $elegidas) {
                return redirect()->route('reportes.ver', [$tipo] + $request->only('desde', 'hasta'))->withErrors(['sel' => 'Selecciona al menos una línea para generar el reporte.']);
            }
            $resumen = $this->svc->resumen($elegidas);
        }

        return view('reportes.ver', ['tipo' => $tipo, 'titulo' => ReporteService::TIPOS[$tipo][0], 'partidas' => $partidas, 'resumen' => $resumen,
            'sel' => $sel, 'desde' => $desde, 'hasta' => $hasta, 'nums' => Policia::pluck('numero_interno', 'id')]);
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
            return Csv::descargar('balance-'.($mes ?: $anio), ['Prioridad', 'Nº', 'Nombre', 'Categoría', 'Turnos extra (h)', 'Otro municipio (h)', 'Prolongaciones (h)', 'Específicos (h)', 'Total (h)'],
                array_map(fn ($r) => [$r['prioridad'], $r['p']->numero_interno, $r['p']->nombre, $r['p']->categoria,
                    (float) $r['s']['extra'], (float) $r['s']['mun'], (float) $r['s']['prol'], (float) $r['s']['esp'], (float) $r['s']['total']], $balance['filas']));
        }

        return view('reportes.balance', $balance + ['mes' => $mes, 'cat' => $cat, 'q' => $q, 'anio' => $anio, 'anios' => array_values(array_unique([...$anios, $anio]))]);
    }
}
