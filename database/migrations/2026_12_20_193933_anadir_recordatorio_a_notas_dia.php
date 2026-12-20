<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recordatorio de una nota de «Mi cuadrante»: el agente elige cuántos días antes y a qué hora. Desde ese momento
 * (recordar_en) le sale un aviso en su cuadrante hasta que lo da por visto (recordatorio_visto_en).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('app_notas_dia', 'recordar_en')) {
            return;
        }
        Schema::table('app_notas_dia', function (Blueprint $t) {
            $t->unsignedSmallInteger('recordar_dias')->nullable();
            $t->string('recordar_hora', 5)->nullable();
            $t->dateTime('recordar_en')->nullable();
            $t->dateTime('recordatorio_visto_en')->nullable();
            $t->index(['policia_id', 'recordar_en']);
        });
    }

    public function down(): void
    {
        Schema::table('app_notas_dia', function (Blueprint $t) {
            $t->dropIndex(['policia_id', 'recordar_en']);
            $t->dropColumn(['recordar_dias', 'recordar_hora', 'recordar_en', 'recordatorio_visto_en']);
        });
    }
};
