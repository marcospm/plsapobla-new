<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Inactividad;
use App\Models\Policia;
use App\Support\AppState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Login con nº de usuario + contraseña (hash bcrypt en policias.password) y, como segundo paso,
 * el nº interno de cualquier agente activo.
 */
class LoginController extends Controller
{
    /** Clave de sesión del agente que ya pasó usuario y contraseña y espera el segundo paso. */
    public const PENDIENTE = 'login_pendiente';

    private const MINUTOS_SEGUNDO_PASO = 5;

    private const FALLOS_SEGUNDO_PASO = 5;

    /** Días que un navegador no vuelve a pedir el segundo paso tras pasarlo. */
    private const DIAS_RECORDAR_DISPOSITIVO = 30;

    public function show(Request $request)
    {
        if ($request->boolean('reiniciar')) {
            $request->session()->forget(self::PENDIENTE);

            return redirect()->route('login');
        }

        return view('auth.login', [
            'segundoPaso' => $this->pendiente($request) !== null,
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

        // Sin la verificación encendida en Configuraciones, o si este navegador ya la pasó con este agente
        // hace menos de 30 días, entra directo.
        if (! self::segundoPasoActivo() || (int) $request->cookie(self::cookieDispositivo($policia)) > time()) {
            return $this->entrar($request, $policia);
        }

        // Segundo paso: antes de entrar hay que escribir el nº de cualquier agente activo.
        $request->session()->put(self::PENDIENTE, ['id' => $policia->id, 'hasta' => time() + self::MINUTOS_SEGUNDO_PASO * 60, 'fallos' => 0]);

        return redirect()->route('login');
    }

    /**
     * Segundo paso del login: nº interno de cualquier agente activo (p. ej. 82, 83, 20).
     */
    public function verificar(Request $request)
    {
        $pendiente = $this->pendiente($request);
        if ($pendiente === null) {
            return redirect()->route('login')->withErrors(['username' => 'Ha pasado demasiado tiempo. Vuelve a escribir tu usuario y contraseña.']);
        }

        $data = $request->validate([
            'numero_agente' => ['required', 'string', 'max:20'],
        ], [], ['numero_agente' => 'nº de agente']);

        $numero = mb_strtolower(trim($data['numero_agente']));
        $existe = $numero !== '' && Policia::query()
            ->whereRaw('lower(trim(numero_interno)) = ?', [$numero])
            ->where('activo', true)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->exists();

        $policia = Policia::find($pendiente['id']);
        if (! $policia || $policia->eliminado || ! $policia->activo) {
            $request->session()->forget(self::PENDIENTE);
            throw $this->credencialesIncorrectas();
        }

        if (! $existe) {
            $pendiente['fallos']++;
            if ($pendiente['fallos'] >= self::FALLOS_SEGUNDO_PASO) {
                $request->session()->forget(self::PENDIENTE);

                return redirect()->route('login')->withErrors(['username' => 'Demasiados intentos. Vuelve a escribir tu usuario y contraseña.']);
            }
            $request->session()->put(self::PENDIENTE, $pendiente);

            throw ValidationException::withMessages(['numero_agente' => 'Ese número no corresponde a ningún agente activo.']);
        }

        $request->session()->forget(self::PENDIENTE);

        // Se recuerda el dispositivo (cookie cifrada, solo para este agente) para no volver a pedirlo en 30 días.
        $hasta = time() + self::DIAS_RECORDAR_DISPOSITIVO * 86400;
        Cookie::queue(self::cookieDispositivo($policia), (string) $hasta, self::DIAS_RECORDAR_DISPOSITIVO * 1440, null, null, null, true, false, 'lax');

        return $this->entrar($request, $policia);
    }

    /** ¿Se pide el nº de agente tras la contraseña? Configuraciones → Sesión; apagado por defecto. */
    public static function segundoPasoActivo(): bool
    {
        return (app(AppState::class)->rules()['login']['segundoPaso'] ?? false) === true;
    }

    /** Nombre de la cookie que recuerda que este navegador ya pasó el segundo paso con el agente. */
    private static function cookieDispositivo(Policia $policia): string
    {
        return 'login_verificado_'.$policia->id;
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
     * @return array{id: int, hasta: int, fallos: int}|null
     */
    private function pendiente(Request $request): ?array
    {
        $pendiente = $request->session()->get(self::PENDIENTE);
        if (! is_array($pendiente) || ($pendiente['hasta'] ?? 0) < time()) {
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
