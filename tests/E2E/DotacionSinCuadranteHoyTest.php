<?php

namespace Tests\E2E;

use App\Services\PanelInicioService;
use App\Support\Fechas;

/**
 * «Dotación: hoy y próximos días» de Inicio: si hoy aún no hay cuadrante (p. ej. en diciembre, cuando empieza en
 * enero), el panel empieza el primer día que lo tiene en vez de enseñar días vacíos.
 */
class DotacionSinCuadranteHoyTest extends E2ETestCase
{
    public function test_sin_cuadrante_hoy_empieza_el_primer_dia_con_cuadrante_y_con_cuadrante_hoy_empieza_hoy(): void
    {
        $empieza = $this->dia(10);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $empieza, 'hasta' => $this->dia(60), 'fase' => 0]);

        $dias = app(PanelInicioService::class)->dotacion(8);
        $this->assertSame($empieza, $dias[0]['fecha'], 'Debía empezar el primer día con cuadrante');
        $this->assertFalse($dias[0]['esHoy']);
        $this->assertCount(8, $dias);
        $this->assertNotEmpty(array_filter(array_column($dias, 'turnos')), 'Los días que enseña tienen dotación');
        $this->puedeVer(1, '/inicio')->assertSee('Dotación: desde el '.Fechas::corta($empieza))
            ->assertSee('no hay cuadrante: se enseña desde el primer día que lo tiene')
            ->assertDontSee('Dotación: hoy y próximos días');

        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 3]);
        $dias = app(PanelInicioService::class)->dotacion(8);
        $this->assertSame(Fechas::hoy(), $dias[0]['fecha'], 'Con cuadrante hoy, el panel empieza hoy');
        $this->assertTrue($dias[0]['esHoy']);
        $this->puedeVer(1, '/inicio')->assertSee('Dotación: hoy y próximos días')->assertDontSee('id="dotacion-sin-cuadrante"', false);
    }
}
