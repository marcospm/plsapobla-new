<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Inactividad;
use App\Models\Policia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Login con nº de usuario + contraseña (hash bcrypt en policias.password).
 */
class LoginController extends Controller
{
    public function show()
    {
        return view('auth.login', ['dominio' => config('cuadrante.auth_email_domain')]);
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

        Auth::login($policia);
        $request->session()->regenerate();

        try {
            DB::table('policias')->where('id', $policia->id)->update(['ultimo_login' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }

        // Al entrar se ve el cuadrante propio; si venía de un enlace concreto, vuelve a él.
        return redirect()->intended(route('cuadrante', ['mine' => 1]));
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

    private function credencialesIncorrectas(): ValidationException
    {
        return ValidationException::withMessages([
            'username' => 'Usuario o contraseña incorrectos.',
        ]);
    }
}
