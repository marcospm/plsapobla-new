<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Avisos automáticos de cada turno ya enviados (órdenes al empezar, parte diario al acabar):
     * uno por fecha, turno y tipo, para no repetirlos.
     */
    public function up(): void
    {
        Schema::create('app_avisos_turno', function (Blueprint $t) {
            $t->id();
            $t->date('fecha');
            $t->string('turno', 10);
            $t->string('tipo', 20);
            $t->unsignedInteger('destinatarios')->default(0);
            $t->dateTime('enviado_en')->nullable();
            $t->unique(['fecha', 'turno', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_avisos_turno');
    }
};
