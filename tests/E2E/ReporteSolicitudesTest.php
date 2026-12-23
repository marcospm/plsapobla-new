<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Reporte «Permisos, ausencias y cambios»: AP, vacaciones, cambios de turno, compensación y bajas juntos,
 * filtrables por tipo, agente, estado y fechas, con resumen por agente, CSV e impresión. Solo gestión.
 */
class ReporteSolicitudesTest extends E2ETestCase
{
    private const URL = '/reportes/permisos-ausencias-cambios';

    /** @var array<string, int> */
    private static array $ids = [];

    protected function preparar(): void
    {
        $this->ponerRoles(2, ['ROLE_SUPERVISOR']);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [5]]]);
        $ahora = now();
        self::$ids['ap'] = (int) DB::table('app_solicitudes_ap')->insertGetId(['solicitante_id' => 3, 'fecha' => $this->dia(10), 'turno' => 'dia', 'motivo' => 'Boda', 'anio' => (int) substr($this->dia(10), 0, 4) - 1, 'estado' => 'aprobada', 'creado_en' => $ahora]);
        self::$ids['ap_pend'] = (int) DB::table('app_solicitudes_ap')->insertGetId(['solicitante_id' => 4, 'fecha' => $this->dia(12), 'turno' => 'noche', 'motivo' => 'Médico', 'estado' => 'pendiente_aprobacion', 'creado_en' => $ahora]);
        self::$ids['comp'] = (int) DB::table('app_solicitudes_compensacion')->insertGetId(['solicitante_id' => 3, 'fecha' => $this->dia(40), 'turno' => 'dia', 'estado' => 'rechazada', 'creado_en' => $ahora]);
        self::$ids['vac'] = (int) DB::table('app_solicitudes_vacaciones')->insertGetId(['solicitante_id' => 3, 'anio' => (int) substr($this->dia(20), 0, 4), 'mes' => (int) substr($this->dia(20), 5, 2), 'decena' => 1,
            'fecha_inicio' => $this->dia(20), 'fecha_fin' => $this->dia(24), 'dias_bloque' => 2, 'estado' => 'aprobada', 'creado_en' => $ahora]);
        self::$ids['baja'] = (int) DB::table('app_solicitudes_baja')->insertGetId(['solicitante_id' => 4, 'fecha_inicio' => $this->dia(5), 'fecha_fin' => $this->dia(7), 'motivo' => 'Gripe', 'estado' => 'aprobada', 'creado_en' => $ahora]);
        self::$ids['cambio'] = (int) DB::table('app_solicitudes_cambio')->insertGetId(['solicitante_id' => 3, 'destinatario_id' => 6, 'fecha_solicitante' => $this->dia(15), 'turno_solicitante' => 'dia',
            'fecha_destinatario' => $this->dia(16), 'turno_destinatario' => 'noche', 'tipo' => 'cambio', 'estado' => 'pendiente_destinatario', 'creado_en' => $ahora]);
    }

    public function test_solo_lo_ven_el_admin_y_los_responsables_del_cuadrante(): void
    {
        foreach ([1, 5] as $pid) {
            $this->puedeVer($pid, self::URL)->assertSee('Permisos, ausencias y cambios');
            $this->assertStringContainsString(self::URL, (string) $this->puedeVer($pid, '/reportes')->getContent());
        }
        foreach ([2, 3, 4, 7] as $pid) {
            $this->noPuedeVer($pid, self::URL);
            $this->noPuedeVer($pid, self::URL.'?formato=csv');
            $this->assertStringNotContainsString(self::URL, (string) $this->puedeVer($pid, '/reportes')->getContent());
        }
    }

    public function test_salen_los_cinco_tipos_y_se_filtran_por_tipo_agente_estado_y_fechas(): void
    {
        $todo = (string) $this->puedeVer(1, self::URL)->getContent();
        foreach (['ap-'.self::$ids['ap'], 'ap-'.self::$ids['ap_pend'], 'compensacion-'.self::$ids['comp'], 'vacaciones-'.self::$ids['vac'], 'bajas-'.self::$ids['baja'], 'cambios-'.self::$ids['cambio']] as $id) {
            $this->assertStringContainsString('value="'.$id.'"', $todo);
        }
        $this->assertStringContainsString('Solicitudes (6)', $todo);
        $this->assertStringNotContainsString('Gripe', $todo, 'De las bajas no sale el motivo');

        $soloAp = (string) $this->puedeVer(1, self::URL.'?tipos[]=ap')->getContent();
        $this->assertStringContainsString('Solicitudes (2)', $soloAp);

        // Por agente: el cambio cuenta también para el compañero que lo recibe.
        $del6 = (string) $this->puedeVer(1, self::URL.'?agente=6')->getContent();
        $this->assertStringContainsString('Solicitudes (1)', $del6);
        $this->assertStringContainsString('value="cambios-'.self::$ids['cambio'].'"', $del6);

        $pendientes = (string) $this->puedeVer(1, self::URL.'?estado=pendiente')->getContent();
        $this->assertStringContainsString('Solicitudes (2)', $pendientes, 'AP pendiente de aprobación y cambio pendiente del compañero');

        $entre = (string) $this->puedeVer(1, self::URL.'?desde='.$this->dia(6).'&hasta='.$this->dia(21))->getContent();
        $this->assertStringContainsString('Solicitudes (5)', $entre, 'Fuera solo la compensación del día 40');
        $this->assertStringNotContainsString('value="compensacion-', $entre);
    }

    public function test_genera_el_resumen_por_agente_con_los_dias_y_se_descarga_en_csv(): void
    {
        $sel = ['ap-'.self::$ids['ap'], 'vacaciones-'.self::$ids['vac'], 'bajas-'.self::$ids['baja']];
        $html = (string) $this->puedeVer(1, self::URL.'?generar=1&'.http_build_query(['sel' => $sel]))->getContent();
        $this->assertStringContainsString('Resultado del reporte', $html);
        $this->assertStringContainsString('Imprimir horizontal (A4) / PDF', $html);
        // AP 1 + vacaciones 5 (102) y baja 3 (103).
        $this->assertMatchesRegularExpression('/Total 102[^<]*<\/b> · 2 línea\(s\): AP 1, Vacaciones 1<\/td><td class="num"><b>6<\/b>/u', $html);
        $this->assertMatchesRegularExpression('/Total 103[^<]*<\/b> · 1 línea\(s\): Baja 1<\/td><td class="num"><b>3<\/b>/u', $html);
        $this->assertMatchesRegularExpression('/Total general<\/b><\/td><td class="num"><b>9<\/b>/u', $html);

        // El año de los días sale en la lista y en el resultado; la baja no lleva.
        $anioAp = (int) substr($this->dia(10), 0, 4) - 1;
        $this->assertStringContainsString('<td data-label="Año">'.$anioAp.'</td>', $html);
        $this->assertMatchesRegularExpression('/<td>AP<\/td><td>[^<]+<\/td><td>'.$anioAp.'<\/td>/u', $html);
        $this->assertMatchesRegularExpression('/<td>Baja<\/td><td>[^<]+<\/td><td>—<\/td>/u', $html);

        // Los días se cuentan dentro del periodo filtrado.
        $html = (string) $this->puedeVer(1, self::URL.'?generar=1&desde='.$this->dia(22).'&'.http_build_query(['sel' => ['vacaciones-'.self::$ids['vac']]]))->getContent();
        $this->assertMatchesRegularExpression('/Total general<\/b><\/td><td class="num"><b>3<\/b>/u', $html);

        $this->como(1)->get(self::URL.'?generar=1')->assertRedirect();

        $csv = $this->como(1)->get(self::URL.'?formato=csv&agente=3');
        $csv->assertOk();
        $texto = $csv->streamedContent();
        $this->assertStringContainsString('Tipo;Fecha;Año;Agente(s);Detalle;Estado;Días', $texto);
        $this->assertStringContainsString('Vacaciones', $texto);
        $this->assertMatchesRegularExpression('/^AP;[^;]+;'.((int) substr($this->dia(10), 0, 4) - 1).';/m', $texto, 'El año de los días que gasta, no el de la fecha');
        $this->assertMatchesRegularExpression('/^"?Vacaciones"?;[^;]+;'.substr($this->dia(20), 0, 4).';/m', $texto);
        $this->assertMatchesRegularExpression('/^"?Cambio de turno"?;[^;]+;;/m', $texto, 'Los cambios no llevan año');
        $this->assertStringContainsString('Cambio de turno', $texto);
        $this->assertStringNotContainsString('Baja', $texto, 'La baja es del 103');
    }
}
