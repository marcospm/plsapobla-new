<?php

namespace Tests\Unit;

use App\Http\Controllers\ConfiguracionController;
use App\Support\ErrorNegocio;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Filas «Excepciones por fechas» del formulario de Configuraciones: qué se guarda y qué se rechaza. */
class ExcepcionesJornadaFormularioTest extends TestCase
{
    public function test_guarda_las_filas_completas_ordenadas_y_sin_las_vacias(): void
    {
        $guardadas = ConfiguracionController::excepcionesJornada([
            ['desde' => '2027-08-10T00:00', 'hasta' => '2027-08-11T23:59', 'maxHoras' => '', 'minHorasDescanso' => '', 'minPoliciasTurno' => '6', 'motivo' => '  Verbena  '],
            ['desde' => '', 'hasta' => '', 'maxHoras' => '', 'minHorasDescanso' => '', 'minPoliciasTurno' => '', 'motivo' => ''],
            ['desde' => '2027-07-24T06:00', 'hasta' => '2027-07-26T05:59', 'maxHoras' => '20', 'minHorasDescanso' => '8', 'minPoliciasTurno' => '', 'motivo' => 'Fiestas'],
        ]);

        $this->assertSame([
            ['desde' => '2027-07-24 06:00', 'hasta' => '2027-07-26 05:59', 'maxHoras' => 20, 'minHorasDescanso' => 8, 'minPoliciasTurno' => null, 'motivo' => 'Fiestas'],
            ['desde' => '2027-08-10 00:00', 'hasta' => '2027-08-11 23:59', 'maxHoras' => null, 'minHorasDescanso' => null, 'minPoliciasTurno' => 6, 'motivo' => 'Verbena'],
        ], $guardadas);
    }

    public function test_sin_filas_no_hay_excepciones(): void
    {
        $this->assertSame([], ConfiguracionController::excepcionesJornada([]));
    }

    public function test_un_mismo_instante_vale_como_inicio_y_fin(): void
    {
        $guardadas = ConfiguracionController::excepcionesJornada([['desde' => '2027-07-24T06:00', 'hasta' => '2027-07-24T06:00', 'minPoliciasTurno' => '4']]);

        $this->assertCount(1, $guardadas);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function filasMalas(): array
    {
        $ok = ['desde' => '2027-07-24T06:00', 'hasta' => '2027-07-26T05:59', 'maxHoras' => '20'];

        return [
            'sin inicio' => [['desde' => ''] + $ok, 'indica el día y la hora de inicio y de fin'],
            'sin hora' => [['hasta' => '2027-07-26'] + $ok, 'indica el día y la hora de inicio y de fin'],
            'fin antes que inicio' => [['hasta' => '2027-07-23T06:00'] + $ok, 'el fin no puede ser anterior al inicio'],
            'sin ninguna cifra' => [['maxHoras' => ''] + $ok, 'pon al menos una cifra'],
            'jornada de más de 24 h' => [['maxHoras' => '25'] + $ok, 'Jornada máxima seguida (horas, Art. 1): debe ser un número entre 1 y 24'],
            'descanso no numérico' => [['minHorasDescanso' => 'mucho'] + $ok, 'Descanso mínimo entre jornadas (horas): debe ser un número entre 0 y 24'],
            'cero policías' => [['minPoliciasTurno' => '0'] + $ok, 'Policías mínimos de servicio por turno: debe ser un número entre 1 y 50'],
            'decimales' => [['maxHoras' => '12.5'] + $ok, 'debe ser un número entre 1 y 24'],
        ];
    }

    #[DataProvider('filasMalas')]
    public function test_rechaza_una_fila_mal_rellenada_diciendo_cual(array $fila, string $texto): void
    {
        try {
            ConfiguracionController::excepcionesJornada([['desde' => '', 'hasta' => ''], $fila]);
            $this->fail("Debía rechazarse con «{$texto}».");
        } catch (ErrorNegocio $e) {
            $this->assertStringContainsString('Excepciones por fechas, fila 2', $e->getMessage());
            $this->assertStringContainsString($texto, $e->getMessage());
        }
    }

    public function test_el_motivo_se_corta_a_120_caracteres(): void
    {
        $guardadas = ConfiguracionController::excepcionesJornada([['desde' => '2027-07-24T06:00', 'hasta' => '2027-07-24T18:00', 'maxHoras' => '12', 'motivo' => str_repeat('á', 200)]]);

        $this->assertSame(120, mb_strlen($guardadas[0]['motivo']));
    }
}
