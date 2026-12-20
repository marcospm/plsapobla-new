<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Support\TextoConFormato;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Mensajes generales: el administrador escribe un aviso para toda la plantilla o para los agentes que elija, y cada
 * uno lo ve al entrar (en una ventana que tapa cualquier pantalla) hasta que pulsa «Marcar como leído». Si tiene
 * varios, salen de uno en uno.
 *
 * Los agentes elegidos van en app_mensajes_generales_destinatarios. Un mensaje sin filas allí sale a todos: así se
 * guardan los mensajes con toda la plantilla marcada y así siguen los que ya existían antes de poder elegir.
 */
class MensajeGeneralController extends Controller
{
    /** Máximo de caracteres del texto del mensaje, sin contar el formato. */
    public const MAX_TEXTO = 5000;

    /** Lista de mensajes con quién los ha leído y quién no (solo admin; la ruta lleva rol:admin). */
    public function index(): View
    {
        $plantilla = self::plantilla();

        $leidos = DB::table('app_mensajes_generales_leidos as l')->join('policias as p', 'p.id', '=', 'l.policia_id')
            ->orderBy('l.leido_en')->get(['l.mensaje_id', 'l.policia_id', 'l.leido_en', 'p.username', 'p.nombre', 'p.numero_interno'])
            ->groupBy('mensaje_id');

        return view('mensajes-generales.index', [
            'lista' => DB::table('app_mensajes_generales')->orderByDesc('created_at')->orderByDesc('id')->get(),
            'leidos' => $leidos,
            'plantilla' => $plantilla,
            'elegidos' => DB::table('app_mensajes_generales_destinatarios')->get(['mensaje_id', 'policia_id'])
                ->groupBy('mensaje_id')->map(fn (Collection $filas) => $filas->pluck('policia_id')->map(fn ($id) => (int) $id)->all()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->validar($request);
        $d['destinatarios'] ??= self::plantilla()->pluck('id')->map(fn ($id) => (int) $id)->all();
        DB::transaction(function () use ($request, $d) {
            $id = DB::table('app_mensajes_generales')->insertGetId([
                'titulo' => trim($d['titulo']), 'texto' => trim($d['texto']), 'activo' => true,
                'autor_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            self::guardarDestinatarios($id, $d['destinatarios']);
        });
        $total = count(array_unique($d['destinatarios']));

        return redirect()->route('mensajes-generales.index')->with('status', self::esParaTodos($d['destinatarios'])
            ? 'Mensaje publicado. Cada agente lo verá al entrar hasta que lo marque como leído.'
            : "Mensaje publicado para {$total} ".($total === 1 ? 'agente' : 'agentes').'. Lo verán al entrar hasta que lo marquen como leído.');
    }

    /**
     * Cambia el título, el texto y los agentes a los que sale. Quien aún no lo ha leído ve ya la versión nueva; a
     * quien lo marcó como leído no le vuelve a salir. A quien se quita de los destinatarios deja de salirle.
     */
    public function update(Request $request, int $id): RedirectResponse
    {
        $m = DB::table('app_mensajes_generales')->where('id', $id)->first() ?? abort(404);
        $d = $this->validar($request);
        $titulo = trim($d['titulo']);
        $texto = trim($d['texto']);
        $antes = self::destinatariosDe($id);
        $ahora = $d['destinatarios'] === null ? $antes : (self::esParaTodos($d['destinatarios']) ? [] : self::idsOrdenados($d['destinatarios']));
        $cambiaTexto = $titulo !== $m->titulo || $texto !== $m->texto;
        if (! $cambiaTexto && $antes === $ahora) {
            return redirect()->to(route('mensajes-generales.index').'#mg-'.$id)->with('status', 'No había cambios en el mensaje.');
        }
        DB::transaction(function () use ($id, $titulo, $texto, $cambiaTexto, $antes, $ahora) {
            DB::table('app_mensajes_generales')->where('id', $id)->update(['titulo' => $titulo, 'texto' => $texto, 'updated_at' => now()]
                + ($cambiaTexto ? ['editado_en' => now()] : []));
            if ($antes !== $ahora) {
                self::guardarDestinatarios($id, $ahora);
            }
        });

        return redirect()->to(route('mensajes-generales.index').'#mg-'.$id)->with('status', $cambiaTexto
            ? 'Mensaje editado. Quien aún no lo ha leído ya ve el texto nuevo.'
            : 'Destinatarios cambiados: el mensaje sale solo a los agentes marcados.');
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
     * Mensajes activos para este agente que aún no ha leído (los más antiguos primero): los de toda la plantilla
     * (también le salen a quien lo escribió, hasta que lo marca como leído) y los que lo tienen entre los elegidos.
     * Mientras el admin actúa como otro agente no se enseñan, para no marcarlos en su nombre.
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
                ->where(fn ($q) => $q
                    ->whereNotExists(fn ($s) => $s->from('app_mensajes_generales_destinatarios as d')->whereColumn('d.mensaje_id', 'm.id'))
                    ->orWhereExists(fn ($s) => $s->from('app_mensajes_generales_destinatarios as d')->whereColumn('d.mensaje_id', 'm.id')->where('d.policia_id', $u->id)))
                ->whereNotExists(fn ($q) => $q->from('app_mensajes_generales_leidos as l')->whereColumn('l.mensaje_id', 'm.id')->where('l.policia_id', $u->id))
                ->orderBy('m.created_at')->orderBy('m.id')->get(['m.id', 'm.titulo', 'm.texto', 'm.created_at', 'm.editado_en']);
        } catch (\Throwable) {
            return collect();
        }
    }

    /**
     * Título, texto y agentes elegidos (al menos uno, de la plantilla). Los formularios de la pantalla mandan
     * «elegir_destinatarios» con las casillas; sin él ni casillas, «destinatarios» queda en null (al publicar, para
     * todos; al editar, se quedan los que tenía).
     *
     * @return array{titulo: string, texto: string, destinatarios: list<int>|null}
     */
    private function validar(Request $request): array
    {
        $d = $request->validate([
            'titulo' => ['required', 'string', 'max:150'],
            'texto' => ['required', 'string', 'max:30000'],
            'destinatarios' => [Rule::requiredIf($request->boolean('elegir_destinatarios')), 'array', 'min:1'],
            'destinatarios.*' => ['integer', Rule::in(self::plantilla()->pluck('id')->map(fn ($id) => (int) $id)->all())],
        ], [
            'destinatarios.required' => 'Marca al menos un agente al que le salga el mensaje.',
            'destinatarios.min' => 'Marca al menos un agente al que le salga el mensaje.',
            'destinatarios.*.in' => 'Uno de los agentes marcados ya no está en la plantilla.',
        ]);
        $d['destinatarios'] = array_key_exists('destinatarios', $d) ? array_map('intval', $d['destinatarios']) : null;
        // El texto llega del editor con formato: se guarda limpio (solo el formato permitido).
        $d['texto'] = TextoConFormato::limpiar($d['texto']);
        if (TextoConFormato::estaVacio($d['texto'])) {
            throw ValidationException::withMessages(['texto' => 'Escribe el mensaje.']);
        }
        if (mb_strlen(strip_tags($d['texto'])) > self::MAX_TEXTO) {
            throw ValidationException::withMessages(['texto' => 'El mensaje es demasiado largo (máximo '.self::MAX_TEXTO.' caracteres).']);
        }

        return $d;
    }

    /**
     * Guarda los agentes elegidos. Con toda la plantilla marcada (o sin ninguno) no guarda filas: el mensaje es para todos.
     *
     * @param  list<int>  $ids
     */
    private static function guardarDestinatarios(int $mensajeId, array $ids): void
    {
        DB::table('app_mensajes_generales_destinatarios')->where('mensaje_id', $mensajeId)->delete();
        if ($ids === [] || self::esParaTodos($ids)) {
            return;
        }
        DB::table('app_mensajes_generales_destinatarios')->insert(
            array_map(fn (int $id) => ['mensaje_id' => $mensajeId, 'policia_id' => $id], self::idsOrdenados($ids))
        );
    }

    /** @param  list<int>  $ids */
    private static function esParaTodos(array $ids): bool
    {
        return array_diff(self::plantilla()->pluck('id')->map(fn ($id) => (int) $id)->all(), $ids) === [];
    }

    /**
     * Agentes elegidos de un mensaje (vacío = toda la plantilla).
     *
     * @return list<int>
     */
    private static function destinatariosDe(int $mensajeId): array
    {
        return self::idsOrdenados(DB::table('app_mensajes_generales_destinatarios')->where('mensaje_id', $mensajeId)->pluck('policia_id')->all());
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return list<int>
     */
    private static function idsOrdenados(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return $ids;
    }

    /**
     * Agentes a los que se les puede mandar un mensaje, ordenados por número.
     *
     * @return Collection<int, Policia>
     */
    private static function plantilla(): Collection
    {
        return self::destinatarios()->get(['id', 'username', 'nombre', 'numero_interno'])
            ->sortBy(fn (Policia $p) => $p->numero_interno ?: $p->username, SORT_NATURAL)->values();
    }

    /** Agentes que reciben los mensajes: los activos, sin la cuenta «admin». */
    private static function destinatarios(): Builder
    {
        return Policia::query()->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'");
    }
}
