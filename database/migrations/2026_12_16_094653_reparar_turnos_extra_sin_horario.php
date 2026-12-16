<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Al aprobar una baja en un día de turno extra se convocaban plazas «extra» sin horario, que rompían
     * la pantalla de turnos extra del agente («Turno extra sin hora de inicio»). Ya no se crean.
     * Las que siguen libres se quitan; a las ya asignadas se les devuelve el horario del extra de quien
     * causó baja (y al día del cuadrante del agente asignado).
     */
    public function up(): void
    {
        $malas = DB::table('app_vacantes')->whereRaw("trim(turno) = 'extra'")->get();
        foreach ($malas as $v) {
            $fecha = substr((string) $v->fecha, 0, 10);
            if ($v->policia_asignado_id === null) {
                DB::table('app_vacantes')->where('id', $v->id)->delete();

                continue;
            }
            $horario = $v->solicitud_baja_id ? DB::table('app_cuadrante_dias as d')
                ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
                ->join('app_solicitudes_baja as b', 'b.solicitante_id', '=', 'c.policia_id')
                ->where('b.id', $v->solicitud_baja_id)->where('d.fecha', $fecha)
                ->where('d.turno', 'like', 'extra@%')->value('d.turno') : null;
            if (! $horario) {
                // Si no, el horario de las otras plazas extra de ese día, si solo hay uno.
                $otros = DB::table('app_vacantes')->where('fecha', $fecha)->where('turno', 'like', 'extra@%')->distinct()->pluck('turno');
                $horario = $otros->count() === 1 ? $otros->first() : null;
            }
            if (! $horario) {
                Log::warning('Turno extra sin horario asignado: no se ha podido reparar', ['vacante' => $v->id, 'fecha' => $fecha]);

                continue;
            }
            DB::table('app_vacantes')->where('id', $v->id)->update(['turno' => $horario]);
            DB::table('app_cuadrante_dias')
                ->whereIn('cuadrante_id', DB::table('app_cuadrantes')->select('id')->where('policia_id', $v->policia_asignado_id))
                ->where('fecha', $fecha)->whereRaw("trim(turno) = 'extra'")
                ->update(['turno' => $horario]);
        }
        if ($malas->isNotEmpty()) {
            DB::table('app_turnos_extra_preferencias')->whereRaw("trim(turno) = 'extra'")->delete();
        }
    }

    public function down(): void
    {
        // Reparación de datos: no se deshace.
    }
};
