<?php

namespace Tests\E2E;

/**
 * Las páginas piden el CSS con ?v= huella de su contenido: cambia solo cuando cambia el archivo, así que tras
 * un deploy el navegador descarga el nuevo aunque lo tuviera guardado, sin depender de la fecha del archivo.
 */
class RecursoVersionTest extends E2ETestCase
{
    public function test_el_css_lleva_la_huella_de_su_contenido(): void
    {
        $html = $this->puedeVer(3, '/cuadrante?mine=1')->getContent();

        foreach (['app', 'extra', 'componentes'] as $nombre) {
            $huella = substr(md5_file(public_path("css/{$nombre}.css")), 0, 12);
            $this->assertStringContainsString("css/{$nombre}.css?v={$huella}\"", $html);
        }
    }
}
