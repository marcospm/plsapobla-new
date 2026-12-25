<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Bloqueo con nombre que dura hasta el final de la transacción en curso (como pg_advisory_xact_lock):
 * bloquea una fila de app_bloqueos, que se libera sola al hacer commit o rollback. La crea y la bloquea en una sola
 * instrucción (INSERT … ON DUPLICATE KEY UPDATE): en dos, dos personas a la vez se bloqueaban la una a la otra.
 */
class Bloqueo
{
    public static function tomar(string $nombre): void
    {
        DB::table('app_bloqueos')->upsert([['clave' => sha1($nombre)]], ['clave'], ['clave']);
    }
}
