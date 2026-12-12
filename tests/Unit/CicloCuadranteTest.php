<?php

namespace Tests\Unit;

use App\Services\CuadranteAdminService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CicloCuadranteTest extends TestCase
{
    /**
     * @return array<string, array{int, string}>
     */
    public static function fasesConSuSemana(): array
    {
        return [
            'empieza de día' => [0, 'DNLLLL'],
            'empieza de noche' => [1, 'NLLLLD'],
            'primer libre' => [2, 'LLLLDN'],
            'último libre' => [5, 'LDNLLL'],
        ];
    }

    #[DataProvider('fasesConSuSemana')]
    public function test_cada_fase_empieza_por_el_dia_que_anuncia(int $fase, string $semana): void
    {
        $this->assertSame($semana, implode('', CuadranteAdminService::fases()[$fase]['muestra']));
        $this->assertSame($semana[0], CuadranteAdminService::codigo($fase));
    }

    public function test_la_fase_guardada_situa_el_primer_dia_en_cualquier_fecha(): void
    {
        $faseEnReferencia = 0;

        $this->assertSame(0, CuadranteAdminService::faseAlineada($faseEnReferencia, CuadranteAdminService::REFERENCIA));
        $this->assertSame('N', CuadranteAdminService::codigo(CuadranteAdminService::faseAlineada($faseEnReferencia, '2026-01-01')));
        $this->assertSame('L', CuadranteAdminService::codigo(CuadranteAdminService::faseAlineada($faseEnReferencia, '2027-01-03')));
    }
}
