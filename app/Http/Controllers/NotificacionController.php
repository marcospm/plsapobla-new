<?php

namespace App\Http\Controllers;

use App\Support\AppState;
use App\Support\ComoUsuario;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Mis notificaciones (campana) y preferencias de avisos por tipo (app y Telegram). */
class NotificacionController extends Controller
{
    public const CLAVES = [
        'cuadrante' => 'Cuadrante', 'cambios' => 'Cambios de turno', 'ap' => 'AP', 'bajas' => 'Bajas', 'compensacion' => 'Días de compensación', 'vacaciones' => 'Vacaciones', 'permisos' => 'Permisos',
        'prolongacion' => 'Prolongación', 'turnos-especificos' => 'Turnos/horas especiales', 'turnos-extra' => 'Turnos extra',
        'hojas-servicio' => 'Hojas de servicio', 'informes-fds' => 'Informe semanal', 'ordenes-servicio' => 'Órdenes de servicio', 'vestuario' => 'Vestuario',
        'armamento' => 'Armamento', 'sugerencias' => 'Buzón de sugerencias', 'configuraciones' => 'Configuraciones', 'policias' => 'Policías',
    ];

    /** Tipo de aviso según la pantalla a la que lleva (primer tramo de la ruta guardada). */
    public const TIPOS_RUTA = [
        'cambios' => 'Cambios de turno', 'ap' => 'AP', 'compensacion' => 'Días de compensación', 'bajas' => 'Bajas', 'vacaciones' => 'Vacaciones', 'permisos' => 'Permisos',
        'turnos-extra' => 'Turnos extra', 'hojas-horas-extra' => 'Turnos extra', 'prolongacion' => 'Prolongación', 'turnos-especificos' => 'Turnos específicos',
        'cuadrante' => 'Cuadrante', 'cuadrantes' => 'Cuadrante', 'ordenes-servicio' => 'Órdenes de servicio', 'vestuario' => 'Material', 'armamento' => 'Material',
        'sugerencias' => 'Sugerencias', 'informes-fin-de-semana' => 'Informes', 'hojas-servicio' => 'Hojas de servicio',
    ];

    /** Clave de TIPOS_RUTA para el «hash» de una notificación, o 'otros'. */
    public static function tipo(?string $hash): string
    {
        $h = preg_replace('#^/?(solicitudes/)?#', '', preg_replace('/^#/', '', (string) $hash));
        $primero = strtok((string) $h, '/?#') ?: '';
        $primero = $primero === 'especificos' ? 'turnos-especificos' : $primero;

        return isset(self::TIPOS_RUTA[$primero]) ? $primero : 'otros';
    }

    public function index(Request $request, Reglas $reglas)
    {
        $u = $request->user();
        $soloNuevas = $request->query('ver') === 'nuevas';
        $tipo = (string) $request->query('tipo', '');
        $base = DB::table('app_notificaciones')->where('user_id', $u->id);
        // Tipos que tiene este usuario (para los filtros), con cuántas sin leer.
        $porTipo = [];
        foreach ((clone $base)->get(['hash', 'read']) as $n) {
            $t = self::tipo($n->hash);
            $porTipo[$t] ??= ['total' => 0, 'nuevas' => 0];
            $porTipo[$t]['total']++;
            $porTipo[$t]['nuevas'] += $n->read ? 0 : 1;
        }
        $tipo = isset($porTipo[$tipo]) ? $tipo : '';
        $consulta = (clone $base)->when($soloNuevas, fn ($q) => $q->where('read', false));
        if ($tipo !== '') {
            $ids = (clone $consulta)->get(['id', 'hash'])->filter(fn ($n) => self::tipo($n->hash) === $tipo)->pluck('id')->all();
            $consulta->whereIn('id', $ids ?: [0]);
        }
        // Por día, lo más reciente arriba; las que faltan por leer se ven con el filtro «Sin leer».
        $lista = $consulta->orderByDesc('created_at')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('notificaciones.index', ['lista' => $lista, 'prefs' => $reglas->prefsAvisos((int) $u->id), 'soloNuevas' => $soloNuevas, 'tipo' => $tipo,
            'porTipo' => $porTipo, 'sinLeer' => array_sum(array_column($porTipo, 'nuevas'))]);
    }

