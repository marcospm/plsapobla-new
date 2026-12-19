<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quién hizo qué en cada solicitud, para enseñarlo en su ficha como en los cambios de turno:
 * registrado_por_id (el admin, un responsable del cuadrante o el responsable de material la registró en nombre
 * del agente; vacío si la pidió él) y quién y cuándo la canceló o la retiró.
 */
return new class extends Migration
{
    /** Tabla => columnas que se añaden. */
    private const COLUMNAS = [
        'app_solicitudes_ap' => ['registrado_por_id', 'cancelada_en', 'cancelada_por_id'],
        'app_solicitudes_compensacion' => ['registrado_por_id', 'cancelada_en', 'cancelada_por_id'],
        'app_solicitudes_baja' => ['registrado_por_id', 'cancelada_en', 'cancelada_por_id'],
        'app_solicitudes_vacaciones' => ['registrado_por_id', 'cancelada_en', 'cancelada_por_id'],
        'app_solicitudes_vestuario' => ['registrado_por_id', 'cancelada_en', 'cancelada_por_id'],
        'app_solicitudes_armamento' => ['registrado_por_id', 'cancelada_en', 'cancelada_por_id'],
        'app_solicitudes_prolongacion' => ['cancelada_por_id'],
        'app_solicitudes_turno_especifico' => ['cancelada_por_id'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $t) use ($tabla, $columnas) {
                foreach ($columnas as $c) {
                    if (Schema::hasColumn($tabla, $c)) {
                        continue;
                    }
                    $c === 'cancelada_en' ? $t->dateTime($c)->nullable() : $t->unsignedBigInteger($c)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $t) use ($columnas) {
                $t->dropColumn($columnas);
            });
        }
    }
};
