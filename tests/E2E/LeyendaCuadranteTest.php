<?php

namespace Tests\E2E;

/** Leyenda de colores del cuadrante: cada color explica qué significa al pasar el ratón o al tocarlo. */
class LeyendaCuadranteTest extends E2ETestCase
{
    public function test_cada_color_de_la_leyenda_lleva_su_explicacion_en_mi_cuadrante_y_en_el_mensual(): void
    {
        foreach (['/cuadrante?mine=1', '/cuadrante'] as $url) {
            $html = $this->puedeVer(4, $url)->assertSee('Pasa el ratón o toca un color para ver qué significa.')->getContent();
            preg_match_all('/<button type="button" class="turno-badge leyenda-item[^"]*"[^>]*title="([^"]+)"[^>]*data-explica="([^"]+)"/u', $html, $m);
            $this->assertGreaterThanOrEqual(9, count($m[0]), "En {$url} cada color de la leyenda es un botón con su explicación");
            foreach ($m[1] as $i => $titulo) {
                $this->assertNotSame('', trim($titulo));
                $this->assertStringContainsString(html_entity_decode($titulo), html_entity_decode($m[2][$i]));
            }
            $this->assertStringContainsString('D Día 06–18 — Turno de día, de 06:00 a 18:00.', html_entity_decode($html));
            $this->assertStringContainsString('B Baja — Ese día el agente está de baja.', html_entity_decode($html));
        }
    }
}
