<?php

namespace Tests\E2E;

use App\Services\PropuestaRepartoService;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * Turnos extra de dos meses con el mismo plazo: el agente los ordena en una sola lista y dice un solo número, y se reparten
 * juntos. Solo se separan por años, porque las horas se cuentan por año.
 */
class TurnosExtraDeVariosMesesTest extends E2ETestCase
{
    /** Va delante: mismas horas, más antigüedad. */
    private const A = 3;

    private const B = 4;

    /** @var list<string> dos del primer mes y dos del segundo */
    private static array $f = [];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(150), 'fase' => 0]);
        DB::table('policias')->where('id', self::A)->update(['fecha_antiguedad' => '2005-01-01']);
        DB::table('policias')->where('id', self::B)->update(['fecha_antiguedad' => '2015-01-01']);
        $mes = date('Y-m-01', strtotime(date('Y-m-01').' +1 month'));
        if (substr($mes, 5, 2) === '12') {
            $mes = date('Y-m-01', strtotime("{$mes} +1 month"));
        }
        foreach ([$mes, date('Y-m-01', strtotime("{$mes} +1 month"))] as $desde) {
            for ($i = 0; $i < 2; $i++) {
                self::$f[] = $f = $this->diaLibreHolgado(self::A, $i ? date('Y-m-d', strtotime(end(self::$f).' +4 days')) : date('Y-m-d', strtotime("{$desde} +7 days")));
                $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
            }
        }
        $this->assertNotSame(substr(self::$f[1], 0, 7), substr(self::$f[2], 0, 7));
        $this->assertSame(substr(self::$f[0], 0, 4), substr(self::$f[3], 0, 4));
    }

    private function rep(int $i): int
    {
        return (int) DB::table(TurnoExtraService::TABLA)->where('fecha', self::$f[$i])->value('id');
    }

    private static function anio(): int
    {
        return (int) self::$f[0];
    }

    public function test_01_una_sola_lista_y_un_solo_numero(): void
    {
        $reps = array_map($this->rep(...), [0, 1, 2, 3]);
        foreach ([self::A, self::B] as $pid) {
            $this->ok($pid, '/turnos-extra/apuntarme', ['turnos' => $reps]);
        }
        // Su preferido es el último, del segundo mes.
        $this->ok(self::A, '/turnos-extra/mi-orden', ['orden' => array_combine($reps, ['2', '3', '4', '1']), 'quiere' => '2']);
        $this->ok(self::B, '/turnos-extra/mi-orden', ['orden' => array_combine($reps, ['1', '2', '3', '4']), 'quiere' => 'todos']);
        $html = (string) $this->puedeVer(self::A, '/turnos-extra')->getContent();
        $this->assertSame(1, substr_count($html, '¿Con cuántos te conformas?'));
        preg_match_all('/id="te-orden-(\d+)"/', $html, $m);
        $this->assertSame([$reps[3], $reps[0], $reps[1], $reps[2]], array_map('intval', $m[1]));
        $this->assertSame(2, DB::table(RepartoExtraService::MAXIMOS)->count(), 'Una fila por agente');
    }

    public function test_02_lo_que_le_toca_cuenta_para_el_numero_y_se_puede_deshacer(): void
    {
        foreach ([0, 1, 2, 3] as $i) {
            $this->terminarPlazo('local-'.$this->rep($i));
        }
        $periodo = $this->periodoDe($this->rep(0));
        $this->ok(1, '/turnos-extra/reparto', ['anio' => self::anio(), 'periodo' => $periodo, 'vacante_id' => $this->rep(3), 'policia_id' => self::A]);
        $a = collect(app(RepartoExtraService::class)->estado(self::anio())['agentes'])->first(fn ($x) => (int) $x['policia']->id === self::A);
        $this->assertSame([2, 1, false], [$a['quiere'], $a['tiene'], $a['completo']]);
        // Los que le quedan se numeran 1, 2, 3, sin el hueco del que ya le han dado, igual en su lista que en el reparto.
        preg_match_all('/js-num" aria-hidden="true">([^<]*)</', (string) $this->puedeVer(self::A, '/turnos-extra')->getContent(), $m);
        $this->assertSame(['1', '2', '3'], $m[1]);
        $this->assertSame([1, 2, 3], array_column($a['opciones'], 'orden'));
        $plaza = $this->rep(3);
        // «Deshacer» vuelve al mismo reparto.
        $this->como(1)->post("/turnos-extra/local-{$plaza}/desasignar", ['deshacer' => 1, 'vacante_id' => $plaza, '_fecha' => self::$f[3], '_turno' => 'dia', 'volver_anio' => self::anio(), 'volver_periodo' => $periodo])
            ->assertRedirect(route('turnos-extra.reparto', ['anio' => self::anio(), 'periodo' => $periodo]));
        $this->assertNull(DB::table(TurnoExtraService::TABLA)->where('id', $plaza)->value('policia_asignado_id'));
    }

    public function test_03_se_reparten_juntos_los_de_los_dos_meses(): void
    {
        $this->app->forgetScopedInstances();
        $p = app(PropuestaRepartoService::class)->calcular(self::anio());
        // A, su preferido; B, el primero; A, el siguiente de su lista; y B, el que queda, porque A ya tiene dos.
        $this->assertSame([self::B, self::A, self::B, self::A], array_map(fn (string $f) => $p['plazas']["{$f}|dia|1"]['agente'], self::$f));
        $this->assertSame(RepartoExtraService::nombreMeses(array_map(fn ($f) => ['fecha' => $f], self::$f)), $p['nombre']);
        $this->assertMatchesRegularExpression('/^\p{L}+ y \p{L}+ \d{4}$/u', $p['nombre']);
        $this->puedeVer(1, '/turnos-extra/reparto')->assertSee('4 turnos de '.$p['nombre'])->assertDontSee('id="te-repartos"', false);
        $this->puedeVer(1, '/turnos-extra/reparto/propuesta?anio='.self::anio())->assertSee('Propuesta de reparto · '.$p['nombre'])->assertSee('Se asignarán 4 turnos');
    }

    public function test_04_los_de_otro_año_van_en_otro_reparto(): void
    {
        $f = (self::anio() + 1).'-01-15';
        DB::table(TurnoExtraService::TABLA)->insert(['fecha' => $f, 'turno' => 'dia', 'creado_por_id' => 1, 'creado_en' => now(), 'inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() - 3 * 3600), 'periodo_id' => $this->periodoDe($this->rep(0)),
            'inscripciones' => json_encode([['policiaId' => self::A, 'estado' => 'inscrito']])]);
        $this->app->forgetScopedInstances();
        $this->assertSame([self::anio() => 4, self::anio() + 1 => 1], array_column(app(RepartoExtraService::class)->repartos(), 'turnos', 'anio'));
        $this->puedeVer(1, '/turnos-extra/reparto')->assertSee('turnos de '.self::anio().' (4)')->assertSee('turnos de '.(self::anio() + 1).' (1)');
        DB::table(TurnoExtraService::TABLA)->where('fecha', $f)->delete();
    }

    public function test_05_al_actualizar_se_conserva_el_numero_que_ya_habia_dicho(): void
    {
        $migracion = require database_path('migrations/2026_12_25_130000_un_solo_numero_en_app_turnos_extra_maximos.php');
        $periodos = require database_path('migrations/2026_12_30_100000_create_app_turnos_extra_periodos_table.php');
        $periodos->down();
        $migracion->down();
        DB::table(RepartoExtraService::MAXIMOS)->delete();
        $mes = fn (int $i) => date('Y-m', strtotime(date('Y-m-01')." {$i} month"));
        foreach ([[self::A, $mes(1), 3, 5], [self::B, $mes(-1), 1, 9], [self::B, $mes(1), 2, 5], [self::B, $mes(2), 4, 1]] as [$pid, $ym, $n, $dias]) {
            DB::table(RepartoExtraService::MAXIMOS)->insert(['policia_id' => $pid, 'mes' => $ym, 'maximo' => $n, 'actualizado_en' => now()->subDays($dias)]);
        }
        $migracion->up();
        $this->assertSame([self::A => 3, self::B => 4], DB::table(RepartoExtraService::MAXIMOS)->orderBy('policia_id')->pluck('maximo', 'policia_id')->map(fn ($n) => (int) $n)->all());

        // Y al separar por plazos, los turnos pendientes entran en el periodo de su día y los números empiezan de cero.
        DB::table(TurnoExtraService::TABLA)->where('fecha', self::$f[3])->update(['inscripcion_hasta' => now()->addDays(9)]);
        $periodos->up();
        $this->assertSame(0, DB::table(RepartoExtraService::MAXIMOS)->count());
        $suyos = array_map(fn (int $i) => $this->periodoDe($this->rep($i)), [0, 1, 2, 3]);
        $this->assertGreaterThan(0, $suyos[0]);
        $this->assertSame([$suyos[0], $suyos[0], $suyos[0]], array_slice($suyos, 0, 3));
        $this->assertNotSame($suyos[0], $suyos[3]);
    }
}
