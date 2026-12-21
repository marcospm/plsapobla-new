<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Calendarios de Google que un agente conecta a «Mi cuadrante» (complemento que se enciende en Configuraciones):
     * la dirección secreta en formato iCal, cifrada, y la última copia leída de sus eventos.
     */
    public function up(): void
    {
        Schema::create('app_calendarios_externos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id')->index();
            $t->string('nombre', 60);
            $t->text('url_cifrada');
            $t->longText('eventos')->nullable();
            $t->dateTime('leido_en')->nullable();
            $t->string('error', 255)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_calendarios_externos');
    }
};
