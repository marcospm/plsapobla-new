<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Solicitudes que un supervisor o el responsable de un agente ha marcado como leídas: dejan de salirle en Inicio a esa
     * persona, y solo a ella. «tipo» es el apartado (cambios, ap, bajas…).
     */
    public function up(): void
    {
        Schema::create('app_solicitudes_leidas', function (Blueprint $t) {
            $t->unsignedBigInteger('policia_id');
            $t->string('tipo', 30);
            $t->unsignedBigInteger('solicitud_id');
            $t->dateTime('leido_en');
            $t->primary(['policia_id', 'tipo', 'solicitud_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_solicitudes_leidas');
    }
};
