<?php

namespace Tests\E2E;

use App\Services\ReporteService;
use App\Support\Fechas;
use App\Support\RelacionHorasExtra;
use Illuminate\Support\Facades\DB;

/** Reporte de horas extra (turnos extra, especiales y prolongaciones): resumido como la hoja del tablón o detallado, filtro por tipo y fechas rápidas. */
class ReporteTurnosExtraTest extends E2ETestCase
{
    private const URL = '/reportes/turnos-extra';

    protected function setUp(): void
    {
        parent::setUp();
        // Mitad de año, para que ayer, mañana y el mes pasado sean siempre del mismo.
        $this->travelTo('2027-06-15 10:00:00');
    }

    private function local(string $fecha, string $turno, int $pid, string $motivo = 'Fiestas'): string
    {
        return 'L'.DB::table('app_vacantes')->insertGetId(['fecha' => $fecha, 'turno' => $turno, 'motivo' => $motivo, 'policia_asignado_id' => $pid]);
    }

    private function especial(string $fecha, int $pid, string $especialidad): string
    {
        $esp = DB::table('app_especialidades')->where('nombre', $especialidad)->value('id') ?? DB::table('app_especialidades')->insertGetId(['codigo' => strtolower($especialidad), 'nombre' => $especialidad]);

        return 'E'.DB::table('app_solicitudes_turno_especifico')->insertGetId(['especialidad_id' => $esp, 'solicitante_id' => $pid, 'creado_por_id' => $pid, 'fecha' => $fecha, 'minutos' => 150, 'motivo' => 'Seguimiento', 'estado' => 'aprobada', 'creado_en' => now()]);
    }

    private function prolongacion(string $fecha, int $pid, bool $cuenta = true): string
    {
        return 'P'.DB::table('app_solicitudes_prolongacion')->insertGetId(['solicitante_id' => $pid, 'creado_por_id' => $pid, 'fecha' => $fecha, 'turno' => 'dia', 'minutos' => 60, 'motivo' => 'Relevo tarde', 'cuenta_para_prioridad' => $cuenta, 'estado' => 'aprobada', 'creado_en' => now()]);
    }

