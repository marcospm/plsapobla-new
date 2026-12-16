<?php

namespace Tests\E2E;

use App\Services\TurnoExtraService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Cambiar el plazo de los convocados por grupos: en «Turnos por cubrir» los convocados marcados se agrupan por el día
 * en que termina su plazo actual y cada grupo lleva su propio plazo nuevo (o el mismo para el resto).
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
        $this->assertStringContainsString('name="plazo_grupo['.$this->dia(5).']"', $lista);
        $this->assertStringContainsString('name="plazo_grupo['.$this->dia(6).']"', $lista);
        $this->assertStringContainsString('Marcar estos 2', $lista);
        $this->assertStringContainsString('Marcar este<', $lista);
        $this->assertStringContainsString('value="'.$a.'" data-mes="'.substr($a, 4, 7).'" data-grupo="'.$this->dia(5).'"', $lista);
        $this->assertStringContainsString('value="'.$c.'" data-mes="'.substr($c, 4, 7).'" data-grupo="'.$this->dia(6).'"', $lista);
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

    public function test_04_un_plazo_que_ya_ha_pasado_se_rechaza_entero_y_se_explica_junto_al_formulario(): void
    {
        [$a, $b] = self::$valores;
        $ayer = $this->dia(-1).'T09:00';
        $datos = ['plazo_turnos' => [$a, $b], 'plazo_grupo' => [$this->dia(11) => $ayer, $this->dia(12) => $this->dia(14).'T09:00']];
        $r = $this->como(1)->post('/turnos-extra/lote/plazo', $datos);

        // Un único motivo claro, no uno por turno, y no se cambia ninguno (tampoco el del grupo que estaba bien).
        $error = implode(' | ', self::errores());
        $this->assertStringContainsString('ya ha pasado', $error);
        $this->assertStringContainsString(Fechas::corta($this->dia(11)), $error, 'Dice de qué grupo es');
        $this->assertStringNotContainsString(Fechas::corta(substr($a, 4, 10)).' ', $error, 'No repite el motivo turno a turno');
        $this->assertSame($this->dia(11), $this->diaDelPlazo($a));
        $this->assertSame($this->dia(12), $this->diaDelPlazo($b));

        // Vuelve al formulario con lo marcado y las fechas escritas, la tarjeta abierta y el motivo allí mismo.
        $this->assertStringEndsWith('#card-plazo', (string) $r->headers->get('Location'));
        $this->assertSame([$a, $b], session()->getOldInput('plazo_turnos'));
        $html = $this->como(1)->get((string) $r->headers->get('Location'))->assertOk()->getContent();
        $tarjeta = (string) str($html)->after('id="card-plazo"')->before('</form>');
        $this->assertStringContainsString('ya ha pasado', $tarjeta);
        $this->assertStringContainsString('value="'.$ayer.'"', $tarjeta);
        $this->assertMatchesRegularExpression('/<details class="card card-gestion te-plegable mb-4" id="card-por-cubrir"\s+open/', $html);
        $this->assertStringContainsString('value="'.$a.'" data-mes="'.substr($a, 4, 7).'" data-grupo="'.$this->dia(11).'" aria-label', $html);
        $this->assertMatchesRegularExpression('/value="'.preg_quote($a, '/').'"[^>]*checked/', $html);
    }
}
