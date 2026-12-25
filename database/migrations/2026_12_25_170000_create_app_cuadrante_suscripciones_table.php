<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Enlace privado de cada agente para ver su cuadrante en Google Calendar o en el iPhone (uno por agente).
     */
    public function up(): void
    {
        Schema::create('app_cuadrante_suscripciones', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id')->unique();
            $t->string('token', 64)->unique();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cuadrante_suscripciones');
    }
};
