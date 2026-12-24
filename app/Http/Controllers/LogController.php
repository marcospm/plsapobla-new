<?php

namespace App\Http\Controllers;

use App\Support\RegistroLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Registro de errores (solo admin; la ruta lleva rol:admin): los errores del registro de la aplicación con su traza, filtrables por
 * tipo de excepción, nivel y texto, para descargar el archivo o vaciarlo.
 */
class LogController extends Controller
{
    public const POR_PAGINA = 25;

    /** Filtro «Sin excepción»: entradas que solo llevan un mensaje. */
    public const SIN_TIPO = '-';

    public function __construct(private RegistroLog $registro) {}

    public function index(Request $request): View
    {
        $q = [
            'tipo' => (string) $request->query('tipo', ''),
            'nivel' => in_array($request->query('nivel'), ['avisos', 'todos'], true) ? (string) $request->query('nivel') : '',
            'texto' => trim((string) $request->query('texto', '')),
        ];
        $niveles = match ($q['nivel']) {
            'avisos' => [...RegistroLog::NIVELES_ERROR, 'warning'],
            'todos' => null,
            default => RegistroLog::NIVELES_ERROR,
        };
        $delNivel = $this->registro->entradas()->filter(fn (array $e) => $niveles === null || in_array($e['nivel'], $niveles, true));
        $tipos = $delNivel->countBy(fn (array $e) => $e['tipo'] ?? self::SIN_TIPO)->sortDesc();

        $lista = $delNivel
            ->when($q['tipo'] !== '', fn ($c) => $c->filter(fn (array $e) => ($e['tipo'] ?? self::SIN_TIPO) === $q['tipo']))
            ->when($q['texto'] !== '', fn ($c) => $c->filter(fn (array $e) => str_contains(mb_strtolower($e['mensaje'].' '.$e['ref'].' '.$e['url'].' '.$e['lugar']), mb_strtolower($q['texto']))))
            ->values();
        $pagina = max(1, (int) $request->query('page', 1));

        return view('logs.index', [
            'q' => $q,
            'tipos' => $tipos,
            'lista' => new LengthAwarePaginator($lista->forPage($pagina, self::POR_PAGINA)->values(), $lista->count(), self::POR_PAGINA, $pagina,
                ['path' => $request->url(), 'query' => array_filter($q)]),
            'tamano' => $this->registro->tamano(),
            'recortado' => $this->registro->recortado(),
        ]);
    }

    public function descargar(): BinaryFileResponse|RedirectResponse
    {
        if ($this->registro->tamano() === 0) {
            return redirect()->route('logs.index')->with('status', 'El registro está vacío: no hay nada que descargar.');
        }

        return response()->download($this->registro->ruta(), 'laravel-'.date('Y-m-d-His').'.log');
    }

    public function vaciar(Request $request): RedirectResponse
    {
        $tamano = $this->registro->tamano();
        $errores = $this->registro->entradas()->whereIn('nivel', RegistroLog::NIVELES_ERROR)->count();
        $this->registro->vaciar();
        $u = $request->user();
        DB::table('app_auditoria')->insert(['accion' => 'vaciar_logs', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'resumen' => 'Registro de la aplicación vaciado', 'detalle' => "{$errores} errores · ".number_format($tamano / 1024, 0, ',', '.').' KB', 'canal' => 'app']);

        return redirect()->route('logs.index')->with('status', 'Registro vaciado. Los errores nuevos irán apareciendo aquí.');
    }
}
