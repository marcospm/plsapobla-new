<?php

namespace Tests\E2E;

/**
 * Pantallas más sencillas en el móvil: filtros plegados tras un botón, el cambio de turno por pasos (con el filtro por
 * agente) y la plantilla en una línea por agente. En todas, los datos siguen en la página: el móvil solo los pliega.
 */
class PantallasSencillasTest extends E2ETestCase
{
    protected function preparar(): void
    {
        foreach ([1 => 0, 2 => 3] as $grupo => $fase) {
            $this->ok(1, '/cuadrantes/generar', ['grupo' => $grupo, 'desde' => $this->dia(-2), 'hasta' => $this->dia(60), 'fase' => $fase]);
        }
    }

    public function test_01_el_cambio_de_turno_va_por_pasos_y_no_se_puede_enviar_sin_elegir(): void
    {
        $f = $this->diaTrabajo(4, $this->dia(7))[0];
        $html = $this->puedeVer(4, '/cambios/nueva?fecha='.$f)->assertSeeInOrder(['Tu día', 'Elige el cambio', 'Ver combinaciones', 'Solo con el agente nº', 'O rellénalo a mano', 'Revisa y envía', 'Enviar propuesta'])->getContent();
        $this->assertStringContainsString('value="'.$f.'"', $html);
        $this->assertMatchesRegularExpression('#<section[^>]*id="c-paso-3"[^>]*hidden#', $html, 'El último paso no sale hasta tenerlo todo elegido');
        $this->assertMatchesRegularExpression('#<div id="cm-combinaciones"[^>]*hidden#', $html, 'Las combinaciones solo se ven al pedirlas');
        // El filtro solo sirve en la pantalla: no viaja con la solicitud.
        $this->assertMatchesRegularExpression('#<input(?![^>]*\bname=)[^>]*id="c-solo"#', $html);
    }

    public function test_02_cada_companero_lleva_su_numero_para_poder_filtrar(): void
    {
        [$f, $t] = $this->diaTrabajo(4, $this->dia(7));
        $sug = $this->como(4)->getJson('/cambios/sugerencias?fecha='.$f.'&turno='.$t)->assertOk()->json('items');
        $this->assertNotEmpty($sug);
        $html = $this->puedeVer(4, '/cambios/nueva')->getContent();
        foreach (array_unique(array_column($sug, 'destinatarioId')) as $id) {
            $this->assertMatchesRegularExpression('#<option value="'.$id.'" data-num="[^"]+"#', $html, "El compañero {$id} no se podría filtrar");
        }
    }

    public function test_03_si_falla_al_enviar_vuelve_lo_que_se_habia_puesto(): void
    {
        [$f, $t] = $this->diaTrabajo(4, $this->dia(7));
        $this->como(4)->from('/cambios/nueva')->post('/cambios', ['destinatario_id' => 5, 'fecha_solicitante' => $f, 'turno_solicitante' => $t, 'fecha_destinatario' => '', 'turno_destinatario' => ''])->assertRedirect('/cambios/nueva');
        $html = $this->get('/cambios/nueva')->getContent();
        $this->assertMatchesRegularExpression('#<option value="5"[^>]*selected#', $html);
    }

    public function test_04_los_filtros_se_pliegan_en_los_listados_y_siguen_en_la_pagina(): void
    {
        foreach (['/cambios', '/ap', '/vacaciones', '/prioridad', '/prolongacion', '/turnos-especificos'] as $url) {
            $html = $this->puedeVer(1, $url)->getContent();
            $this->assertMatchesRegularExpression('#<form[^>]*data-autofiltro[^>]*>(?:(?!</form>).)*balance-toolbar#s', $html, $url);
            $this->assertStringContainsString('filtro-boton', $html, $url);
        }
        $this->puedeVer(1, '/policias')->assertSee('id="pol-filtrar"', false)->assertSee('id="pol-q"', false);
    }

    public function test_05_en_policias_cada_agente_tiene_su_linea_que_se_abre(): void
    {
        $html = $this->puedeVer(1, '/policias')->assertSee('Añadir, editar o dar de baja agentes.')->getContent();
        $this->assertSame(substr_count($html, 'data-policia-row '), substr_count($html, ' data-abrir-fila>'), 'Una línea que se abre por agente');
        $this->assertMatchesRegularExpression('#data-abrir-fila><span><strong>Nº 103</strong>#', $html);
    }

    public function test_06_vacaciones_dice_el_puesto_por_antiguedad(): void
    {
        $f = $this->diaTrabajo(4, $this->dia(30))[0];
        $this->ok(4, '/vacaciones', ['periodos' => [['inicio' => $f, 'fin' => $f]]]);
        $this->puedeVer(4, '/vacaciones')->assertSee('Puesto por antigüedad')->assertSee('Nadie más las pide')->assertDontSee('Prioridad bloque');
    }

    public function test_07_ya_no_se_dice_reportar_ni_especificos(): void
    {
        foreach (['/prolongacion', '/turnos-especificos', '/prioridad', '/configuraciones', '/reportes', '/notificaciones', '/especialidades'] as $url) {
            $main = strip_tags((string) preg_replace('#<(script|style)\b.*?</\1>#s', '', $this->puedeVer(1, $url)->getContent()));
            $this->assertDoesNotMatchRegularExpression('/\breportar\b|turnos? (extra )?específicos?/iu', $main, $url);
        }
    }
}
