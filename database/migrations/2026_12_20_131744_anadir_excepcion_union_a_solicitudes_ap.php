<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Justificación con la que el administrador o un responsable del cuadrante registra un AP en nombre de un agente
 * aunque quedarían unidos más de dos AP (Art. 42 bis.3). Vacío si se cumplió la regla.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('app_solicitudes_ap', 'excepcion_union')) {
            return;
        }
        Schema::table('app_solicitudes_ap', function (Blueprint $t) {
            $t->text('excepcion_union')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('app_solicitudes_ap', function (Blueprint $t) {
            $t->dropColumn('excepcion_union');
        });
    }
};
