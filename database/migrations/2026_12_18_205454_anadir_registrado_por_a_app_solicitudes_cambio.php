<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quién hizo a mano un cambio de turno entre dos agentes (administrador o responsable del cuadrante).
 * Vacío en los cambios que piden los propios agentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_solicitudes_cambio', function (Blueprint $t) {
            $t->unsignedBigInteger('registrado_por_id')->nullable()->after('deshecha');
        });
    }

    public function down(): void
    {
        Schema::table('app_solicitudes_cambio', function (Blueprint $t) {
            $t->dropColumn('registrado_por_id');
        });
    }
};
