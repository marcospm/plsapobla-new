<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mensajes generales del administrador: cada agente ve los activos al entrar hasta que los marca como leídos.
     */
    public function up(): void
    {
        Schema::create('app_mensajes_generales', function (Blueprint $t) {
            $t->id();
            $t->string('titulo', 150);
            $t->text('texto');
            $t->boolean('activo')->default(true);
            $t->unsignedBigInteger('autor_id')->nullable();
            $t->timestamps();
        });

        Schema::create('app_mensajes_generales_leidos', function (Blueprint $t) {
            $t->unsignedBigInteger('mensaje_id');
            $t->unsignedBigInteger('policia_id');
            $t->timestamp('leido_en')->useCurrent();
            $t->primary(['mensaje_id', 'policia_id']);
            $t->foreign('mensaje_id')->references('id')->on('app_mensajes_generales')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_mensajes_generales_leidos');
        Schema::dropIfExists('app_mensajes_generales');
    }
};
