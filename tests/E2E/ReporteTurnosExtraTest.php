<?php

namespace Tests\E2E;

use App\Services\ReporteService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** Reporte de turnos extra: resumido (una línea por agente, con lo hecho, lo pendiente y el total del año) o detallado, y fechas rápidas. */
class ReporteTurnosExtraTest extends E2ETestCase
{
    private const URL = '/reportes/turnos-extra';

    protected function setUp(): void
    {
        parent::setUp();
        // Mitad de año, para que ayer, mañana y el mes pasado sean siempre del mismo.
        $this->travelTo('2027-06-15 10:00:00');
    }

    private function local(string $fecha, string $turno, int $pid): string
    {
        return 'L'.DB::table('app_vacantes')->insertGetId(['fecha' => $fecha, 'turno' => $turno, 'motivo' => 'Fiestas', 'policia_asignado_id' => $pid]);
    }

    public function test_resumido_por_defecto_con_lo_hecho_lo_pendiente_y_el_total_del_anio(): void
    {
        // Agente 3: un turno hecho y otro por hacer en junio, y uno en mayo que solo suma en el año. Agente 4: uno en curso y uno de otro municipio hecho.
        $sel = [$this->local('2027-06-10', 'dia', 3), $this->local('2027-06-20', 'extra@18:00-22:00', 3), $this->local('2027-06-15', 'dia', 4)];
        $this->local('2027-05-05', 'noche', 3);
        $m = DB::table('turnos_municipales')->insertGetId(['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => '2027-06-12', 'fecha_fin' => '2027-06-12', 'hora_inicio' => '09:00', 'hora_fin' => '14:00',
            'activo' => true, 'inscripcion_hasta' => now(), 'creado_por_id' => 1, 'creado_en' => now()]);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $m, 'policia_id' => 4, 'estado' => 'asignado', 'inscrito_en' => now(), 'asignado_por_id' => 1, 'asignado_en' => now()]);
        $q = self::URL.'?desde=2027-06-01&hasta=2027-06-30&generar=1&'.http_build_query(['sel' => [...$sel, "M{$m}"]]);

        $html = (string) $this->puedeVer(1, $q)->getContent();
        // Turnos, Sa Pobla, otro municipio, hechas, por hacer, periodo y año.
        $this->assertSame(['2', '16', '0', '12', '4', '16 h', '28 h'], $this->fila($html, '102'));
        $this->assertSame(['2', '12', '5', '5', '12', '17 h', '17 h'], $this->fila($html, '103'));
        $this->assertSame(['4', '28', '5', '17', '16', '33 h', ''], $this->fila($html, 'Total general'));
        $this->assertStringContainsString('17 h hechas · 16 h por hacer', $html);
        $resultado = $this->resultado($html);
        $this->assertStringNotContainsString('10/06/2027', $resultado, 'Resumido: sin los días');
        $this->assertStringContainsString('Total 2027', $resultado);
        $this->assertStringContainsString('Ver detallado', $resultado);

        $detallado = $this->resultado((string) $this->puedeVer(1, $q.'&modo=detallado')->getContent());
        $this->assertStringContainsString('10/06/2027', $detallado);
        $this->assertMatchesRegularExpression('/20\/06\/2027 · <b>por hacer<\/b>/', $detallado);
        $this->assertDoesNotMatchRegularExpression('/10\/06\/2027 · <b>por hacer/', $detallado);
        $this->assertStringContainsString('Ver resumido', $detallado);
    }

    public function test_los_botones_de_fechas_filtran_y_se_marca_el_elegido(): void
    {
        $this->assertSame(['Hoy' => ['2027-03-31', '2027-03-31'], 'Este mes' => ['2027-03-01', '2027-03-31'], 'Mes pasado' => ['2027-02-01', '2027-02-28'], 'Este año' => ['2027-01-01', '2027-12-31']],
            ReporteService::periodos('2027-03-31'));
        $periodos = ReporteService::periodos(Fechas::hoy());
        [$desde, $hasta] = $periodos['Mes pasado'];
        $html = html_entity_decode((string) $this->puedeVer(1, self::URL."?desde={$desde}&hasta={$hasta}")->getContent());
        foreach ($periodos as $nombre => [$d, $h]) {
            $this->assertMatchesRegularExpression('~turnos-extra\?desde='.$d.'&hasta='.$h.'"[^>]*>'.$nombre.'</a>~u', $html);
        }
        $this->assertMatchesRegularExpression('~aria-current="true"\s*>Mes pasado</a>~u', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="true"'));
        // Los demás reportes también los tienen, y siguen con un solo botón para generar.
        $this->puedeVer(1, '/reportes/prolongacion')->assertSee('Mes pasado')->assertSee('Generar reporte')->assertDontSee('Generar resumido');
    }

    private function resultado(string $html): string
    {
        return substr($html, $i = (int) strpos($html, 'Resultado del reporte'), strpos($html, 'id="form-sel"') - $i);
    }

    /** @return list<string> las celdas de la fila que empieza por ese texto, sin la primera */
    private function fila(string $html, string $empieza): array
    {
        preg_match_all('~<tr[^>]*>(.*?)</tr>~s', $this->resultado($html), $filas);
        foreach ($filas[1] as $f) {
            preg_match_all('~<td[^>]*>(.*?)</td>~s', $f, $c);
            $celdas = array_map(fn ($x) => trim(strip_tags($x)), $c[1]);
            if (str_starts_with($celdas[0] ?? '', $empieza)) {
                return array_slice($celdas, 1);
            }
        }
        $this->fail("No sale {$empieza}");
    }
}
