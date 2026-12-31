<?php

namespace Tests\E2E;

use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * «Turnos abiertos»: quien gestiona ve en cada turno si ya hay apuntados suficientes, si puede que no lleguen porque
 * cuentan para otros turnos, o cuántos faltan. La guía de gestión (gestion-turnos-extra.blade.php) lo explica.
 */
class CoberturaTurnosAbiertosTest extends E2ETestCase
{
    /** @var array<string, string> */
    private static array $f = [];

    private static string $mes = '';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        self::$mes = date('Y-m', strtotime(substr($this->dia(40), 0, 7).'-01 +1 month'));
        // A y B, en días separados y libres para 3 y 4 (mismo grupo): A con dos plazas y B con una.
        self::$f['A'] = $this->diaLibreHolgado(3, self::$mes.'-01');
        self::$f['B'] = $this->diaLibreHolgado(3, date('Y-m-d', strtotime(self::$f['A'].' +5 days')));
        foreach (['A' => 2, 'B' => 1] as $k => $plazas) {
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => self::$f[$k], 'turno' => 'dia', 'plazas' => $plazas, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        }
    }

    private function apuntar(string $k, int ...$pids): void
    {
        DB::table('app_vacantes')->where('fecha', self::$f[$k])->where('turno', 'dia')
            ->update(['inscripciones' => json_encode(array_map(fn ($p) => ['policiaId' => $p, 'estado' => 'inscrito'], $pids))]);
    }

    /** @return array<string, string> «A» => «nivel/faltan/noPueden» */
    private function senales(): array
    {
        $this->app->forgetScopedInstances();
        $svc = app(RepartoExtraService::class);
        $grupos = $svc->abiertas();
        $c = $svc->cobertura($grupos);

        return $grupos->mapWithKeys(fn ($g, $k) => [$g['turno'] === 'dia' ? array_search($g['fecha'], self::$f, true) : 'N' => implode('/', $c[$k])])->all();
    }

    private function quiere(int $pid, ?int $n): void
    {
        DB::table(RepartoExtraService::MAXIMOS)->where('policia_id', $pid)->delete();
        if ($n) {
            DB::table(RepartoExtraService::MAXIMOS)->insert(['policia_id' => $pid, 'periodo_id' => DB::table('app_vacantes')->where('fecha', self::$f['A'])->max('periodo_id'), 'maximo' => $n, 'actualizado_en' => now()]);
        }
    }

    /** Vista «2. Turnos abiertos» de la gestión, sin etiquetas. */
    private function pantalla(int $quien): string
    {
        $html = (string) str($this->puedeVer($quien, '/turnos-extra')->getContent())->after('id="card-plazo"')->before('<!-- fin turnos por cubrir -->');

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
    }

    public function test_01_faltan_hasta_que_hay_apuntados_para_todas_las_plazas(): void
    {
        $this->assertSame(['A' => 'falta/2/0', 'B' => 'falta/1/0'], $this->senales());
        $this->assertStringContainsString('✕ Faltan 2 agentes', $this->pantalla(1));
        $this->apuntar('A', 3);
        $this->assertSame(['A' => 'falta/1/0', 'B' => 'falta/1/0'], $this->senales());
        $this->apuntar('A', 3, 4);
        $this->apuntar('B', 3);
        $this->assertSame(['A' => 'ok/0/0', 'B' => 'ok/0/0'], $this->senales(), 'El mismo agente puede hacer los dos');
        $this->assertStringContainsString('2 con gente suficiente.', $this->pantalla(1));
        $this->puedeVer(3, '/turnos-extra')->assertDontSee('Gente suficiente');
    }

    public function test_02_puede_faltar_gente_si_solo_quieren_uno(): void
    {
        $this->quiere(3, 1);
        $this->assertSame(['A' => 'justo/0/0', 'B' => 'justo/0/0'], $this->senales());
        $texto = $this->pantalla(1);
        $this->assertStringContainsString('! Puede faltar gente', $texto);
        $this->assertStringContainsString('2 en los que puede faltar.', $texto);
        // Con otro agente en B ya llegan para los dos, sea cual sea el orden en que se apuntaron.
        $this->apuntar('B', 3, 4);
        $this->assertSame(['A' => 'ok/0/0', 'B' => 'ok/0/0'], $this->senales());
        $this->quiere(3, null);
    }

    public function test_03_dos_turnos_seguidos_no_los_puede_hacer_el_mismo(): void
    {
        $this->apuntar('B', 3);
        $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => self::$f['B'], 'turno' => 'noche', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $noche = DB::table('app_vacantes')->where('fecha', self::$f['B'])->where('turno', 'noche');
        $noche->clone()->update(['inscripciones' => json_encode([['policiaId' => 3, 'estado' => 'inscrito']])]);
        $s = $this->senales();
        $this->assertSame('ok/0/0', $s['A'], 'A no tiene nada que ver');
        $this->assertSame(['justo/0/0', 'justo/0/0'], [$s['B'], $s['N']]);
        $noche->delete();
    }

    public function test_04_no_cuenta_a_quien_ya_no_puede_ni_a_quien_ya_tiene_los_que_queria(): void
    {
        DB::table('app_solicitudes_baja')->insert(['solicitante_id' => 3, 'fecha_inicio' => self::$f['B'], 'fecha_fin' => self::$f['B'], 'estado' => 'pendiente_aprobacion']);
        $this->assertSame('falta/1/1', $this->senales()['B']);
        $this->assertStringContainsString('No se cuenta a 1 apuntado', $this->pantalla(1));
        DB::table('app_solicitudes_baja')->where('solicitante_id', 3)->delete();

        // Se le asigna una plaza de A y solo quería uno: B se queda sin nadie, y en A sigue bastando con el otro.
        $this->quiere(3, 1);
        DB::table(TurnoExtraService::TABLA)->where('id', DB::table('app_vacantes')->where('fecha', self::$f['A'])->min('id'))->update(['policia_asignado_id' => 3, 'asignado_en' => now()->addMinute()]);
        $this->apuntar('A', 4);
        $this->assertSame(['A' => 'ok/0/0', 'B' => 'falta/1/1'], $this->senales());

        // Si ya la tenía antes de elegir el número, no resta: sigue contando para B.
        DB::table(TurnoExtraService::TABLA)->where('policia_asignado_id', 3)->update(['asignado_en' => now()->subDay()]);
        $this->assertSame(['A' => 'ok/0/0', 'B' => 'ok/0/0'], $this->senales());
    }

    public function test_05_tambien_en_otros_municipios(): void
    {
        $f = $this->diaLibreHolgado(4, $this->dia(80));
        $id = (int) DB::table('turnos_municipales')->insertGetId(['municipio' => 'Campanet', 'plazas' => 1, 'fecha_inicio' => $f, 'fecha_fin' => $f,
            'hora_inicio' => '10:00', 'hora_fin' => '12:00', 'detalle' => 'Fira', 'activo' => true, 'inscripcion_hasta' => now()->addDays(2), 'creado_por_id' => 1, 'creado_en' => now()]);
        $senal = fn () => (string) str($this->pantalla(1))->after('En Campanet')->before('Ver y editar');
        $this->assertStringContainsString('✕ Falta 1 agente', $senal());
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $id, 'policia_id' => 4, 'estado' => 'inscrito', 'inscrito_en' => now()]);
        $this->assertStringContainsString('✓ Gente suficiente', $senal());
    }

    /** «Quién puede hacerlo» de un turno, sin etiquetas: [pueden, no pueden]. */
    private function quien(string $ref, int $quien = 1): array
    {
        $html = $this->como($quien)->get("/turnos-extra/{$ref}/quien-puede", ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();

        return explode('No pueden (', trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html)))));
    }

    private function num(int $pid): string
    {
        return 'Nº '.DB::table('policias')->where('id', $pid)->value('numero_interno').' ';
    }

    public function test_06_quien_puede_y_quien_no_con_la_razon(): void
    {
        $this->apuntar('B', 4);
        $f = self::$f['B'];
        $ref = 'local-'.DB::table('app_vacantes')->where('fecha', $f)->where('turno', 'dia')->min('id');
        DB::table('app_solicitudes_baja')->insert(['solicitante_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'estado' => 'pendiente_aprobacion']);
        // Descanso: 3 hace la Tarde de la víspera, y eso sí se puede saltar por urgencia.
        $vispera = date('Y-m-d', strtotime("{$f} -1 day"));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 3, 'fecha' => $vispera, 'modo' => 'noche']);

        [$pueden, $no] = $this->quien($ref);
        $this->assertStringContainsString($this->num(4), $pueden);
        $this->assertStringContainsString('Ya apuntado', $pueden);
        $this->assertStringContainsString('Cerrar lista', $no);
        $de = fn (int $pid) => (string) str($no)->after($this->num($pid))->before(' Nº ');
        $this->assertStringContainsString('baja', $de(5));
        $this->assertStringContainsString('Serían 24 h seguidas con la Tarde (18:00–06:00) del ', $de(3), 'Solo dice con qué turno choca');
        $this->assertStringNotContainsString('por urgencia', $de(3));

        // Lo que dice la lista es lo que hace la app.
        $this->rechazado(1, "/turnos-extra/{$ref}/asignar", ['manual' => 1, 'forzar' => 1, 'policia_id' => 5]);
        $this->rechazado(1, "/turnos-extra/{$ref}/apuntar", ['policia_id' => 3, 'volver' => 'abiertos']);
        DB::table('app_solicitudes_baja')->where('solicitante_id', 5)->delete();

        // «Apuntar» desde la lista vuelve a «Turnos abiertos» con ella abierta.
        $this->apuntar('B');
        $this->como(1)->post("/turnos-extra/{$ref}/apuntar", ['policia_id' => 4, 'volver' => 'abiertos'])
            ->assertRedirect(route('turnos-extra.index').'#card-plazo')->assertSessionHas('te_quien', $ref);
        $this->assertStringContainsString('Ya apuntado', $this->quien($ref)[0]);
        $this->ok(1, "/turnos-extra/{$ref}/asignar", ['manual' => 1, 'forzar' => 1, 'policia_id' => 3]);
        $this->assertStringContainsString('Ya tiene asignado este turno extra', $this->quien($ref)[1]);
    }

    public function test_07_quien_puede_es_solo_para_quien_gestiona(): void
    {
        $ref = 'local-'.DB::table('app_vacantes')->where('fecha', self::$f['A'])->min('id');
        $this->noPuedeVer(3, "/turnos-extra/{$ref}/quien-puede");
        $this->como(1)->get("/turnos-extra/{$ref}/quien-puede")->assertRedirect(route('turnos-extra.show', $ref).'#apuntar-agente');
        $mun = 'mun-'.DB::table('turnos_municipales')->max('id');
        $this->assertStringContainsString($this->num(4), $this->quien($mun)[0]);
    }
}
