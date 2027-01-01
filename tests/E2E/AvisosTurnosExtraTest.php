<?php

namespace Tests\E2E;

use App\Services\RepartoExtraService;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Avisos de cada mañana (víspera del plazo, turnos que no han tocado y fin de plazo), y un intercambio no altera los turnos que cuentan. */
class AvisosTurnosExtraTest extends E2ETestCase
{
    private const A = 3;

    private const B = 4;

    /** @var list<string> */
    private static array $fechas = [];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $desde = date('Y-m', strtotime(substr($this->dia(40), 0, 7).'-01 +1 month')).'-01';
        for ($i = 0; $i < 3; $i++) {
            self::$fechas[] = $f = $this->diaLibreHolgado(self::A, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        }
    }

    private function rep(int $i): int
    {
        return (int) DB::table('app_vacantes')->where('fecha', self::$fechas[$i])->value('id');
    }

    /** @return list<string> avisos que deja el recordatorio */
    private function recordar(int $pid): array
    {
        $this->app->forgetScopedInstances();
        $this->artisan('turnos-extra:avisos')->assertSuccessful();

        return DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', '%hasta mañana a las%')->orderBy('created_at')->pluck('message')->all();
    }

    private function plazoEn(int $dias): void
    {
        $limite = now(Fechas::tz())->addDays($dias)->setTime(15, 0)->utc()->format('Y-m-d H:i:s');
        DB::table('app_vacantes')->whereIn('fecha', self::$fechas)->update(['inscripcion_hasta' => $limite]);
    }

