<?php

namespace Tests\E2E;

use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * Ficha de un turno extra: quien reparte ve qué opción es ese turno para cada apuntado, y un aviso si el que va delante
 * por horas prefiere otros y a otro le interesa más. Es solo información. Lo explica la guía de gestión (paso 13).
 */
class PreferenciaEnFichaTest extends E2ETestCase
{
    /** Va delante: mismas horas, más antigüedad. */
    private const DELANTE = 3;

    private const DETRAS = 4;

    /** @var list<string> */
    private static array $f = [];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        DB::table('policias')->where('id', self::DELANTE)->update(['fecha_antiguedad' => '2005-01-01']);
        DB::table('policias')->where('id', self::DETRAS)->update(['fecha_antiguedad' => '2015-01-01']);
        $desde = date('Y-m-01', strtotime(substr($this->dia(40), 0, 7).'-01 +1 month'));
        for ($i = 0; $i < 3; $i++) {
            self::$f[] = $f = $this->diaLibreHolgado(self::DELANTE, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        }
        DB::table('app_vacantes')->update(['inscripciones' => json_encode(array_map(fn ($p) => ['policiaId' => $p, 'estado' => 'inscrito'], [self::DELANTE, self::DETRAS]))]);
        // El de delante quiere el último turno en tercer lugar; el de detrás, en primero.
        $this->ordenar(self::DELANTE, [1, 2, 3]);
        $this->ordenar(self::DETRAS, [2, 3, 1]);
    }

    /** @param  list<?int>  $orden */
    private function ordenar(int $pid, array $orden): void
    {
        foreach ($orden as $i => $n) {
            DB::table(RepartoExtraService::PREFERENCIAS)->updateOrInsert(['policia_id' => $pid, 'fecha' => self::$f[$i], 'turno' => 'dia'], ['orden' => $n]);
        }
    }

    private function id(int $i): int
    {
        return (int) DB::table('app_vacantes')->where('fecha', self::$f[$i])->value('id');
    }

    private function ficha(int $i, int $quien = 1): string
    {
        $html = (string) $this->puedeVer($quien, '/turnos-extra/local-'.$this->id($i))->getContent();

        return preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html)));
    }

    private function num(int $pid): string
    {
        return 'Nº '.DB::table('policias')->where('id', $pid)->value('numero_interno');
    }

    public function test_01_se_ve_que_opcion_es_y_avisa_si_no_coincide_con_las_horas(): void
    {
        $dia = fn (int $i) => date('d/m', strtotime(self::$f[$i])).' Día';
        $aviso = $this->num(self::DELANTE).' va delante en el orden de prioridad, pero este turno es su 3.ª opción. Para '.$this->num(self::DETRAS).' es la 1.ª.';
        $texto = $this->ficha(2);
        $this->assertStringContainsString($aviso, $texto);
        $this->assertStringContainsString('pueden cambiar su orden', $texto);
        $this->assertStringContainsString('Es su 3.ª opción de 3 Prefiere antes: '.$dia(0).', '.$dia(1), $texto);
        $this->assertStringContainsString('Es su 1.ª opción de 3', $texto);
        // En el primero coincide: es la 1.ª del que va delante.
        $this->assertStringNotContainsString('va delante en el orden de prioridad', $this->ficha(0));
    }

    public function test_02_es_informacion_solo_para_quien_reparte(): void
    {
        foreach ([self::DELANTE, 5] as $pid) {
            $texto = $this->ficha(2, $pid);
            $this->assertStringNotContainsString('va delante en el orden de prioridad', $texto);
            $this->assertStringNotContainsString('opción de', $texto);
        }
    }

    public function test_03_sin_ordenar_y_quien_ya_tiene_los_que_queria(): void
    {
        $this->ordenar(self::DELANTE, [null, null, null]);
        $texto = $this->ficha(2);
        $this->assertStringContainsString('pero no ha ordenado este turno. Para '.$this->num(self::DETRAS).' es la 1.ª.', $texto);
        $this->assertStringContainsString('Sin ordenar', $texto);
        $this->ordenar(self::DELANTE, [1, 2, 3]);

        // Si el de detrás ya tiene los que quería, no se propone como mejor opción.
        $mes = substr(self::$f[2], 0, 7);
        DB::table(RepartoExtraService::MAXIMOS)->insert(['policia_id' => self::DETRAS, 'periodo_id' => $this->periodoDe($this->id(2)), 'maximo' => 1]);
        DB::table(TurnoExtraService::TABLA)->insert(['fecha' => $mes.'-28', 'turno' => 'noche', 'policia_asignado_id' => self::DETRAS, 'periodo_id' => $this->periodoDe($this->id(2)), 'asignado_en' => now(), 'creado_por_id' => 1, 'creado_en' => now()]);
        $texto = $this->ficha(2);
        $this->assertStringContainsString('Ya tiene los turnos que quería.', $texto);
        $this->assertStringNotContainsString('va delante en el orden de prioridad', $texto);
        // Con ese turno de antes de elegir el número, sí cuenta.
        DB::table(RepartoExtraService::MAXIMOS)->update(['actualizado_en' => now()->addHour()]);
        $this->assertStringNotContainsString('Ya tiene los turnos que quería.', $this->ficha(2));
        DB::table(RepartoExtraService::MAXIMOS)->delete();
    }

    public function test_04_con_el_plazo_terminado_manda_al_reparto_y_no_cambia_a_quien_le_toca(): void
    {
        foreach ([0, 1, 2] as $i) {
            $this->terminarPlazo('local-'.$this->id($i));
        }
        $this->assertStringContainsString('Mejor repártelo desde la lista', $this->ficha(2));
        $sig = app(RepartoExtraService::class)->estado((int) substr(self::$f[2], 0, 7))['siguiente'];
        $this->assertSame([self::DELANTE, self::$f[0]], [(int) $sig['policia']->id, $sig['g']['fecha']]);
    }
}
