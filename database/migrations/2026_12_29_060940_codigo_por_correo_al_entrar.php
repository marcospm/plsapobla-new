<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La verificación al entrar pasa del nº de agente a un código por correo. Si ya estaba encendida, los 30 días de margen
 * de quienes ya han entrado alguna vez cuentan desde ahora. Si estaba apagada, sigue apagada.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            $payload = is_string($raw) ? json_decode($raw, true) : null;
            $login = $payload['meta']['rules']['login'] ?? null;
            if (! is_array($login) || ($login['segundoPaso'] ?? false) !== true || isset($login['codigoDesde'])) {
                return;
            }
            $payload['meta']['rules']['login']['codigoDesde'] = time();
            DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // La fecha no molesta: la versión anterior no la usa.
    }
};
