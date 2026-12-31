<?php

namespace Tests\E2E;

use App\Services\PeriodosExtraService;
use App\Services\TurnoExtraService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Cambiar el plazo de los convocados: en «Turnos abiertos» salen agrupados por el plazo en que acaban, cada grupo puede llevar
 * su propio plazo nuevo (o el mismo para el resto) y cada plazo se cierra entero.
 */
class PlazoConvocadosPorGruposTest extends E2ETestCase
{
    /** @var list<string> 'tur|fecha|turno' */
    private static array $valores = [];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(80), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(80), 'fase' => 3]);
        // Con 4 policías por turno como mínimo, a todos los turnos les falta alguien: hay turnos por cubrir.
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 4]]);
    }

    /** Plazo para apuntarse guardado de un turno, como día local Y-m-d. */
    private function diaDelPlazo(string $valor): string
    {
        [, $fecha] = explode('|', $valor);

        return TurnoExtraService::diaDelPlazo(DB::table('app_vacantes')->where('fecha', $fecha)->whereNull('policia_asignado_id')->min('inscripcion_hasta'));
    }

    public function test_01_los_convocados_se_agrupan_por_el_dia_en_que_termina_su_plazo(): void
    {
        $this->app->forgetScopedInstances();
        $turnos = collect(app(TurnoExtraService::class)->turnosConPocosAgentes())->where('faltan', '>', 0)
            ->filter(fn ($t) => $t['fecha'] >= $this->dia(20))->unique('fecha')->take(3)->values();
        $this->assertCount(3, $turnos, 'Hacen falta tres días con turnos por cubrir');
        self::$valores = $turnos->map(fn ($t) => "tur|{$t['fecha']}|{$t['turno']}")->all();
        [$a, $b, $c] = self::$valores;

        // Dos terminan el mismo día y el tercero, otro.
        $this->ok(1, '/turnos-extra/lote', ['turnos' => [$a, $b], 'inscripcion_hasta' => $this->dia(5).'T10:00']);
        $this->ok(1, '/turnos-extra/lote', ['turnos' => [$c], 'inscripcion_hasta' => $this->dia(6).'T12:00']);

        $lista = (string) str($this->puedeVer(1, '/turnos-extra')->getContent())->after('id="card-por-cubrir"')->before('<!-- fin turnos por cubrir -->');
        $this->assertStringContainsString('Se cierra el '.PeriodosExtraService::dia($this->dia(5).'T10:00').' (2)', $lista);
        $this->assertStringContainsString('Se cierra el '.PeriodosExtraService::dia($this->dia(6).'T10:00').' (1)', $lista);
        $this->assertNotSame($this->periodo($a), $this->periodo($c));
        $this->assertSame($this->periodo($a), $this->periodo($b));
        $this->assertStringContainsString('value="'.$a.'" data-periodo="'.$this->periodo($a).'"', $lista);
        $this->assertStringContainsString('value="'.$c.'" data-periodo="'.$this->periodo($c).'"', $lista);
    }

    private function periodo(string $valor): int
    {
        [, $fecha, $turno] = explode('|', $valor);

        return (int) DB::table('app_vacantes')->where('fecha', $fecha)->where('turno', $turno)->whereNull('policia_asignado_id')->value('periodo_id');
    }

    public function test_02_cada_grupo_recibe_su_propio_plazo_nuevo(): void
    {
        [$a, $b, $c] = self::$valores;
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b, $c], 'plazo_grupo' => [
            $this->dia(5) => $this->dia(8).'T09:00',
            $this->dia(6) => $this->dia(9).'T09:00',
        ]]);
        $this->assertStringContainsString('Plazo para apuntarse cambiado en 3 turnos', $this->ultimoAviso);
        $this->assertSame($this->dia(8), $this->diaDelPlazo($a));
        $this->assertSame($this->dia(8), $this->diaDelPlazo($b));
        $this->assertSame($this->dia(9), $this->diaDelPlazo($c));
    }

    public function test_03_el_mismo_plazo_vale_para_los_grupos_sin_plazo_propio(): void
    {
        [$a, $b, $c] = self::$valores;
        // Sin plazo en su grupo ni para el resto: ese no se cambia y se dice por qué; los demás sí.
        $error = $this->rechazado(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $c], 'plazo_grupo' => [$this->dia(8) => $this->dia(10).'T09:00']]);
        $this->assertStringContainsString('falta el nuevo plazo de su grupo', $error);
        $this->assertSame($this->dia(10), $this->diaDelPlazo($a));
        $this->assertSame($this->dia(9), $this->diaDelPlazo($c));

        // El del grupo manda; los demás llevan el mismo plazo para el resto.
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b, $c], 'nuevo_plazo' => $this->dia(12).'T09:00',
            'plazo_grupo' => [$this->dia(10) => $this->dia(11).'T09:00']]);
        $this->assertSame($this->dia(11), $this->diaDelPlazo($a));
        $this->assertSame($this->dia(12), $this->diaDelPlazo($b));
        $this->assertSame($this->dia(12), $this->diaDelPlazo($c));

        // Sin ningún plazo, no se hace nada; un agente no puede.
        $this->assertStringContainsString('Indica el nuevo plazo', $this->rechazado(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a]]));
        $this->rechazado(4, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a], 'nuevo_plazo' => $this->dia(13).'T09:00']);
        $this->assertSame($this->dia(11), $this->diaDelPlazo($a));
    }

    public function test_04_aplicar_en_una_fila_cambia_solo_ese_dia_y_no_acepta_una_fecha_pasada(): void
    {
        [$a, $b, $c] = self::$valores;
        // Sin plazo en su fila (ni para el resto), «Aplicar» no hace nada.
        $this->assertStringContainsString('Indica el nuevo plazo de ese grupo', $this->rechazado(1, '/turnos-extra/lote/plazo',
            ['plazo_turnos' => [$a, $b, $c], 'aplicar_grupo' => $this->dia(12), 'plazo_grupo' => [$this->dia(11) => $this->dia(20).'T09:00']]));

        // Con una fecha que ya ha pasado no se cierra nada: un plazo se cierra entero, con su botón.
        $datos = fn (int $dia) => ['plazo_turnos' => [$a, $b, $c], 'aplicar_grupo' => $this->dia(12), 'plazo_grupo' => [$this->dia(11) => $this->dia(20).'T09:00', $this->dia(12) => $this->dia($dia).'T09:00']];
        $this->assertStringContainsString('usa «Cerrar plazo»', $this->rechazado(1, '/turnos-extra/lote/plazo', $datos(-1)));
        $this->assertSame([$this->dia(11), $this->dia(12), $this->dia(12)], array_map($this->diaDelPlazo(...), [$a, $b, $c]));

        // «Aplicar» en la fila del día 12: solo cambian los de ese día.
        $this->ok(1, '/turnos-extra/lote/plazo', $datos(13));
        $this->assertStringContainsString('Plazo para apuntarse cambiado en 2 turnos', $this->ultimoAviso);
        $this->assertSame([$this->dia(11), $this->dia(13), $this->dia(13)], array_map($this->diaDelPlazo(...), [$a, $b, $c]), 'El otro día no se toca');
    }

    public function test_05_si_algo_no_se_puede_cambiar_vuelve_al_formulario_con_lo_marcado(): void
    {
        [$a, $b] = self::$valores;
        $tarde = $this->dia(200).'T09:00';
        $datos = ['plazo_turnos' => [$a, $b], 'plazo_grupo' => [$this->dia(11) => $tarde, $this->dia(13) => $this->dia(15).'T09:00']];
        $r = $this->como(1)->post('/turnos-extra/lote/plazo', $datos);
        $this->assertStringContainsString('después de que empiece', implode(' | ', self::errores()));
        $this->assertSame($this->dia(11), $this->diaDelPlazo($a));
        $this->assertSame($this->dia(15), $this->diaDelPlazo($b));

        // Vuelve al formulario con lo marcado y el motivo, en la vista de los turnos abiertos.
        $this->assertStringEndsWith('#card-plazo', (string) $r->headers->get('Location'));
        $this->assertSame([$a, $b], session()->getOldInput('plazo_turnos'));
        $html = $this->como(1)->get((string) $r->headers->get('Location'))->assertOk()->getContent();
        $this->assertStringContainsString('después de que empiece', $html);
        $this->assertDoesNotMatchRegularExpression('/id="card-plazo"[^>]*hidden/', $html);
        $this->assertMatchesRegularExpression('/id="te-inicio"[^>]*hidden/', $html);
        $this->assertMatchesRegularExpression('/value="'.preg_quote($a, '/').'"[^>]*checked/', $html);
    }

    public function test_06_cerrar_un_plazo_cierra_todos_sus_turnos_y_ninguno_mas(): void
    {
        [$a, $b, $c] = self::$valores;
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b, $c], 'nuevo_plazo' => $this->dia(8).'T09:00']);
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$c], 'nuevo_plazo' => $this->dia(9).'T09:00']);
        $gestion = fn () => (string) str($this->puedeVer(1, '/turnos-extra')->getContent())->after('id="card-plazo"')->before('<!-- fin turnos por cubrir -->');
        $this->assertSame(2, substr_count($gestion(), 'Cerrar este plazo ('), 'Un botón por plazo, no por turno');
        $this->assertStringContainsString('Cerrar este plazo (2 turnos)', $gestion());

        // Un agente no puede; ni con lo que mandaba la pantalla de antes ni con dos a la vez se cierra nada.
        $this->rechazado(4, '/turnos-extra/lote/plazo', ['cerrar' => $this->periodo($a)]);
        foreach (['marcados', $this->dia(8), '0', '999999'] as $malo) {
            $this->assertStringContainsString('ya está cerrado', $this->rechazado(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b, $c], 'cerrar' => $malo]));
        }
        $this->assertTrue($this->abierto($a) && $this->abierto($b) && $this->abierto($c));

        // Se cierra entero aunque solo se hubiera marcado uno, y el otro plazo no se toca.
        $periodo = $this->periodo($a);
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $c], 'cerrar' => $periodo, 'nuevo_plazo' => $this->dia(12).'T09:00']);
        $this->assertStringContainsString('Plazo cerrado, con sus 2 turnos.', $this->ultimoAviso);
        $this->assertSame([false, false, true], [$this->abierto($a), $this->abierto($b), $this->abierto($c)]);
        $this->assertSame([$periodo, $periodo], [$this->periodo($a), $this->periodo($b)]);
        $this->assertStringContainsString('ya está cerrado', $this->rechazado(1, '/turnos-extra/lote/plazo', ['cerrar' => $periodo]));

        $this->ok(1, '/turnos-extra/lote/plazo', ['cerrar' => $this->periodo($c)]);
        $this->assertStringContainsString('Plazo cerrado, con su turno.', $this->ultimoAviso);
        $this->assertStringNotContainsString('Cerrar este plazo', $gestion());
        $this->assertStringContainsString('Con el plazo ya terminado (3)', $gestion());
    }

    public function test_07_el_mismo_dia_es_un_solo_plazo_con_la_hora_del_que_ya_estaba(): void
    {
        [$a, $b] = self::$valores;
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a], 'nuevo_plazo' => $this->dia(7).'T09:15']);
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$b], 'nuevo_plazo' => $this->dia(7).'T20:45']);
        $this->assertSame($this->periodo($a), $this->periodo($b));
        $this->assertSame($this->limite($a), $this->limite($b));
        // La hora se cambia para todos a la vez, no para uno.
        $this->assertStringContainsString('cambia el plazo entero', $this->rechazado(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$b], 'nuevo_plazo' => $this->dia(7).'T20:45']));
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b], 'nuevo_plazo' => $this->dia(7).'T20:45']);
        $this->assertSame('20:45', (new \DateTimeImmutable($this->limite($a)))->setTimezone(Fechas::tz())->format('H:i'));
        $this->assertSame($this->limite($a), $this->limite($b));
    }

    private function limite(string $valor): ?string
    {
        [, $fecha, $turno] = explode('|', $valor);

        return DB::table('app_vacantes')->where('fecha', $fecha)->where('turno', $turno)->whereNull('policia_asignado_id')->min('inscripcion_hasta');
    }

    private function abierto(string $valor): bool
    {
        return TurnoExtraService::plazoAbierto($this->limite($valor));
    }
}
