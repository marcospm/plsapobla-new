<?php

namespace Tests\Unit;

use App\Services\DiasCompensacionService as Dias;
use App\Services\HojaHorasExtraService as Hoja;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Días que sugiere cada opción de la hoja de horas extra y cuándo se avisa de que algo no cuadra. */
class SugerenciaDiasCompensacionTest extends TestCase
{
    /** Los días son los que dice el texto oficial de cada opción, se pida cobro, días libres o nada. */
    public function test_cada_opcion_sugiere_los_dias_que_dice_su_texto(): void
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
                $this->assertSame($dias, Dias::propuesta($d), "{$clave} con «{$pide}»");
                $this->assertSame($dias === null && $pide === 'cobrament' ? 'no' : 'pendiente', Dias::estadoAlProcesar($d), "{$clave} con «{$pide}»");
            }
        }
        $this->assertNull(Dias::propuesta(['opcio' => '']));
    }

    /** @return array<string, array{string, string, string, string, int}> */
    public static function combinaciones(): array
    {
        return [
            '4 h en hasta 4' => ['fest_4_25_1', '4', 'festives', 'diesLliures', 0],
            '4,5 h en hasta 4' => ['fest_4_25_1', '4,5', 'festives', 'diesLliures', 1],
            '8 h en hasta 8' => ['lab_8_50_1', '8', 'laborals', 'cobrament', 0],
            '12 h en hasta 8' => ['lab_8_50_1', '12', 'laborals', 'diesLliures', 1],
            '12 h con dos días' => ['lab_2', '12', 'laborals', 'diesLliures', 0],
            '12 h festivas con dos días' => ['fest_25_2', '12', 'festives', 'cobrament', 0],
            'dos días y cobro' => ['lab_2', '12', 'laborals', 'cobrament', 1],
            'festivo en opción laborable' => ['lab_2', '12', 'festives', 'diesLliures', 1],
            'laborable en opción festiva y demasiadas horas' => ['fest_4_25_1', '12', 'laborals', 'diesLliures', 2],
            'prolongación de 3 h' => ['pro_3', '3', 'prolongacio', 'diesLliures', 0],
            'prolongación de 3,5 h en hasta 3' => ['pro_3', '3.5', 'prolongacio', 'diesLliures', 1],
            'prolongación de 3 h en más de 3' => ['pro_mas3', '3', 'prolongacio', 'diesLliures', 1],
            'sin horas ni tipo' => ['fest_4_25_1', '', '', '', 0],
            'sin opción' => ['', '12', 'laborals', 'diesLliures', 0],
        ];
    }

    #[DataProvider('combinaciones')]
    public function test_avisa_si_la_opcion_no_cuadra_con_lo_demas(string $opcion, string $horas, string $tipo, string $pide, int $avisos): void
    {
        $this->assertCount($avisos, Dias::dudas(['opcio' => $opcion, 'totalHores' => $horas, 'tipusHores' => $tipo, 'tipusCompensacio' => $pide]));
    }
}
