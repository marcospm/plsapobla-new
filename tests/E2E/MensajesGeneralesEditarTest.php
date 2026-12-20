<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * El administrador puede editar un mensaje general en cualquier momento: quien aún lo tiene pendiente ve el texto
 * nuevo y a quien ya lo leyó no le vuelve a salir.
 */
class MensajesGeneralesEditarTest extends E2ETestCase
{
    private function publicar(string $titulo, string $texto): int
    {
        $this->ok(1, '/mensajes-generales', ['titulo' => $titulo, 'texto' => $texto]);

        return (int) DB::table('app_mensajes_generales')->where('titulo', $titulo)->value('id');
    }

    public function test_el_admin_ve_el_boton_editar_con_el_texto_actual(): void
    {
        $id = $this->publicar('Revisión de vehículos', 'El martes a las 8.');

        $html = $this->puedeVer(1, '/mensajes-generales')->assertSee('Editar')->assertSee('Guardar cambios')->getContent();
        $datos = $this->formulario($html, "/mensajes-generales/{$id}/editar");
        $this->assertSame('Revisión de vehículos', $datos['titulo']);
        $this->assertSame('El martes a las 8.', $datos['texto']);
    }

    public function test_quien_no_lo_ha_leido_ve_la_version_nueva_y_quien_lo_leyo_no_lo_vuelve_a_ver(): void
    {
        // Los mensajes salen de uno en uno (el más antiguo primero): se dan por leídos los de la prueba anterior.
        foreach (DB::table('app_mensajes_generales')->pluck('id') as $anterior) {
            foreach ([3, 4] as $agente) {
                DB::table('app_mensajes_generales_leidos')->insertOrIgnore(['mensaje_id' => $anterior, 'policia_id' => $agente, 'leido_en' => now()]);
            }
        }
        $id = $this->publicar('Reunión del lunes', 'A las 9 en la sala.');
        $this->puedeVer(3, '/inicio')->assertSee('A las 9 en la sala.');
        $this->ok(3, "/mensajes-generales/{$id}/leer");

        $this->ok(1, "/mensajes-generales/{$id}/editar", ['titulo' => 'Reunión del lunes (cambio de hora)', 'texto' => 'A las 10 en la sala.']);
        $this->assertStringContainsString('Quien aún no lo ha leído ya ve el texto nuevo', $this->ultimoAviso);

        $this->puedeVer(4, '/inicio')->assertSee('Reunión del lunes (cambio de hora)')->assertSee('A las 10 en la sala.')
            ->assertDontSee('A las 9 en la sala.')->assertDontSee('editado el');
        $this->puedeVer(3, '/inicio')->assertDontSee('Reunión del lunes');
        $this->assertTrue(DB::table('app_mensajes_generales_leidos')->where('mensaje_id', $id)->where('policia_id', 3)->exists(), 'Editar no borra las lecturas');

        $this->puedeVer(1, '/mensajes-generales')->assertSee('A las 10 en la sala.')->assertSee('editado el')->assertSee('Leído por 1 de');
        $this->assertNotNull(DB::table('app_mensajes_generales')->where('id', $id)->value('editado_en'));
    }

    public function test_se_puede_editar_un_mensaje_retirado_y_sigue_retirado(): void
    {
        $id = $this->publicar('Aviso retirado', 'Texto viejo.');
        $this->ok(1, "/mensajes-generales/{$id}/activar");

        $this->ok(1, "/mensajes-generales/{$id}/editar", ['titulo' => 'Aviso retirado', 'texto' => 'Texto nuevo.']);
        $this->assertSame(0, (int) DB::table('app_mensajes_generales')->where('id', $id)->value('activo'));
        $this->puedeVer(4, '/inicio')->assertDontSee('Aviso retirado');
    }

    public function test_sin_cambios_no_se_marca_como_editado(): void
    {
        $id = $this->publicar('Sin cambios', 'Igual.');

        $this->ok(1, "/mensajes-generales/{$id}/editar", ['titulo' => ' Sin cambios ', 'texto' => 'Igual.']);
        $this->assertSame('No había cambios en el mensaje.', $this->ultimoAviso);
        $this->assertNull(DB::table('app_mensajes_generales')->where('id', $id)->value('editado_en'));
    }

    public function test_titulo_y_texto_son_obligatorios(): void
    {
        $id = $this->publicar('Obligatorios', 'Algo.');

        $this->rechazado(1, "/mensajes-generales/{$id}/editar", ['titulo' => '', 'texto' => 'Algo.']);
        $this->rechazado(1, "/mensajes-generales/{$id}/editar", ['titulo' => 'Obligatorios', 'texto' => '']);
        $this->rechazado(1, "/mensajes-generales/{$id}/editar", ['titulo' => str_repeat('a', 151), 'texto' => 'Algo.']);
        $this->assertSame('Algo.', DB::table('app_mensajes_generales')->where('id', $id)->value('texto'));
    }

    public function test_solo_el_admin_puede_editar(): void
    {
        $id = $this->publicar('Solo admin', 'Original.');

        foreach ([2, 3, 7] as $agente) {
            $this->rechazado($agente, "/mensajes-generales/{$id}/editar", ['titulo' => 'Hackeado', 'texto' => 'No.']);
        }
        $this->assertSame('Original.', DB::table('app_mensajes_generales')->where('id', $id)->value('texto'));
        $this->como(1)->post('/mensajes-generales/999999/editar', ['titulo' => 'X', 'texto' => 'Y'])->assertNotFound();
    }
}
