<?php

namespace Tests\E2E;

use App\Services\TurnoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * Pantalla principal de turnos extra: el agente ve sus tres pasos (apúntate, ordena, reparto), sus próximos turnos y
 * los abiertos; quien gestiona ve la gestión aparte (en su pestaña si además hace turnos), con el resumen en cifras.
 */
class PantallaTurnosExtraTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 4], 'turnosExtra' => ['creadoresIds' => [2]]]);
        $this->app->forgetScopedInstances();
        $porCubrir = collect(app(TurnoExtraService::class)->turnosConPocosAgentes())->where('faltan', '>', 0)->filter(fn ($t) => $t['fecha'] >= $this->dia(10))->take(3)->values();
        $this->ok(1, '/turnos-extra/lote', ['turnos' => $porCubrir->map(fn ($t) => "dot|{$t['fecha']}|{$t['turno']}")->all(), 'inscripcion_hasta' => now()->addDays(3)->format('Y-m-d\TH:i')]);
        // Un turno ya asignado al agente 3: sale en «Tus próximos turnos extra».
        $t = $porCubrir->first();
        DB::table(TurnoExtraService::TABLA)->where('fecha', $t['fecha'])->where('turno', $t['turno'])->limit(1)->update(['policia_asignado_id' => 3]);
    }

    public function test_01_el_agente_ve_sus_pasos_y_no_la_gestion(): void
    {
        $html = $this->puedeVer(3, '/turnos-extra')->getContent();
        foreach (['class="te-que-hacer"', 'Tus próximos turnos extra', 'Turnos a los que te puedes apuntar', 'Tu orden de preferencia', '¿Cómo se reparten los turnos extra?', 'Todos los turnos convocados'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        foreach (['class="te-pestanas"', 'te-panel-gestion', 'te-resumen', 'id="card-por-cubrir"', 'btn-gestion', 'id="te-agente"'] as $texto) {
            $this->assertStringNotContainsString($texto, $html, "El agente no debía ver «{$texto}»");
        }
    }

    public function test_02_quien_gestiona_y_hace_turnos_tiene_dos_pestanas(): void
    {
        $html = $this->puedeVer(2, '/turnos-extra')->getContent();
        $this->assertStringContainsString('data-te-pestana="agente"', $html);
        $this->assertStringContainsString('data-te-pestana="gestion"', $html);
        $this->assertMatchesRegularExpression('/id="te-panel-agente"[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="te-panel-agente"[^>]*hidden/', $html, 'Empieza en «Mis turnos extra»');
        $this->assertMatchesRegularExpression('/id="te-panel-gestion"[^>]*hidden/', $html);
        $this->assertStringContainsString('class="te-resumen"', $html);
        $this->assertSame(1, substr_count($html, 'Todos los turnos convocados'), 'La lista de todos va solo en «Gestión»');

        // Con filtros (o desde el aviso de dotación) se abre en «Gestión».
        $filtrado = $this->puedeVer(2, '/turnos-extra?estado=abierto')->getContent();
        $this->assertMatchesRegularExpression('/id="te-panel-agente"[^>]*hidden/', $filtrado);
        $this->assertDoesNotMatchRegularExpression('/id="te-panel-gestion"[^>]*hidden/', $filtrado);
    }

    public function test_03_el_administrador_solo_ve_la_gestion(): void
    {
        $html = $this->puedeVer(1, '/turnos-extra')->getContent();
        $this->assertStringNotContainsString('class="te-pestanas"', $html);
        $this->assertStringNotContainsString('te-que-hacer', $html);
        $this->assertMatchesRegularExpression('/<span class="te-resumen-num">2<\/span>\s*<span class="te-resumen-texto">convocado\(s\) sin asignar/u', $html);
        $this->assertStringContainsString('Publicar un turno extra a mano', $html);
    }

    public function test_04_texto_para_whatsapp_con_lo_que_deja_el_filtro(): void
    {
        $asignado = DB::table(TurnoExtraService::TABLA)->where('policia_asignado_id', 3)->first();
        $fecha = substr((string) $asignado->fecha, 0, 10);
        $html = $this->puedeVer(1, '/turnos-extra?desde='.$fecha.'&hasta='.$fecha)->getContent();
        $this->assertStringContainsString('Generar texto para WhatsApp', $html);
        preg_match('#<textarea[^>]*id="te-whatsapp-texto"[^>]*>(.*?)</textarea>#s', $html, $m);
        $texto = html_entity_decode($m[1] ?? '');
        $this->assertMatchesRegularExpression('/\*TURNOS EXTRA (ABIERTOS|ASIGNADOS) · /u', $texto);
        $this->assertStringContainsString(date('d/m', strtotime($fecha)), $texto);
        $this->assertStringContainsString('Nº 102', $texto, 'Dice quién cubre el turno');
        $this->assertSame(1, substr_count($texto, '▪️'), 'Una línea por turno del filtro');

        // El agente no lo tiene.
        $this->assertStringNotContainsString('Generar texto para WhatsApp', $this->puedeVer(3, '/turnos-extra?desde='.$fecha.'&hasta='.$fecha)->getContent());
    }
}
