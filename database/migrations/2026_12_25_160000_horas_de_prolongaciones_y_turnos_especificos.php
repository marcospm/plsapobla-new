<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * De qué hora a qué hora fue la prolongación o el turno especial. Los minutos se siguen guardando, calculados con ellas.
     * Lo registrado antes de este cambio se queda sin horas: solo se sabe cuánto duró.
     */
    public function up(): void
    {
        Schema::table('app_solicitudes_prolongacion', function (Blueprint $t) {
            // El día en que empieza: el turno de tarde acaba al día siguiente de su fecha.
            $t->date('dia_inicio')->nullable()->after('turno');
            $t->string('hora_inicio', 5)->nullable()->after('dia_inicio');
            $t->string('hora_fin', 5)->nullable()->after('hora_inicio');
        });
        Schema::table('app_solicitudes_turno_especifico', function (Blueprint $t) {
            $t->string('hora_inicio', 5)->nullable()->after('fecha');
            $t->string('hora_fin', 5)->nullable()->after('hora_inicio');
        });
    }

    public function down(): void
    {
        Schema::table('app_solicitudes_prolongacion', fn (Blueprint $t) => $t->dropColumn(['dia_inicio', 'hora_inicio', 'hora_fin']));
        Schema::table('app_solicitudes_turno_especifico', fn (Blueprint $t) => $t->dropColumn(['hora_inicio', 'hora_fin']));
    }
};
