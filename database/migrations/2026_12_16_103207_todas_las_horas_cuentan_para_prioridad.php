<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ya no existe la opción de que una prolongación o un turno específico no cuente para la prioridad
     * de horas extra: todas las horas aprobadas cuentan, también las que se marcaron así antes.
     */
    public function up(): void
    {
        foreach (['app_solicitudes_prolongacion', 'app_solicitudes_turno_especifico'] as $tabla) {
            if (! Schema::hasTable($tabla) || ! Schema::hasColumn($tabla, 'cuenta_para_prioridad')) {
                continue;
            }
            $cambios = ['cuenta_para_prioridad' => true];
            if (Schema::hasColumn($tabla, 'motivo_no_prioridad')) {
                $cambios['motivo_no_prioridad'] = null;
            }
            DB::table($tabla)->where(fn ($q) => $q->where('cuenta_para_prioridad', false)->orWhereNull('cuenta_para_prioridad'))->update($cambios);
        }
    }

    public function down(): void
    {
        // Limpieza de datos: no se deshace.
    }
};
