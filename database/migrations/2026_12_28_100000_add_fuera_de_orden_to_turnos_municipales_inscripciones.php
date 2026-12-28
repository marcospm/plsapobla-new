<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Los turnos de otros municipios se reparten como los de Sa Pobla: también se guarda por qué se asignó uno fuera de orden. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turnos_municipales_inscripciones', function (Blueprint $t) {
            $t->text('motivo_fuera_orden')->nullable();
            $t->unsignedBigInteger('tocaba_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('turnos_municipales_inscripciones', fn (Blueprint $t) => $t->dropColumn(['motivo_fuera_orden', 'tocaba_id']));
    }
};
