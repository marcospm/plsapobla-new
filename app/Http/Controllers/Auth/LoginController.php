<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Inactividad;
use App\Mail\CodigoEntrar;
use App\Models\Policia;
use App\Support\AppState;
use App\Support\AvisoPendiente;
use App\Support\Reglas;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Login con nº de usuario + contraseña (hash bcrypt en policias.password) y, como segundo paso en cada dispositivo
 * nuevo, un código que se envía al email de la ficha.
 */
class LoginController extends Controller
{
    /** Clave de sesión del agente que ya pasó usuario y contraseña y espera el segundo paso. */
    public const PENDIENTE = 'login_pendiente';

    /** Lo más que deja elegir Configuraciones: lo que dura en el navegador la cookie del dispositivo. */
    public const MAX_DIAS = 365;

    private const MINUTOS_CODIGO = 10;

    /** Por agente y hora, no por sesión: la sesión puede ir en una cookie, que se podría repetir. */
    private const FALLOS_POR_HORA = 10;

    private const CORREOS_POR_HORA = 5;

    public function show(Request $request)
    {
        if ($request->boolean('reiniciar')) {
            $request->session()->forget(self::PENDIENTE);

            return redirect()->route('login');
        }

        return view('auth.login', [
            'correo' => $this->pendiente($request)['correo'] ?? null,
            'minutos' => self::MINUTOS_CODIGO,
            'dias' => self::dias(),
        ]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        // Acepta "82" o "82@plsapobla.local".
        $usuario = trim(explode('@', $data['username'])[0]);

        // Como policiaByUsername() de la app original: sin distinguir mayúsculas.
        $policia = Policia::query()->whereRaw('lower(username) = ?', [mb_strtolower($usuario)])->orderBy('id')->first();

        if (! $policia || $policia->eliminado || ! $policia->activo) {
            throw $this->credencialesIncorrectas();
        }

        // bcrypt; también acepta los hashes $2a$ copiados de Supabase Auth.
        $hash = (string) $policia->getAuthPassword();
        if ($hash === '' || ! password_verify($data['password'], $hash)) {
            throw $this->credencialesIncorrectas();
        }

        // Sin la verificación encendida en Configuraciones, sin email en la ficha (temporal, hasta que todos lo tengan), dentro del margen de quien ya había entrado, o si este
        // navegador ya la pasó con este agente hace pocos días, entra directo.
        if (! self::segundoPasoActivo() || ! ContrasenaOlvidadaController::emailReal($policia->email) || self::enMargen($policia) || self::dispositivoRecordado($request, $policia)) {
            return $this->entrar($request, $policia);
        }

        return $this->enviarCodigo($request, $policia);
    }

    /** Segundo paso del login: el código que se ha enviado por correo. */
    public function verificar(Request $request)
    {
        $pendiente = $this->pendiente($request);
        if ($pendiente === null) {
            return $this->caducado();
        }

        $data = $request->validate(['codigo' => ['required', 'string', 'max:20']]);

        $policia = Policia::find($pendiente['id']);
        if (! $policia || $policia->eliminado || ! $policia->activo) {
            $request->session()->forget(self::PENDIENTE);
            throw $this->credencialesIncorrectas();
        }

        $fallos = 'login-codigo-fallos|'.$policia->id;
        if (RateLimiter::tooManyAttempts($fallos, self::FALLOS_POR_HORA)) {
            throw ValidationException::withMessages(['codigo' => 'Demasiados códigos incorrectos. Espera una hora y vuelve a intentarlo.']);
        }
        if (! hash_equals($pendiente['codigo'], self::huella($policia, (string) preg_replace('/\s+/', '', $data['codigo'])))) {
            RateLimiter::hit($fallos, 3600);

            throw ValidationException::withMessages(['codigo' => 'El código no es correcto. Mira que sea el del último correo.']);
        }
        RateLimiter::clear($fallos);

        // Se recuerda cuándo la pasó este dispositivo (cookie cifrada, solo para este agente) para no volver a pedirlo en unos días.
        Cookie::queue(self::cookieDispositivo($policia), (string) time(), self::MAX_DIAS * 1440, null, null, null, true, false, 'lax');

        return $this->entrar($request, $policia);
    }

    /** «Enviar otro código»: el anterior deja de valer. */
    public function reenviar(Request $request)
    {
        $pendiente = $this->pendiente($request);
        $policia = $pendiente ? Policia::find($pendiente['id']) : null;
        if (! $policia || $policia->eliminado || ! $policia->activo) {
            return $this->caducado();
        }

        return $this->enviarCodigo($request, $policia)->with('status', 'Te hemos enviado otro código. El anterior ya no vale.');
    }

    /** Envía un código nuevo al email de la ficha y deja el login a la espera de que lo escriba. */
    private function enviarCodigo(Request $request, Policia $policia): RedirectResponse
    {
        if (! ContrasenaOlvidadaController::emailReal($policia->email)) {
            throw ValidationException::withMessages(['username' => 'Por seguridad hay que enviarte un código por correo, pero no tienes email en tu ficha. Pide al administrador que lo ponga.']);
        }
        $envios = 'login-codigo-envios|'.$policia->id;
        if (RateLimiter::tooManyAttempts($envios, self::CORREOS_POR_HORA)) {
            throw ValidationException::withMessages(['username' => 'Ya te hemos enviado varios códigos. Usa el último o espera una hora para pedir otro.']);
        }
        RateLimiter::hit($envios, 3600);

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            Mail::to($policia->email)->send(new CodigoEntrar($policia, $codigo, self::MINUTOS_CODIGO));
        } catch (\Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['username' => 'No se ha podido enviar el código por correo ahora mismo. Inténtalo más tarde o avisa al administrador.']);
        }
        $request->session()->put(self::PENDIENTE, [
            'id' => $policia->id, 'hasta' => time() + self::MINUTOS_CODIGO * 60,
            'codigo' => self::huella($policia, $codigo), 'correo' => self::correoTapado((string) $policia->email),
        ]);

