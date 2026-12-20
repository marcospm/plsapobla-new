<?php

namespace Tests\Unit;

use App\Services\VacacionesService;
use App\Support\Antiguedad;
use App\Support\Prioridad;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Un solo cálculo de antigüedad: la fecha manda solo si los dos agentes la tienen; si a alguno le falta (o coincide),
 * el número de agente más bajo es el más antiguo. Lo usan igual la prioridad de horas extra y las vacaciones.
 */
class AntiguedadTest extends TestCase
{
    private static function agente(int $id, string $numero, ?string $fecha, bool $practicas = false): object
    {
        return (object) ['id' => $id, 'numero_interno' => $numero, 'fecha_antiguedad' => $fecha, 'en_practicas' => $practicas];
    }

    /** @return array<string, array{object, object}> el primero es el más antiguo */
    public static function casos(): array
    {
        return [
            'los dos con fecha: la más antigua' => [self::agente(1, '40', '2005-03-01'), self::agente(2, '12', '2010-06-15')],
            'misma fecha: número más bajo' => [self::agente(1, '12', '2010-06-15'), self::agente(2, '40', '2010-06-15')],
            'a uno le falta la fecha: número más bajo' => [self::agente(1, '12', null), self::agente(2, '40', '2001-01-01')],
            'al de número más bajo le sobra la fecha: sigue mandando el número' => [self::agente(1, '12', '2020-01-01'), self::agente(2, '40', null)],
            'ninguno con fecha: número más bajo' => [self::agente(1, '12', null), self::agente(2, '40', null)],
            'mismo número: quien no está en prácticas' => [self::agente(1, '12', null), self::agente(2, '12', null, practicas: true)],
        ];
    }

    #[DataProvider('casos')]
    public function test_quien_es_mas_antiguo(object $masAntiguo, object $otro): void
    {
        $this->assertLessThan(0, Antiguedad::comparar($masAntiguo, $otro));
        $this->assertGreaterThan(0, Antiguedad::comparar($otro, $masAntiguo));
        $this->assertLessThan(0, VacacionesService::compararAntiguedad($masAntiguo, $otro), 'Vacaciones usa el mismo cálculo');
        $sinHoras = [1 => ['total' => 0], 2 => ['total' => 0]];
        $this->assertLessThan(0, Prioridad::comparar($masAntiguo, $otro, $sinHoras), 'Horas extra, a igualdad de horas, el mismo cálculo');
    }

    public function test_las_horas_mandan_antes_que_la_antiguedad(): void
    {
        $antiguo = self::agente(1, '5', '2000-01-01');
        $nuevo = self::agente(2, '90', '2024-01-01');
        $this->assertGreaterThan(0, Prioridad::comparar($antiguo, $nuevo, [1 => ['total' => 12], 2 => ['total' => 0]]));
    }

    public function test_el_motivo_dice_por_que_va_detras(): void
    {
        $this->assertStringContainsString('le falta la fecha de antigüedad', Antiguedad::motivo(self::agente(1, '12', null), self::agente(2, '40', '2001-01-01')));
        $this->assertStringContainsString('por antigüedad', Antiguedad::motivo(self::agente(1, '40', '2001-01-01'), self::agente(2, '12', '2010-01-01')));
    }
}