    public function test_resumido_es_la_hoja_mensual_y_se_filtra_por_tipo(): void
    {
        DB::table('policias')->where('id', 4)->update(['categoria' => 'Oficial']);
        $sel = [$this->local('2027-06-20', 'extra@18:00-22:00', 3), $this->local('2027-06-10', 'dia', 3, 'Cubrir baja (Nº 105)'), $this->local('2027-06-15', 'noche', 4, '')];
        $m = DB::table('turnos_municipales')->insertGetId(['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => '2027-06-12', 'fecha_fin' => '2027-06-12', 'hora_inicio' => '09:00', 'hora_fin' => '14:00',
            'activo' => true, 'inscripcion_hasta' => now(), 'creado_por_id' => 1, 'creado_en' => now()]);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $m, 'policia_id' => 4, 'estado' => 'asignado', 'inscrito_en' => now(), 'asignado_por_id' => 1, 'asignado_en' => now()]);
        $sel = [...$sel, "M{$m}", $this->especial('2027-06-11', 3, 'VioGén'), $this->prolongacion('2027-06-14', 3), $this->prolongacion('2027-06-16', 3, false)]; // la última no cuenta: no sale
        $q = self::URL.'?desde=2027-06-01&hasta=2027-06-30&generar=1&'.http_build_query(['sel' => $sel]);

        $html = (string) $this->puedeVer(1, $q)->getContent();
        $resultado = $this->resultado($html);
        $this->assertStringContainsString('RELACIÓ HORES EXTRES POLICIA LOCAL MES DE JUNY 2027', $resultado);
        $this->assertStringContainsString('TOTAL HORES', $resultado);
        // Primero los oficiales; cada agente, por fecha. Lo que cubre una ausencia sale con el turno, sin decir a quién cubre.
        $esperado = [['OF.103', '12-juny', 'MURO', '5'], ['OF.103', '15-juny', 'HORABAIXA', '12'],
            ['CP.102', '10-juny', 'DIA', '12'], ['CP.102', '11-juny', 'VIOGÉN', '2,5'], ['CP.102', '14-juny', 'PROLONGACIÓ', '1'], ['CP.102', '20-juny', 'FIESTAS', '4']];
        $this->assertSame($esperado, $this->filas($resultado));
        $this->assertStringContainsString('20,5 h hechas · 16 h por hacer', $html);
        $this->assertStringContainsString('Ver detallado', $resultado);

        $detallado = $this->resultado((string) $this->puedeVer(1, $q.'&modo=detallado')->getContent());
        $this->assertMatchesRegularExpression('/20\/06\/2027 · <b>por hacer<\/b>/', $detallado);
        $this->assertDoesNotMatchRegularExpression('/10\/06\/2027 · <b>por hacer/', $detallado);
        $this->assertStringContainsString('Ver resumido', $detallado);

        // Con los filtros se separa: solo especiales, solo prolongaciones o solo turnos extra.
        foreach (['especiales' => 'VIOGÉN', 'prolongaciones' => 'PROLONGACIÓ'] as $clase => $torn) {
            $filas = $this->filas($this->resultado((string) $this->puedeVer(1, $q.'&tipos[]='.$clase)->getContent()));
            $this->assertSame([$torn], array_column($filas, 2));
        }
        $extra = (string) $this->puedeVer(1, $q.'&tipos[]=extra')->getContent();
        $this->assertCount(4, $this->filas($this->resultado($extra)));
        $this->assertStringContainsString('<input type="hidden" name="tipos[]" value="extra">', $extra, 'Al generar se conserva el filtro');
        $csv = $this->como(1)->get(self::URL.'?formato=csv&tipos[]=prolongaciones')->streamedContent();
        $this->assertStringContainsString(';"Prolongaciones marcadas como horas extra"', $csv);
        $this->assertStringNotContainsString('VioGén', $csv);
    }

    public function test_las_direcciones_de_antes_llevan_al_reporte_ya_filtrado(): void
    {
        foreach (['turnos-especificos' => 'especiales', 'prolongacion' => 'prolongaciones'] as $antes => $clase) {
            $this->como(1)->get("/reportes/{$antes}?desde=2027-06-01")->assertRedirect(route('reportes.ver', ['turnos-extra', 'tipos' => [$clase], 'desde' => '2027-06-01']));
        }
        $this->puedeVer(1, '/reportes')->assertSee('Horas extra')->assertDontSee('Prolongación de jornada');
    }

    public function test_la_hoja_reparte_en_tres_columnas_en_orden_y_sin_partir_agentes(): void
    {
        $linea = ['ini' => '2027-04-02', 'fin' => '2027-04-02', 'torn' => 'DIA', 'horas' => 12.0];
        $agentes = array_map(fn (int $n) => ['pid' => 9000 + $n, 'lineas' => array_fill(0, $n % 3 + 1, $linea)], range(1, 9));
        $hoja = RelacionHorasExtra::hoja($agentes, '2027-04-01', '2027-04-30');
        $this->assertSame("RELACIÓ HORES EXTRES POLICIA LOCAL MES D'ABRIL 2027", $hoja['titulo']);
        $this->assertCount(3, $hoja['columnas']);
        $this->assertSame(array_map(fn (int $n) => 'CP.'.(9000 + $n), range(1, 9)), collect($hoja['columnas'])->flatten(1)->map(fn (array $b) => $b[0]['agente'])->all());
        $this->assertStringEndsWith('DES DE 02/04/2027 FINS A 20/04/2027', RelacionHorasExtra::hoja($agentes, '2027-04-02', '2027-04-20')['titulo']);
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
        $this->puedeVer(1, '/reportes/policia-tutor')->assertSee('Mes pasado')->assertSee('Generar reporte')->assertDontSee('Generar resumido');
    }

    private function resultado(string $html): string
    {
        return substr($html, $i = (int) strpos($html, 'Resultado del reporte'), strpos($html, 'id="form-sel"') - $i);
    }

    /** @return list<list<string>> las líneas de la hoja: agente, día, turno y horas */
    private function filas(string $html): array
    {
        preg_match_all('~<tr>(<td class="rel-agente">.*?)</tr>~s', $html, $filas);

        return array_map(function (string $f): array {
            preg_match_all('~<td[^>]*>(.*?)</td>~s', $f, $c);

            return array_map(fn (string $x) => html_entity_decode(trim(strip_tags($x))), $c[1]);
        }, $filas[1]);
    }
}