        return redirect()->route('login');
    }

    /** ¿Se pide el código por correo tras la contraseña? Configuraciones → Sesión; apagado por defecto. */
    public static function segundoPasoActivo(): bool
    {
        return (app(AppState::class)->rules()['login']['segundoPaso'] ?? false) === true;
    }

    /** Días de margen de quien ya había entrado y días que se recuerda cada dispositivo (Configuraciones → Sesión). */
    public static function dias(): int
    {
        return app(Reglas::class)->diasCodigoEntrar();
    }

    /** Cuándo se forzó por última vez a todos o, si se indica, a este agente: no vale nada anterior. 0 si nunca. */
    public static function forzadoEn(?Policia $policia = null): int
    {
        $login = app(AppState::class)->rules()['login'] ?? [];

        return max((int) ($login['codigoForzado'] ?? 0), $policia ? (int) ($login['codigoForzadoAgentes'][$policia->id] ?? 0) : 0);
    }

    /** Hasta cuándo entran sin código quienes ya habían entrado alguna vez, o null si no hay margen. */
    public static function finDelMargen(?Policia $policia = null): ?int
    {
        $desde = (int) (app(AppState::class)->rules()['login']['codigoDesde'] ?? 0);

        return $desde > self::forzadoEn($policia) ? $desde + self::dias() * 86400 : null;
    }

    /** Las cookies de la verificación antigua (nº de agente) guardaban una fecha futura: no valen. */
    private static function dispositivoRecordado(Request $request, Policia $policia): bool
    {
        $en = (int) $request->cookie(self::cookieDispositivo($policia));

        return $en > 0 && $en <= time() && $en >= self::forzadoEn($policia) && time() < $en + self::dias() * 86400;
    }

    private static function enMargen(Policia $policia): bool
    {
        return $policia->ultimo_login !== null && time() < (int) self::finDelMargen($policia);
    }

    /** En la sesión no se guarda el código, solo su huella. */
    private static function huella(Policia $policia, string $codigo): string
    {
        return hash_hmac('sha256', $policia->id.'|'.$codigo, (string) config('app.key'));
    }

    /** «ma•••@gmail.com»: para que sepa en qué correo mirar sin enseñarlo entero. */
    private static function correoTapado(string $email): string
    {
        [$nombre, $dominio] = explode('@', $email, 2);

        return mb_substr($nombre, 0, mb_strlen($nombre) > 3 ? 2 : 1).'•••@'.$dominio;
    }

    /** Nombre de la cookie que recuerda que este navegador ya pasó el segundo paso con el agente. */
    private static function cookieDispositivo(Policia $policia): string
    {
        return 'login_verificado_'.$policia->id;
    }

    private function caducado(): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['username' => 'Ha pasado demasiado tiempo. Vuelve a escribir tu usuario y contraseña.']);
    }

    /** Abre la sesión y lleva al cuadrante propio (o a la página que se quería abrir). */
    private function entrar(Request $request, Policia $policia)
    {
        $request->session()->forget(self::PENDIENTE);
        Auth::login($policia);
        $request->session()->regenerate();

        try {
            DB::table('policias')->where('id', $policia->id)->update(['ultimo_login' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }

        // Había tocado un aviso sin la sesión abierta: se va a él.
        if ($aviso = AvisoPendiente::recoger($request, $policia)) {
            $request->session()->forget('url.intended');

            return redirect($aviso);
        }

        // Al entrar se ve el cuadrante propio (o el completo si no tiene ninguno, p. ej. la jefatura);
        // si venía de un enlace concreto, vuelve a él.
        $tieneCuadrante = DB::table('app_cuadrantes')->where('policia_id', $policia->id)->exists();

        return redirect()->intended($tieneCuadrante ? route('cuadrante', ['mine' => 1]) : route('cuadrante'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $mensaje = match ((string) $request->input('motivo')) {
            'inactividad' => Inactividad::mensaje(),
            'otra' => 'La sesión se ha cerrado en otra pestaña.',
            default => null,
        };

        return $mensaje
            ? redirect()->route('login')->withErrors(['username' => $mensaje])
            : redirect()->route('login');
    }

    /**
     * Login a medias aún vigente, o null (y se borra si caducó).
     *
     * @return array{id: int, hasta: int, codigo: string, correo: string}|null
     */
    private function pendiente(Request $request): ?array
    {
        $pendiente = $request->session()->get(self::PENDIENTE);
        if (! is_array($pendiente) || ! isset($pendiente['codigo']) || ($pendiente['hasta'] ?? 0) < time()) {
            $request->session()->forget(self::PENDIENTE);

            return null;
        }

        return $pendiente;
    }

    private function credencialesIncorrectas(): ValidationException
    {
        return ValidationException::withMessages([
            'username' => 'Número de CP interno o contraseña incorrectos.',
        ]);
    }
}
