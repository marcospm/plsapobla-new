<?php

namespace Tests\E2E;

use App\Services\HojaServicioService;
use App\Support\CuadranteRepository;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Quien está de policía tutor no sale de servicio en las hojas. Al quitarle el rol se conserva lo que ya ha hecho. Un agente
 * desactivado deja de salir desde hoy, con lo anterior a la vista.
 */
class TutorYDesactivadosTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-60), 'hasta' => $this->dia(60), 'fase' => 0]);
    }

    private function periodo(string $desde, string $hasta): int
    {
        return DB::table('app_policia_tutor')->insertGetId(['policia_id' => self::AGENTE, 'fecha_inicio' => $desde, 'fecha_fin' => $hasta, 'hora_inicio' => '08:00', 'hora_fin' => '15:00', 'creado_en' => now(), 'actualizado_en' => now()]);
    }

    /** @return list<int> */
    private function deServicio(string $fecha, string $turno): array
    {
        return app(HojaServicioService::class)->deTurno($fecha, $turno)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /** @return list<int> agentes con ese día en la pantalla de planificar */
    private function planificados(string $fecha, string $turno): array
    {
        foreach (app(HojaServicioService::class)->turnosEntre($fecha, $fecha) as $t) {
            $t = (array) $t;
            if (($t['turno'] ?? null) === $turno) {
                return collect($t['agentes'])->map(fn ($a) => (int) (is_object($a) ? $a->id : ($a['id'] ?? 0)))->all();
            }
        }

        return [];
    }

    public function test_quien_esta_de_policia_tutor_no_sale_de_servicio_en_las_hojas(): void
    {
        [$f, $turno] = $this->diaTrabajo(self::AGENTE, $this->dia(5));
        $this->assertContains(self::AGENTE, $this->deServicio($f, $turno));
        $otros = array_values(array_diff($this->deServicio($f, $turno), [self::AGENTE]));

        $id = $this->periodo($f, $f);
        $this->assertSame($otros, $this->deServicio($f, $turno), 'Solo sale él; los demás siguen');
        $this->assertNotContains(self::AGENTE, $this->planificados($f, $turno));
        $this->puedeVer(1, '/hojas-servicio/planificar?desde='.$f.'&hasta='.$f);

        // El turno extra que tenga asignado ese día sí lo hace.
        DB::table('app_vacantes')->insert(['id' => 990001, 'fecha' => $f, 'turno' => $turno, 'motivo' => 'Refuerzo', 'policia_asignado_id' => self::AGENTE, 'creado_en' => now()]);
        $this->assertContains(self::AGENTE, $this->deServicio($f, $turno));
        DB::table('app_vacantes')->where('id', 990001)->delete();
        DB::table('app_policia_tutor')->where('id', $id)->delete();
    }

    public function test_al_quitarle_el_rol_se_conserva_lo_hecho_y_se_quita_lo_que_falta(): void
    {
        $this->rolTutor(self::AGENTE);
        $pasado = $this->periodo($this->dia(-30), $this->dia(-20));
        $enCurso = $this->periodo($this->dia(-2), $this->dia(4));
        $futuro = $this->periodo($this->dia(10), $this->dia(12));

        $html = (string) $this->puedeVer(1, '/policias/'.self::AGENTE)->getContent();
        $this->assertStringContainsString('var porHacer = 2;', $html, 'Se pregunta antes de guardar, con cuántos son');
        $datos = $this->formulario($html, '/policias/'.self::AGENTE);
        $this->ok(1, '/policias/'.self::AGENTE, $datos);
        $this->assertSame(3, DB::table('app_policia_tutor')->where('policia_id', self::AGENTE)->count(), 'Guardar sin tocar el rol no quita nada');

        $datos['roles'] = array_values(array_diff((array) $datos['roles'], ['ROLE_POLICIA_TUTOR']));
        $this->ok(1, '/policias/'.self::AGENTE, $datos);
        $this->assertStringContainsString('Se han quitado 2 periodos de policía tutor desde mañana', $this->ultimoAviso);
        $fin = DB::table('app_policia_tutor')->where('policia_id', self::AGENTE)->pluck('fecha_fin', 'id')->map(fn ($v) => substr((string) $v, 0, 10))->all();
        $this->assertSame([$pasado => $this->dia(-20), $enCurso => Fechas::hoy()], $fin);
        $this->assertArrayNotHasKey($futuro, $fin);
        DB::table('app_policia_tutor')->delete();
    }

    public function test_un_agente_desactivado_sale_del_cuadrante_desde_hoy_y_conserva_lo_anterior(): void
    {
        [$f, $turno] = $this->diaTrabajo(self::AGENTE, $this->dia(3));
        [$antes, $turnoAntes] = $this->diaTrabajo(self::AGENTE, $this->dia(-40));
        $this->assertLessThan(Fechas::hoy(), $antes);
        $fila = fn (string $dia) => collect(app(CuadranteRepository::class)->diasDelAgente(self::AGENTE, $dia, $dia, Fechas::hoy()))->first();
        $this->assertNotSame('—', $fila($f)['codigo']);

        DB::table('policias')->where('id', self::AGENTE)->update(['activo' => false]);
        $this->assertSame('—', $fila($f)['codigo'], 'Desde hoy no sale');
        $this->assertNotSame('—', $fila($antes)['codigo'], 'Lo que hizo sigue ahí');
        $this->assertNotContains(self::AGENTE, $this->deServicio($f, $turno));
        $this->assertContains(self::AGENTE, $this->deServicio($antes, $turnoAntes));
        $this->assertNotContains(self::AGENTE, $this->planificados($f, $turno));
        $this->puedeVer(1, '/cuadrante?mes='.substr($f, 0, 7));
        $this->puedeVer(1, '/cuadrantes/ajuste?policia=4&fecha='.$f)->assertDontSee('Nº 102 ');

        DB::table('policias')->where('id', self::AGENTE)->update(['activo' => true]);
        $this->assertNotSame('—', $fila($f)['codigo'], 'Al activarlo otra vez vuelve todo');
        $this->assertContains(self::AGENTE, $this->deServicio($f, $turno));
    }

    public function test_no_hay_errores_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
