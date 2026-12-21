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

    public function test_04_aplicar_en_una_fila_cambia_solo_ese_dia_y_acepta_una_fecha_pasada(): void
    {
        [$a, $b, $c] = self::$valores;
        // Cada fila tiene su botón «Aplicar».
        $tarjeta = (string) str($this->puedeVer(1, '/turnos-extra')->getContent())->after('id="card-plazo"')->before('</form>');
        $this->assertStringContainsString('name="aplicar_grupo" value="'.$this->dia(11).'"', $tarjeta);
        $this->assertStringContainsString('name="aplicar_grupo" value="'.$this->dia(12).'"', $tarjeta);

        // Sin plazo en su fila (ni para el resto), «Aplicar» no hace nada.
        $this->assertStringContainsString('Indica el nuevo plazo de ese grupo', $this->rechazado(1, '/turnos-extra/lote/plazo',
            ['plazo_turnos' => [$a, $b, $c], 'aplicar_grupo' => $this->dia(12), 'plazo_grupo' => [$this->dia(11) => $this->dia(20).'T09:00']]));

        // «Aplicar» en la fila del día 12, con una fecha que ya ha pasado: solo cambian los de ese día y quedan cerrados.
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b, $c], 'aplicar_grupo' => $this->dia(12),
            'plazo_grupo' => [$this->dia(11) => $this->dia(20).'T09:00', $this->dia(12) => $this->dia(-1).'T09:00']]);
        $this->assertStringContainsString('Plazo para apuntarse cambiado en 2 turnos', $this->ultimoAviso);
        $this->assertSame($this->dia(11), $this->diaDelPlazo($a), 'El otro día no se toca');
        $this->assertSame($this->dia(-1), $this->diaDelPlazo($b));
        $this->assertSame($this->dia(-1), $this->diaDelPlazo($c));
    }

    public function test_05_si_algo_no_se_puede_cambiar_vuelve_al_formulario_con_lo_marcado(): void
    {
        [$a, $b] = self::$valores;
        $tarde = $this->dia(200).'T09:00';
        $datos = ['plazo_turnos' => [$a, $b], 'plazo_grupo' => [$this->dia(11) => $tarde, $this->dia(-1) => $this->dia(15).'T09:00']];
        $r = $this->como(1)->post('/turnos-extra/lote/plazo', $datos);
        $this->assertStringContainsString('después de que empiece', implode(' | ', self::errores()));
        $this->assertSame($this->dia(11), $this->diaDelPlazo($a));
        $this->assertSame($this->dia(15), $this->diaDelPlazo($b));

        // Vuelve al formulario con lo marcado y las fechas escritas, la tarjeta abierta y el motivo allí mismo.
        $this->assertStringEndsWith('#card-plazo', (string) $r->headers->get('Location'));
        $this->assertSame([$a, $b], session()->getOldInput('plazo_turnos'));
        $html = $this->como(1)->get((string) $r->headers->get('Location'))->assertOk()->getContent();
        $tarjeta = (string) str($html)->after('id="card-plazo"')->before('</form>');
        $this->assertStringContainsString('después de que empiece', $tarjeta);
        $this->assertStringContainsString('value="'.$tarde.'"', $tarjeta);
        $this->assertMatchesRegularExpression('/<details class="card card-gestion te-plegable mb-4" id="card-por-cubrir"\s+open/', $html);
        $this->assertStringContainsString('value="'.$a.'" data-mes="'.substr($a, 4, 7).'" data-grupo="'.$this->dia(11).'" aria-label', $html);
        $this->assertMatchesRegularExpression('/value="'.preg_quote($a, '/').'"[^>]*checked/', $html);
    }

    public function test_06_cerrar_periodo_cierra_ya_los_del_grupo_o_los_marcados(): void
    {
        [$a, $b, $c] = self::$valores;
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b, $c], 'nuevo_plazo' => $this->dia(8).'T09:00']);
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$c], 'nuevo_plazo' => $this->dia(9).'T09:00']);
        $tarjeta = (string) str($this->puedeVer(1, '/turnos-extra')->getContent())->after('id="card-plazo"')->before('</form>');
        $this->assertStringContainsString('name="cerrar" value="'.$this->dia(8).'"', $tarjeta);
        $this->assertStringContainsString('name="cerrar" value="marcados"', $tarjeta);

        // Un agente no puede; sin nada marcado, tampoco se hace nada.
        $this->rechazado(4, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a], 'cerrar' => 'marcados']);
        $this->assertStringContainsString('Marca al menos un turno', $this->rechazado(1, '/turnos-extra/lote/plazo', ['cerrar' => 'marcados']));
        $this->assertTrue($this->abierto($a));

        // En la fila de un día: solo los de ese día, sin hacer caso de las fechas escritas.
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $c], 'cerrar' => $this->dia(8), 'nuevo_plazo' => $this->dia(12).'T09:00']);
        $this->assertStringContainsString('Periodo de inscripción cerrado en 1 turno.', $this->ultimoAviso);
        $this->assertFalse($this->abierto($a));
        $this->assertTrue($this->abierto($b), 'No estaba marcado');
        $this->assertTrue($this->abierto($c), 'Es de otro día');

        // Los marcados: el que ya estaba cerrado se queda como estaba y no cuenta.
        $antes = $this->limite($a);
        $this->travel(5)->seconds();
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b, $c], 'cerrar' => 'marcados']);
        $this->assertStringContainsString('Periodo de inscripción cerrado en 2 turnos.', $this->ultimoAviso);
        $this->assertSame($antes, $this->limite($a));
        $this->assertFalse($this->abierto($b));
        $this->assertFalse($this->abierto($c));

        // Todos cerrados: se dice y ya no salen los botones.
        $this->assertStringContainsString('ya está cerrado', $this->rechazado(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b, $c], 'cerrar' => 'marcados']));
        $tarjeta = (string) str($this->puedeVer(1, '/turnos-extra')->getContent())->after('id="card-plazo"')->before('</form>');
        $this->assertStringNotContainsString('name="cerrar"', $tarjeta);
    }

    public function test_07_el_mismo_dia_con_horas_distintas_es_un_solo_grupo_y_no_ensena_la_hora(): void
    {
        [$a, $b] = self::$valores;
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a], 'nuevo_plazo' => $this->dia(7).'T09:15']);
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$b], 'nuevo_plazo' => $this->dia(7).'T20:45']);
        $tarjeta = (string) str($this->puedeVer(1, '/turnos-extra')->getContent())->after('id="card-plazo"')->before('</form>');
        $this->assertSame(1, substr_count($tarjeta, 'name="plazo_grupo['.$this->dia(7).']"'));
        $this->assertStringContainsString('Marcar estos 2', $tarjeta);
        $this->assertStringNotContainsString('09:15', $tarjeta);
        $this->assertStringNotContainsString('20:45', $tarjeta);

        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$a, $b], 'cerrar' => $this->dia(7)]);
        $this->assertFalse($this->abierto($a));
        $this->assertFalse($this->abierto($b));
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
