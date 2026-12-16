<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Los botones de gestión (administrador y mandos) se distinguen de los del agente: van en el recuadro
 * morado «Gestión» (<x-gestion>) o llevan la clase btn-gestion. El agente no ve ese recuadro en lo suyo.
 *
 * Grupo 2 = ids 5, 6, 7 (Nº 104, 105, 106), todos dependen de 2 (Nº 101), que aprueba.
 */
class BotonesGestionTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    /** Trozo del HTML dentro del recuadro de gestión (vacío si no lo hay). */
    private function recuadroGestion(string $html): string
    {
        $ini = strpos($html, 'class="acciones-gestion"');
        if ($ini === false) {
            return '';
        }
        $fin = strpos($html, 'class="actions', $ini);

        return substr($html, $ini, $fin === false ? null : $fin - $ini);
    }

    public function test_01_detalle_de_solicitud_separa_gestion_y_agente(): void
    {
        [$f] = $this->diaTrabajo(5, $this->dia(30));
        $this->ok(5, '/bajas', ['fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe fuerte']);
        $b = DB::table('app_solicitudes_baja')->where('solicitante_id', 5)->orderByDesc('id')->first();
        $this->assertSame('pendiente_aprobacion', $b->estado);

        // El agente: sus botones (editar, eliminar la suya) fuera de cualquier recuadro de gestión.
        $agente = $this->puedeVer(5, "/bajas/{$b->id}")->getContent();
        $this->assertSame('', $this->recuadroGestion($agente));
        $this->assertStringContainsString('Eliminar solicitud', $agente);

        // Quien aprueba: aprobar, rechazar y tocar la de otro van dentro del recuadro «Gestión».
        $mando = $this->recuadroGestion($this->puedeVer(2, "/bajas/{$b->id}")->getContent());
        $this->assertStringContainsString('Gestión · administrador y mandos', $mando);
        foreach (['Aprobar y aplicar', 'Rechazar', 'Eliminar solicitud'] as $boton) {
            $this->assertStringContainsString($boton, $mando, "«{$boton}» debía ir en el recuadro de gestión");
        }
    }

    public function test_02_cabeceras_marcan_los_botones_de_gestion(): void
    {
        $this->puedeVer(1, '/prolongacion')->assertSee('class="btn btn-gestion"', false);
        $this->puedeVer(5, '/prolongacion')->assertDontSee('btn-gestion', false);
        $this->puedeVer(1, '/turnos-extra')->assertSee('class="btn btn-gestion"', false)->assertSee('etiqueta-gestion', false);
        $this->puedeVer(5, '/turnos-extra')->assertDontSee('btn-gestion', false);
        $this->puedeVer(1, '/bajas/nueva')->assertSee('etiqueta-gestion', false);
        $this->puedeVer(5, '/bajas/nueva')->assertDontSee('etiqueta-gestion', false);
    }
}
