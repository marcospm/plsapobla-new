<?php

namespace Tests\Unit;

use App\Support\AppState;
use App\Support\ErrorNegocio;
use App\Support\Jornada;
use Tests\TestCase;

/**
 * Jornada máxima y descanso mínimo al validar la agenda de un agente, con las cifras fijas y con una excepción por
 * fechas. La agenda se pasa a mano: no hace falta base de datos.
 */
class JornadaConExcepcionesTest extends TestCase
{
    /** @param  list<array<string, mixed>>  $excepciones */
    private function conReglas(array $excepciones = []): void
    {
        $this->mock(AppState::class, fn ($m) => $m->shouldReceive('rules')->andReturn([
            'jornada' => ['maxHoras' => 16, 'minHorasDescanso' => 11], 'excepcionesJornada' => $excepciones,
        ]));
    }

    /** @param  array<string, list<string>>  $agenda  fecha => turnos */
    private function validar(array $agenda): void
    {
        Jornada::assertAgenda('999', array_keys($agenda), fn (string $f) => $agenda[$f] ?? []);
    }

    private function assertRechazada(string $texto, array $agenda): void
    {
        try {
            $this->validar($agenda);
            $this->fail("Debía rechazarse con «{$texto}».");
        } catch (ErrorNegocio $e) {
            $this->assertStringContainsString($texto, $e->getMessage());
        }
    }

    public function test_un_dia_mas_cuatro_horas_extra_cabe_en_dieciseis_horas(): void
    {
        $this->conReglas();

        $this->validar(['2027-07-24' => ['dia', 'extra@18:00-22:00']]);
        $this->addToAssertionCount(1);
    }

    public function test_pasar_de_la_jornada_maxima_fija_se_rechaza(): void
    {
        $this->conReglas();

        $this->assertRechazada('serían 17 h seguidas con ', ['2027-07-24' => ['dia', 'extra@18:00-23:00']]);
    }

    public function test_una_excepcion_que_sube_la_jornada_lo_permite_solo_en_su_periodo(): void
    {
        $this->conReglas([['desde' => '2027-07-24 00:00', 'hasta' => '2027-07-24 23:59', 'maxHoras' => 18]]);

        $this->validar(['2027-07-24' => ['dia', 'extra@18:00-23:00']]);
        $this->assertRechazada('serían 17 h seguidas con ', ['2027-07-25' => ['dia', 'extra@18:00-23:00']]);
    }

    public function test_una_excepcion_que_baja_la_jornada_rechaza_lo_que_antes_cabia(): void
    {
        $this->conReglas([['desde' => '2027-07-24 00:00', 'hasta' => '2027-07-24 23:59', 'maxHoras' => 10]]);

        $this->assertRechazada('dura 12 h, y el máximo son 10 h', ['2027-07-24' => ['dia']]);
    }

    public function test_el_descanso_minimo_cambia_con_la_excepcion(): void
    {
        // La tarde acaba a las 06:00 del 25; un extra a las 14:00 deja 8 h de descanso.
        $agenda = ['2027-07-24' => ['noche'], '2027-07-25' => ['extra@14:00-18:00']];
        $this->conReglas();
        $this->assertRechazada('solo habría 8 h de descanso entre la Tarde (18:00–06:00) del sábado 24/07/2027 y el turno extra (14:00–18:00) del domingo 25/07/2027, y hacen falta 11 h', $agenda);

        $this->conReglas([['desde' => '2027-07-25 00:00', 'hasta' => '2027-07-25 23:59', 'minHorasDescanso' => 8]]);
        $this->validar($agenda);
    }
}
