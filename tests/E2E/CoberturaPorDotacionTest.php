<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\TurnoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * Un turno que estaba por debajo del mínimo por bajas se publica desde «Turnos por cubrir» como turno de dotación
 * («Cubrir baja (Nº …)»). Esa plaza ya cubre a los de baja: cuando se asigna y el turno vuelve a tener a su gente,
 * no debe volver a salir por cubrir pidiendo «Crear a mano».
 *
 * Grupo 2 = ids 5, 6, 7 (Nº 104, 105, 106) en el mismo turno.
 */
class CoberturaPorDotacionTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    /** @return array<string, array> filas de «Turnos por cubrir» por 'fecha|turno' */
    private function porCubrir(): array
    {
        $this->app->forgetScopedInstances();

        return collect(app(TurnoExtraService::class)->turnosPorCubrir())->keyBy(fn ($f) => $f['fecha'].'|'.$f['turno'])->all();
    }

    public function test_con_1_de_3_pide_2_plazas_aunque_falten_mas_de_tres_meses(): void
    {
        [$f, $t] = $this->diaTrabajo(5, $this->dia(100));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 5, 'fecha' => $f, 'modo' => 'vacaciones']);
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 6, 'fecha' => $f, 'modo' => 'vacaciones']);

        $fila = $this->porCubrir()["{$f}|{$t}"] ?? null;
        $this->assertNotNull($fila, 'Todo turno bajo mínimo sale, aunque sea dentro de más de tres meses');
        $this->assertTrue($fila['bajo']);
        $this->assertSame(1, $fila['disponibles']);
        $this->assertSame(2, $fila['pendientes'], '1 de 3: faltan 2 plazas');
        $this->assertCount(2, $fila['ausentes']);

        // En Gestión, el recuento para cuadrar: los que faltan cuentan como plazas por publicar, y por qué faltan.
        $html = html_entity_decode(strip_tags($this->como(1)->get('/turnos-extra')->assertOk()->getContent()));
        $this->assertMatchesRegularExpression('/policías faltan en turnos bajo mínimo\s+\d+ plazas por publicar · \d+ convocadas sin asignar/u', $html);
        $this->assertMatchesRegularExpression('/Faltan por: [^\n]*vacaciones \d+/u', $html);
        // En Inicio, el mismo recuento (sin sumarse al número del botón de turnos extra).
        $inicio = html_entity_decode(strip_tags($this->como(1)->get('/inicio')->assertOk()->getContent()));
        $this->assertMatchesRegularExpression('/policías faltan en turnos bajo mínimo →\s+\d+ plazas por publicar · \d+ convocadas sin asignar\s*Faltan por: [^\n]*vacaciones \d+/u', $inicio);
        // La línea de cada mes lleva también las plazas.
        $this->assertMatchesRegularExpression('/\d+ por publicar \(\d+ plazas?\)/u', $html);
        // «Ver por agente» también filtra «Turnos por cubrir» a los turnos en que falta él.
        $num = (string) DB::table('policias')->where('id', 5)->value('numero_interno');
        $this->como(1)->get('/turnos-extra?agente=5')->assertOk()->assertSee("Solo los turnos en que falta Nº {$num}", false)
            ->assertSee('value="tur|'.$f.'|'.$t.'"', false);

        // Publicadas, ya no queda nada por publicar.
        $this->ok(1, '/turnos-extra/lote', ['turnos' => ["tur|{$f}|{$t}"], 'inscripcion_hasta' => $this->dia(20).'T10:00']);
        $this->assertSame(2, DB::table('app_vacantes')->where('fecha', $f)->where('turno', $t)->count(), 'Una fila por plaza');
        $this->assertSame(0, $this->porCubrir()["{$f}|{$t}"]['pendientes']);
    }

    public function test_la_plaza_de_dotacion_publicada_por_bajas_las_cubre_al_asignarse(): void
    {
        [$f, $t] = $this->diaTrabajo(5, $this->dia(30));
        $this->ok(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja médica']);
        $this->ok(1, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja médica']);

        // Bajo mínimo: se publica como turno de dotación, con quién falta en el motivo.
        $fila = $this->porCubrir()["{$f}|{$t}"] ?? null;
        $this->assertNotNull($fila);
        $this->assertTrue($fila['bajo']);
        $this->ok(1, '/turnos-extra/lote', ['turnos' => ["tur|{$f}|{$t}"], 'inscripcion_hasta' => $this->dia(20).'T10:00']);
        $plazas = DB::table('app_vacantes')->where('fecha', $f)->get();
        $this->assertGreaterThan(0, $plazas->count());
        $this->assertStringStartsWith('Cubrir baja (', (string) $plazas->first()->motivo);

        // Sin asignar: sale como convocado, nada por publicar.
        $fila = $this->porCubrir()["{$f}|{$t}"];
        $this->assertSame(0, $fila['pendientes']);

        // Se asignan las plazas (como en el reparto) y el turno vuelve a tener a su gente: ya no hay nada por cubrir.
        $admin = Policia::find(1);
        foreach ($plazas as $i => $v) {
            app(TurnoExtraService::class)->asignar($admin, (int) $v->id, [3, 4][$i] ?? 2, true, true);
        }
        $this->assertArrayNotHasKey("{$f}|{$t}", $this->porCubrir(), 'Ya cubierto por la plaza de dotación: no debe pedir «Crear a mano»');

        // Tampoco se puede publicar otra vez la cobertura de quien ya está cubierto.
        $this->assertStringContainsString('ya está publicado', $this->rechazado(1, '/turnos-extra/lote', ['turnos' => ["aus|baja|{$f}|{$t}|5"], 'inscripcion_hasta' => $this->dia(20).'T10:00']));
    }
}
