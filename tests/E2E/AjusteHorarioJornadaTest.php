<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\TurnoExtraService;
use App\Support\CuadranteMensual;
use App\Support\Jornada;
use Illuminate\Support\Facades\DB;

/**
 * Ajuste manual de un día con horario a medida: una tarde de 14:00 a 18:00 en vez de 18:00–06:00.
 * Se ve en el cuadrante, la jornada y los descansos se comprueban con esas horas (más margen para turnos extra)
 * y «Quitar ajuste» devuelve el horario normal.
 */
class AjusteHorarioJornadaTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    /** Una tarde del agente con el día siguiente libre. */
    private function tardeConLibreDespues(): string
    {
        $tardes = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', self::AGENTE)->where('d.fecha', '>=', $this->dia(20))->where('d.tipo', 'trabajo')->where('d.turno', 'noche')
            ->orderBy('d.fecha')->pluck('d.fecha');
        foreach ($tardes as $f) {
            $f = substr((string) $f, 0, 10);
            if ($this->tiposDia(self::AGENTE, date('Y-m-d', strtotime("{$f} +1 day"))) === ['libre']) {
                return $f;
            }
        }
        $this->fail('El agente no tiene una tarde seguida de un día libre');
    }

    public function test_la_ventanita_del_dia_lleva_directo_a_cambiar_el_horario(): void
    {
        $f = $this->tardeConLibreDespues();
        $this->puedeVer(1, '/cuadrante?mes='.substr($f, 0, 7))->assertSee('id="pc-turno"', false)->assertSee('Cambiar turno u horario')->assertSee("'&accion=turno'", false);

        // Con ?accion=turno sale elegido «Otro horario», con sus horas a la vista: ni Día ni Tarde quedan marcados.
        $html = $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}&accion=turno")->getContent();
        $marcado = fn (string $modo) => preg_match('/<input type="radio" name="modo" value="'.$modo.'"[^>]*checked/', $html) === 1;
        $this->assertSame([false, false, true], array_map($marcado, ['dia', 'noche', 'horario']));
        $this->assertMatchesRegularExpression('/<option value="noche"\s+selected/', $html, 'Cuenta como Tarde, el turno que tiene');
        $this->assertDoesNotMatchRegularExpression('/id="aj-horario"[^>]*hidden/', $html);
        // Sin el parámetro, nada preseleccionado.
        $sin = $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}")->getContent();
        $this->assertMatchesRegularExpression('/id="aj-accion"\s+hidden/', $sin);
        $this->assertDoesNotMatchRegularExpression('/name="modo" value="(dia|noche|horario)"[^>]*checked/', $sin);
    }

    /** Al tocar un día cambiado a mano se dice qué había y qué hay; tras un segundo cambio, «antes» sigue siendo lo primero que hubo. */
    public function test_la_ventanita_de_un_dia_cambiado_a_mano_dice_lo_que_habia_y_lo_que_hay(): void
    {
        $f = $this->tardeConLibreDespues();
        $celda = function (int $quien) use ($f): string {
            $html = $this->puedeVer($quien, '/cuadrante?mes='.substr($f, 0, 7))->getContent();
            $this->assertSame(1, preg_match('/<a [^>]*data-policia="'.self::AGENTE.'"[^>]*data-fecha="'.$f.'"[^>]*>/', $html, $m));

            return $m[0];
        };
        $this->assertStringNotContainsString('data-antes', $celda(1), 'Sin ajuste no cambia nada');

        $ajuste = ['policia_id' => self::AGENTE, 'fecha' => $f, 'motivo' => 'VISPERA'];
        $this->ok(1, '/cuadrantes/ajuste', ['modo' => 'dia'] + $ajuste);
        foreach ([1, self::AGENTE, 5] as $quien) {
            $this->assertStringContainsString('data-antes="Tarde (18:00–06:00)" data-ahora="Día (06:00–18:00)" data-motivo="VISPERA" data-movido=""', $celda($quien));
        }
        $this->ok(1, '/cuadrantes/ajuste', ['modo' => 'libre'] + $ajuste);
        $this->assertMatchesRegularExpression('/data-antes="Tarde \(18:00–06:00\)" data-ahora="[^"]*[Ll]ibre[^"]*" data-motivo="VISPERA"/', $celda(1));

        $this->ok(1, '/cuadrantes/ajuste/quitar', ['policia_id' => self::AGENTE, 'fecha' => $f]);
        $this->assertStringNotContainsString('data-antes', $celda(1));
    }

    public function test_una_tarde_de_14_a_18_se_ve_en_el_cuadrante_y_deja_hacer_un_extra_de_dia_al_dia_siguiente(): void
    {
        $f = $this->tardeConLibreDespues();
        $manana = date('Y-m-d', strtotime("{$f} +1 day"));
        $te = app(TurnoExtraService::class);
        $agente = Policia::find(self::AGENTE);
        $this->assertFalse($te->validar($manana, 'dia', $agente)['ok'], 'Con la tarde normal (hasta las 06:00) no cabe un Día a las 06:00');

        $base = ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'noche', 'horario_medida' => 1, 'motivo' => 'Jornada reducida'];
        // Un agente no puede; ni horas iguales, ni pasarse de 12 h en unos minutos, ni horario en un día libre.
        $this->rechazado(self::AGENTE, '/cuadrantes/ajuste', $base + ['jornada_inicio' => '14:00', 'jornada_fin' => '18:00']);
        $this->rechazado(1, '/cuadrantes/ajuste', $base + ['jornada_inicio' => '14:00', 'jornada_fin' => '14:00']);
        $this->assertStringContainsString('Se pasa de 12 h en 10 min', $this->rechazado(1, '/cuadrantes/ajuste', $base + ['jornada_inicio' => '14:00', 'jornada_fin' => '02:10']));
        $this->rechazado(1, '/cuadrantes/ajuste', ['modo' => 'libre'] + $base + ['jornada_inicio' => '14:00', 'jornada_fin' => '18:00']);
        $this->assertNull(DB::table('app_cuadrante_dias')->where('fecha', $f)->whereNotNull('hora_inicio')->value('id'));

        // La tarde pasa a ser de 14:00 a 18:00.
        $this->ok(1, '/cuadrantes/ajuste', $base + ['jornada_inicio' => '14:00', 'jornada_fin' => '18:00']);
        $this->assertSame(['trabajo:noche'], $this->tiposDia(self::AGENTE, $f), 'Sigue siendo una tarde');
        $this->assertSame(['noche@14:00-18:00'], Jornada::agenda(self::AGENTE, $f));
        $this->assertSame('Tarde (14:00–18:00)', CuadranteMensual::labelTurno('noche@14:00-18:00'));
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'ajuste_noche')->where('objetivo_id', self::AGENTE)->where('resumen', 'like', '%14:00–18:00%')->exists());

        // Con la jornada acortada, el extra de Día del día siguiente ya cabe (12 h de descanso).
        $this->app->forgetScopedInstances();
        $this->assertTrue(app(TurnoExtraService::class)->validar($manana, 'dia', $agente)['ok'], 'Tras una tarde que acaba a las 18:00 cabe un Día a las 06:00');

        // Se ve en el ajuste y en el cuadrante (con la marca de horario a medida).
        $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}")->assertSee('Tarde (14:00–18:00)')->assertSee('name="jornada_inicio"', false);
        $html = $this->puedeVer(1, '/cuadrante?mes='.substr($f, 0, 7))->getContent();
        $this->assertStringContainsString('celda-horario-medida', $html);
        $this->assertStringContainsString('Tarde (14:00–18:00)', $html);

        // Quitar el ajuste devuelve la tarde normal y el extra vuelve a no caber.
        $this->ok(1, '/cuadrantes/ajuste/quitar', ['policia_id' => self::AGENTE, 'fecha' => $f]);
        $this->assertSame(['noche'], Jornada::agenda(self::AGENTE, $f));
        $this->app->forgetScopedInstances();
        $this->assertFalse(app(TurnoExtraService::class)->validar($manana, 'dia', $agente)['ok']);

        // Poner el horario normal del turno no deja marca de horario a medida.
        $this->ok(1, '/cuadrantes/ajuste', $base + ['jornada_inicio' => '18:00', 'jornada_fin' => '06:00']);
        $this->assertSame(['noche'], Jornada::agenda(self::AGENTE, $f));
    }

    public function test_otro_horario_se_guarda_como_el_turno_en_el_que_cuenta(): void
    {
        $f = $this->tardeConLibreDespues();
        $url = '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}&accion=turno";
        $base = ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'horario', 'jornada_inicio' => '10:00', 'jornada_fin' => '16:00'];
        $this->assertStringContainsString('cuenta como Día o como Tarde', $this->rechazado(1, '/cuadrantes/ajuste', $base));
        $this->assertStringContainsString('a qué hora termina', $this->rechazado(1, '/cuadrantes/ajuste', ['jornada_fin' => '', 'horario_turno' => 'dia'] + $base));
        // Si no se puede (horas iguales), vuelve con lo que se había puesto.
        $this->como(1)->from($url)->post('/cuadrantes/ajuste', ['jornada_fin' => '10:00', 'horario_turno' => 'dia'] + $base)->assertSessionHasErrors();
        $html = $this->get($url)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="modo" value="horario"[^>]*checked/', $html);
        $this->assertMatchesRegularExpression('/<option value="dia"\s+selected/', $html);

        $this->ok(1, '/cuadrantes/ajuste', $base + ['horario_turno' => 'dia']);
        $this->assertSame(['dia@10:00-16:00'], Jornada::agenda(self::AGENTE, $f));
        $this->ok(1, '/cuadrantes/ajuste/quitar', ['policia_id' => self::AGENTE, 'fecha' => $f]);
    }

    public function test_sin_cuadrante_este_mes_se_abre_el_primer_mes_que_lo_tiene(): void
    {
        $actual = substr($this->dia(0), 0, 7);
        $siguiente = date('Y-m', strtotime("{$actual}-01 +1 month"));
        $this->assertSame($actual, $this->como(1)->get('/cuadrante')->assertOk()->viewData('vista')['mes'], 'Con cuadrante este mes, se abre este mes');

        // Solo hay cuadrante desde el mes que viene: se abre ese mes, también en «Mi cuadrante» y en la consulta pública.
        DB::table('app_cuadrante_dias')->where('fecha', '<', "{$siguiente}-01")->delete();
        $this->assertSame($siguiente, $this->como(1)->get('/cuadrante')->assertOk()->viewData('vista')['mes']);
        $this->assertSame($siguiente, $this->como(self::AGENTE)->get('/cuadrante?mine=1')->assertOk()->viewData('vista')['mes']);
        // Con «?mes=» se respeta el mes pedido si es de un año con cuadrante (en diciembre, este mes ya no lo es).
        $pedido = substr($actual, 0, 4) === substr($siguiente, 0, 4) ? $actual : $siguiente;
        $this->assertSame($pedido, $this->como(1)->get("/cuadrante?mes={$actual}")->assertOk()->viewData('vista')['mes']);
    }

    public function test_varios_dias_con_el_mismo_horario_a_medida(): void
    {
        $f = $this->tardeConLibreDespues();
        $this->rechazado(1, '/cuadrantes/ajuste/varios', ['policias' => [self::AGENTE], 'desde' => $f, 'hasta' => $f, 'modo' => 'libre', 'jornada_inicio' => '14:00', 'jornada_fin' => '18:00']);
        $this->ok(1, '/cuadrantes/ajuste/varios', ['policias' => [self::AGENTE], 'desde' => $f, 'hasta' => $f, 'modo' => 'noche', 'jornada_inicio' => '15:00', 'jornada_fin' => '23:00']);
        $this->assertSame(['noche@15:00-23:00'], Jornada::agenda(self::AGENTE, $f));
    }
}
