<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Quien no ha puesto su email ve un aviso en el botón de Mi perfil de la cabecera, en el de Inicio (sección Mi cuenta)
 * y, dentro de Mi perfil, qué le falta. Al guardar el email, los avisos desaparecen.
 */
class PerfilEmailPendienteTest extends E2ETestCase
{
    protected function preparar(): void
    {
        // Todos con antigüedad: aquí solo se mira el email (la antigüedad, en PerfilAntiguedadPendienteTest).
        DB::table('policias')->update(['email' => null, 'fecha_antiguedad' => '2010-01-01']);
        DB::table('policias')->where('id', 4)->update(['email' => 'agente103@ejemplo.com']);
    }

    public function test_sin_email_la_cabecera_avisa_en_mi_perfil(): void
    {
        $html = $this->puedeVer(3, '/cuadrante')->getContent();

        $this->assertStringContainsString('data-perfil-pendiente="1"', $html);
        $this->assertStringContainsString('nav-perfil-badge', $html);
        $this->assertStringContainsString('Mi perfil: falta email', $html);
    }

    public function test_sin_email_el_boton_mi_perfil_de_inicio_lleva_el_aviso(): void
    {
        $this->puedeVer(3, '/inicio')->assertSee('aria-label="Mi perfil: 1 pendiente(s)"', false);
    }

    public function test_en_mi_perfil_se_ve_que_falta_el_email(): void
    {
        $this->puedeVer(3, '/perfil')
            ->assertSee('Te falta completar tu perfil')
            ->assertSee('data-perfil-faltan', false)
            ->assertSee('perfil-falta-etiqueta', false)
            ->assertSee('href="#perfil-email"', false);
    }

    public function test_con_email_no_hay_ningun_aviso(): void
    {
        $this->puedeVer(4, '/inicio')->assertSee('data-perfil-pendiente="0"', false)->assertDontSee('nav-perfil-badge', false)
            ->assertDontSee('Mi perfil: 1 pendiente(s)');
        $this->puedeVer(4, '/perfil')->assertDontSee('Te falta completar tu perfil')->assertDontSee('perfil-falta-etiqueta', false);
    }

    public function test_al_guardar_el_email_desaparecen_los_avisos_y_al_borrarlo_vuelven(): void
    {
        $this->ok(7, '/perfil/email', ['email' => 'agente106@ejemplo.com']);
        $this->puedeVer(7, '/inicio')->assertSee('data-perfil-pendiente="0"', false)->assertDontSee('nav-perfil-badge', false);
        $this->puedeVer(7, '/perfil')->assertDontSee('Te falta completar tu perfil');

        $this->ok(7, '/perfil/email', ['email' => '']);
        $this->puedeVer(7, '/inicio')->assertSee('data-perfil-pendiente="1"', false);
        $this->puedeVer(7, '/perfil')->assertSee('Te falta completar tu perfil');
    }
}
