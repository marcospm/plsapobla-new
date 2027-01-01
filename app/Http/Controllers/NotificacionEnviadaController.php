<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Notificaciones enviadas (solo admin; la ruta lleva rol:admin): todos los avisos de la campana que la app ha
 * mandado a los agentes, con quién los ha leído, y borrarlos para que ya no le salgan.
 */
class NotificacionEnviadaController extends Controller
{
    /** Días hacia atrás que se enseñan. */
    public const DIAS = 60;

    /** Avisos distintos por página (uno mandado a varios agentes cuenta como uno). */
    public const POR_PAGINA = 20;

    /** Máximo de avisos que se borran de una vez. */
    public const MAXIMO = 1500;

    public function index(Request $request): View
    {
        $agente = (int) $request->query('agente', 0);
        $soloSinLeer = $request->query('ver') === 'sin-leer';

        $avisos = fn () => DB::table('app_notificaciones')
            ->where('created_at', '>=', now()->subDays(self::DIAS))
            ->when($agente > 0, fn ($q) => $q->where('user_id', $agente))
            ->when($soloSinLeer, fn ($q) => $q->where('read', false));
        // Primero, qué avisos van en esta página; después se leen solo esos.
        $pagina = $avisos()->selectRaw('left(created_at, 16) as minuto, hash, md5(message) as texto, max(created_at) as ultimo, max(id) as ultimo_id')
            ->groupBy('minuto', 'hash', 'texto')->orderByDesc('ultimo')->orderByDesc('ultimo_id')
            ->paginate(self::POR_PAGINA)->withQueryString();
        $claves = $pagina->getCollection()->map(fn ($g) => "{$g->minuto}|{$g->hash}|{$g->texto}")->flip();
        $filas = $claves->isEmpty() ? collect() : $avisos()
            ->where('created_at', '>=', $pagina->getCollection()->min('minuto').':00')->where('created_at', '<=', $pagina->getCollection()->max('ultimo'))
            ->whereIn(DB::raw('md5(message)'), $pagina->getCollection()->pluck('texto')->unique())
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'user_id', 'type', 'message', 'hash', 'created_at', 'read', 'read_at', 'borrada_en'])
            ->filter(fn ($n) => $claves->has(substr((string) $n->created_at, 0, 16).'|'.$n->hash.'|'.md5((string) $n->message)));

        $agentes = Policia::query()->get(['id', 'username', 'nombre', 'numero_interno'])->keyBy('id');

        return view('notificaciones-enviadas.index', [
            'grupos' => self::agrupar($filas),
            'agentes' => $agentes->sortBy(fn (Policia $p) => $p->numero_interno ?: $p->username, SORT_NATURAL),
            'etiquetas' => $agentes->map(fn (Policia $p) => ($p->numero_interno ? 'Nº '.$p->numero_interno : $p->username).($p->nombre ? ' · '.$p->nombre : '')),
            'agente' => $agente,
            'soloSinLeer' => $soloSinLeer,
            'pagina' => $pagina,
        ]);
    }

    /**
     * Un mismo aviso mandado a varios agentes a la vez (mismo texto y enlace en el mismo minuto) va en un solo grupo.
     *
     * @param  Collection<int, object>  $filas
     * @return Collection<int, array{mensaje: string, tipo: string, hash: ?string, enviado: string, avisos: Collection<int, object>}>
     */
    private static function agrupar(Collection $filas): Collection
    {
        return $filas->groupBy(fn ($n) => substr((string) $n->created_at, 0, 16).'|'.$n->hash.'|'.$n->message)
            ->map(fn (Collection $avisos) => [
                'mensaje' => (string) $avisos->first()->message,
                'tipo' => (string) $avisos->first()->type,
                'hash' => $avisos->first()->hash,
                'enviado' => (string) $avisos->first()->created_at,
                'avisos' => $avisos->values(),
            ])->values();
    }

    /** Borra uno o varios avisos (un agente o todo el grupo): ya no les salen en la campana. */
    public function destroy(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAXIMO],
            'ids.*' => ['string', 'max:100'],
        ])['ids'];
        $mensajes = DB::table('app_notificaciones')->whereIn('id', $ids)->pluck('message')->unique()->take(5)->implode("\n");
        $borrados = DB::table('app_notificaciones')->whereIn('id', $ids)->delete();
        if ($borrados > 0) {
            $u = $request->user();
            DB::table('app_auditoria')->insert(['accion' => 'borrar_notificaciones', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
                'resumen' => "Borradas {$borrados} notificaciones enviadas", 'detalle' => $mensajes]);
        }

        return redirect()->back()->with('status', match ($borrados) {
            0 => 'Esa notificación ya no existía.',
            1 => 'Notificación borrada: ya no le sale al agente.',
            default => "{$borrados} notificaciones borradas: ya no les salen a los agentes.",
        });
    }
}
