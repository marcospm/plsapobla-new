<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Colores del cuadrante que elige cada agente para sí (JSON clave => #rrggbb, p. ej. {"libre":"#a7f3d0"}).
 * Null o sin una clave = el color de siempre.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('policias', 'colores_cuadrante')) {
            return;
        }
        Schema::table('policias', function (Blueprint $t) {
            $t->text('colores_cuadrante')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('policias', function (Blueprint $t) {
            $t->dropColumn('colores_cuadrante');
        });
    }
};