    public function test_01_se_avisa_una_vez_la_vispera_solo_a_quien_le_falta_algo(): void
    {
        $mes = substr(self::$fechas[0], 0, 7);
        $this->ok(self::A, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(0), $this->rep(1)]]);
        $this->ok(self::B, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(0), $this->rep(1)]]);
        $this->ok(self::B, '/turnos-extra/mi-orden', ['orden' => [$this->rep(0) => '1', $this->rep(1) => '2'], 'quiere' => 'todos']);

        $this->plazoEn(2);
        $this->assertSame([], $this->recordar(self::A), 'Dos días antes, todavía no');
        $this->plazoEn(1);
        $texto = 'Turnos extra de '.RepartoExtraService::nombreMes($mes).' a los que te puedes apuntar hasta mañana a las 15:00: te falta ordenar 2 turnos y decir con cuántos te conformas.';
        $this->assertSame([$texto], $this->recordar(self::A));
        $this->assertSame([$texto], $this->recordar(self::A), 'Aunque se lance otra vez, no se repite');
        $this->assertSame([], $this->recordar(self::B), 'Ya lo tiene todo contestado');
        $this->assertSame('/turnos-extra#te-periodo-'.$this->periodoDe($this->rep(0)), DB::table('app_notificaciones')->where('message', $texto)->value('hash'));
    }

    public function test_02_el_intercambio_no_cambia_los_turnos_que_cuentan_para_su_numero(): void
    {
        $mes = substr(self::$fechas[0], 0, 7);
        $this->ok(self::A, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(2)]]);
        $this->ok(self::B, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(2)]]);
        foreach ([0, 1] as $i) {
            $this->terminarPlazo('local-'.$this->rep($i));
        }
        $this->ok(1, '/turnos-extra/local-'.$this->rep(0).'/asignar', ['policia_id' => self::A, 'manual' => 1, 'forzar' => 1, 'motivo' => 'Prueba del intercambio']);
        $this->ok(1, '/turnos-extra/local-'.$this->rep(1).'/asignar', ['policia_id' => self::B, 'manual' => 1, 'forzar' => 1, 'motivo' => 'Prueba del intercambio']);
        // El de A es de antes de elegir su número (no cuenta); el de B, de después (cuenta).
        DB::table('app_vacantes')->where('policia_asignado_id', self::A)->update(['asignado_en' => now()->subHours(3)]);
        DB::table('app_vacantes')->where('policia_asignado_id', self::B)->update(['asignado_en' => now()->subHour()]);
        DB::table(RepartoExtraService::MAXIMOS)->delete();
        foreach ([self::A, self::B] as $pid) {
            DB::table(RepartoExtraService::MAXIMOS)->insert(['policia_id' => $pid, 'periodo_id' => $this->periodoDe($this->rep(2)), 'maximo' => 2, 'actualizado_en' => now()->subHours(2)]);
        }
        $cuentan = function () use ($mes): array {
            $this->app->forgetScopedInstances();
            $this->terminarPlazo('local-'.$this->rep(2));

            return collect(app(RepartoExtraService::class)->estado((int) $mes)['agentes'])->mapWithKeys(fn ($a) => [(int) $a['policia']->id => $a['tiene']])->sortKeys()->all();
        };
        $this->assertSame([self::A => 0, self::B => 1], $cuentan());

        $this->ok(1, '/turnos-extra/local-'.$this->rep(0).'/intercambiar', ['vacante_id' => $this->rep(0), 'otra_id' => $this->rep(1)]);
        $this->assertSame(self::B, (int) DB::table('app_vacantes')->where('id', $this->rep(0))->value('policia_asignado_id'));
        $this->assertSame(self::A, (int) DB::table('app_vacantes')->where('id', $this->rep(1))->value('policia_asignado_id'));
        $this->assertSame([self::A => 0, self::B => 1], $cuentan(), 'Tras el intercambio cuentan los mismos');
    }

    public function test_03_se_avisa_a_quien_no_le_ha_tocado_y_a_quien_reparte_al_acabar_el_plazo(): void
    {
        $mes = substr(self::$fechas[0], 0, 7);
        $de = function (int $pid, string $texto): array {
            $this->app->forgetScopedInstances();
            $this->artisan('turnos-extra:avisos')->assertSuccessful();

            return DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', $texto)->pluck('message')->all();
        };
        // Quien reparte: el plazo del tercero acaba de terminar y nadie lo ha repartido.
        $fin = $de(1, 'Ha terminado el plazo de%');
        $this->assertCount(1, $fin);
        $this->assertStringContainsString('1 turno extra de '.RepartoExtraService::nombreMes($mes).' (acabó el ', $fin[0]);
        $this->assertStringEndsWith('). Ya lo puedes repartir.', $fin[0]);
        $this->assertCount(1, $de(1, 'Ha terminado el plazo de%'), 'Una sola vez');
        $this->assertSame([], $de(self::A, 'Ha terminado el plazo de%'));

        // Los dos quieren el tercero y los dos llevan 12 h: le toca al que va delante.
        $estado = app(RepartoExtraService::class)->estado((int) $mes);
        $gana = (int) $estado['siguiente']['policia']->id;
        $pierde = $gana === self::A ? self::B : self::A;
        $this->ok(1, '/turnos-extra/reparto', ['anio' => (int) $mes, 'vacante_id' => $this->rep(2), 'policia_id' => $gana]);
        $dia = Str::before(Fechas::conDia(self::$fechas[2]), ' ').' '.(int) substr(self::$fechas[2], 8).' de '.mb_strtolower(CuadranteMensual::MESES[(int) substr($mes, 5)]);
        $del3 = "No te ha tocado el turno extra del {$dia}, Día.%";
        // Era el último por repartir: se avisa en el momento, sin esperar a la tarea de la mañana.
        $avisos = DB::table('app_notificaciones')->where('user_id', $pierde)->where('message', 'like', $del3)->pluck('message')->all();
        $this->assertCount(1, $avisos);
        $num = DB::table('policias')->where('id', $gana)->value('numero_interno');
        $this->assertStringEndsWith(" Es para el Nº {$num}.", $avisos[0]);
        // El motivo, en la ficha que abre el aviso y en la lista de sus turnos; solo lo ve quien no lo tiene.
        $ficha = '/turnos-extra/local-'.$this->rep(2);
        $this->assertSame($ficha, DB::table('app_notificaciones')->where('user_id', $pierde)->where('message', $avisos[0])->value('hash'));
        $this->puedeVer($pierde, $ficha)->assertSee('No te ha tocado este turno.')->assertSee("Llevabais las mismas horas y el Nº {$num}");
        $this->puedeVer($pierde, '/turnos-extra')->assertSee('Turnos que no te han tocado')->assertSee("Llevabais las mismas horas y el Nº {$num}");
        $this->puedeVer($gana, $ficha)->assertDontSee('No te ha tocado este turno.');
        $this->puedeVer($gana, '/turnos-extra')->assertDontSee('Turnos que no te han tocado');
        $this->assertCount(1, $de($pierde, $del3), 'Una sola vez');
        $this->assertSame([], $de($gana, $del3));
    }

    public function test_04_solo_mandan_las_horas_aunque_ya_tenga_turnos_ese_mes(): void
    {
        // A tiene un turno en el mes (12 h) y B ninguno, pero B lleva más horas de otro mes: le toca a A.
        $mes = substr(self::$fechas[0], 0, 7);
        $this->ok(1, '/turnos-extra/local-'.$this->rep(2).'/desasignar', ['vacante_id' => $this->rep(2), '_fecha' => self::$fechas[2], '_turno' => 'dia']);
        DB::table('app_vacantes')->whereIn('fecha', self::$fechas)->update(['policia_asignado_id' => null, 'asignado_en' => null]);
        DB::table('app_vacantes')->where('id', $this->rep(2))->update(['inscripciones' => json_encode([['policiaId' => self::A, 'estado' => 'inscrito'], ['policiaId' => self::B, 'estado' => 'inscrito']])]);
        DB::table('app_vacantes')->where('id', $this->rep(0))->update(['policia_asignado_id' => self::A, 'asignado_en' => now()->subDays(9)]);
        DB::table(RepartoExtraService::MAXIMOS)->delete();
        $otroMes = date('Y-m-d', strtotime("{$mes}-01 +1 month"));
        foreach (['dia', 'noche'] as $turno) {
            DB::table('app_vacantes')->insert(['fecha' => $otroMes, 'turno' => $turno, 'motivo' => 'Refuerzo', 'policia_asignado_id' => self::B, 'asignado_en' => now()->subDays(9)]);
        }
        $this->app->forgetScopedInstances();
        $estado = app(RepartoExtraService::class)->estado((int) $mes);
        $this->assertSame([12.0, 24.0], [$estado['stats'][self::A]['total'], $estado['stats'][self::B]['total']]);
        $this->assertSame(self::A, (int) $estado['siguiente']['policia']->id);
    }

    public function test_05_a_quien_no_le_toca_se_le_avisa_al_acabar_el_reparto_no_antes(): void
    {
        $anio = (int) substr(self::$fechas[0], 0, 4);
        $desde = date('Y-m-d', strtotime(self::$fechas[2].' +4 days'));
        foreach ([0, 1] as $i) {
            $f = $this->diaLibreHolgado(self::A, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
            $rep = (int) DB::table('app_vacantes')->where('fecha', $f)->value('id');
            $this->ok(self::A, '/turnos-extra/apuntarme', ['turnos' => [$rep]]);
            $this->ok(self::B, '/turnos-extra/apuntarme', ['turnos' => [$rep]]);
            $reps[] = $rep;
        }
        foreach ($reps as $r) {
            $this->terminarPlazo("local-{$r}");
        }
        DB::table(RepartoExtraService::MAXIMOS)->delete();
        $periodo = $this->periodoDe($rep);
        $siguiente = function () use ($anio, $periodo): ?array {
            $this->app->forgetScopedInstances();

            return app(RepartoExtraService::class)->estado($anio, periodo: $periodo)['siguiente'];
        };
        $avisos = fn () => DB::table('app_notificaciones')->where('message', 'like', 'No te ha%tocado%')->count();
        $antes = $avisos();
        $asignados = 0;
        while ($s = $siguiente()) {
            $this->assertSame($antes, $avisos(), 'Mientras quede algo por repartir, no se avisa');
            $this->ok(1, '/turnos-extra/reparto', ['anio' => $anio, 'periodo' => $periodo, 'vacante_id' => $s['g']['rep'], 'policia_id' => $s['policia']->id]);
            $asignados++;
        }
        $this->assertGreaterThanOrEqual(2, $asignados);
        $this->assertGreaterThan($antes, $avisos(), 'Al acabar, en el momento');
        $this->assertLessThanOrEqual($antes + 2, $avisos(), 'Uno por agente, con todos los suyos');
        $total = $avisos();
        DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->where('asignado_en', '>', now()->subMinutes(10))->update(['asignado_en' => now()->subHour()]);
        $this->artisan('turnos-extra:avisos')->assertSuccessful();
        $this->assertSame($total, $avisos(), 'A la mañana siguiente no se repite');
    }
}
