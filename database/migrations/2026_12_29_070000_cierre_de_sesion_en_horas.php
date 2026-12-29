<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El cierre de sesión por inactividad pasa de minutos a horas: 23 para todos, se hubiera elegido lo que se hubiera elegido.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            $payload = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($payload)) {
                return;
            }
            unset($payload['meta']['rules']['sesion']['minutosInactividad']);
            $payload['meta']['rules']['sesion']['horasInactividad'] = 23;
            DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // La versión anterior vuelve a sus 5 minutos por defecto.
    }
};
