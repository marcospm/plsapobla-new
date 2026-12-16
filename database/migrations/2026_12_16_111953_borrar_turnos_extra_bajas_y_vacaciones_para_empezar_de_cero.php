<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Empezar de cero (pedido por el administrador): se borran todos los turnos extra (Sa Pobla y otro municipio,
     * con apuntados, orden de preferencia y hojas de horas extra), todas las bajas y todas las vacaciones.
     * El cuadrante vuelve a como estaba sin ellas: los días de baja o vacaciones recuperan lo que había antes y
     * el día de turno extra asignado sale del cuadrante del agente (si era lo único ese día, queda libre).
     */
    public function up(): void
    {
        DB::transaction(function () {
            // 1. Días de baja y vacaciones: vuelven a lo que eran (normalmente, su turno de trabajo).
            $dias = DB::table('app_cuadrante_dias')->whereIn('tipo', ['baja', 'vacaciones'])
                ->update(['tipo' => DB::raw("coalesce(tipo_anterior, 'trabajo')"), 'tipo_anterior' => null, 'actualizado_en' => now()]);

            // 2. Turnos extra asignados de Sa Pobla: fuera del cuadrante del agente.
            $quitados = 0;
            foreach (DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->get(['policia_asignado_id', 'fecha', 'turno']) as $v) {
                $fecha = substr((string) $v->fecha, 0, 10);
                $cuads = DB::table('app_cuadrantes')->where('policia_id', $v->policia_asignado_id)->pluck('id');
                $dia = DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->where('fecha', $fecha)
                    ->where('tipo', 'trabajo')->where('turno', $v->turno)->orderByDesc('id')->first(['id']);
                if (! $dia) {
                    continue;
                }
                $otros = DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->where('fecha', $fecha)->where('id', '<>', $dia->id)->exists();
                $otros
                    ? DB::table('app_cuadrante_dias')->where('id', $dia->id)->delete()
                    : DB::table('app_cuadrante_dias')->where('id', $dia->id)->update(['tipo' => 'libre', 'turno' => null, 'tipo_anterior' => null, 'actualizado_en' => now()]);
                $quitados++;
            }

            // 3. Borrado.
            $hojas = DB::table('app_hojas_horas_extra')->whereIn('origen', ['local', 'municipal'])->delete();
            $preferencias = DB::table('app_turnos_extra_preferencias')->delete();
            $plazas = DB::table('app_vacantes')->delete();
            $inscripciones = DB::table('turnos_municipales_inscripciones')->delete();
            $municipales = DB::table('turnos_municipales')->delete();
            $bajas = DB::table('app_solicitudes_baja')->delete();
            $vacaciones = DB::table('app_solicitudes_vacaciones')->delete();

            Log::info('Empezar de cero: borrados turnos extra, bajas y vacaciones', compact(
                'dias', 'quitados', 'hojas', 'preferencias', 'plazas', 'inscripciones', 'municipales', 'bajas', 'vacaciones'
            ));
        });
    }

    public function down(): void
    {
        // Borrado de datos: no se deshace.
    }
};
