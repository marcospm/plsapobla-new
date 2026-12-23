<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Quien aprueba un AP ve, antes de aceptarlo, que cae en un festivo o evento de Configuraciones → Festivos y eventos:
 * en la ficha (junto a la fecha, en «Antes de aprobar» y en la confirmación), en Pendientes y en el listado de AP.
 */
class ApEnFestivoTest extends E2ETestCase
{
    private static int $apFestivo = 0;

    private static int $apNormal = 0;

    protected function preparar(): void
    {
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [2]], 'diasEspeciales' => [
            ['fecha' => $this->dia(20), 'tipo' => 'festivo', 'etiqueta' => 'Sant Jaume'],
            ['fecha' => $this->dia(20), 'tipo' => 'evento', 'etiqueta' => 'Fira', 'altaAsistencia' => false],
        ]]);
        self::$apFestivo = (int) DB::table('app_solicitudes_ap')->insertGetId(['solicitante_id' => 3, 'fecha' => $this->dia(20), 'turno' => 'dia', 'estado' => 'pendiente_aprobacion']);
        self::$apNormal = (int) DB::table('app_solicitudes_ap')->insertGetId(['solicitante_id' => 3, 'fecha' => $this->dia(21), 'turno' => 'dia', 'estado' => 'pendiente_aprobacion']);
    }

    public function test_01_quien_aprueba_ve_el_festivo_en_la_ficha_y_en_la_confirmacion(): void
    {
        foreach ([1, 2] as $aprobador) {
            $html = $this->puedeVer($aprobador, '/ap/'.self::$apFestivo)->getContent();
            $this->assertStringContainsString('class="badge-dia-especial"', $html, "Nº {$aprobador} ve la marca junto a la fecha");
            $this->assertStringContainsString('★ Festivo: Sant Jaume y evento: Fira', $html);
            $this->assertStringContainsString('Antes de aprobar', $html);
            $this->assertStringContainsString('Cae en festivo: Sant Jaume y evento: Fira (Configuraciones → Festivos y eventos).', $html);
            $this->assertMatchesRegularExpression('/data-confirmar="[^"]*Cae en festivo: Sant Jaume/u', $html, 'Y en la confirmación de «Aprobar»');
        }
    }

    public function test_02_un_dia_normal_no_lleva_aviso(): void
    {
        $html = $this->puedeVer(1, '/ap/'.self::$apNormal)->getContent();
        $this->assertStringNotContainsString('badge-dia-especial', $html);
        $this->assertStringNotContainsString('Cae en festivo', $html);
    }

    public function test_03_el_agente_que_lo_pide_no_ve_el_aviso_de_aprobacion(): void
    {
        $html = $this->puedeVer(3, '/ap/'.self::$apFestivo)->getContent();
        $this->assertStringNotContainsString('Cae en festivo', $html);
        $this->assertStringNotContainsString('class="badge-dia-especial"', $html);
    }

    public function test_04_tambien_sale_en_pendientes_y_en_el_listado_de_ap(): void
    {
        $pendientes = $this->puedeVer(1, '/pendientes')->getContent();
        $this->assertSame(1, substr_count($pendientes, 'class="badge-dia-especial"'), 'Solo el AP del festivo lleva la marca');
        $this->assertStringContainsString('★ Festivo: Sant Jaume y evento: Fira', $pendientes);
        $this->assertStringContainsString('Aviso: ese día es festivo: Sant Jaume y evento: Fira.', $pendientes);

        $listado = $this->puedeVer(1, '/ap')->getContent();
        $this->assertSame(1, substr_count($listado, 'class="badge-dia-especial"'));
    }
}