    /**
     * Traduce el «hash» guardado (rutas de la app anterior o de esta) a una URL de esta aplicación, con su ancla
     * (p. ej. /turnos-extra#mis-turnos). Si no se reconoce, va a la pantalla de su tipo y, en último caso, al inicio.
     */
    public static function url(?string $hash): string
    {
        $h = '/'.ltrim(preg_replace('/^#/', '', (string) $hash), '/');
        $ancla = '';
        if (preg_match('/^([^#]*)#([\w-]+)$/', $h, $m)) {
            [$h, $ancla] = [$m[1], '#'.$m[2]];
        }
        $h = preg_replace('#^/solicitudes/#', '/', $h);
        $h = preg_replace('#^/especificos#', '/turnos-especificos', $h);
        // «/cuadrantes» es la gestión del administrador: el aviso es para ver el cuadrante.
        $h = preg_replace('#^/cuadrantes$#', '/cuadrante', $h);
        if (preg_match('#^/turnos-extra/(\d+)$#', $h, $m)) {
            $h = "/turnos-extra/local-{$m[1]}";
        }
        $validas = '#^/(ap|bajas|compensacion|vacaciones|cambios|prolongacion|turnos-especificos|turnos-extra|hojas-horas-extra|cuadrante|perfil|prioridad|notificaciones|sugerencias|ordenes-servicio|vestuario|armamento|policias|configuraciones|inicio|informes-fin-de-semana|hojas-servicio)(/[\w-]+)*$#';
        if (preg_match($validas, $h)) {
            return url($h).$ancla;
        }
        $tipo = self::tipo($hash);

        return $tipo !== 'otros' && $tipo !== 'cuadrantes' ? url('/'.$tipo) : route('dashboard');
    }

    public function abrir(Request $request, string $id)
    {
        $n = DB::table('app_notificaciones')->where('id', $id)->where('user_id', $request->user()->id)->first() ?? abort(404);
        if (! $n->read) {
            ComoUsuario::run($request->user(), fn () => DB::table('app_notificaciones')->where('id', $id)->update(['read' => true, 'read_at' => now()]));
        }

        return redirect(self::url($n->hash));
    }

    /** Marca una como leída desde el panel de Inicio, sin abrirla. */
    public function leer(Request $request, string $id)
    {
        abort_unless(DB::table('app_notificaciones')->where('id', $id)->where('user_id', $request->user()->id)->exists(), 404);
        ComoUsuario::run($request->user(), fn () => DB::table('app_notificaciones')->where('id', $id)->where('read', false)->update(['read' => true, 'read_at' => now()]));

        // El panel sigue abierto para poder marcar las siguientes.
        return redirect()->route('dashboard')->with('notificacionesAbiertas', true);
    }

    public function leerTodas(Request $request)
    {
        ComoUsuario::run($request->user(), fn () => DB::table('app_notificaciones')->where('user_id', $request->user()->id)->where('read', false)->update(['read' => true, 'read_at' => now()]));

        return redirect()->route($request->input('volver') === 'inicio' ? 'dashboard' : 'notificaciones')->with('status', 'Todas marcadas como leídas.');
    }

    public function borrarLeidas(Request $request)
    {
        ComoUsuario::run($request->user(), fn () => DB::table('app_notificaciones')->where('user_id', $request->user()->id)->where('read', true)->delete());

        return redirect()->route('notificaciones')->with('status', 'Notificaciones leídas borradas.');
    }

    public function preferencias(Request $request, AppState $state)
    {
        $u = $request->user();
        $app = [];
        $tg = [];
        foreach (array_keys(self::CLAVES) as $k) {
            $app[$k] = ! empty($request->input("app.{$k}"));
            $tg[$k] = ! empty($request->input("tg.{$k}"));
        }
        $state->actualizar($u, function (array &$pl) use ($u, $app, $tg, $request) {
            $pl['meta']['notifPrefsByUser'][(string) $u->id] = ['appEnabled' => $request->boolean('app_enabled'), 'appByKey' => $app, 'telegramByKey' => $tg];
        });

        return redirect()->route('notificaciones')->with('status', 'Preferencias guardadas.');
    }

    /**
     * Las últimas sin leer, para el panel de Inicio: las mismas de la campana.
     *
     * @return Collection<int, \stdClass>
     */
    public static function nuevas(int $uid, int $max): Collection
    {
        return DB::table('app_notificaciones')->where('user_id', $uid)->where('read', false)->orderByDesc('created_at')->orderByDesc('id')->limit($max)->get();
    }

    /** Número de avisos sin leer (para la campana de la barra). */
    public static function sinLeer(int $uid): int
    {
        try {
            return DB::table('app_notificaciones')->where('user_id', $uid)->where('read', false)->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}
