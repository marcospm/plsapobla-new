<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\MaterialService;
use App\Services\PushMovilService;
use App\Services\SugerenciaService;
use App\Services\TurnoExtraService;
use App\Services\TurnoMunicipalService;
use App\Support\AppState;
use App\Support\ComoUsuario;
use App\Support\DestinatariosAvisos;
use App\Support\ErrorNegocio;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;

/** Mis notificaciones (campana) y preferencias de avisos por tipo (app y móvil). */
class NotificacionController extends Controller
{
    public const CLAVES = [
        'cuadrante' => 'Cuadrante', 'cambios' => 'Cambios de turno', 'cambios-demas' => 'Cambios de turno de los demás', 'ap' => 'AP', 'bajas' => 'Bajas', 'compensacion' => 'Días de compensación', 'vacaciones' => 'Vacaciones', 'permisos' => 'Permisos',
        'prolongacion' => 'Prolongación', 'turnos-especificos' => 'Horas de servicios especiales', 'turnos-extra' => 'Turnos extra',
        'hojas-servicio' => 'Hojas de servicio', 'informes-fds' => 'Informe de fin de semana', 'ordenes-servicio' => 'Órdenes de servicio', 'vestuario' => 'Vestuario',
        'armamento' => 'Armamento', 'sugerencias' => 'Buzón de sugerencias', 'avisos-aemet' => 'Avisos de AEMET',
    ];

    /** Los que de entrada no van al móvil, solo a la campana: los cambios de turno de agentes que no dependen del supervisor. */
    public const SIN_MOVIL_DE_ENTRADA = ['cambios-demas'];

    /** Módulo del inicio de los tipos que solo avisan con él activado (los demás también llegan al cambiar un día en el cuadrante). */
    private const MODULOS = ['prolongacion' => 'prolongacion', 'turnos-especificos' => 'turnosEspecificos', 'turnos-extra' => 'turnosExtra', 'hojas-servicio' => 'hojasServicio',
        'informes-fds' => 'informeFinDeSemana', 'ordenes-servicio' => 'ordenesServicio', 'vestuario' => 'vestuario', 'armamento' => 'armamento', 'sugerencias' => 'sugerencias', 'avisos-aemet' => 'otros'];

    /** Segundos que tarda en salir la prueba al móvil (menos de un minuto: muchos servidores cortan ahí la petición). */
    public const ESPERA_PRUEBA = 50;

    /** Tipo de aviso según la pantalla a la que lleva (primer tramo de la ruta guardada). */
    public const TIPOS_RUTA = [
        'cambios' => 'Cambios de turno', 'ap' => 'AP', 'compensacion' => 'Días de compensación', 'bajas' => 'Bajas', 'vacaciones' => 'Vacaciones', 'permisos' => 'Permisos',
        'turnos-extra' => 'Turnos extra', 'hojas-horas-extra' => 'Turnos extra', 'prolongacion' => 'Prolongación', 'turnos-especificos' => 'Horas de servicios especiales',
        'cuadrante' => 'Cuadrante', 'cuadrantes' => 'Cuadrante', 'ordenes-servicio' => 'Órdenes de servicio', 'vestuario' => 'Material', 'armamento' => 'Material',
        'sugerencias' => 'Sugerencias', 'informes-fin-de-semana' => 'Informes', 'hojas-servicio' => 'Hojas de servicio', 'avisos-aemet' => 'Avisos de AEMET',
    ];

    /**
     * Los tipos de aviso que le pueden llegar a este agente, con lo que recibe además de lo suyo (null = solo lo suyo).
     * El buzón solo avisa a quien lo recibe según Configuraciones.
     *
     * @return array<string, array{nombre: string, ademas: ?string}>
     */
    public static function tiposDe(Policia $u): array
    {
        $state = app(AppState::class);
        $gestiona = $u->gestionaCuadrante();
        $tipos = [];
        foreach (self::CLAVES as $k => $nombre) {
            if (! $u->isAdmin() && isset(self::MODULOS[$k]) && ! $state->moduloVisible(self::MODULOS[$k])) {
                continue;
            }
            if ($k === 'sugerencias' && ! app(SugerenciaService::class)->destinatarios()->contains('id', $u->id)) {
                continue;
            }
            if ($k === 'cambios-demas' && ($gestiona || ! $u->isSupervisor())) {
                continue;
            }
            $ademas = match (true) {
                isset(DestinatariosAvisos::APARTADOS[$k]) => $gestiona && DestinatariosAvisos::marcado($k, 'app', (int) $u->id),
                isset(MaterialService::TIPOS[$k]) => app(MaterialService::class)->esResponsable($k, $u),
                default => false,
            };
            $tipos[$k] = ['nombre' => $nombre, 'ademas' => match (true) {
                $ademas => 'Lo tuyo y lo que piden los agentes',
                $k === 'cambios-demas' => 'Los de agentes que no dependen de ti. De entrada, solo en la app',
                $k === 'cambios' && ! $gestiona && $u->isSupervisor() && $u->idsACargo() !== [] => 'Los tuyos y los de los agentes a tu cargo',
                default => null,
            }];
        }

        return $tipos;
    }

