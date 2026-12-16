<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Orden de preferencia de cada agente entre los turnos extra de Sa Pobla a los que se apunta
     * (una fila por agente, día y turno; orden vacío = sin ordenar, va al final de su lista).
     */
    public function up(): void
    {
        Schema::create('app_turnos_extra_preferencias', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id');
            $t->date('fecha');
            $t->string('turno', 40);
            $t->unsignedInteger('orden')->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unique(['policia_id', 'fecha', 'turno']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_turnos_extra_preferencias');
    }
};
