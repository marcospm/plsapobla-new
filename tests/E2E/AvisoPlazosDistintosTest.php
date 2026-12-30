<?php

namespace Tests\E2E;

use App\Services\RepartoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * Turnos extra con plazos distintos: al cerrar uno y al repartirlo, quien gestiona ve qué apuntados prefieren otro que
 * sigue abierto y qué les pasaría. Solo avisa: se puede cerrar y repartir igualmente.
 */
class AvisoPlazosDistintosTest extends E2ETestCase
{
    /** @var list<string> */
    private static array $fechas = [];

    /** @var list<int> */
    private static array $reps = [];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        // 0 y 1: días sueltos. 2: la noche anterior al 3, que no se pueden hacer los dos.
        $desde = $this->dia(40);
        for ($i = 0; $i < 3; $i++) {
            self::$fechas[] = $f = $this->diaLibreHolgado(3, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
        }
        self::$fechas[] = date('Y-m-d', strtotime(self::$fechas[2].' +1 day'));
        foreach (['dia', 'dia', 'noche', 'dia'] as $i => $turno) {
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => self::$fechas[$i], 'turno' => $turno, 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->dia($i === 0 || $i === 2 ? 2 : 9).'T12:00']);
            self::$reps[] = (int) $this->ultimo('app_vacantes')->id;
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table(RepartoExtraService::PREFERENCIAS)->delete();
        DB::table(RepartoExtraService::MAXIMOS)->delete();
        DB::table('app_vacantes')->update(['inscripciones' => '[]']);
    }

    /** @param  array<int, string>  $orden  turno (0-3) => lugar */
    private function apuntar(int $pid, array $orden, string $quiere = 'todos'): void
    {
        $this->ok($pid, '/turnos-extra/apuntarme', ['turnos' => array_map(fn ($i) => self::$reps[$i], array_keys($orden))]);
        $this->ok($pid, '/turnos-extra/mi-orden', ['orden' => collect($orden)->mapWithKeys(fn ($n, $i) => [self::$reps[$i] => $n])->all(), 'quiere' => $quiere]);
    }

    /**
     * @param  list<int>  $turnos
     * @return array{html: string, afecta: bool}
     */
    private function alCerrar(array $turnos): array
    {
        $this->app->forgetScopedInstances();
        $valores = array_map(fn ($i) => 'tur|'.self::$fechas[$i].'|'.($i === 2 ? 'noche' : 'dia'), $turnos);

        return $this->como(1)->get('/turnos-extra/al-cerrar?'.http_build_query(['turnos' => $valores]))->assertOk()->json();
    }

    public function test_dice_quien_prefiere_un_turno_que_sigue_abierto_y_que_le_pasaria(): void
    {
        $this->apuntar(3, [0 => '2', 1 => '1'], '1');
        $r = $this->alCerrar([0]);
        $this->assertTrue($r['afecta']);
        $this->assertStringContainsString('Quedan 3 turnos abiertos', $r['html']);
        $this->assertMatchesRegularExpression('/Se quedarían sin el turno que prefieren.+Nº 102<.+prefiere el.+Su 1\.ª opción.+Si antes le toca otro turno, ya tendrá los que quiere y se quedará sin él\./su', $r['html']);
        $this->assertStringNotContainsString('Podrían perder', $r['html']);
        $this->assertStringContainsString('le afecta a 1 agente:', $r['html']);
        $this->assertStringContainsString('1 se quedaría sin el turno que prefiere.', $r['html']);
        $this->assertStringContainsString('<summary>Ver cómo afecta a los agentes</summary>', $r['html'], 'Quiénes son, solo si se abre');
        $this->assertStringContainsString('Lo más justo es repartirlos a la vez.', $r['html']);

        // Si los quiere todos, no lo pierde seguro, pero baja en el orden.
        $this->ok(3, '/turnos-extra/mi-orden', ['orden' => [self::$reps[0] => '2', self::$reps[1] => '1'], 'quiere' => 'todos']);
        $this->assertStringContainsString('bajará en el orden y se lo puede llevar otro agente.', $this->alCerrar([0])['html']);

        $this->assertStringContainsString('1 podría perder el turno que prefiere.', $this->alCerrar([0])['html']);

        // Cerrando los dos a la vez se comparan juntos: no afecta.
        $this->assertFalse($this->alCerrar([0, 1])['afecta']);
        // Y si el que se cierra es su preferido, tampoco.
        $this->assertFalse($this->alCerrar([1])['afecta']);
        $this->assertStringContainsString('De momento no afecta a nadie', $this->alCerrar([1])['html']);
        // Sin otros abiertos, se pregunta como siempre.
        $this->assertSame(['html' => '', 'afecta' => false], $this->alCerrar([0, 1, 2, 3]));
    }

    public function test_primero_salen_los_que_se_quedarian_sin_su_preferido(): void
    {
        $this->apuntar(3, [0 => '2', 1 => '1']);
        $this->apuntar(4, [0 => '2', 1 => '1'], '1');
        $aviso = $this->alCerrar([0])['html'];
        $this->assertLessThan(strpos($aviso, 'Nº 102<'), strpos($aviso, 'Nº 103<'), 'El 103 ya tendría los que quiere; el 102 solo baja en el orden');
    }

    public function test_avisa_si_no_puede_hacer_los_dos_y_sale_en_la_ficha_y_al_repartir(): void
    {
        $this->apuntar(3, [2 => '2', 3 => '1']);
        $aviso = 'no podrá hacer los dos y se quedará sin él.';
        $this->assertStringContainsString($aviso, $this->alCerrar([2])['html']);
        $ref = 'local-'.self::$reps[2];
        $this->puedeVer(1, "/turnos-extra/{$ref}")->assertSee('Cerrar periodo de inscripción')->assertSee($aviso);

        // El plazo acaba solo: sale al repartir, y no impide asignar.
        $antes = DB::table('app_vacantes')->where('id', self::$reps[2])->value('inscripcion_hasta');
        $this->terminarPlazo($ref);
        $this->puedeVer(1, '/turnos-extra/reparto?anio='.substr(self::$fechas[2], 0, 4))->assertSee('id="te-otros-en-plazo"', false)
            ->assertSee('Se quedarían sin el turno que prefieren')->assertSee($aviso);
        DB::table('app_vacantes')->where('id', self::$reps[2])->update(['inscripcion_hasta' => $antes]);
    }

    public function test_solo_lo_ve_quien_puede_cerrar_el_plazo(): void
    {
        $this->apuntar(3, [2 => '2', 3 => '1']);
        $this->como(3)->get('/turnos-extra/al-cerrar?turnos[]=x')->assertRedirect()->assertSessionHasErrors();
        $this->puedeVer(3, '/turnos-extra/local-'.self::$reps[2])->assertDontSee('se quedará sin él');
        $this->puedeVer(1, '/turnos-extra')->assertSee('al-cerrar')->assertSee('Lo más justo es repartirlos a la vez.');
    }
}
