<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuándo y quién avisó a los destinatarios del informe semanal (botón «Notificar»).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_informes_fin_de_semana', function (Blueprint $t) {
            $t->dateTime('notificado_en')->nullable();
            $t->unsignedBigInteger('notificado_por_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('app_informes_fin_de_semana', function (Blueprint $t) {
            $t->dropColumn(['notificado_en', 'notificado_por_id']);
        });
    }
};
