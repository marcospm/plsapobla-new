<?php

namespace App\Http\Controllers;

use App\Services\PushMovilService;
use App\Support\ComoUsuario;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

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
            'botTelegram' => app(Reglas::class)->telegram()['botUsername'],
            'movil' => app(PushMovilService::class)->paraPantalla((int) $user->id),
            'movilMarcados' => count(array_filter(app(Reglas::class)->prefsAvisos((int) $user->id)['movilByKey'])),
        ]);
    }

    public function telegram(Request $request)
    {
        $data = $request->validate(['telegram_chat_id' => ['nullable', 'string', 'max:64', 'regex:/^(-?\d+|@[A-Za-z0-9_]{4,})$/']], [
            'telegram_chat_id.regex' => 'El chat ID debe ser un número (p. ej. 401628454) o el @ de un canal.',
        ]);
        $chat = trim((string) ($data['telegram_chat_id'] ?? '')) ?: null;

        $this->actualizarPolicia($request, ['telegram_chat_id' => $chat]);

        return back()->with('status', $chat ? 'Chat ID de Telegram guardado.' : 'Chat ID de Telegram borrado.');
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

    public function probarTelegram(Request $request)
    {
        $user = $request->user();
        $token = app(Reglas::class)->telegram()['botToken'];
        if (! $token) {
            return back()->withErrors(['telegram' => 'El bot de Telegram no está configurado en esta versión (falta el token del bot en Configuraciones → Telegram).']);
        }
        if (! $user->telegram_chat_id) {
            return back()->withErrors(['telegram' => 'Guarda primero tu chat ID.']);
        }
        $tg = app(Reglas::class)->telegram();
        if (! $tg['enabled']) {
            return back()->withErrors(['telegram' => 'Los avisos de Telegram están desactivados en Configuraciones: no se envía nada.']);
        }
        if ($tg['redirectAll']) {
            return back()->withErrors(['telegram' => 'Telegram está en modo prueba (todo se redirige a un chat): no se envía a tu chat.']);
        }

        try {
            $res = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $user->telegram_chat_id,
                'text' => "✅ Prueba de avisos del Cuadrante · Policía Local de Sa Pobla.\nSi lees esto, tu chat ID es correcto.",
            ]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['telegram' => 'No se pudo contactar con Telegram.']);
        }

        if (! $res->successful()) {
            return back()->withErrors(['telegram' => 'Telegram rechazó el envío: '.($res->json('description') ?: 'error desconocido').'. ¿Le has escrito antes al bot?']);
        }

        return back()->with('status', 'Mensaje de prueba enviado a tu Telegram.');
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
