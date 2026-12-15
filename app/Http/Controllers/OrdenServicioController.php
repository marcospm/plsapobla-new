<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\PlantillasTelegram;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Órdenes de servicio en PDF, guardadas en el disco «uploads» (ordenes/…). */
class OrdenServicioController extends Controller
{
    private const CARPETA = 'ordenes';

    private static function puedeGestionar(Policia $u, AppState $s): bool
    {
        return $u->isAdmin() || $u->isSupervisor() || in_array((int) $u->id, array_map('intval', (array) ($s->rules()['ordenesServicio']['gestoresIds'] ?? [])), true);
    }

    /** Enlace para abrir el PDF (hay que haber iniciado sesión). */
    public static function urlPublica(object $orden): string
    {
        return route('ordenes.pdf', $orden->id);
    }

    public function pdf(int $id)
    {
        $o = DB::table('ordenes_servicio')->where('id', $id)->first() ?? abort(404);
        $ruta = self::CARPETA.'/'.$o->storage_path;
        abort_unless(Storage::disk('uploads')->exists($ruta), 404);

        return Storage::disk('uploads')->response($ruta, $o->archivo_nombre, ['Content-Type' => 'application/pdf'], 'inline');
    }

    public function index(Request $request, AppState $state)
    {
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';
        $q = ['desde' => $fecha($request->query('desde')), 'hasta' => $fecha($request->query('hasta')), 'texto' => trim((string) $request->query('texto', ''))];
        try {
            $lista = DB::table('ordenes_servicio as o')->leftJoin('policias as p', 'p.id', '=', 'o.subido_por_id')->select('o.*', 'p.numero_interno as subido_num', 'p.username as subido_user')
                ->when($q['desde'], fn ($w) => $w->where('o.fecha', '>=', $q['desde']))->when($q['hasta'], fn ($w) => $w->where('o.fecha', '<=', $q['hasta']))
                ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('o.titulo', 'like', '%'.$q['texto'].'%')->orWhere('o.descripcion', 'like', '%'.$q['texto'].'%')->orWhere('o.archivo_nombre', 'like', '%'.$q['texto'].'%')))
                ->orderByDesc('o.fecha')->orderByDesc('o.id')->paginate(10)->withQueryString();
        } catch (Throwable $e) {
            report($e);
            $lista = null;
        }

        return view('ordenes.index', ['lista' => $lista, 'q' => $q, 'gestiona' => self::puedeGestionar($request->user(), $state)]);
    }

    public function store(Request $request, AppState $state, Avisos $avisos)
    {
        $u = $request->user();
        if (! self::puedeGestionar($u, $state)) {
            throw new ErrorNegocio('No tienes permiso para colgar órdenes de servicio.');
        }
        $d = $request->validate(['titulo' => ['required', 'string', 'max:200'], 'fecha' => ['required', 'date_format:Y-m-d'], 'descripcion' => ['nullable', 'string', 'max:2000'],
            'pdf' => ['required', 'file', 'mimetypes:application/pdf', 'max:12288']], ['pdf.mimetypes' => 'El archivo debe ser un PDF.', 'pdf.max' => 'El PDF no puede superar 12 MB.', 'pdf.required' => 'Adjunta el PDF de la orden.']);
        $f = $request->file('pdf');
        $nombre = mb_substr(preg_replace('/[^\w.\-]+/', '_', $f->getClientOriginalName() ?: 'orden.pdf'), 0, 80);
        $path = $d['fecha'].'/'.round(microtime(true) * 1000).'_'.$nombre;
        if (! Storage::disk('uploads')->putFileAs(self::CARPETA.'/'.$d['fecha'], $f, basename($path))) {
            report(new \RuntimeException('No se pudo guardar el PDF en el disco uploads.'));
            throw new ErrorNegocio('No se pudo guardar el PDF. Inténtalo de nuevo.');
        }
        try {
            ComoUsuario::autorizado($u, fn () => DB::table('ordenes_servicio')->insert(['titulo' => trim($d['titulo']), 'fecha' => $d['fecha'], 'descripcion' => trim((string) ($d['descripcion'] ?? '')) ?: null,
                'archivo_nombre' => $f->getClientOriginalName() ?: $nombre, 'storage_path' => $path, 'subido_por_id' => $u->id, 'creado_en' => now()]));
        } catch (Throwable $e) {
            Storage::disk('uploads')->delete(self::CARPETA.'/'.$path);
            throw $e;
        }
        $avisos->campanaPlantel('info', 'Nueva orden de servicio: '.trim($d['titulo']).'.', '/ordenes-servicio', 'ordenes-servicio', (int) $u->id);
        // Telegram a cada agente que lo tenga (si Telegram está desactivado en Configuraciones, no sale nada).
        if ($avisos->telegramActivo()) {
            $avisos->sinFallar('orden de servicio', function () use ($avisos, $path, $u) {
                $o = DB::table('ordenes_servicio')->where('storage_path', $path)->first();
                if ($o) {
                    [$texto, $teclado] = self::mensajeTelegram($o);
                    $avisos->telegramMasivo($avisos->plantel((int) $u->id)->map(fn (Policia $p) => [$p, $texto, $teclado])->all(), 'ordenes-servicio');
                }
            });
        }

        return redirect()->route('ordenes.index')->with('status', 'Orden de servicio publicada.');
    }

    /**
     * Texto y botón del aviso de una orden de servicio.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function mensajeTelegram(object $o): array
    {
        $texto = app(PlantillasTelegram::class)->render('orden.nueva', [
            'fecha' => Fechas::conDia($o->fecha), 'titulo' => trim((string) $o->titulo) ?: 'Sin título', 'descripcion' => $o->descripcion]);

        return [$texto, ['inline_keyboard' => [[['text' => '📄 Abrir orden de servicio', 'url' => self::urlPublica($o)]]]]];
    }

    /** Aviso al grupo de Telegram con el botón para abrir el PDF (notifyOrdenServicio). */
    public function telegram(Request $request, AppState $state, Avisos $avisos, int $id)
    {
        if (! self::puedeGestionar($request->user(), $state)) {
            throw new ErrorNegocio('No tienes permiso para avisar de órdenes.');
        }
        $o = DB::table('ordenes_servicio')->where('id', $id)->first() ?? abort(404);
        $tg = app(Reglas::class)->telegram();
        $chat = $tg['chatGrupo'];
        if (! $tg['enabled'] || ! $chat) {
            throw new ErrorNegocio('Telegram está desactivado o falta el chat del grupo: no se ha enviado nada.');
        }
        [$texto, $teclado] = self::mensajeTelegram($o);
        if ($texto === '') {
            throw new ErrorNegocio('El mensaje «Nueva orden de servicio» está desactivado en Configuraciones → Telegram → Textos: no se ha enviado nada.');
        }
        $ok = $avisos->enviar($chat, $texto, $teclado);
        if (! $ok) {
            throw new ErrorNegocio('Telegram no aceptó el mensaje. Revisa el token y el chat del grupo.');
        }

        return back()->with('status', 'Aviso enviado a Telegram.');
    }

    public function destroy(Request $request, AppState $state, int $id)
    {
        if (! self::puedeGestionar($request->user(), $state)) {
            throw new ErrorNegocio('No tienes permiso para eliminar órdenes.');
        }
        $o = DB::table('ordenes_servicio')->where('id', $id)->first() ?? abort(404);
        ComoUsuario::autorizado($request->user(), fn () => DB::table('ordenes_servicio')->where('id', $id)->delete());
        Storage::disk('uploads')->delete(self::CARPETA.'/'.$o->storage_path);

        return redirect()->route('ordenes.index')->with('status', 'Orden eliminada.');
    }
}
