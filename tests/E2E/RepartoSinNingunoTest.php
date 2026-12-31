<?php

namespace Tests\E2E;

use App\Services\RepartoExtraService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * En «Repartir», aviso de que dando un turno a quien le toca otro apuntado se queda sin ninguno de este reparto cuando podría
 * tener uno. Solo informa: ni cambia a quién le toca ni pide más confirmaciones. Lo explica la guía de gestión.
 */
class RepartoSinNingunoTest extends E2ETestCase
{
    private const A = 2;

    private const B = 3;

    private const C = 4;

    /** @var list<string> */
    private static array $fechas = [];

    /** @var list<int> turnos asignados desde el reparto, que hay que deshacer antes del caso siguiente */
    private static array $asignados = [];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        // A va siempre delante de B, y B de C: empatan a horas y se llevan años de antigüedad.
        foreach ([self::A => 2001, self::B => 2006, self::C => 2011] as $pid => $anio) {
            DB::table('policias')->where('id', $pid)->update(['fecha_antiguedad' => "{$anio}-05-01"]);
        }
        $desde = date('Y-m-d', strtotime(substr($this->dia(40), 0, 7).'-01 +1 month'));
        for ($i = 0; $i < 5; $i++) {
            self::$fechas[] = $f = $this->diaLibreHolgado(self::A, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
        }
    }

    /**
     * Deja por repartir solo esos turnos de una plaza, con quién se ha apuntado a cada uno.
     *
     * @param  array<int, list<int>>  $apuntados  número de turno => agentes
     * @param  list<int>  $enPlazo  los que siguen abiertos
     */
    private function turnos(array $apuntados, array $enPlazo = []): void
    {
        foreach (array_splice(self::$asignados, 0) as $i) {
            $v = DB::table('app_vacantes')->where('fecha', self::$fechas[$i])->first();
            $this->ok(1, "/turnos-extra/local-{$v->id}/desasignar", ['vacante_id' => $v->id, '_fecha' => $v->fecha, '_turno' => $v->turno]);
        }
        DB::table('app_vacantes')->delete();
        DB::table(RepartoExtraService::MAXIMOS)->delete();
        foreach ($apuntados as $i => $pids) {
            DB::table('app_vacantes')->insert(['fecha' => self::$fechas[$i], 'turno' => 'dia', 'creado_por_id' => 1, 'creado_en' => now(),
                'inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() + (in_array($i, $enPlazo, true) ? 86400 : -3600)),
                'inscripciones' => json_encode(array_map(fn ($pid) => ['policiaId' => $pid, 'estado' => 'inscrito', 'inscritoEn' => date(DATE_ATOM, time() - 7200)], $pids))]);
        }
    }

    /** @return array<int, string> número de turno => aviso */
    private function avisos(int $leToca = self::A): array
    {
        $this->app->forgetScopedInstances();
        $svc = app(RepartoExtraService::class);
        $estado = $svc->estado((int) self::$fechas[0]);
        $this->assertSame($leToca, (int) $estado['siguiente']['policia']->id);

        return collect($svc->dejaSinNinguno($estado))->mapWithKeys(fn ($t, $clave) => [array_search(substr($clave, 0, 10), self::$fechas, true) => $t])->all();
    }

    private function num(int $pid): string
    {
        return 'Nº '.DB::table('policias')->where('id', $pid)->value('numero_interno');
    }

    private function turno(int $i): string
    {
        return 'el '.explode(' ', Fechas::conDia(self::$fechas[$i]))[0].' '.date('d/m', strtotime(self::$fechas[$i])).' · Día';
    }

    private function asignar(int $i, int $pid): void
    {
        $this->ok(1, '/turnos-extra/reparto', ['anio' => (int) self::$fechas[0], 'policia_id' => $pid, 'vacante_id' => DB::table('app_vacantes')->where('fecha', self::$fechas[$i])->value('id')]);
        self::$asignados[] = $i;
    }

    public function test_01_avisa_en_el_turno_que_deja_a_otro_sin_nada_y_dice_cual_se_le_puede_dar(): void
    {
        $this->turnos([0 => [self::A, self::B], 1 => [self::A]]);
        $texto = "{$this->num(self::B)} se queda sin ninguno. A {$this->num(self::A)} le puedes dar {$this->turno(1)}.";
        $this->assertSame([0 => $texto], $this->avisos());

        // Solo informa: la confirmación es la de siempre.
        $html = (string) $this->puedeVer(1, '/turnos-extra/reparto?anio='.(int) self::$fechas[0])->assertSee('Ojo si le das este turno')->assertSee($texto)->getContent();
        $this->assertSame(1, substr_count($html, 'Otro agente sin turno'));
        // En la ficha, igual: en el que deja a otro sin nada y no en el otro.
        $ficha = fn (int $i) => $this->puedeVer(1, '/turnos-extra/local-'.DB::table('app_vacantes')->where('fecha', self::$fechas[$i])->value('id'));
        $ficha(0)->assertSee('Otro agente sin turno')->assertSee($texto)->assertDontSee('¿Asignar igualmente a Nº');
        $ficha(1)->assertDontSee('Otro agente sin turno');
        $this->assertStringNotContainsString('Su preferencia', $html);
        $this->assertStringNotContainsString('igualmente', $html);

        // Le da el otro: ahora le toca al segundo y ya no hay nada que avisar.
        $this->asignar(1, self::A);
        $this->assertSame([], $this->avisos(self::B));
    }