    /** Clave de TIPOS_RUTA para el «hash» de una notificación, o 'otros'. */
    public static function tipo(?string $hash): string
    {
        $h = preg_replace('#^/?(solicitudes/)?#', '', preg_replace('/^#/', '', (string) $hash));
        $primero = strtok((string) $h, '/?#') ?: '';
        $primero = $primero === 'especificos' ? 'turnos-especificos' : $primero;

        return isset(self::TIPOS_RUTA[$primero]) ? $primero : 'otros';
    }

    public function index(Request $request, Reglas $reglas, PushMovilService $push)
    {
        $u = $request->user();
        $soloNuevas = $request->query('ver') === 'nuevas';
        $tipo = (string) $request->query('tipo', '');
        $base = DB::table('app_notificaciones')->where('user_id', $u->id)->whereNull('borrada_en');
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
            'porTipo' => $porTipo, 'sinLeer' => array_sum(array_column($porTipo, 'nuevas')), 'movil' => $push->paraPantalla((int) $u->id),
            'tipos' => self::tiposDe($u)]);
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
        // El cuadrante se abre en el mes del que habla el aviso.
        if (preg_match('#^(/cuadrante)(\?mes=\d{4}-\d{2})$#', $h, $m)) {
            return url($m[1]).$m[2].$ancla;
        }
        $h = preg_replace('#^/solicitudes/#', '/', $h);
        $h = preg_replace('#^/especificos#', '/turnos-especificos', $h);
        // «/cuadrantes» es la gestión del administrador: el aviso es para ver el cuadrante.
        $h = preg_replace('#^/cuadrantes$#', '/cuadrante', $h);
        if (preg_match('#^/turnos-extra/(\d+)$#', $h, $m)) {
            $h = "/turnos-extra/local-{$m[1]}";
        }
        $validas = '#^/(ap|bajas|compensacion|vacaciones|permisos|cambios|prolongacion|turnos-especificos|turnos-extra|hojas-horas-extra|cuadrante|perfil|prioridad|notificaciones|sugerencias|ordenes-servicio|vestuario|armamento|policias|configuraciones|inicio|informes-fin-de-semana|hojas-servicio|avisos-aemet)(/[\w-]+)*$#';
        if (preg_match($validas, $h)) {
            return url($h).$ancla;
        }
        $tipo = self::tipo($hash);

        return $tipo !== 'otros' && $tipo !== 'cuadrantes' ? url('/'.$tipo) : route('dashboard');
    }

    /** Tabla de cada tipo de aviso que lleva a una ficha («/ap/12»). */
    private const FICHAS = [
        'ap' => 'app_solicitudes_ap', 'bajas' => 'app_solicitudes_baja', 'compensacion' => 'app_solicitudes_compensacion', 'vacaciones' => 'app_solicitudes_vacaciones',
        'permisos' => 'app_solicitudes_permiso', 'cambios' => 'app_solicitudes_cambio', 'prolongacion' => 'app_solicitudes_prolongacion', 'turnos-especificos' => 'app_solicitudes_turno_especifico',
        'vestuario' => 'app_solicitudes_vestuario', 'armamento' => 'app_solicitudes_armamento', 'sugerencias' => SugerenciaService::TABLA,
    ];

    /** La lista a la que ir si el aviso abre una ficha que ya se ha borrado (un turno extra eliminado…); null si sigue ahí. */
    private static function listaSiSeBorro(string $url): ?string
    {
        $ruta = (string) parse_url($url, PHP_URL_PATH);
        if (preg_match('#/turnos-extra/(local|mun)-(\d+)$#', $ruta, $m)) {
            $tabla = $m[1] === 'local' ? TurnoExtraService::TABLA : TurnoMunicipalService::T;

            return DB::table($tabla)->where('id', $m[2])->exists() ? null : url('/turnos-extra');
        }
        if (preg_match('#/([a-z-]+)/(\d+)$#', $ruta, $m) && isset(self::FICHAS[$m[1]])) {
            return DB::table(self::FICHAS[$m[1]])->where('id', $m[2])->exists() ? null : url('/'.$m[1]);
        }

        return null;
    }

    public function abrir(Request $request, string $id)
    {
        $n = DB::table('app_notificaciones')->where('id', $id)->where('user_id', $request->user()->id)->whereNull('borrada_en')->first();
        if (! $n) {
            // Desde el móvil se puede tocar un aviso que ya se borró de la campana: se ve la lista.
            return $request->boolean('movil') ? redirect()->route('notificaciones') : abort(404);
        }
        if (! $n->read) {
            ComoUsuario::run($request->user(), fn () => DB::table('app_notificaciones')->where('id', $id)->update(['read' => true, 'read_at' => now()]));
        }

        // El texto del aviso sale arriba en la pantalla que se abre: a veces es una lista y no se sabría qué era.
        $request->session()->flash('avisoAbierto', $n->message);
        $url = self::url($n->hash);
        if ($lista = self::listaSiSeBorro($url)) {
            return redirect($lista)->with('status', 'Ese aviso es de algo que ya no existe: se borró después de avisarte.');
        }

        return redirect($url);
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

    /** Dejan de salirle a él; el administrador las sigue viendo en «Notificaciones enviadas». */
    public function borrarLeidas(Request $request)
    {
        ComoUsuario::run($request->user(), fn () => DB::table('app_notificaciones')->where('user_id', $request->user()->id)->where('read', true)->whereNull('borrada_en')->update(['borrada_en' => now()]));

        return redirect()->route('notificaciones')->with('status', 'Notificaciones leídas borradas.');
    }

    public function preferencias(Request $request, AppState $state)
    {
        $u = $request->user();
        $app = [];
        $movil = [];
        $suyos = array_keys(self::tiposDe($u));
        foreach ($suyos as $k) {
            $app[$k] = ! empty($request->input("app.{$k}"));
            $movil[$k] = ! empty($request->input("movil.{$k}"));
        }
        // Los que no ve se quedan como de entrada por si algún día le tocan, salvo en el móvil si no quiere ninguno.
        $movil += array_fill_keys(self::SIN_MOVIL_DE_ENTRADA, false);
        $movil += array_fill_keys(array_keys(self::CLAVES), in_array(true, $movil, true));
        $state->actualizar($u, function (array &$pl) use ($u, $app, $movil, $request) {
            $pl['meta']['notifPrefsByUser'][(string) $u->id] = ['appEnabled' => $request->boolean('app_enabled'), 'appByKey' => $app, 'movilByKey' => $movil];
        });

        return redirect()->route('notificaciones')->with('status', 'Preferencias guardadas.');
    }

    /** Activa las notificaciones en el móvil desde el que se pide (lo llama la pantalla, con los datos del navegador). */
    public function activarMovil(Request $request, PushMovilService $push)
    {
        self::sinImpersonar($request);
        $d = $request->validate(['endpoint' => ['required', 'string', 'max:2000'], 'p256dh' => ['required', 'string', 'max:200'], 'auth' => ['required', 'string', 'max:100']]);
        ComoUsuario::run($request->user(), fn () => $push->activar((int) $request->user()->id, $d['endpoint'], $d['p256dh'], $d['auth'], (string) $request->userAgent()));
        $request->session()->flash('status', 'Avisos activados en este dispositivo.');

        return response()->json(['ok' => true]);
    }

    public function quitarMovil(Request $request, PushMovilService $push, int $id)
    {
        abort_unless(ComoUsuario::run($request->user(), fn () => $push->quitar((int) $request->user()->id, $id)), 404);

        return back()->withFragment('movil')->with('status', 'Ese dispositivo ya no recibirá avisos.');
    }

    /**
     * Aviso de prueba, con una espera para que dé tiempo a bloquear el móvil o cambiar de app. La espera es aquí porque
     * el móvil para los relojes de la página al dejarla en segundo plano; mientras tanto se suelta la base de datos.
     */
    public function probarMovil(Request $request, PushMovilService $push)
    {
        self::sinImpersonar($request);
        $uid = (int) $request->user()->id;
        if (! $push->tieneMovil($uid)) {
            throw new ErrorNegocio('No tienes ningún dispositivo activado.');
        }
        ignore_user_abort(true);
        set_time_limit(self::ESPERA_PRUEBA + 60);
        DB::disconnect();
        Sleep::for(self::ESPERA_PRUEBA)->seconds();
        try {
            $r = $push->probar($uid);
        } catch (\Throwable $e) {
            report($e);
            $r = ['enviados' => 0, 'caducados' => 0, 'fallos' => ['error interno']];
        }
        if ($r['enviados']) {
            return response()->json(['message' => 'Prueba enviada. Te tiene que haber llegado o estar a punto.']);
        }

        return response()->json(['message' => $r['fallos'] !== [] ? 'No se ha podido enviar la prueba. Avisa al administrador. ('.$r['fallos'][0].')'
            : 'Ese dispositivo ya no aceptaba avisos y se ha quitado de la lista. Vuelve a activarlo.'], 422);
    }

    /** Actuando como otro agente, el móvil del administrador quedaría a nombre de ese agente. */
    private static function sinImpersonar(Request $request): void
    {
        if ($request->session()->has('impersonador_id')) {
            throw new ErrorNegocio('Vuelve a tu cuenta para activar o probar los avisos en el móvil.');
        }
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
