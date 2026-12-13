<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Da a David Uribe (nº 62) el permiso «Responsables del cuadrante» de Configuraciones
 * (meta.rules.cuadrante.ajustadoresIds). Si el agente o el estado de la app no existen, no hace nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->cambiar(function (array $ids, int $pid): array {
            return in_array($pid, $ids, true) ? $ids : [...$ids, $pid];
        });
    }

    public function down(): void
    {
        $this->cambiar(fn (array $ids, int $pid): array => array_values(array_diff($ids, [$pid])));
    }

    /**
     * @param  callable(list<int>, int): list<int>  $fn
     */
    private function cambiar(callable $fn): void
    {
        $pid = DB::table('policias')->where(fn ($q) => $q->where('numero_interno', '62')->orWhere('username', '62'))->orderBy('id')->value('id');
        if (! $pid || ! DB::table('cuadrante_app_state')->where('id', 1)->exists()) {
            return;
        }

        DB::transaction(function () use ($fn, $pid) {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            $payload = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;
            $ids = array_map('intval', (array) ($payload['meta']['rules']['cuadrante']['ajustadoresIds'] ?? []));
            $payload['meta']['rules']['cuadrante']['ajustadoresIds'] = $fn($ids, (int) $pid);
            DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        });
    }
};
