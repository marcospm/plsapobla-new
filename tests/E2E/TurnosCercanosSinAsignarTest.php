<?php

namespace Tests\E2E;

use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Turnos extra convocados a los que les quedan 10 días o menos y siguen sin asignar: se avisa, resaltado, en Inicio y
 * en el paso 2 («Turnos abiertos») de quien gestiona. Es solo información: no cambia ni reparte nada.
 */
class TurnosCercanosSinAsignarTest extends E2ETestCase
{
    private const TITULO = 'Ojo: se acercan y siguen sin asignar';

    protected function preparar(): void
    {
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [4]]]);
        // Dos el día 9, uno el 10 (el límite), uno el 11 (todavía no) y otro el 5 que ya tiene a alguien.
        foreach ([[9, 'dia'], [9, 'noche'], [10, 'dia'], [11, 'dia'], [5, 'dia']] as [$dias, $turno]) {
            $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $this->dia($dias), 'turno' => $turno, 'plazas' => 1, 'motivo' => 'Refuerzo']);
        }
        DB::table(TurnoExtraService::TABLA)->where('fecha', $this->dia(5))->update(['policia_asignado_id' => 3]);
    }

    /** Vista «2. Turnos abiertos» de la gestión. */
    private function paso2(int $quien): string
    {
        return (string) str($this->puedeVer($quien, '/turnos-extra')->getContent())->after('id="card-plazo"')->before('<!-- fin turnos por cubrir -->');
    }

    private function linea(int $dias, string $resto): string
    {
        return "En {$dias} días (".Fechas::conDia($this->dia($dias)).") tienes {$resto}";
    }

    public function test_01_avisa_en_inicio_y_en_el_paso_2_a_quien_gestiona(): void
    {
        foreach ([1, 4] as $quien) {
            foreach (['Inicio' => $this->puedeVer($quien, '/inicio')->getContent(), 'Paso 2' => $this->paso2($quien)] as $donde => $html) {
                $this->assertStringContainsString($this->linea(9, '2 turnos sin asignar'), $html, "{$donde}, agente {$quien}");
                $this->assertStringContainsString($this->linea(10, '1 turno sin asignar'), $html, "{$donde}: el décimo día ya avisa");
                $this->assertStringNotContainsString('En 11 días', $html, "{$donde}: a 11 días todavía no");
                $this->assertStringNotContainsString('En 5 días', $html, "{$donde}: el que ya tiene a alguien no sale");
            }
            // También en la portada de la gestión, dentro de su paso.
            $this->assertSame(2, substr_count($this->puedeVer($quien, '/turnos-extra')->getContent(), self::TITULO));
        }
    }

    public function test_02_un_agente_y_un_supervisor_no_lo_ven(): void
    {
        foreach ([2, 5] as $quien) {
            $this->puedeVer($quien, '/inicio')->assertDontSee('alerta-cercanos', false);
            $this->puedeVer($quien, '/turnos-extra')->assertDontSee(self::TITULO);
        }
    }

    public function test_03_con_el_plazo_terminado_sigue_en_inicio_y_sale_del_paso_2(): void
    {
        DB::table(TurnoExtraService::TABLA)->where('fecha', $this->dia(9))->update(['inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() - 60)]);
        $this->puedeVer(1, '/inicio')->assertSee($this->linea(9, '2 turnos sin asignar'));
        $this->assertStringNotContainsString('En 9 días', $this->paso2(1), 'Ya está en el paso 3, para repartir');
    }

    public function test_03b_los_dias_los_cambian_el_administrador_y_el_responsable_del_cuadrante(): void
    {
        // El responsable del cuadrante, desde la pantalla de turnos abiertos.
        $this->assertStringContainsString('name="dias_aviso"', $this->paso2(4));
        $this->ok(4, '/turnos-extra/dias-aviso', ['dias_aviso' => '11']);
        $this->puedeVer(1, '/inicio')->assertSee($this->linea(11, '1 turno sin asignar'));
        $this->assertStringContainsString($this->linea(11, '1 turno sin asignar'), $this->paso2(1));

        // Ni un supervisor, ni un agente, ni valores fuera de rango.
        foreach ([2, 5] as $quien) {
            $this->rechazado($quien, '/turnos-extra/dias-aviso', ['dias_aviso' => '3']);
        }
        foreach (['', '-1', '61', 'diez'] as $mal) {
            $this->rechazado(4, '/turnos-extra/dias-aviso', ['dias_aviso' => $mal]);
        }
        $this->puedeVer(1, '/inicio')->assertSee('En 11 días');

        // El administrador, en Configuraciones: es el mismo valor. Con 0 no se avisa.
        $datos = $this->formulario($this->puedeVer(1, '/configuraciones')->getContent(), '/configuraciones');
        $this->assertSame('11', $datos['n']['turnosExtra_diasAvisoSinAsignar']);
        $datos['n']['turnosExtra_diasAvisoSinAsignar'] = '0';
        $this->ok(1, '/configuraciones', $datos);
        $this->puedeVer(1, '/inicio')->assertDontSee('alerta-cercanos', false);
        $this->ok(1, '/turnos-extra/dias-aviso', ['dias_aviso' => '10']);
        $this->puedeVer(1, '/inicio')->assertSee('En 10 días')->assertDontSee('En 11 días');
    }

    public function test_04_al_asignarlos_desaparece(): void
    {
        DB::table(TurnoExtraService::TABLA)->whereNull('policia_asignado_id')->where('fecha', '<=', $this->dia(10))->update(['policia_asignado_id' => 3]);
        $this->puedeVer(1, '/inicio')->assertDontSee('alerta-cercanos', false);
        $this->puedeVer(1, '/turnos-extra')->assertDontSee(self::TITULO);
    }

    public function test_05_hoy_y_manana_se_dicen_con_palabras(): void
    {
        $textos = array_column(RepartoExtraService::cercanosSinAsignar([
            ['fecha' => $this->dia(1), 'turno' => 'noche'], ['fecha' => $this->dia(0), 'turno' => 'dia'], ['fecha' => $this->dia(11), 'turno' => 'dia'],
        ]), 'texto');
        $this->assertCount(2, $textos);
        $this->assertStringStartsWith('Hoy (', $textos[0]);
        $this->assertStringStartsWith('Mañana (', $textos[1]);
    }
}
