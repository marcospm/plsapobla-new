<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\BajaService;
use App\Services\CalendarioExternoService;
use App\Services\CuadranteAdminService;
use App\Services\CuadranteEnCalendarioService;
use App\Services\PendientesService;
use App\Services\TurnoExtraService;
use App\Support\AppState;
use App\Support\CuadranteMensual;
use App\Support\CuadranteRepository;
use App\Support\Reglas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CuadranteController extends Controller
{
    /**
     * Mes que se abre sin «?mes=»: el actual si tiene cuadrante; si no, el primero que lo tenga a partir de él
     * (p. ej. en diciembre, con solo enero generado, se abre enero) y, si no hay ninguno después, el último que haya.
     * Con $pid, solo cuenta el cuadrante de ese agente («Mi cuadrante»).
     *
     * @return array{0: int, 1: int}
     */
    private function mesInicial(string $hoy, ?int $pid = null): array
    {
        $ini = substr($hoy, 0, 7).'-01';
        // Sin agente no hace falta unir con app_cuadrantes: MySQL saca la fecha directamente del índice.
        $q = fn () => DB::table('app_cuadrante_dias as d')
            ->when($pid, fn ($q) => $q->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->where('c.policia_id', $pid));
        $fecha = $q()->where('d.fecha', '>=', $ini)->min('d.fecha') ?? $q()->max('d.fecha');
        $ym = $fecha ? substr((string) $fecha, 0, 7) : substr($hoy, 0, 7);

        return [(int) substr($ym, 0, 4), (int) substr($ym, 5, 2)];
    }

    public function mensual(Request $request, CuadranteRepository $repo)
    {
        $hoy = now(config('cuadrante.timezone'))->toDateString();
        $user = $request->user();
        $soloMio = $request->query('mine') === '1';
        $opcionesMes = $this->opcionesMes($hoy);
        [$year, $month] = $this->mesPedido($request, $hoy, $opcionesMes, $soloMio ? (int) $user->id : null);

        $vista = $repo->vistaMensual($year, $month, $hoy);

        $datos = [
            'vista' => $vista,
            'user' => $user,
            'soloMio' => $soloMio,
            'opcionesMes' => $opcionesMes,
        ];

        if ($soloMio) {
            $fila = collect($vista['filas'])->firstWhere('policiaId', (int) $user->id);
            // Complemento «Mis calendarios»: salen los eventos de la copia; si tiene más de media hora, la página ya
            // abierta pide renovarla (calendarios.renovar).
            $google = CalendarioExternoService::activo();

            return view('cuadrante.mio', $datos + [
                'pendientes' => app(PendientesService::class)->resumen($user),
                'complementoGoogle' => $google,
                'calendariosGoogle' => $google ? CalendarioExternoService::delAgente((int) $user->id) : [],
                'enlaceCalendario' => $google ? CuadranteEnCalendarioService::enlaceDe((int) $user->id) : null,
                'eventosPorDia' => $google ? CalendarioExternoService::delMes((int) $user->id, $vista['mes']) : [],
                'fila' => $fila,
                // El jefe de policía no tiene cuadrante propio: su calendario es solo para ver quién trabaja cada día.
                'soloConsulta' => $user->esJefePolicia() && ! DB::table('app_cuadrantes')->where('policia_id', $user->id)->exists(),
                'accionesDia' => $this->accionesDia($user),
                'trabajanPorDia' => $this->trabajanPorDia($vista),
                'miNumero' => (string) ($user->numero_interno ?: $user->id),
                'notasPorDia' => NotaDiaController::delMes((int) $user->id, $vista['mes']),
                'recordatorios' => NotaDiaController::recordatoriosPendientes((int) $user->id),
                'diaAbierto' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('dia')) ? (string) $request->query('dia') : null,
                'enlace' => self::enlaceDe((int) $user->id),
            ]);
        }

        $state = app(AppState::class);

        return view('cuadrante.mensual', $datos + [
            'puedeCrearExtra' => app(TurnoExtraService::class)->puedeEnlaceDotacion($user),
            'puedeAjustar' => CuadranteAdminService::puedeAjustar($user),
            'puedeBaja' => BajaService::puedeRegistrarDeOtros($user) && ($user->isAdmin() || $state->moduloVisible('bajas')),
        ]);
    }

    /** Cookie que recuerda el PIN de /vista en el dispositivo: «hasta cuándo|huella». */
    private const COOKIE_PIN_VISTA = 'vista_pin';

    /** Horas que se recuerda el PIN de /vista desde que se pone. */
    public const HORAS_PIN_VISTA = 12;

    /** Huella del PIN actual: si se cambia PIN_VISTA, los dispositivos lo vuelven a pedir. */
    private static function huellaPinVista(): string
    {
        return hash_hmac('sha256', (string) config('cuadrante.pin_vista'), (string) config('app.key'));
    }

    /** Sin PIN configurado o con sesión iniciada se entra; si no, el dispositivo tiene que haber puesto el PIN. */
    private static function vistaDesbloqueada(Request $request): bool
    {
        if ((string) config('cuadrante.pin_vista') === '' || $request->user()) {
            return true;
        }

        // La hora va en la cookie (cifrada): las guardadas antes de que caducara no la llevan y ya no valen.
        [$hasta, $huella] = array_pad(explode('|', (string) $request->cookie(self::COOKIE_PIN_VISTA, ''), 2), 2, '');

        return (int) $hasta > now()->timestamp && hash_equals(self::huellaPinVista(), $huella);
    }

    /** El dispositivo ya puso el PIN: su cookie guarda la huella vigente (si el PIN cambia, deja de valer). */
    private static function pinRecordado(Request $request, string $cookie, string $huella): bool
    {
        return hash_equals($huella, (string) $request->cookie($cookie, ''));
    }

    /**
     * Mes de «?mes=AAAA-MM» o, si no viene o no está entre los del desplegable, el que se abre por defecto.
     *
     * @param  array<string, string>  $opciones  meses del desplegable (opcionesMes)
     * @return array{0: int, 1: int}
     */
    private function mesPedido(Request $request, string $hoy, array $opciones, ?int $pid = null): array
    {
        $mes = $request->input('mes');
        if (is_string($mes) && isset($opciones[$mes])) {
            return [(int) substr($mes, 0, 4), (int) substr($mes, 5, 2)];
        }
        $inicial = $this->mesInicial($hoy, $pid);

        // Un agente sin cuadrante propio se quedaría en el mes de hoy, que puede ser de un año sin cuadrante.
        return $pid && ! isset($opciones[sprintf('%04d-%02d', ...$inicial)]) ? $this->mesInicial($hoy) : $inicial;
    }

    // ------------------------------------------------------------------ link para compartir «Mi cuadrante»

    public const TABLA_ENLACES = 'app_cuadrante_enlaces';

    /** El link del agente, o null si no tiene. */
    public static function enlaceDe(int $policiaId): ?object
    {
        return DB::table(self::TABLA_ENLACES)->where('policia_id', $policiaId)->first();
    }

    /** Crea el link con su PIN o, si ya existe, le cambia el PIN (los dispositivos que lo tenían lo vuelven a pedir). */
    public function enlaceGuardar(Request $request): RedirectResponse
    {
        $d = $request->validate(['pin_enlace' => ['required', 'regex:/^\d{4,8}$/']],
            ['pin_enlace.required' => 'Escribe el PIN.', 'pin_enlace.regex' => 'El PIN tiene que tener de 4 a 8 cifras.']);
        $uid = (int) $request->user()->id;
        $pin = Hash::make($d['pin_enlace']);
        $existe = self::enlaceDe($uid);
        if ($existe) {
            DB::table(self::TABLA_ENLACES)->where('id', $existe->id)->update(['pin_hash' => $pin, 'updated_at' => now()]);
        } else {
            DB::table(self::TABLA_ENLACES)->insert(['policia_id' => $uid, 'token' => Str::random(40), 'pin_hash' => $pin, 'created_at' => now(), 'updated_at' => now()]);
        }

        return redirect()->route('cuadrante', ['mine' => 1])->with('enlaceAbierto', true)
            ->with('status', $existe ? 'PIN cambiado. Quien ya tenía el link tendrá que poner el nuevo.' : 'Link creado. Cópialo y envíalo junto con el PIN.');
    }

    public function enlaceBorrar(Request $request): RedirectResponse
    {
        DB::table(self::TABLA_ENLACES)->where('policia_id', (int) $request->user()->id)->delete();

        return redirect()->route('cuadrante', ['mine' => 1])->with('status', 'Link borrado: ya nadie puede abrirlo.');
    }

    /** El link (si existe, su agente sigue activo y «Mi cuadrante» está encendido); si no, 404. */
    private function enlaceVigente(string $token): array
    {
        $enlace = DB::table(self::TABLA_ENLACES)->where('token', $token)->first();
        $agente = $enlace ? Policia::find($enlace->policia_id) : null;
        abort_unless($agente && ! $agente->eliminado && $agente->activo && app(AppState::class)->moduloVisible('miCuadrante'), 404);

        return [$enlace, $agente];
    }

    private static function cookieCompartido(object $enlace): string
    {
        return 'cuadrante_compartido_'.$enlace->id;
    }

    private static function huellaCompartido(object $enlace): string
    {
        return hash_hmac('sha256', $enlace->token.'|'.$enlace->pin_hash, (string) config('app.key'));
    }

    /** Comprueba el PIN del link y lo recuerda en este dispositivo (un año). */
    public function compartidoPin(Request $request, string $token): RedirectResponse
    {
        [$enlace] = $this->enlaceVigente($token);
        $mes = (string) $request->input('mes', '');
        $destino = route('compartido', ['token' => $token] + (preg_match('/^\d{4}-\d{2}$/', $mes) ? ['mes' => $mes] : []));
        if (! Hash::check(trim((string) $request->input('pin', '')), (string) $enlace->pin_hash)) {
            return redirect($destino)->withErrors(['pin' => 'PIN incorrecto.']);
        }

        return redirect($destino)->withCookie(cookie(self::cookieCompartido($enlace), self::huellaCompartido($enlace), 60 * 24 * 365));
    }

    /** Calendario de un agente para quien tiene su link y su PIN: el de «Mi cuadrante», solo para consultar. */
    public function compartido(Request $request, string $token, CuadranteRepository $repo)
    {
        [$enlace, $agente] = $this->enlaceVigente($token);
        $etiqueta = 'Nº '.$agente->etiqueta();
        if (! self::pinRecordado($request, self::cookieCompartido($enlace), self::huellaCompartido($enlace))) {
            return response()->view('vista-pin', [
                'mes' => (string) $request->query('mes', ''), 'titulo' => 'Cuadrante de '.$etiqueta, 'compartido' => true,
                'explicacion' => 'Escribe el PIN que te ha dado el agente. En este dispositivo no se volverá a pedir.',
                'accion' => route('compartido.pin', $token),
            ])->header('Cache-Control', 'no-store, no-cache, must-revalidate')->header('X-Robots-Tag', 'noindex');
        }

        $hoy = now(config('cuadrante.timezone'))->toDateString();
        $opcionesMes = $this->opcionesMes($hoy);
        [$year, $month] = $this->mesPedido($request, $hoy, $opcionesMes, (int) $agente->id);
        $vista = $repo->vistaMensual($year, $month, $hoy, true);

        return response()->view('cuadrante.compartido', [
            'vista' => $vista, 'token' => $token, 'agente' => $etiqueta,
            'fila' => collect($vista['filas'])->firstWhere('policiaId', (int) $agente->id),
            'opcionesMes' => $opcionesMes,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate')->header('X-Robots-Tag', 'noindex');
    }

    /** Comprueba el PIN de /vista y lo recuerda en este dispositivo durante HORAS_PIN_VISTA. */
    public function vistaPin(Request $request): RedirectResponse
    {
        $pin = trim((string) $request->input('pin', ''));
        $mes = (string) $request->input('mes', '');
        $destino = route('vista', preg_match('/^\d{4}-\d{2}$/', $mes) ? ['mes' => $mes] : []);
        $correcto = (string) config('cuadrante.pin_vista');
        if ($correcto === '') {
            return redirect($destino);
        }
        if ($pin === '' || ! hash_equals($correcto, $pin)) {
            return redirect($destino)->withErrors(['pin' => 'PIN incorrecto.']);
        }

        return redirect($destino)->withCookie(cookie(self::COOKIE_PIN_VISTA,
            now()->addHours(self::HORAS_PIN_VISTA)->timestamp.'|'.self::huellaPinVista(), 60 * self::HORAS_PIN_VISTA));
    }

    /**
     * Consulta del plantel sin sesión: la misma página que ve un agente en «Cuadrante mensual», sin nombres ni motivos y
     * sin nada de gestión. Con PIN_VISTA, pide el PIN.
     */
    public function vista(Request $request, CuadranteRepository $repo)
    {
        if (! self::vistaDesbloqueada($request)) {
            return response()->view('vista-pin', ['mes' => (string) $request->query('mes', '')])
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
        }

        $hoy = now(config('cuadrante.timezone'))->toDateString();
        $opcionesMes = $this->opcionesMes($hoy);
        [$year, $month] = $this->mesPedido($request, $hoy, $opcionesMes);

        return response()
            ->view('cuadrante.mensual', [
                'vista' => $repo->vistaMensual($year, $month, $hoy, true),
                'user' => $request->user(),
                'opcionesMes' => $opcionesMes,
                'publica' => true,
                'puedeCrearExtra' => false, 'puedeAjustar' => false, 'puedeBaja' => false,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    /**
     * Accesos directos al tocar un día de «Mi cuadrante». «FECHA» se sustituye por el día tocado.
     * Pedir cambio de turno, AP o permiso; quién trabaja ese día sale siempre debajo. El AP solo se puede pedir con una
     * antelación máxima: «hasta» es el último día que se puede pedir hoy y «diasAntes», cuántos días antes se abre.
     *
     * @return list<array{label: string, url: string, futuro: bool, hasta: ?string, diasAntes: ?int}>
     */
    private function accionesDia(Policia $user): array
    {
        $state = app(AppState::class);
        $visible = fn (string $modulo) => $user->isAdmin() || $state->moduloVisible($modulo);
        $maxHorasAp = app(Reglas::class)->ap()['maxHorasAntelacion'];
        $acciones = [
            ['cambios', 'Pedir cambio de turno', 'cambios.create', true, null, null],
            ['ap', 'Pedir AP', 'ap.create', true, now(config('cuadrante.timezone'))->addHours($maxHorasAp)->toDateString(), intdiv($maxHorasAp, 24)],
            ['permisos', 'Pedir permiso', 'permisos.create', true, null, null],
        ];
        $out = [];
        foreach ($acciones as [$modulo, $label, $ruta, $futuro, $hasta, $diasAntes]) {
            if (! $visible($modulo)) {
                continue;
            }
            $out[] = ['label' => $label, 'url' => route($ruta, ['fecha' => 'FECHA']), 'futuro' => $futuro, 'hasta' => $hasta, 'diasAntes' => $diasAntes];
        }

        return $out;
    }

    /**
     * Quién tiene turno (día, noche o extra) cada día del mes, también uno mismo, para el detalle del día de «Mi cuadrante».
     * No cuentan las ausencias (AP, vacaciones, baja, compensación), los libres ni el policía tutor.
     *
     * @param  array{filas: list<array{policiaId: int, numeroInterno: string, celdas: array<int, ?array>}>}  $vista
     * @return array<int, array{dia: list<string>, noche: list<string>, extra: list<string>}>
     */
    private function trabajanPorDia(array $vista): array
    {
        $out = [];
        foreach ($vista['filas'] as $fila) {
            $numero = $fila['numeroInterno'] !== '' ? $fila['numeroInterno'] : (string) $fila['policiaId'];
            foreach ($fila['celdas'] as $day => $celda) {
                if (! $celda) {
                    continue;
                }
                $partes = count($celda['partes'] ?? []) > 1 ? $celda['partes'] : [$celda];
                foreach ($partes as $parte) {
                    $turno = $this->turnoDeClase((string) ($parte['clase'] ?? ''));
                    if ($turno) {
                        $out[$day] ??= ['dia' => [], 'noche' => [], 'extra' => []];
                        $out[$day][$turno][$numero] = $numero;
                    }
                }
            }
        }

        return array_map(fn (array $turnos) => array_map(fn (array $numeros) => array_values($numeros), $turnos), $out);
    }

    /** Turno de trabajo que representa la clase CSS de una celda, o null si es libre, ausencia o tutor. */
    private function turnoDeClase(string $clase): ?string
    {
        foreach (['compensacion', 'vacaciones', 'baja', 'permiso', 'libre', 'celda-ap', 'tutor', 'vacia'] as $noTrabaja) {
            if (str_contains($clase, $noTrabaja)) {
                return null;
            }
        }
        foreach (['extra', 'noche', 'dia', 'manana'] as $turno) {
            if (str_contains($clase, $turno)) {
                return $turno === 'manana' ? 'dia' : $turno;
            }
        }

        return null;
    }

    /**
     * Desplegable de meses: los años con cuadrante creado, enteros y los mismos para todos. Sin ninguno, el año de hoy.
     *
     * @return array<string, string> «AAAA-MM» => «Mes AAAA»
     */
    private function opcionesMes(string $hoy): array
    {
        $limites = DB::table('app_cuadrante_dias')->selectRaw('min(fecha) as primero, max(fecha) as ultimo')->first();
        $out = [];
        for ($y = (int) substr((string) ($limites->primero ?? $hoy), 0, 4); $y <= (int) substr((string) ($limites->ultimo ?? $hoy), 0, 4); $y++) {
            for ($mo = 1; $mo <= 12; $mo++) {
                $out[sprintf('%04d-%02d', $y, $mo)] = ucfirst(CuadranteMensual::MESES[$mo]).' '.$y;
            }
        }

        return $out;
    }
}
