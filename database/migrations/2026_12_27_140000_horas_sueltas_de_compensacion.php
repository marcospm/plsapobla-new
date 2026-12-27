<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Además de días, la cuenta de compensación guarda horas sueltas (en minutos): al juntar las de un día
 * (Configuraciones, 12 por defecto) pasan a ser un día. Cada apunte recuerda cuántas eran un día al hacerlo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('policias', 'minutos_compensacion')) {
            Schema::table('policias', function (Blueprint $table) {
                $table->integer('minutos_compensacion')->default(0);
            });
        }
        if (! Schema::hasColumn('app_compensacion_movimientos', 'minutos')) {
            Schema::table('app_compensacion_movimientos', function (Blueprint $table) {
                $table->integer('minutos')->default(0);
                $table->integer('minutos_dia')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('app_compensacion_movimientos', function (Blueprint $table) {
            $table->dropColumn(['minutos', 'minutos_dia']);
        });
        Schema::table('policias', function (Blueprint $table) {
            $table->dropColumn('minutos_compensacion');
        });
    }
};
