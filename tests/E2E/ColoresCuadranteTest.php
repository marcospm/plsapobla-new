<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Cada agente elige los colores de su cuadrante desde la leyenda (círculo al lado de cada color): se guardan al
 * momento, se aplican en Mi cuadrante, en el general y en Inicio, y solo los ve él. Por defecto, los de siempre.
 */
class ColoresCuadranteTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const OTRO = 4;

    private function guardar(int $id, array $datos): array
    {
        $r = $this->como($id)->postJson('/perfil/colores-cuadrante', $datos);
        $r->assertOk();

        return $r->json();
    }

    public function test_cada_agente_elige_sus_colores_desde_la_leyenda(): void
    {
        // Por defecto, los colores de siempre y la ayuda en la leyenda de los dos cuadrantes; ya no sale el texto de D+T.
        foreach (['/cuadrante?mine=1', '/cuadrante'] as $url) {
            $html = $this->puedeVer(self::AGENTE, $url)->assertSee('Puedes elegir tus propios colores')
                ->assertSee('data-color-clave="libre"', false)->assertSee('value="#d9f99d"', false)
                ->assertDontSee('D+T = día y tarde')->getContent();
            $this->assertMatchesRegularExpression('#<style id="colores-cuadrante"></style>#', $html, 'Sin colores propios no se añade nada');
        }

        // En Mi cuadrante la leyenda va plegada («Ver leyenda»); en el general, abierta.
        $this->assertMatchesRegularExpression('#<details class="leyenda-plegable no-print">\s*<summary>Ver leyenda</summary>#', $this->puedeVer(self::AGENTE, '/cuadrante?mine=1')->getContent());
        $this->puedeVer(self::AGENTE, '/cuadrante')->assertDontSee('leyenda-plegable');

        // Elige el color de los libres y el de las tardes: se guardan y la respuesta trae el CSS para aplicarlo ya.
        $res = $this->guardar(self::AGENTE, ['clave' => 'libre', 'color' => '#1E3A8A']);
        $this->assertStringContainsString('--cuad-libre-bg:#1e3a8a', $res['css']);
        $this->assertStringContainsString('--cuad-libre-text:#ffffff', $res['css'], 'Sobre un fondo oscuro, texto blanco');
        $this->guardar(self::AGENTE, ['clave' => 'tarde', 'color' => '#fca5a5']);
        $this->assertSame(['libre' => '#1e3a8a', 'tarde' => '#fca5a5'], json_decode(DB::table('policias')->where('id', self::AGENTE)->value('colores_cuadrante'), true));

        foreach (['/cuadrante?mine=1', '/cuadrante', '/inicio'] as $url) {
            $this->puedeVer(self::AGENTE, $url)->assertSee('--cuad-libre-bg:#1e3a8a', false)->assertSee('--cuad-noche-bg:#fca5a5', false);
        }
        $this->puedeVer(self::AGENTE, '/cuadrante')->assertSee('value="#1e3a8a"', false)->assertSee('Volver a los colores de siempre');

        // Solo los ve él.
        $this->puedeVer(self::OTRO, '/cuadrante')->assertDontSee('--cuad-libre-bg:#1e3a8a', false);

        // Volver a poner el de siempre en uno quita solo ese; «todos» los quita todos.
        $this->guardar(self::AGENTE, ['clave' => 'tarde', 'color' => '#93c5fd']);
        $this->assertSame(['libre' => '#1e3a8a'], json_decode(DB::table('policias')->where('id', self::AGENTE)->value('colores_cuadrante'), true));
        $this->assertSame('', $this->guardar(self::AGENTE, ['todos' => true])['css']);
        $this->assertNull(DB::table('policias')->where('id', self::AGENTE)->value('colores_cuadrante'));
    }

    public function test_el_policia_tutor_ve_su_color_en_la_leyenda_y_lo_puede_cambiar(): void
    {
        $this->rolTutor(self::AGENTE);
        $this->puedeVer(self::AGENTE, '/cuadrante?mine=1')->assertSee('PT Policía tutor')->assertSee('data-color-clave="tutor"', false);
        $res = $this->guardar(self::AGENTE, ['clave' => 'tutor', 'color' => '#7c3aed']);
        $this->assertStringContainsString('--cuad-tutor-bg:#7c3aed', $res['css']);
        $this->guardar(self::AGENTE, ['todos' => true]);
        $this->rolTutor(self::AGENTE, false);
    }

    public function test_no_se_aceptan_colores_ni_elementos_raros(): void
    {
        $this->como(self::AGENTE)->postJson('/perfil/colores-cuadrante', ['clave' => 'libre', 'color' => 'red;}body{display:none'])->assertStatus(422);
        $this->como(self::AGENTE)->postJson('/perfil/colores-cuadrante', ['clave' => 'cap', 'color' => '#000000'])->assertStatus(422);
        $this->assertNull(DB::table('policias')->where('id', self::AGENTE)->value('colores_cuadrante'));
        $this->post('/logout');
        auth()->forgetGuards();
        $this->postJson('/perfil/colores-cuadrante', ['clave' => 'libre', 'color' => '#000000'])->assertUnauthorized();
    }
}