    public function test_02_avisa_si_le_vuelve_a_tocar_y_el_otro_no_tiene_ninguno(): void
    {
        $this->turnos([0 => [self::A, self::B], 1 => [self::A]]);
        // B lleva más horas por turnos de antes, que no cuentan como de este reparto.
        foreach ([3, 4] as $i) {
            DB::table('app_vacantes')->insert(['fecha' => self::$fechas[$i], 'turno' => 'dia', 'policia_asignado_id' => self::B, 'asignado_en' => now()->subDays(5), 'creado_por_id' => 1, 'creado_en' => now()->subDays(9)]);
        }
        $this->asignar(1, self::A);
        $this->assertSame([0 => "{$this->num(self::A)} ya tiene un turno de este reparto y {$this->num(self::B)} se queda sin ninguno."], $this->avisos());

        // En su línea sale solo el de este reparto; los de antes de B no.
        $html = (string) $this->puedeVer(1, '/turnos-extra/reparto?anio='.(int) self::$fechas[0])->assertSee('1 asignado en este reparto')->assertSee('sin turnos en este reparto')->getContent();
        $this->assertSame(1, substr_count($html, 'En este reparto ya tiene: '));

        // No obliga a nada: se le puede dar.
        $this->asignar(0, self::A);
    }

    public function test_03_no_avisa_si_no_tiene_arreglo_o_si_al_otro_le_queda_otro_turno(): void
    {
        $this->turnos([0 => [self::A, self::B]]);
        $this->assertSame([], $this->avisos(), 'Uno de los dos se queda sin nada de todas formas');

        $this->turnos([0 => [self::A, self::B], 1 => [self::A], 2 => [self::B]]);
        $this->assertSame([], $this->avisos());

        $this->turnos([0 => [self::A, self::B], 1 => [self::A], 2 => [self::B]], [2]);
        $this->assertSame([0], array_keys($this->avisos()), 'El otro que le queda es de otro plazo: en este reparto se queda sin nada');
    }

    public function test_04_con_tres_agentes_mira_a_todos_a_la_vez(): void
    {
        $this->turnos([0 => [self::A, self::B, self::C], 1 => [self::A, self::B], 2 => [self::A]]);
        $final = " sin ninguno. A {$this->num(self::A)} le puedes dar {$this->turno(2)}.";
        $avisos = $this->avisos();
        $this->assertSame([0, 1], array_keys($avisos));
        $this->assertSame("{$this->num(self::C)} se queda{$final}", $avisos[0]);
        $this->assertSame("{$this->num(self::B)} o {$this->num(self::C)} se queda{$final}", $avisos[1]);

        // Con dos plazas en el primero hay para todos.
        DB::table('app_vacantes')->insert(['fecha' => self::$fechas[0], 'turno' => 'dia', 'creado_por_id' => 1, 'creado_en' => now(), 'inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() - 3600), 'inscripciones' => '[]']);
        $this->assertSame([], $this->avisos());
    }

    public function test_05_la_propuesta_dice_quien_se_queda_sin_turno_y_que_cambio_lo_evita(): void
    {
        $this->turnos([0 => [self::A, self::B], 1 => [self::A]]);
        // B lleva más horas: por horas, los dos van para A.
        foreach ([3, 4] as $i) {
            DB::table('app_vacantes')->insert(['fecha' => self::$fechas[$i], 'turno' => 'dia', 'policia_asignado_id' => self::B, 'asignado_en' => now()->subDays(5), 'creado_por_id' => 1, 'creado_en' => now()->subDays(9)]);
        }
        $anio = (int) self::$fechas[0];
        $this->puedeVer(1, "/turnos-extra/reparto/propuesta?anio={$anio}")->assertSee('1 agente se queda sin turno y se puede evitar')
            ->assertSee("Puedes darle {$this->turno(0)}, que ahora va para {$this->num(self::A)}, que tiene más de uno.");

        // Con ese cambio ya no sale; y si no tiene arreglo, tampoco.
        $clave = self::$fechas[0].'|dia|1';
        $this->como(1)->post('/turnos-extra/reparto/propuesta', ['anio' => $anio, 'hacer' => 'recalcular', 'agente' => [$clave => self::B], 'propuesto' => [$clave => self::A]])
            ->assertOk()->assertDontSee('se puede evitar');
        $this->turnos([0 => [self::A, self::B]]);
        $this->puedeVer(1, "/turnos-extra/reparto/propuesta?anio={$anio}")->assertDontSee('se puede evitar');
    }
}
