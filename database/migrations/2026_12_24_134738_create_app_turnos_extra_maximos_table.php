<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Con cuántos turnos extra de Sa Pobla se conforma cada agente en un mes («2027-01»): al llegar a ese número deja de
     * tocarle en el reparto. Sin fila = todos los que le toquen.
     */
    public function up(): void
    {
        Schema::create('app_turnos_extra_maximos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id');
            $t->string('mes', 7);
            $t->unsignedInteger('maximo');
            $t->dateTime('actualizado_en')->nullable();
            $t->unique(['policia_id', 'mes']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_turnos_extra_maximos');
    }
};
