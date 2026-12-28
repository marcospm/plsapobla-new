<?php

namespace Tests\E2E;

use DOMDocument;
use DOMXPath;

/** Las listas con «Buscar» se filtran solas al escribir: cada pantalla marca su formulario y las zonas que cambian (partials/autofiltro-js). */
class AutofiltroTest extends E2ETestCase
{
    private const PANTALLAS = ['/ap', '/bajas', '/vacaciones', '/permisos', '/compensacion', '/cambios', '/cambios/historial', '/prolongacion', '/turnos-especificos', '/turnos-extra',
        '/vestuario', '/armamento', '/prioridad', '/prioridad/4', '/ordenes-servicio', '/auditoria', '/logs', '/informes-fin-de-semana', '/reportes/balance-servicios', '/mapa'];

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($dom);
    }

    public function test_todas_las_listas_con_buscar_se_filtran_solas(): void
    {
        foreach (self::PANTALLAS as $pantalla) {
            $x = $this->xpath((string) $this->puedeVer(1, $pantalla)->getContent());
            $this->assertCount(1, $x->query('//form[@data-autofiltro]//input[@name="texto" or @name="q"]'), $pantalla);
            $zonas = array_map(fn ($n) => $n->nodeValue, iterator_to_array($x->query('//@data-autofiltro-zona')));
            $this->assertContains('lista', $zonas, $pantalla);
            $this->assertSame(array_unique($zonas), $zonas, "Zonas repetidas en {$pantalla}");
            // El campo queda fuera de las zonas: si no, se perdería lo que se está escribiendo.
            $this->assertCount(0, $x->query('//*[@data-autofiltro-zona]//input[@name="texto" or @name="q"]'), $pantalla);
            $this->assertCount(0, $x->query('//*[@data-autofiltro-zona]//*[@data-autofiltro-zona]'), $pantalla);
        }
    }

    public function test_la_misma_direccion_devuelve_la_lista_filtrada(): void
    {
        $lista = fn (string $url) => $this->xpath((string) $this->puedeVer(1, $url)->getContent())->query('//*[@data-autofiltro-zona="lista"]')->item(0)->textContent;
        $this->assertStringContainsString('104', $lista('/prioridad'));
        $this->assertStringContainsString('103', $lista('/prioridad?q=103'));
        $this->assertStringNotContainsString('104', $lista('/prioridad?q=103'));
    }

    public function test_en_el_computo_se_conserva_la_categoria_al_escribir(): void
    {
        $this->puedeVer(1, '/prioridad?cat=Oficial')->assertSee('<input type="hidden" name="cat" value="Oficial">', false);
        $this->puedeVer(1, '/prioridad')->assertDontSee('<input type="hidden" name="cat"', false);
    }
}
