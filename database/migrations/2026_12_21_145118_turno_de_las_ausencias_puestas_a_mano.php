<?php

use App\Support\AppState;
use App\Support\CuadranteMensual;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Las vacaciones, AP, compensaciones y bajas puestas antes a mano en el cuadrante guardaban el día sin turno, así que
 * no se sabía qué turno dejaban sin cubrir: no salían en «Turnos por cubrir» ni con su nombre en la dotación. Se les
 * pone el turno de trabajo que tapaban (lo que había antes del ajuste) y se guarda que antes era trabajo, como al
 * aprobar una solicitud.
 */
return new class extends Migration
{
    private const MODOS = ['vacaciones', 'ap', 'compensacion', 'baja'];

    public function up(): void
    {
        if (! Schema::hasTable('app_cuadrante_dias') || ! Schema::hasTable('cuadrante_app_state')) {
            return;
        }
        $ajustes = (array) (app(AppState::class)->meta()['ajustesManuales'] ?? []);
        $hechos = 0;
        $sinTurno = 0;
        foreach ($ajustes as $clave => $aj) {
            [$pid, $f] = array_pad(explode('|', (string) $clave, 2), 2, '');
            $modo = (string) ($aj['modo'] ?? '');
            if (! in_array($modo, self::MODOS, true) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
                continue;
            }
            $turnos = collect($aj['antes'] ?? [])->where('tipo', 'trabajo')
                ->map(fn ($d) => CuadranteMensual::normalizar((string) ($d['turno'] ?? '')))
                ->filter(fn ($t) => in_array($t, ['dia', 'noche'], true))->unique()->values();
            $filas = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
                ->where('c.policia_id', (int) $pid)->where('d.fecha', $f)->where('d.tipo', $modo)->whereNull('d.turno')
                ->orderBy('d.id')->get(['d.*']);
            if ($filas->isEmpty()) {
                continue;
            }
            if ($turnos->isEmpty()) {
                $sinTurno++;

                continue;
            }
            $fila = $filas->first();
            DB::table('app_cuadrante_dias')->where('id', $fila->id)
                ->update(['turno' => $turnos[0], 'tipo_anterior' => 'trabajo', 'actualizado_en' => now()]);
            // Si tapaba día y tarde, una fila por turno.
            foreach ($turnos->slice(1) as $turno) {
                DB::table('app_cuadrante_dias')->insert(['id' => (int) DB::table('app_cuadrante_dias')->max('id') + 1, 'cuadrante_id' => $fila->cuadrante_id,
                    'fecha' => $f, 'tipo' => $modo, 'turno' => $turno, 'tipo_anterior' => 'trabajo', 'actualizado_en' => now()]);
            }
            $hechos++;
        }
        Log::info('Turno devuelto a las ausencias puestas a mano en el cuadrante', ['dias' => $hechos, 'sin_turno_de_antes' => $sinTurno]);
    }

    public function down(): void
    {
        // El turno se queda: es el que realmente cubría cada ausencia.
    }
};
