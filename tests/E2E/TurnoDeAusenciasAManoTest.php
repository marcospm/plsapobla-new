<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\TurnoExtraService;
use App\Support\AppState;
use Illuminate\Support\Facades\DB;

/**
 * Las vacaciones puestas antes a mano en el cuadrante guardaban el día sin turno: no salían en «Turnos por cubrir»
 * (ni sumaban plazas). La migración les devuelve el turno de trabajo que tapaban.
 */
class TurnoDeAusenciasAManoTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    public function test_las_vacaciones_puestas_a_mano_antes_recuperan_su_turno_y_salen_por_cubrir(): void
    {
        [$f, $turno] = $this->diaTrabajo(self::AGENTE, $this->dia(100));
        $fila = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', self::AGENTE)->where('d.fecha', $f)->where('d.tipo', 'trabajo')->first(['d.*']);
        // Como lo dejaba el ajuste a mano de antes: el día de vacaciones sin turno, y en el ajuste lo que había.
        DB::table('app_cuadrante_dias')->where('id', $fila->id)->update(['tipo' => 'vacaciones', 'turno' => null, 'tipo_anterior' => null]);
        app(AppState::class)->actualizar(Policia::find(1), function (array &$pl) use ($f, $turno) {
            $pl['meta']['ajustesManuales'][self::AGENTE."|{$f}"] = ['modo' => 'vacaciones', 'motivo' => '', 'antes' => [['tipo' => 'trabajo', 'turno' => $turno]]];
        });
        $porCubrir = fn () => collect(app(TurnoExtraService::class)->ausenciasPorCubrir())
            ->first(fn ($a) => $a['agente']->id === self::AGENTE && $a['fecha'] === $f);
        $this->assertNull($porCubrir(), 'Sin turno no se sabía qué turno cubrir');

        (require database_path('migrations/2026_12_21_145118_turno_de_las_ausencias_puestas_a_mano.php'))->up();

        $dia = DB::table('app_cuadrante_dias')->where('id', $fila->id)->first();
        $this->assertSame($turno, $dia->turno);
        $this->assertSame('trabajo', $dia->tipo_anterior);
        $a = $porCubrir();
        $this->assertNotNull($a);
        $this->assertSame($turno, $a['turno']);
        $this->assertFalse($a['cubierto']);

        // Otra vez no cambia nada.
        (require database_path('migrations/2026_12_21_145118_turno_de_las_ausencias_puestas_a_mano.php'))->up();
        $this->assertSame(1, DB::table('app_cuadrante_dias')->where('cuadrante_id', $fila->cuadrante_id)->where('fecha', $f)->count());
    }
}
