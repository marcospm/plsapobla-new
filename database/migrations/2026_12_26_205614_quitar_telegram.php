<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La app ya no usa Telegram: se borran el token del bot, los textos y ajustes de Telegram, las preferencias de cada
 * agente y sus chat IDs. Los destinatarios del informe semanal se conservan con otro nombre (destinatariosIds).
 * Los datos borrados no se pueden recuperar al deshacer la migración: solo vuelve la columna, vacía.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            // Como objetos, para que las listas vacías ({} y []) se vuelvan a guardar igual que estaban.
            $payload = is_string($raw) ? json_decode($raw) : null;
            if (! is_object($payload) || ! is_object($payload->meta ?? null)) {
                return;
            }
            $meta = $payload->meta;
            unset($meta->policiasTelegramChatIds);
            foreach ((array) ($meta->notifPrefsByUser ?? []) as $prefs) {
                if (is_object($prefs)) {
                    unset($prefs->telegramByKey);
                }
            }
            if (is_object($meta->rules ?? null)) {
                unset($meta->rules->telegram);
                foreach ((array) ($meta->rules->destinatariosAvisos ?? []) as $canales) {
                    if (is_object($canales)) {
                        unset($canales->telegram);
                    }
                }
                $informe = $meta->rules->informeFinDeSemana ?? null;
                if (is_object($informe) && property_exists($informe, 'destinatariosTelegramIds')) {
                    $informe->destinatariosIds ??= $informe->destinatariosTelegramIds;
                    unset($informe->destinatariosTelegramIds);
                }
            }
            DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        });

        if (Schema::hasColumn('policias', 'telegram_chat_id')) {
            Schema::table('policias', function (Blueprint $table) {
                $table->dropColumn('telegram_chat_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('policias', function (Blueprint $table) {
            $table->string('telegram_chat_id', 64)->nullable();
        });
    }
};
