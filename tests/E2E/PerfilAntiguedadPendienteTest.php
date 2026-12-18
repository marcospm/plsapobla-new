<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Igual que con el email: quien no ha puesto su fecha de antigüedad ve el aviso en la cabecera, en Inicio
 * y, dentro de Mi perfil, qué le falta. Al guardarla, los avisos desaparecen.
 */
class PerfilAntiguedadPendienteTest extends E2ETestCase
{
    protected function preparar(): void
    {
        DB::table('policias')->update(['email' => 'agente@ejemplo.com', 'fecha_antiguedad' => null]);
        DB::table('policias')->where('id', 4)->update(['fecha_antiguedad' => '2012-05-01']);
    }

    public function test_sin_antiguedad_avisan_la_cabecera_inicio_y_mi_perfil(): void
    {
        $html = $this->puedeVer(3, '/cuadrante')->getContent();
        $this->assertStringContainsString('data-perfil-pendiente="1"', $html);
        $this->assertStringContainsString('Mi perfil: falta antigüedad', $html);

        $this->puedeVer(3, '/inicio')->assertSee('aria-label="Mi perfil: 1 pendiente(s)"', false);
        $this->puedeVer(3, '/perfil')
            ->assertSee('Te falta completar tu perfil')
            ->assertSee('Antigüedad')
            ->assertSee('href="#perfil-antiguedad"', false)
            ->assertSee('perfil-falta-etiqueta', false);
    }

    public function test_con_antiguedad_no_hay_aviso(): void
    {
        $this->puedeVer(4, '/inicio')->assertSee('data-perfil-pendiente="0"', false)->assertDontSee('nav-perfil-badge', false);
        $this->puedeVer(4, '/perfil')->assertDontSee('Te falta completar tu perfil');
    }

    public function test_sin_email_ni_antiguedad_cuenta_las_dos(): void
    {
        DB::table('policias')->where('id', 6)->update(['email' => null]);
        $this->puedeVer(6, '/cuadrante')->assertSee('data-perfil-pendiente="2"', false)->assertSee('Mi perfil: falta email, antigüedad');
    }

    public function test_al_guardar_la_antiguedad_desaparece_el_aviso(): void
    {
        $this->ok(7, '/perfil/antiguedad', ['fecha_antiguedad' => '2015-03-01']);
        $this->puedeVer(7, '/inicio')->assertSee('data-perfil-pendiente="0"', false)->assertDontSee('nav-perfil-badge', false);
        $this->puedeVer(7, '/perfil')->assertDontSee('Te falta completar tu perfil');
    }
}
