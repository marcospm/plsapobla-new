<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Bloqueo con nombre que dura hasta el final de la transacción en curso (como pg_advisory_xact_lock):
 * bloquea una fila de app_bloqueos con SELECT … FOR UPDATE, que se libera sola al hacer commit o rollback.
 */
class Bloqueo
{
    public static function tomar(string $nombre): void
    {
        $clave = sha1($nombre);
        DB::table('app_bloqueos')->insertOrIgnore(['clave' => $clave]);
        DB::table('app_bloqueos')->where('clave', $clave)->lockForUpdate()->value('clave');
    }
}
