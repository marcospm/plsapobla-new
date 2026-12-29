<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * La lista de armamento estaba vacía: se ponen los artículos de partida. Si ya hay alguno, no se toca nada.
 * Luego se cambia en Configuraciones → Vestuario y armamento.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            $payload = is_string($raw) ? json_decode($raw, true) : null;
            if (! is_array($payload) || ! empty($payload['meta']['rules']['armamento']['articulos'])) {
                return;
            }
            $articulos = [];
            foreach (['chaleco' => 'Chaleco', 'funda_de_arma' => 'Funda de arma', 'defensa' => 'Defensa', 'grilletes' => 'Grilletes', 'cinturon' => 'Cinturón'] as $value => $label) {
                $articulos[] = ['value' => $value, 'label' => $label, 'requiereDetalle' => false, 'activo' => true, 'orden' => count($articulos) + 1];
            }
            $payload['meta']['rules']['armamento']['articulos'] = $articulos;
            DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // La lista se queda: puede haberse cambiado ya en Configuraciones.
    }
};
