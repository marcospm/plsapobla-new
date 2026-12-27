<?php

namespace Tests\Unit;

use App\Services\DiasCompensacionService as Dias;
use App\Services\HojaHorasExtraService as Hoja;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Qué hojas de horas extra quedan con la compensación por decidir y cuándo se avisa de que algo no cuadra. */
class HojaPorDecidirTest extends TestCase
{
    /** Solo se da por hecha si pide cobrar y el texto oficial de la opción no lleva días. */
    public function test_queda_por_decidir_segun_el_texto_de_la_opcion(): void
    {
        foreach (Hoja::OPCIONES as $clave => [, , $texto, $pdf]) {
            $dias = match (true) {
                (bool) preg_match('/dos días/i', $texto) => 2,
                (bool) preg_match('/un día/i', $texto) => 1,
                default => null,
            };
            $this->assertSame($dias, match (true) {
                str_contains($pdf, 'DOS DIES') => 2,
                str_contains($pdf, 'UN DIA') => 1,
                default => null,
            }, "«{$clave}» dice cosas distintas en castellano y en la hoja oficial");
            foreach (['', 'cobrament', 'diesLliures'] as $pide) {
                $d = ['opcio' => $clave, 'tipusCompensacio' => $pide];
                $this->assertSame($dias === null && $pide === 'cobrament' ? 'no' : 'pendiente', Dias::estadoAlProcesar($d), "{$clave} con «{$pide}»");
            }
        }
        $this->assertSame('no', Dias::estadoAlProcesar(['tipusCompensacio' => 'cobrament']));
    }

    /** @return array<string, array{string, string, string, string, int}> */
    public static function combinaciones(): array
    {
        return [
            '6 h en hasta 6' => ['fest_6_25_1', '6', 'festives', 'diesLliures', 0],
            '6,5 h en hasta 6' => ['fest_6_25_1', '6,5', 'festives', 'diesLliures', 1],
            '12 h en hasta 12' => ['lab_12_50_1', '12', 'laborals', 'cobrament', 0],
            '12,5 h en hasta 12' => ['lab_12_50_1', '12,5', 'laborals', 'diesLliures', 1],
            'de antes: 12 h en hasta 8' => ['lab_8_50_1', '12', 'laborals', 'diesLliures', 1],
            '12 h con dos días' => ['lab_2', '12', 'laborals', 'diesLliures', 0],
            '12 h festivas con dos días' => ['fest_25_2', '12', 'festives', 'cobrament', 0],
            'dos días y cobro' => ['lab_2', '12', 'laborals', 'cobrament', 1],
            'festivo en opción laborable' => ['lab_2', '12', 'festives', 'diesLliures', 1],
            'laborable en opción festiva y demasiadas horas' => ['fest_6_25_1', '12', 'laborals', 'diesLliures', 2],
            'prolongación de 3 h' => ['pro_3', '3', 'prolongacio', 'diesLliures', 0],
            'prolongación de 3,5 h en hasta 3' => ['pro_3', '3.5', 'prolongacio', 'diesLliures', 1],
            'prolongación de 3 h en más de 3' => ['pro_mas3', '3', 'prolongacio', 'diesLliures', 1],
            'sin horas ni tipo' => ['fest_6_25_1', '', '', '', 0],
            'sin opción' => ['', '12', 'laborals', 'diesLliures', 0],
        ];
    }

    #[DataProvider('combinaciones')]
    public function test_avisa_si_la_opcion_no_cuadra_con_lo_demas(string $opcion, string $horas, string $tipo, string $pide, int $avisos): void
    {
        $this->assertCount($avisos, Dias::dudas(['opcio' => $opcion, 'totalHores' => $horas, 'tipusHores' => $tipo, 'tipusCompensacio' => $pide]));
    }
}
