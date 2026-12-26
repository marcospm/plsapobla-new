<?php

namespace App\Http\Controllers;

use App\Services\PushMovilService;
use App\Support\ComoUsuario;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PerfilController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $ocultos = ['ROLE_RESPONSABLE_VESTUARIO', 'ROLE_RESPONSABLE_ARMAMENTO'];
        $etiquetas = [
            'ROLE_POLICIA' => 'Usuario',
            'ROLE_SUPERVISOR' => 'Supervisor',
            'ROLE_ADMIN' => 'Administrador',
            'ROLE_JEFE_POLICIA' => 'Jefe de policía',
            'ROLE_POLICIA_TUTOR' => 'Policía tutor',
        ];
        $roles = array_map(fn ($r) => $etiquetas[$r] ?? $r, array_diff($user->roles(), $ocultos));

        return view('perfil', [
            'user' => $user,
            'roles' => $roles ? implode(' · ', $roles) : 'Usuario',
            'movil' => app(PushMovilService::class)->paraPantalla((int) $user->id),
            'movilMarcados' => count(array_filter(app(Reglas::class)->prefsAvisos((int) $user->id)['movilByKey'])),
        ]);
    }

    /** El propio agente guarda su email (sirve para recuperar la contraseña). */
    public function email(Request $request)
    {
        $data = $request->validate(['email' => ['nullable', 'string', 'max:190', 'email']], [
            'email.email' => 'El email no es válido.',
        ]);
        $email = mb_strtolower(trim((string) ($data['email'] ?? ''))) ?: null;
        $user = $request->user();
        if ($email && DB::table('policias')->whereRaw('lower(email) = ?', [$email])->where('id', '!=', $user->id)->exists()) {
            return back()->withInput()->withErrors(['email' => 'Ese email ya lo tiene otro policía. Si es tuyo, habla con el administrador.']);
        }

        $this->actualizarPolicia($request, ['email' => $email]);

        return back()->with('status', $email ? 'Email guardado.' : 'Email borrado.');
    }

    /** Aviso para quien ya tiene la antigüedad guardada y quiere cambiarla. */
    public const ANTIGUEDAD_BLOQUEADA = 'Tu fecha de antigüedad ya está guardada y no la puedes cambiar tú. Si no es correcta, pídele al administrador o a un responsable del cuadrante que la corrija.';

    /** El agente pone su fecha de antigüedad una sola vez: después solo la cambia el admin o un responsable del cuadrante. */
    public function antiguedad(Request $request)
    {
        if ($request->user()->fecha_antiguedad) {
            return back()->withErrors(['fecha_antiguedad' => self::ANTIGUEDAD_BLOQUEADA]);
        }
        $data = $request->validate(['fecha_antiguedad' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']], [
            'fecha_antiguedad.required' => 'Pon tu fecha de antigüedad.',
            'fecha_antiguedad.date_format' => 'Fecha de antigüedad no válida.',
            'fecha_antiguedad.before_or_equal' => 'La fecha de antigüedad no puede ser futura.',
        ]);
        $fecha = $data['fecha_antiguedad'];

        $this->actualizarPolicia($request, ['fecha_antiguedad' => $fecha]);

        return back()->with('status', 'Antigüedad guardada ('.date('d/m/Y', strtotime($fecha)).'). A partir de ahora solo la puede cambiar el administrador o un responsable del cuadrante.');
    }

    /** Cambia la contraseña con la que se entra. */
    public function password(Request $request)
    {
        if ($request->session()->has('impersonador_id')) {
            return back()->withErrors(['actual' => 'Sal de la impersonación antes de cambiar la contraseña.']);
        }
        $data = $request->validate([
            'actual' => ['required', 'string'],
            'nueva' => ['required', 'string', 'min:8', 'max:72', 'same:nueva2', 'different:actual'],
            'nueva2' => ['required', 'string'],
        ], [
            'nueva.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'nueva.same' => 'Las contraseñas nuevas no coinciden.',
            'nueva.different' => 'La nueva contraseña debe ser distinta de la actual.',
        ]);

        $user = $request->user();
        $hash = (string) $user->getAuthPassword();
        if ($hash === '' || ! password_verify($data['actual'], $hash)) {
            return back()->withErrors(['actual' => 'La contraseña actual no es correcta.']);
        }

        DB::table('policias')->where('id', $user->id)->update([
            'password' => password_hash($data['nueva'], PASSWORD_BCRYPT),
            'actualizado_en' => now(),
        ]);

        return back()->with('status', 'Contraseña actualizada.');
    }

    private function actualizarPolicia(Request $request, array $cambios): void
    {
        $user = $request->user();
        $cambios['actualizado_en'] = now();
        ComoUsuario::run($user, fn () => DB::table('policias')->where('id', $user->id)->update($cambios));
        foreach ($cambios as $k => $v) {
            $user->setAttribute($k, $v);
        }
    }
}
