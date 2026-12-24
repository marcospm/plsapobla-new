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
        $grupos = $svc->abiertas(self::$mes);
        $c = $svc->cobertura($grupos);

        return $grupos->mapWithKeys(fn ($g, $k) => [$g['turno'] === 'dia' ? array_search($g['fecha'], self::$f, true) : 'N' => implode('/', $c[$k])])->all();
    }

    private function quiere(int $pid, ?int $n): void
    {
        DB::table(RepartoExtraService::MAXIMOS)->where('policia_id', $pid)->delete();
        if ($n) {
            DB::table(RepartoExtraService::MAXIMOS)->insert(['policia_id' => $pid, 'mes' => self::$mes, 'maximo' => $n, 'actualizado_en' => now()]);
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
        $senal = fn () => (string) str($this->pantalla(1))->after('Campanet')->before('Ver ficha');
        $this->assertStringContainsString('✕ Falta 1 agente', $senal());
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $id, 'policia_id' => 4, 'estado' => 'inscrito', 'inscrito_en' => now()]);
        $this->assertStringContainsString('✓ Gente suficiente', $senal());
    }
}
