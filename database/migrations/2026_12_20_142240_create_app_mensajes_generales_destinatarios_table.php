<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agentes elegidos para cada mensaje general. Un mensaje sin filas aquí sale a toda la plantilla (así siguen
     * los mensajes que ya existían).
     */
    public function up(): void
    {
        Schema::create('app_mensajes_generales_destinatarios', function (Blueprint $t) {
            $t->unsignedBigInteger('mensaje_id');
            $t->unsignedBigInteger('policia_id');
            $t->primary(['mensaje_id', 'policia_id']);
            $t->index('policia_id');
            $t->foreign('mensaje_id')->references('id')->on('app_mensajes_generales')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_mensajes_generales_destinatarios');
    }
};
