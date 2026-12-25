<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\CambioTurnoService;
use App\Services\CuadranteAdminService;
use App\Services\PanelInicioService;
use App\Services\ProlongacionService;
use App\Services\TurnoExtraService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Reglas;

/**
 * Excepciones por fechas de la jornada máxima, el descanso mínimo y los policías mínimos por turno: se guardan desde
 * Configuraciones y, mientras dura el periodo, mandan en el cuadrante, los turnos extra y las prolongaciones.
 */
class ExcepcionesJornadaTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 0]);
    }

    protected function tearDown(): void
    {
        $this->guardarReglas(['excepcionesJornada' => null, 'cuadrante' => ['minPoliciasTurno' => null], 'jornada' => ['maxHoras' => null, 'minHorasDescanso' => null]]);
        parent::tearDown();
    }

    private function reglas(): Reglas
    {
        $this->app->forgetScopedInstances();

        return app(Reglas::class);
    }

    /** Envía Configuraciones tal como sale, con estas filas de excepciones en lugar de las que hubiera. */
    private function guardarConExcepciones(array $filas): void
    {
        $datos = $this->formulario($this->como(1)->get('/configuraciones')->assertOk()->getContent(), '/configuraciones');
        $datos['exc'] = $filas;
        $this->como(1)->post('/configuraciones', $datos);
    }

    public function test_la_tarjeta_de_excepciones_sale_en_configuraciones(): void
    {
        $this->puedeVer(1, '/configuraciones')->assertSee('Excepciones por fechas')->assertSee('id="exc-anadir"', false)
            ->assertSee('No hay excepciones: se usan siempre las cifras fijas.');
    }

    public function test_se_guardan_desde_configuraciones_y_vuelven_a_salir_en_el_formulario(): void
    {
        $desde = $this->dia(20);
        $this->guardarConExcepciones([
            ['desde' => "{$desde}T06:00", 'hasta' => $this->dia(22).'T05:59', 'maxHoras' => '20', 'minHorasDescanso' => '', 'minPoliciasTurno' => '5', 'motivo' => 'Fiestas'],
            ['desde' => '', 'hasta' => '', 'maxHoras' => '', 'minHorasDescanso' => '', 'minPoliciasTurno' => '', 'motivo' => ''],
        ]);

        $this->assertSame([], self::errores());
        $this->assertSame([['desde' => "{$desde} 06:00", 'hasta' => $this->dia(22).' 05:59', 'maxHoras' => 20, 'minHorasDescanso' => null, 'minPoliciasTurno' => 5, 'motivo' => 'Fiestas']],
            $this->reglas()->excepcionesJornada());

        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        $datos = $this->formulario($html, '/configuraciones');
        $this->assertSame("{$desde}T06:00", $datos['exc'][0]['desde']);
        $this->assertSame('20', $datos['exc'][0]['maxHoras']);
        $this->assertSame('', $datos['exc'][0]['minHorasDescanso']);
        $this->assertSame('Fiestas', $datos['exc'][0]['motivo']);

        // Guardar otra vez sin tocar nada las conserva; quitar la fila las borra.
        $this->como(1)->post('/configuraciones', $datos);
        $this->assertCount(1, $this->reglas()->excepcionesJornada());
        unset($datos['exc']);
        $this->como(1)->post('/configuraciones', $datos);
        $this->assertSame([], $this->reglas()->excepcionesJornada());
    }

    public function test_una_fila_mal_rellenada_no_guarda_nada(): void
    {
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 3]]);
        $this->guardarConExcepciones([['desde' => $this->dia(20).'T06:00', 'hasta' => $this->dia(19).'T06:00', 'maxHoras' => '20']]);

        $this->assertStringContainsString('el fin no puede ser anterior al inicio', implode(' ', self::errores()));
        $this->assertSame([], $this->reglas()->excepcionesJornada());
    }

    public function test_los_policias_minimos_de_la_excepcion_mandan_en_el_cuadrante_solo_esos_dias(): void
    {
        [$dia] = $this->diaTrabajo(3, $this->dia(30));
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 1], 'excepcionesJornada' => [
            ['desde' => "{$dia} 00:00", 'hasta' => "{$dia} 23:59", 'minPoliciasTurno' => 9, 'motivo' => 'Prueba'],
        ]]);

        $html = $this->como(1)->get('/cuadrante?mes='.substr($dia, 0, 7))->assertOk()->getContent();
        $this->assertStringContainsString('(mínimo 9)', $html, 'El día de la excepción se marca con su mínimo');
        $this->assertStringContainsString('(mínimo 1)', $html, 'El resto de días sigue con el mínimo fijo');

        $this->assertSame(9, $this->reglas()->dotacionMinima($dia, 'dia'));
        $this->assertSame(1, $this->reglas()->dotacionMinima(date('Y-m-d', strtotime("{$dia} +1 day")), 'dia'));
    }

    public function test_un_turno_extra_largo_solo_se_puede_convocar_dentro_de_la_excepcion(): void
    {
        $dia = $this->dia(25);
        $this->guardarReglas(['excepcionesJornada' => [['desde' => "{$dia} 00:00", 'hasta' => "{$dia} 23:59", 'maxHoras' => 20]]]);
        $this->reglas();

        $this->assertSame('extra@06:00-02:00', TurnoExtraService::turnoDe('rango', null, '06:00', '02:00', $dia));
        $this->assertNegocio('no puede superar 16 horas', fn () => TurnoExtraService::turnoDe('rango', null, '06:00', '02:00', $this->dia(26)));
    }

    public function test_una_prolongacion_respeta_la_jornada_de_la_excepcion(): void
    {
        $dia = $this->dia(25);
        $this->guardarReglas(['excepcionesJornada' => [['desde' => "{$dia} 00:00", 'hasta' => "{$dia} 23:59", 'maxHoras' => 20]]]);
        $this->reglas();

        $this->assertSame(18 * 60, ProlongacionService::minutosEntre('18:00', '12:00', $dia));
        $this->assertNegocio('no pueden superar 16', fn () => ProlongacionService::minutosEntre('18:00', '12:00', $this->dia(26)));
    }

    public function test_sin_saber_el_dia_vale_la_jornada_mas_alta_de_las_excepciones(): void
    {
        $this->guardarReglas(['excepcionesJornada' => [['desde' => $this->dia(25).' 00:00', 'hasta' => $this->dia(25).' 23:59', 'maxHoras' => 20]]]);

        $this->reglas();

        $this->assertSame(18 * 60, ProlongacionService::minutosEntre('18:00', '12:00'));
        $this->assertNegocio('no pueden superar 20', fn () => ProlongacionService::minutosEntre('18:00', '15:00'));
    }

    // ------------------------------------------------------------------ toda la app usa la excepción

    /** Deja solo estas excepciones (sin mezclarlas con las de una prueba anterior) y olvida las reglas en memoria. */
    private function soloExcepciones(array $excepciones): void
    {
        $this->guardarReglas(['excepcionesJornada' => null]);
        $this->guardarReglas(['excepcionesJornada' => $excepciones]);
        $this->reglas();
    }

    private function dentro(string $fecha, string $desde, string $hasta): bool
    {
        return $fecha >= $desde && $fecha <= $hasta;
    }

    public function test_los_policias_minimos_de_la_excepcion_mandan_en_inicio_turnos_extra_ajustes_y_cambios(): void
    {
        $desde = $this->dia(0);
        $hasta = $this->dia(3);
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 1]]);
        $this->soloExcepciones([['desde' => "{$desde} 00:00", 'hasta' => "{$hasta} 23:59", 'minPoliciasTurno' => 9]]);

        // Panel de dotación de Inicio
        $dias = app(PanelInicioService::class)->dotacion(8);
        $vistos = 0;
        foreach ($dias as $d) {
            foreach ($d['turnos'] as $t) {
                $this->assertSame($this->dentro($d['fecha'], $desde, $hasta) ? 9 : 1, $t['minimo'], "Inicio, {$d['fecha']}");
                $vistos++;
            }
        }
        $this->assertGreaterThan(0, $vistos, 'El panel de Inicio no enseña ningún turno');
        $this->puedeVer(1, '/inicio')->assertSee('con excepción: 9 del');

        // Turnos extra: lo que queda por cubrir sale solo en los días de la excepción, con su mínimo.
        $pocos = app(TurnoExtraService::class)->turnosConPocosAgentes();
        $this->assertNotEmpty($pocos, 'Con mínimo 9 los turnos de la excepción deben quedar por cubrir');
        foreach ($pocos as $t) {
            $this->assertTrue($this->dentro($t['fecha'], $desde, $hasta), "Turno por cubrir fuera de la excepción: {$t['fecha']}");
            $this->assertSame(9, $t['minimo']);
        }
        foreach (app(TurnoExtraService::class)->turnosPorCubrir() as $fila) {
            $this->assertSame($this->dentro($fila['fecha'], $desde, $hasta) ? 9 : 1, $fila['minimo'], "Por cubrir, {$fila['fecha']}");
        }

        // Ajuste a mano del cuadrante: la dotación que enseña el día
        [$f3] = $this->diaTrabajo(3, $desde);
        $this->assertTrue($this->dentro($f3, $desde, $hasta), 'El agente 3 trabaja algún día de la excepción');
        $ctx = app(CuadranteAdminService::class)->contextoAjuste(3, $f3);
        foreach ($ctx['dotacion'] as $t => $dot) {
            if ($dot['programado']) {
                $this->assertSame(9, $dot['minimo'], "Ajuste, {$f3} {$t}");
            }
        }

        // Cambio de turno: la dotación antes y después que ve quien aprueba
        [$fs, $ts] = $this->diaTrabajo(3, $desde);
        [$fd, $td] = $this->diaTrabajo(4, $this->dia(10));
        $s = (object) ['solicitante_id' => 3, 'destinatario_id' => 4, 'fecha_solicitante' => $fs, 'turno_solicitante' => $ts,
            'fecha_destinatario' => $fd, 'turno_destinatario' => $td, 'estado' => 'pendiente'];
        foreach (app(CambioTurnoService::class)->dotacionSiSeAcepta($s) as $fila) {
            $this->assertSame($this->dentro($fila['fecha'], $desde, $hasta) ? 9 : 1, $fila['minimo'], "Cambio, {$fila['fecha']}");
        }

        // Leyenda del cuadrante
        $this->puedeVer(1, '/cuadrante?mes='.substr($desde, 0, 7))->assertSee('Menos de 1 (9 del '.Fechas::corta($desde));
    }

    public function test_el_descanso_de_la_excepcion_manda_al_apuntarse_a_un_turno_extra(): void
    {
        // Tarde (acaba a las 06:00) y, al día siguiente, un extra a las 14:00: 8 h de descanso.
        for ($i = 0, $noche = null; $i < 20 && $noche === null; $i++) {
            [$f, $t] = $this->diaTrabajo(3, $this->dia(5), $i);
            $noche = $t === 'noche' ? $f : null;
        }
        $this->assertNotNull($noche);
        $siguiente = date('Y-m-d', strtotime("{$noche} +1 day"));
        $agente = Policia::find(3);
        $te = fn () => app(TurnoExtraService::class)->validar($siguiente, 'extra@14:00-18:00', $agente);

        $this->soloExcepciones([]);
        $this->assertFalse($te()['ok']);
        $this->assertStringContainsString('descanso insuficiente', (string) ($te()['motivo'] ?? ''));

        $this->soloExcepciones([['desde' => "{$siguiente} 00:00", 'hasta' => "{$siguiente} 23:59", 'minHorasDescanso' => 8]]);
        $this->assertTrue($te()['ok'], (string) ($te()['motivo'] ?? ''));

        // Una excepción en otros días no cambia nada.
        $this->soloExcepciones([['desde' => $this->dia(50).' 00:00', 'hasta' => $this->dia(51).' 23:59', 'minHorasDescanso' => 8]]);
        $this->assertFalse($te()['ok']);
    }

    public function test_la_jornada_de_la_excepcion_manda_al_apuntarse_a_un_turno_extra(): void
    {
        for ($i = 0, $dia = null; $i < 20 && $dia === null; $i++) {
            [$f, $t] = $this->diaTrabajo(3, $this->dia(5), $i);
            $dia = $t === 'dia' ? $f : null;
        }
        $this->assertNotNull($dia);
        $agente = Policia::find(3);
        // Día de 06:00 a 18:00 más un extra de 18:00 a 23:00: 17 h seguidas.
        $te = fn () => app(TurnoExtraService::class)->validar($dia, 'extra@18:00-23:00', $agente);

        $this->soloExcepciones([]);
        $this->assertFalse($te()['ok']);
        $this->assertStringContainsString('16 h', (string) ($te()['motivo'] ?? ''));

        $this->soloExcepciones([['desde' => "{$dia} 00:00", 'hasta' => "{$dia} 23:59", 'maxHoras' => 18]]);
        $this->assertTrue($te()['ok'], (string) ($te()['motivo'] ?? ''));
    }

    public function test_la_jornada_de_la_excepcion_manda_en_la_prolongacion_de_un_turno(): void
    {
        [$f, $t] = $this->diaTrabajo(3, $this->dia(5));
        $max = new \ReflectionMethod(ProlongacionService::class, 'assertMax16');
        $prolongar = fn () => $max->invoke(app(ProlongacionService::class), 3, $f, $t, 6 * 60); // 12 h + 6 h

        $this->soloExcepciones([]);
        $this->assertNegocio('no pueden superar 16 horas seguidas', $prolongar);

        $this->soloExcepciones([['desde' => "{$f} 00:00", 'hasta' => "{$f} 23:59", 'maxHoras' => 20]]);
        $prolongar();
        $this->addToAssertionCount(1);
    }

    public function test_la_jornada_de_la_excepcion_manda_en_el_horario_a_medida_del_cuadrante(): void
    {
        $dentro = $this->diaLibreHolgado(4, $this->dia(10));
        $fuera = $this->diaLibreHolgado(4, date('Y-m-d', strtotime("{$dentro} +3 days")));
        $this->soloExcepciones([['desde' => "{$dentro} 00:00", 'hasta' => "{$dentro} 23:59", 'maxHoras' => 20]]);
        $cuadrante = app(CuadranteAdminService::class);
        $admin = Policia::find(1);

        // 06:00 a 00:00 son 18 h: valen el día de la excepción y no fuera.
        $cuadrante->aplicarAjuste($admin, 4, $dentro, 'dia', 'Refuerzo de fiestas', '06:00', '00:00');
        $this->assertSame(['trabajo:dia'], $this->tiposDia(4, $dentro));
        $this->assertNegocio('no puede pasar de 16 h', fn () => $cuadrante->aplicarAjuste($admin, 4, $fuera, 'dia', 'Refuerzo', '06:00', '00:00'));

        // Varios días a la vez: se aplica dentro y se rechaza fuera, sin parar en la comprobación previa.
        $res = $cuadrante->aplicarVarios($admin, [4], $dentro, $fuera, 'dia', 'Refuerzo', '06:00', '00:00');
        $this->assertGreaterThanOrEqual(1, $res['hechos']);
        $this->assertNotEmpty($res['errores']);
        foreach ($res['errores'] as $e) {
            $this->assertStringNotContainsString(Fechas::corta($dentro), $e);
        }
    }

    private function assertNegocio(string $texto, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Debía rechazarse con «{$texto}».");
        } catch (ErrorNegocio $e) {
            $this->assertStringContainsString($texto, $e->getMessage());
        }
    }
}
