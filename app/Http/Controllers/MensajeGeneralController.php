<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Mensajes generales: el administrador escribe un aviso para toda la plantilla y cada agente lo ve al entrar
 * (en una ventana que tapa cualquier pantalla) hasta que pulsa «Marcar como leído». Si tiene varios, salen de uno en uno.
 */
class MensajeGeneralController extends Controller
{
    /** Lista de mensajes con quién los ha leído y quién no (solo admin; la ruta lleva rol:admin). */
    public function index(): View
    {
        $plantilla = self::destinatarios()->get(['id', 'username', 'nombre', 'numero_interno'])
            ->sortBy(fn (Policia $p) => $p->numero_interno ?: $p->username, SORT_NATURAL)->values();

        $leidos = DB::table('app_mensajes_generales_leidos as l')->join('policias as p', 'p.id', '=', 'l.policia_id')
            ->orderBy('l.leido_en')->get(['l.mensaje_id', 'l.policia_id', 'l.leido_en', 'p.username', 'p.nombre', 'p.numero_interno'])
            ->groupBy('mensaje_id');

        return view('mensajes-generales.index', [
            'lista' => DB::table('app_mensajes_generales')->orderByDesc('created_at')->orderByDesc('id')->get(),
            'leidos' => $leidos,
            'plantilla' => $plantilla,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate(['titulo' => ['required', 'string', 'max:150'], 'texto' => ['required', 'string', 'max:5000']]);
        DB::table('app_mensajes_generales')->insert([
            'titulo' => trim($d['titulo']), 'texto' => trim($d['texto']), 'activo' => true,
            'autor_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return redirect()->route('mensajes-generales.index')->with('status', 'Mensaje publicado. Cada agente lo verá al entrar hasta que lo marque como leído.');
    }

    /**
     * Cambia el título y el texto. Quien aún no lo ha leído ve ya la versión nueva; a quien lo marcó como leído
     * no le vuelve a salir.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $m = DB::table('app_mensajes_generales')->where('id', $id)->first() ?? abort(404);
        $d = $request->validate(['titulo' => ['required', 'string', 'max:150'], 'texto' => ['required', 'string', 'max:5000']]);
        $titulo = trim($d['titulo']);
        $texto = trim($d['texto']);
        if ($titulo === $m->titulo && $texto === $m->texto) {
            return redirect()->to(route('mensajes-generales.index').'#mg-'.$id)->with('status', 'No había cambios en el mensaje.');
        }
        DB::table('app_mensajes_generales')->where('id', $id)->update(['titulo' => $titulo, 'texto' => $texto, 'editado_en' => now(), 'updated_at' => now()]);

        return redirect()->to(route('mensajes-generales.index').'#mg-'.$id)
            ->with('status', 'Mensaje editado. Quien aún no lo ha leído ya ve el texto nuevo.');
    }

    /** Lo retira (deja de salir a quien no lo ha leído) o lo vuelve a publicar. */
    public function activar(Request $request, int $id): RedirectResponse
    {
        $m = DB::table('app_mensajes_generales')->where('id', $id)->first() ?? abort(404);
        DB::table('app_mensajes_generales')->where('id', $id)->update(['activo' => ! $m->activo, 'updated_at' => now()]);

        return redirect()->route('mensajes-generales.index')->with('status', $m->activo ? 'Mensaje retirado: ya no sale a nadie.' : 'Mensaje publicado de nuevo.');
    }

    public function destroy(int $id): RedirectResponse
    {
        DB::table('app_mensajes_generales')->where('id', $id)->delete();

        return redirect()->route('mensajes-generales.index')->with('status', 'Mensaje borrado.');
    }

    /** El agente marca el mensaje como leído y ya no le vuelve a salir. */
    public function leer(Request $request, int $id): RedirectResponse
    {
        abort_unless(DB::table('app_mensajes_generales')->where('id', $id)->exists(), 404);
        DB::table('app_mensajes_generales_leidos')->insertOrIgnore(['mensaje_id' => $id, 'policia_id' => $request->user()->id, 'leido_en' => now()]);

        return back(fallback: route('dashboard'));
    }

    /**
     * El administrador le quita a un agente el «Leído» de un mensaje: si el mensaje está publicado, le vuelve a salir
     * la ventana al entrar hasta que vuelva a pulsar «Marcar como leído».
     */
    public function quitarLeido(int $id, int $policia): RedirectResponse
    {
        $m = DB::table('app_mensajes_generales')->where('id', $id)->first() ?? abort(404);
        $borrados = DB::table('app_mensajes_generales_leidos')->where('mensaje_id', $id)->where('policia_id', $policia)->delete();
        $agente = Policia::find($policia);
        $num = $agente ? 'Nº '.($agente->numero_interno ?: $agente->username) : 'el agente';
        $estado = ! $borrados
            ? "{$num} no lo tenía marcado como leído."
            : ($m->activo ? "Quitado el «Leído» de {$num}: le volverá a salir al entrar." : "Quitado el «Leído» de {$num}. El mensaje está retirado: le saldrá cuando lo vuelvas a publicar.");

        return redirect()->to(route('mensajes-generales.index').'#mg-'.$id)->with('status', $estado);
    }

    /**
     * Mensajes activos que el agente aún no ha leído (los más antiguos primero). También le salen a quien lo
     * escribió, hasta que lo marca como leído. Mientras el admin actúa como otro agente no se enseñan, para no
     * marcarlos en su nombre.
     *
     * @return Collection<int, object>
     */
    public static function pendientes(Policia $u): Collection
    {
        if (session('impersonador_id')) {
            return collect();
        }
        try {
            return DB::table('app_mensajes_generales as m')->where('m.activo', true)
                ->whereNotExists(fn ($q) => $q->from('app_mensajes_generales_leidos as l')->whereColumn('l.mensaje_id', 'm.id')->where('l.policia_id', $u->id))
                ->orderBy('m.created_at')->orderBy('m.id')->get(['m.id', 'm.titulo', 'm.texto', 'm.created_at', 'm.editado_en']);
        } catch (\Throwable) {
            return collect();
        }
    }

    /** Agentes que reciben los mensajes: los activos, sin la cuenta «admin». */
    private static function destinatarios(): Builder
    {
        return Policia::query()->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'");
    }
}
