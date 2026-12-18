<?php

namespace Tests\Unit;

use App\Support\AppState;
use App\Support\Fechas;
use App\Support\Reglas;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Excepciones por fechas de la jornada máxima, el descanso mínimo y la dotación mínima (Configuraciones → Jornada y
 * turnos), sin base de datos: las reglas se leen de un estado de la app falso.
 */
class ReglasExcepcionesJornadaTest extends TestCase
{
    /** Cifras fijas de las pruebas: 16 h de jornada, 11 h de descanso y 3 policías. */
    private const FIJAS = ['jornada' => ['maxHoras' => 16, 'minHorasDescanso' => 11], 'cuadrante' => ['minPoliciasTurno' => 3]];

    private const FIESTAS = ['desde' => '2027-07-24 06:00', 'hasta' => '2027-07-26 05:59', 'maxHoras' => 20, 'minHorasDescanso' => 8, 'minPoliciasTurno' => 5, 'motivo' => 'Fiestas'];

    /** @param  list<array<string, mixed>>  $excepciones */
    private function reglas(array $excepciones, array $fijas = self::FIJAS): Reglas
    {
        $this->mock(AppState::class, fn ($m) => $m->shouldReceive('rules')->andReturn($fijas + ['excepcionesJornada' => $excepciones]));

        return new Reglas;
    }

    public function test_sin_excepciones_mandan_las_cifras_fijas(): void
    {
        $r = $this->reglas([]);

        $this->assertSame(['maxHoras' => 16, 'minHorasDescanso' => 11], $r->jornada('2027-07-25 10:00'));
        $this->assertSame(3, $r->dotacionMinima('2027-07-25', 'dia'));
        $this->assertSame([], $r->excepcionesJornada());
    }

    public function test_el_texto_de_la_dotacion_minima_avisa_de_las_excepciones_que_aun_no_han_terminado(): void
    {
        $corta = fn (string $f) => Fechas::corta($f);
        $r = $this->reglas([
            ['desde' => '2020-07-24 06:00', 'hasta' => '2020-07-26 05:59', 'minPoliciasTurno' => 7, 'motivo' => 'Ya pasó'],
            ['desde' => '2030-07-24 06:00', 'hasta' => '2030-07-26 05:59', 'minPoliciasTurno' => 5, 'motivo' => 'Fiestas'],
            ['desde' => '2030-08-01 00:00', 'hasta' => '2030-08-02 23:59', 'maxHoras' => 20, 'motivo' => 'Sin dotación'],
        ]);

        $this->assertSame('3 (5 del '.$corta('2030-07-24 06:00').' al '.$corta('2030-07-26 05:59').')', $r->textoDotacionMinima());
        $this->assertSame('3', $this->reglas([])->textoDotacionMinima());
    }

    public function test_el_texto_de_la_dotacion_minima_enseña_como_mucho_tres_excepciones(): void
    {
        $excepciones = array_map(fn (int $d) => ['desde' => "2030-09-0{$d} 00:00", 'hasta' => "2030-09-0{$d} 23:59", 'minPoliciasTurno' => $d, 'motivo' => "Día {$d}"], [1, 2, 3, 4]);

        $texto = $this->reglas($excepciones)->textoDotacionMinima();

        $this->assertSame(3, substr_count($texto, ' del '));
        $this->assertStringEndsWith('…)', $texto);
        $this->assertStringNotContainsString('4 del', $texto);
    }

    public function test_sin_nada_configurado_se_usan_los_valores_de_la_norma(): void
    {
        $r = $this->reglas([], []);

        $this->assertSame(['maxHoras' => 16, 'minHorasDescanso' => 11], $r->jornada());
        $this->assertSame(3, $r->dotacionMinima());
    }

    /** @return array<string, array{string, bool}> */
    public static function momentos(): array
    {
        return [
            'justo al empezar' => ['2027-07-24 06:00', true],
            'en medio' => ['2027-07-25 14:30', true],
            'justo al acabar' => ['2027-07-26 05:59', true],
            'un minuto antes' => ['2027-07-24 05:59', false],
            'un minuto después' => ['2027-07-26 06:00', false],
            'con formato del formulario' => ['2027-07-25T10:00', true],
        ];
    }

    #[DataProvider('momentos')]
    public function test_la_excepcion_solo_manda_dentro_de_su_periodo(string $momento, bool $dentro): void
    {
        $r = $this->reglas([self::FIESTAS]);

        $this->assertSame($dentro ? ['maxHoras' => 20, 'minHorasDescanso' => 8] : ['maxHoras' => 16, 'minHorasDescanso' => 11], $r->jornada($momento));
    }

    public function test_sin_momento_no_se_aplica_ninguna_excepcion(): void
    {
        $r = $this->reglas([self::FIESTAS]);

        $this->assertSame(16, $r->jornada()['maxHoras']);
        $this->assertSame(3, $r->dotacionMinima());
    }

