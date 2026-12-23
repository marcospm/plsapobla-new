<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los supervisores ya no aprueban cambios de turno: su Telegram pasa a ser un mensaje propio, solo informativo
 * (cambio.pendiente.supervisor). Los mensajes nuevos nacen apagados, así que se enciende si ya lo estaba el de
 * «pendiente de aprobación» que recibían hasta ahora. Si no lo estaba, no hace nada.
 */
return new class extends Migration
{
    private const ANTES = 'cambio.pendiente.responsable';

    private const NUEVO = 'cambio.pendiente.supervisor';

    public function up(): void
    {
        $this->cambiar(fn (array $claves): array => in_array(self::ANTES, $claves, true) && ! in_array(self::NUEVO, $claves, true)
            ? [...$claves, self::NUEVO] : $claves);
    }

    public function down(): void
    {
        $this->cambiar(fn (array $claves): array => array_values(array_diff($claves, [self::NUEVO])));
    }

    /**
     * @param  callable(list<string>): list<string>  $fn
     */
    private function cambiar(callable $fn): void
    {
        DB::transaction(function () use ($fn) {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            $payload = is_string($raw) ? json_decode($raw, true) : null;
            $claves = $payload['meta']['rules']['telegram']['activados'] ?? null;
            if (! is_array($claves)) {
                return;
            }
            $nuevas = $fn($claves);
            if ($nuevas !== $claves) {
                $payload['meta']['rules']['telegram']['activados'] = $nuevas;
                DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
            }
        });
    }
};
