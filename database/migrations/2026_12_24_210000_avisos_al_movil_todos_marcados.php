<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los avisos al móvil pasan a estar todos marcados de entrada. Quien guardó sus preferencias cuando empezaban sin
 * marcar los tiene todos en «no» sin haberlo elegido: se le quitan para que valgan los de entrada. Quien marcó alguno
 * conserva lo suyo.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            $payload = is_string($raw) ? json_decode($raw, true) : null;
            $prefs = $payload['meta']['notifPrefsByUser'] ?? null;
            if (! is_array($prefs)) {
                return;
            }
            $cambia = false;
            foreach ($prefs as $id => $p) {
                if (is_array($p['movilByKey'] ?? null) && ! in_array(true, $p['movilByKey'], true)) {
                    unset($payload['meta']['notifPrefsByUser'][$id]['movilByKey']);
                    $cambia = true;
                }
            }
            if ($cambia) {
                DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        // No se puede saber a quién se le quitó.
    }
};