    public function test_la_dotacion_se_mira_a_la_hora_en_que_empieza_el_turno(): void
    {
        $r = $this->reglas([['desde' => '2027-07-24 18:00', 'hasta' => '2027-07-24 23:59', 'minPoliciasTurno' => 6]]);

        $this->assertSame(3, $r->dotacionMinima('2027-07-24', 'dia'), 'El día empieza a las 06:00, fuera del periodo');
        $this->assertSame(6, $r->dotacionMinima('2027-07-24', 'noche'), 'La tarde empieza a las 18:00, dentro del periodo');
        $this->assertSame(3, $r->dotacionMinima('2027-07-24'), 'Una fecha sin turno cuenta como las 12:00');
    }

    public function test_una_cifra_vacia_en_la_excepcion_deja_la_fija(): void
    {
        $r = $this->reglas([['desde' => '2027-07-24 00:00', 'hasta' => '2027-07-24 23:59', 'minPoliciasTurno' => 5]]);

        $this->assertSame(['maxHoras' => 16, 'minHorasDescanso' => 11], $r->jornada('2027-07-24 10:00'));
        $this->assertSame(5, $r->dotacionMinima('2027-07-24', 'dia'));
    }

    public function test_si_se_solapan_manda_la_que_empieza_mas_tarde_en_cada_cifra(): void
    {
        $r = $this->reglas([
            ['desde' => '2027-07-20 00:00', 'hasta' => '2027-07-31 23:59', 'maxHoras' => 12, 'minPoliciasTurno' => 4],
            ['desde' => '2027-07-25 00:00', 'hasta' => '2027-07-25 23:59', 'maxHoras' => 20],
        ]);

        $this->assertSame(20, $r->jornada('2027-07-25 10:00')['maxHoras']);
        $this->assertSame(4, $r->dotacionMinima('2027-07-25', 'dia'), 'La segunda no cambia la dotación: sigue la primera');
        $this->assertSame(12, $r->jornada('2027-07-26 10:00')['maxHoras']);
    }

    public function test_acepta_una_fecha_con_hora_de_otra_zona(): void
    {
        $r = $this->reglas([self::FIESTAS]);
        // 04:30 UTC del 24 de julio son las 06:30 en Madrid (horario de verano): ya dentro.
        $utc = new DateTimeImmutable('2027-07-24 04:30', new DateTimeZone('UTC'));

        $this->assertSame(20, $r->jornada($utc)['maxHoras']);
    }

    public function test_se_ignoran_las_excepciones_mal_guardadas(): void
    {
        $r = $this->reglas([
            'no es una fila',
            ['desde' => '2027-07-26 00:00', 'hasta' => '2027-07-24 00:00', 'maxHoras' => 20],
            ['desde' => '2027-02-30 00:00', 'hasta' => '2027-03-02 00:00', 'maxHoras' => 20],
            ['desde' => '2027-07-24 00:00', 'hasta' => '2027-07-24 23:59', 'maxHoras' => 99, 'minPoliciasTurno' => 0],
        ]);

        $this->assertCount(1, $r->excepcionesJornada());
        $this->assertSame(16, $r->jornada('2027-07-24 10:00')['maxHoras'], 'Una cifra fuera de rango no cuenta');
        $this->assertSame(3, $r->dotacionMinima('2027-07-24', 'dia'));
    }

    public function test_salen_ordenadas_por_inicio(): void
    {
        $r = $this->reglas([
            ['desde' => '2027-08-01 00:00', 'hasta' => '2027-08-02 00:00', 'maxHoras' => 12],
            ['desde' => '2027-07-01 00:00', 'hasta' => '2027-07-02 00:00', 'maxHoras' => 14],
        ]);

        $this->assertSame(['2027-07-01 00:00', '2027-08-01 00:00'], array_column($r->excepcionesJornada(), 'desde'));
    }

    public function test_el_tope_de_los_formularios_es_la_jornada_mas_alta_posible(): void
    {
        $this->assertSame(16, $this->reglas([])->maxHorasPosible());
        $this->assertSame(20, $this->reglas([self::FIESTAS])->maxHorasPosible());
        $this->assertSame(16, $this->reglas([['desde' => '2027-07-24 00:00', 'hasta' => '2027-07-25 00:00', 'maxHoras' => 12]])->maxHorasPosible());
    }

    /** @return array<string, array{mixed, ?string}> */
    public static function fechasHoras(): array
    {
        return [
            'formulario' => ['2027-07-24T06:00', '2027-07-24 06:00'],
            'con segundos' => ['2027-07-24 06:00:00', '2027-07-24 06:00'],
            'solo fecha' => ['2027-07-24', null],
            'día imposible' => ['2027-02-30T06:00', null],
            'hora imposible' => ['2027-07-24T25:00', null],
            'vacía' => ['', null],
            'no es texto' => [20270724, null],
        ];
    }

    #[DataProvider('fechasHoras')]
    public function test_lee_la_fecha_y_hora_de_una_excepcion(mixed $entrada, ?string $esperado): void
    {
        $this->assertSame($esperado, Reglas::fechaHora($entrada));
    }
}
