<?php

namespace Tests\E2E;

use App\Services\PropuestaRepartoService;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * «Proponer reparto»: rellena el mes con las mismas reglas que la lista, se puede cambiar con motivo y solo asigna al
 * confirmar. Y el agente ve en su lista en qué puesto va por horas y antigüedad.
 */
class PropuestaRepartoTest extends E2ETestCase
{
    /** A es más antiguo que B; los dos a cero horas. */
    private const A = 3;

    private const B = 4;

    /** @var list<string> */
    private static array $f = [];

    private static string $mes = '';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        DB::table('policias')->where('id', self::A)->update(['fecha_antiguedad' => '2005-01-01']);
        DB::table('policias')->where('id', self::B)->update(['fecha_antiguedad' => '2015-01-01']);
        self::$mes = date('Y-m', strtotime(substr($this->dia(40), 0, 7).'-01 +1 month'));
        $desde = self::$mes.'-01';
        for ($i = 0; $i < 4; $i++) {
            self::$f[] = $f = $this->diaLibreHolgado(self::A, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        }
        $this->assertSame(self::$mes, substr(self::$f[3], 0, 7));
        // Los dos prefieren el segundo turno; B solo quiere uno.
        foreach ([self::A => [2, 1, 3, 4], self::B => [2, 1, 3, 4]] as $pid => $orden) {
            foreach ($orden as $i => $n) {
                DB::table(RepartoExtraService::PREFERENCIAS)->insert(['policia_id' => $pid, 'fecha' => self::$f[$i], 'turno' => 'dia', 'orden' => $n]);
            }
        }
    }

    private function rep(int $i): int
    {
        return (int) DB::table(TurnoExtraService::TABLA)->where('fecha', self::$f[$i])->value('id');
    }

    private static function k(int $i): string
    {
        return self::$f[$i].'|dia|1';
    }

    /** @return array<string, mixed> */
    private function propuesta(array $cambios = []): array
    {
        $this->app->forgetScopedInstances();

        return app(PropuestaRepartoService::class)->calcular((int) self::$mes, $cambios);
    }

    /** @return list<?int> agente de cada uno de los cuatro turnos */
    private static function agentes(array $p): array
    {
        return array_map(fn (int $i) => $p['plazas'][self::k($i)]['agente'], [0, 1, 2, 3]);
    }

    /** @return list<?int> */
    private function asignados(): array
    {
        return array_map(fn (string $f) => ($v = DB::table(TurnoExtraService::TABLA)->where('fecha', $f)->value('policia_asignado_id')) ? (int) $v : null, self::$f);
    }

    /** @return array<string, mixed> lo que envía el formulario */
    private function envioPropuesta(array $cambios = [], array $motivos = [], array $mas = []): array
    {
        $p = $this->propuesta($cambios);

        return $mas + ['anio' => (int) self::$mes, 'hacer' => 'confirmar', 'huella' => $p['huella'], 'agente' => array_map(fn ($x) => $x['agente'] ?? '', $p['plazas']),
            'propuesto' => array_map(fn ($x) => $x['agente'] ?? '', $p['plazas']), 'fija' => array_map(fn () => '1', $cambios), 'motivos' => $motivos];
    }

