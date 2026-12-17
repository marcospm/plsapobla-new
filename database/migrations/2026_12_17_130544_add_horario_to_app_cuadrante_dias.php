<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horario a medida de un turno del cuadrante (ajuste manual: p. ej. una tarde de 14:00 a 18:00).
 * Vacío = horario normal del turno (día 06:00–18:00, tarde 18:00–06:00).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_cuadrante_dias', function (Blueprint $table) {
            $table->string('hora_inicio', 5)->nullable()->after('turno');
            $table->string('hora_fin', 5)->nullable()->after('hora_inicio');
        });
    }

    public function down(): void
    {
        Schema::table('app_cuadrante_dias', function (Blueprint $table) {
            $table->dropColumn(['hora_inicio', 'hora_fin']);
        });
    }
};
