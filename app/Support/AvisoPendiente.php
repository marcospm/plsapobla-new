<?php

namespace App\Support;

use App\Models\Policia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;

/**
 * El aviso que se ha tocado sin tener la sesión abierta, para ir a él al entrar. Va en una cookie propia y no solo en la
 * sesión, que se pierde si caduca o si otra pestaña abierta la cierra mientras tanto.
 */
class AvisoPendiente
{
    private const COOKIE = 'aviso_pendiente';

    private const MINUTOS = 60;

    /** Lo apunta si lo que se quería abrir es un aviso. */
    public static function recordar(Request $request): void
    {
        if ($request->isMethod('GET') && $request->routeIs('notificaciones.abrir')) {
            Cookie::queue(self::COOKIE, (string) $request->route('id'), self::MINUTOS, null, null, null, true, false, 'lax');
        }
    }

    /** La dirección del aviso apuntado, si es de este agente y sigue existiendo; solo sirve una vez. */
    public static function recoger(Request $request, Policia $policia): ?string
    {
        $id = $request->cookie(self::COOKIE);
        if (! is_string($id) || $id === '') {
            return null;
        }
        Cookie::queue(Cookie::forget(self::COOKIE));

        return DB::table('app_notificaciones')->where('id', $id)->where('user_id', $policia->id)->whereNull('borrada_en')->exists()
            ? route('notificaciones.abrir', ['id' => $id, 'movil' => 1]) : null;
    }
}
