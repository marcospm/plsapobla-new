<?php

use App\Services\AusenciaDesdeCuadrante;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Los AP, vacaciones, compensaciones y bajas que se pusieron a mano en el cuadrante general antes de que esa vía las
 * registrara como solicitudes pasan a sus listas: aprobadas por quien hizo el ajuste, marcadas con desde_cuadrante
 * (al cancelarlas, el día vuelve a como estaba antes del ajuste).
 */
return new class extends Migration
{
    private const TABLAS = ['app_solicitudes_ap', 'app_solicitudes_compensacion', 'app_solicitudes_baja', 'app_solicitudes_vacaciones'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasColumn($tabla, 'desde_cuadrante')) {
                Schema::table($tabla, function (Blueprint $t) {
                    $t->boolean('desde_cuadrante')->default(false);
                });
            }
        }
        Log::info('Ajustes del cuadrante pasados a sus listas', app(AusenciaDesdeCuadrante::class)->pasarAjustesExistentes());
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $t) {
                $t->dropColumn('desde_cuadrante');
            });
        }
    }
};