    public function test_01_el_agente_ve_en_que_puesto_va(): void
    {
        $texto = fn (int $pid) => preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $this->puedeVer($pid, '/turnos-extra')->getContent())));
        $this->ok(self::B, '/turnos-extra/local-'.$this->rep(0).'/apuntarse');
        $this->assertStringContainsString('De momento eres el único apuntado.', $texto(self::B));
        $this->assertStringContainsString('Si te apuntas, irías el 1.º de 2 por horas y antigüedad.', $texto(self::A));
        $this->ok(self::A, '/turnos-extra/local-'.$this->rep(0).'/apuntarse');
        $this->assertStringContainsString('Por horas y antigüedad vas el 1.º de 2.', $texto(self::A));
        $this->assertStringContainsString('Por horas y antigüedad vas el 2.º de 2.', $texto(self::B));
    }

    public function test_02_propone_lo_mismo_que_la_lista_y_no_asigna_nada(): void
    {
        DB::table(TurnoExtraService::TABLA)->update(['inscripciones' => json_encode(array_map(fn ($p) => ['policiaId' => $p, 'estado' => 'inscrito'], [self::A, self::B]))]);
        foreach ([0, 1, 2, 3] as $i) {
            $this->terminarPlazo('local-'.$this->rep($i));
        }
        DB::table(RepartoExtraService::MAXIMOS)->insert(['policia_id' => self::B, 'periodo_id' => $this->periodoDe($this->rep(0)), 'maximo' => 1, 'actualizado_en' => now()->subHour()]);
        // A (más antiguo) su 1.ª; B, el siguiente que prefiere y ya no quiere más; el resto, A.
        $p = $this->propuesta();
        $this->assertSame([self::B, self::A, self::A, self::A], self::agentes($p));
        $this->assertStringContainsString('y tiene más antigüedad · su 1.ª opción', $p['plazas'][self::k(1)]['porque']);
        $this->assertStringContainsString('Es quien menos horas tiene (0 h) · su 2.ª opción', $p['plazas'][self::k(0)]['porque']);

        $url = '/turnos-extra/reparto/propuesta?anio='.(int) self::$mes;
        $this->puedeVer(1, '/turnos-extra/reparto?anio='.(int) self::$mes)->assertSee('Proponer reparto')->assertSee('no asigna nada ni avisa a nadie')->assertSee('Por qué va el 1.º:')->assertSee('Empata a 0 h con')
            ->assertSee('Por qué va el 2.º:')->assertSee('por antigüedad')->assertSee('Sus turnos salen por su orden de preferencia');
        $this->puedeVer(1, $url)->assertSee('Confirmar reparto')->assertSee('Volver al reparto normal')->assertSee('Se asignarán 4 turnos')->assertDontSee('Deshacer mis cambios');
        $this->assertSame([null, null, null, null], $this->asignados());
        // Un agente no puede verla ni confirmarla.
        $this->como(self::A)->get($url)->assertRedirect(route('turnos-extra.index'));
        $this->como(self::A)->post('/turnos-extra/reparto/propuesta', $this->envioPropuesta())->assertRedirect(route('turnos-extra.index'));
        $this->assertSame([null, null, null, null], $this->asignados());
    }

    public function test_03_un_cambio_se_queda_fijo_y_el_resto_se_recalcula(): void
    {
        // El preferido, para B: ya tiene el que quería y A se queda los demás. El último, sin asignar.
        $cambios = [self::k(1) => self::B, self::k(3) => 0];
        $this->assertSame([self::A, self::B, self::A, null], self::agentes($this->propuesta($cambios)));
        $html = $this->como(1)->post('/turnos-extra/reparto/propuesta', ['agente' => [self::k(1) => (string) self::B, self::k(3) => ''], 'hacer' => 'recalcular'] + $this->envioPropuesta())->assertOk();
        // No puede pasar por la sesión: va en una cookie y, con muchos turnos, el navegador la descarta.
        $html->assertSessionMissing('_old_input');
        $html->assertSee('Deshacer mis cambios')->assertSee('Motivo del cambio')->assertSee('Se asignarán 3 turnos · 2 cambios tuyos')->assertSee('La has dejado sin asignar');
        $this->assertSame([null, null, null, null], $this->asignados());

        // Sin motivo, o si algo ha cambiado mientras tanto, no se asigna nada.
        $this->como(1)->post('/turnos-extra/reparto/propuesta', $this->envioPropuesta($cambios))->assertStatus(422)->assertSee('Explica el motivo de cada cambio')->assertSee('2 cambios tuyos');
        $this->como(1)->post('/turnos-extra/reparto/propuesta', $this->envioPropuesta($cambios, [self::k(1) => 'Conoce el dispositivo'], ['huella' => 'otra']))
            ->assertStatus(422)->assertSee('La propuesta ha cambiado mientras la revisabas')->assertSee('value="Conoce el dispositivo"', false)->assertSessionMissing('_old_input');
        $this->assertSame([null, null, null, null], $this->asignados());

        $this->ok(1, '/turnos-extra/reparto/propuesta', $this->envioPropuesta($cambios, [self::k(1) => 'Conoce el dispositivo']));
        $this->assertSame([self::A, self::B, self::A, null], $this->asignados());
        // Solo el cambiado queda fuera de orden, con su motivo; los demás siguen las reglas.
        $fuera = collect(self::$f)->map(fn ($f) => TurnoExtraService::fueraDeOrden(DB::table(TurnoExtraService::TABLA)->where('fecha', $f)->first())['motivo'] ?? null)->all();
        $this->assertSame([null, 'Conoce el dispositivo', null, null], $fuera);
        $this->assertSame(2, DB::table('app_notificaciones')->where('user_id', self::A)->where('message', 'like', 'Te han asignado un turno extra%')->count());
    }

    public function test_04_con_unos_ya_asignados_propone_solo_los_que_quedan_y_se_confirma_sin_cambios(): void
    {
        $p = $this->propuesta();
        $this->assertSame([self::k(3)], array_keys($p['plazas']));
        $this->ok(1, '/turnos-extra/reparto/propuesta', $this->envioPropuesta());
        $this->assertSame([self::A, self::B, self::A, self::A], $this->asignados());
        $this->como(1)->get('/turnos-extra/reparto/propuesta?anio='.(int) self::$mes)->assertRedirect();
    }
}
