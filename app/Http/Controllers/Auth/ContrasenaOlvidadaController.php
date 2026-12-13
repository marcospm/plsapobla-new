<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\EnlaceCambiarContrasena;
use App\Models\Policia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * «¿Has olvidado tu contraseña?»: envía un enlace al email de la ficha del agente y, con él, deja poner una
 * contraseña nueva. La respuesta es la misma exista o no el usuario, para no revelar quién tiene cuenta.
 */
class ContrasenaOlvidadaController extends Controller
{
    public const AVISO_ENVIADO = 'Si el usuario existe y tiene un email en su ficha, te hemos enviado un enlace para cambiar la contraseña. Mira también en la carpeta de spam. Si no te llega, pide al administrador que ponga tu email en tu ficha.';

    public function show(): View
    {
        return view('auth.contrasena-olvidada', ['dominio' => config('cuadrante.auth_email_domain')]);
    }

    public function enviar(Request $request): RedirectResponse
    {
        $data = $request->validate(['usuario' => ['required', 'string', 'max:190']], [], ['usuario' => 'nº de usuario o email']);

        $policia = $this->buscar($data['usuario']);
        if ($policia && self::emailReal($policia->email)) {
            $minutos = (int) config('auth.passwords.users.expire', 60);
            try {
                Password::broker()->sendResetLink(['email' => $policia->email], function (Policia $p, string $token) use ($minutos) {
                    $url = route('password.reset', ['token' => $token, 'email' => $p->email]);
                    Mail::to($p->email)->send(new EnlaceCambiarContrasena($p, $url, $minutos));
                });
            } catch (\Throwable $e) {
                report($e);

                return back()->withInput()->withErrors(['usuario' => 'No se ha podido enviar el correo ahora mismo. Inténtalo más tarde o avisa al administrador.']);
            }
        }

        return redirect()->route('password.request')->with('status', self::AVISO_ENVIADO);
    }

    public function formulario(Request $request, string $token): View
    {
        return view('auth.contrasena-nueva', ['token' => $token, 'email' => (string) $request->query('email', '')]);
    }

    public function restablecer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ], [
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.confirmed' => 'Las dos contraseñas no coinciden.',
        ]);

        $estado = Password::broker()->reset($data + ['password_confirmation' => $request->input('password_confirmation')], function (Policia $p, string $nueva) {
            if ($p->eliminado || ! $p->activo) {
                throw ValidationException::withMessages(['password' => 'Esta cuenta no está activa. Habla con el administrador.']);
            }
            DB::table('policias')->where('id', $p->id)->update([
                'password' => password_hash($nueva, PASSWORD_BCRYPT),
                'actualizado_en' => now(),
            ]);
        });

        if ($estado !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['password' => 'El enlace no es válido o ha caducado. Pide uno nuevo desde «¿Has olvidado tu contraseña?».']);
        }

        return redirect()->route('login')->with('status', 'Contraseña cambiada. Ya puedes entrar con la nueva.');
    }

    /** Email al que se puede escribir: no vacío y no del dominio interno de usuarios (p. ej. 82@plsapobla.local). */
    public static function emailReal(?string $email): bool
    {
        $email = mb_strtolower(trim((string) $email));

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)
            && ! str_ends_with($email, '@'.mb_strtolower((string) config('cuadrante.auth_email_domain')));
    }

    /** Agente activo por nº de usuario (también «82@dominio») o por el email de su ficha. */
    private function buscar(string $entrada): ?Policia
    {
        $entrada = mb_strtolower(trim($entrada));
        $dominio = '@'.mb_strtolower((string) config('cuadrante.auth_email_domain'));
        if (str_ends_with($entrada, $dominio)) {
            $entrada = substr($entrada, 0, -strlen($dominio));
        }

        $policia = Policia::query()
            ->where(fn ($q) => str_contains($entrada, '@')
                ? $q->whereRaw('lower(email) = ?', [$entrada])
                : $q->whereRaw('lower(username) = ?', [$entrada]))
            ->orderBy('id')
            ->first();

        return $policia && ! $policia->eliminado && $policia->activo ? $policia : null;
    }
}
