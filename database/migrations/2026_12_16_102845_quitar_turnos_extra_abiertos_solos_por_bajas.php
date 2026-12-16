<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Antes, al aprobar una baja se abrían solas plazas de turno extra (sin creador ni plazo) y la plantilla
     * las veía como turnos abiertos. Ahora los publica quien crea turnos extra. Se quitan las que siguen sin
     * asignar; las asignadas se quedan. La baja vuelve a salir en «Ausencias aprobadas por cubrir».
     */
    public function up(): void
    {
        $plazas = DB::table('app_vacantes')->whereNotNull('solicitud_baja_id')->whereNull('creado_por_id')
            ->whereNull('policia_asignado_id')->get(['id', 'fecha', 'turno']);
        if ($plazas->isEmpty()) {
            return;
        }
        DB::table('app_vacantes')->whereIn('id', $plazas->pluck('id'))->delete();

        // El orden de preferencia de los apuntados, si ese turno se ha quedado sin plazas.
        foreach ($plazas->unique(fn ($v) => substr((string) $v->fecha, 0, 10).'|'.$v->turno) as $v) {
            $fecha = substr((string) $v->fecha, 0, 10);
            if (! DB::table('app_vacantes')->where('fecha', $fecha)->where('turno', $v->turno)->exists()) {
                DB::table('app_turnos_extra_preferencias')->where('fecha', $fecha)->where('turno', $v->turno)->delete();
            }
        }
        Log::info('Quitadas plazas de turno extra abiertas solas por bajas', ['plazas' => $plazas->count()]);
    }

    public function down(): void
    {
        // Limpieza de datos: no se deshace.
    }
};
