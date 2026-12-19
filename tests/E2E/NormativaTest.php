<?php

namespace Tests\E2E;

use App\Support\Normativa\NormativaEstatalVmp;
use App\Support\Normativa\OrdenanzaBonGovern;
use App\Support\Normativa\OrdenanzaCirculacio;
use App\Support\Normativa\OrdenanzaPublicitat;
use App\Support\Normativa\OrdenanzaVmp;

/** Normativa: buscador de la ordenanza de VMP con la normativa estatal y autonómica, y las contradicciones remarcadas. */
class NormativaTest extends E2ETestCase
{
    public function test_el_agente_busca_en_la_ordenanza_y_en_la_normativa_estatal(): void
    {
        $this->puedeVer(4, '/inicio')->assertSee(route('normativa.index'), false);
        $this->puedeVer(4, '/normativa')->assertSee('Ordenanza de VMP (patinetes)')->assertSee('posibles contradicciones');
        $html = $this->puedeVer(4, '/normativa/vmp')->assertSee('Solo contradicciones')->assertSee('Normativa estatal y autonómica')->getContent();

        foreach (OrdenanzaVmp::articulos() as $a) {
            $this->assertStringContainsString('id="art-'.$a['id'].'"', $html, "Sale el apartado {$a['id']}");
        }
        foreach (NormativaEstatalVmp::entradas() as $e) {
            $this->assertStringContainsString('id="'.$e['id'].'"', $html, "Sale «{$e['titulo']}»");
        }
        $avisos = collect(OrdenanzaVmp::articulos())->whereIn('estado', array_keys(OrdenanzaVmp::AVISOS))->count();
        $this->assertSame($avisos, substr_count($html, 'normativa-art normativa-art-aviso'), 'Solo se remarca lo que puede contradecir');
        $this->assertStringContainsString('Contradice la normativa estatal', $html);
    }

    public function test_cada_relacion_apunta_a_un_apartado_que_existe(): void
    {
        $ids = array_column(OrdenanzaVmp::articulos(), 'id');
        foreach (NormativaEstatalVmp::entradas() as $e) {
            foreach ($e['relacion'] as $id) {
                $this->assertContains($id, $ids, "«{$e['titulo']}» enlaza al apartado {$id}");
            }
        }
    }

    public function test_la_ordenanza_de_bon_govern_sale_unificada_con_sus_modificaciones(): void
    {
        $this->puedeVer(4, '/normativa')->assertSee('Ordenanza de Bon Govern (civismo y convivencia)');
        $html = html_entity_decode($this->puedeVer(4, '/normativa/bon-govern')->assertSee('Texto unificado de 5 publicaciones del BOIB')->getContent());

        $ids = array_column(OrdenanzaBonGovern::articulos(), 'id');
        $this->assertSame(count($ids), count(array_unique($ids)), 'Ningún apartado repetido');
        foreach (array_merge(range(1, 189), range(191, 233)) as $n) {
            $this->assertContains((string) $n, $ids, "Está el artículo {$n}");
        }
        foreach ($ids as $id) {
            $this->assertStringContainsString('id="art-'.$id.'"', $html);
        }

        // Las modificaciones, ya dentro del texto y anotadas.
        $art = collect(OrdenanzaBonGovern::articulos())->keyBy('id');
        $this->assertStringContainsString('tancament a les 22,00 hores', $art['75']['texto'], 'Art. 75 con el horario de 2023');
        $this->assertStringContainsString('BOIB 133, 28/09/2023', implode(' ', $art['75']['cambios']));
        $this->assertStringContainsString('Es prohibeix donar aliments als animals', $art['117-bis']['texto']);
        $this->assertStringContainsString('17.3 i/o 19', $art['29']['texto']);
        $this->assertStringNotContainsString('a allò que disposa l’article 19 seran', $art['29']['texto'], 'El apartado 2 antiguo del 29 ya no está');
        $this->assertStringContainsString('vel integral', $art['17']['texto']);
        $this->assertStringContainsString('vel integral', $art['19']['texto']);
        $this->assertMatchesRegularExpression('/^e\) .*117 bis/m', $art['119']['texto']);
        $this->assertMatchesRegularExpression('/^f\) Serà constitutiva de falta lleu/m', $art['119']['texto']);
        $this->assertStringContainsString('Modificat', $html);
    }

    public function test_circulacion_y_publicidad_completas_y_el_capitulo_iv_de_bon_govern_derogado(): void
    {
        $circulacion = collect(OrdenanzaCirculacio::articulos())->keyBy('id');
        foreach (range(1, 79) as $n) {
            $this->assertTrue($circulacion->has((string) $n), "Circulación: está el artículo {$n}");
        }
        $this->assertTrue($circulacion->has('45-bis'));
        $this->assertStringContainsString('noranta minuts', $circulacion['50']['texto'], 'Art. 50 con los 90 minutos de 2026');
        $this->assertStringNotContainsString('seixanta minuts', $circulacion['50']['texto']);

        $publicidad = collect(OrdenanzaPublicitat::articulos())->keyBy('id');
        foreach (range(1, 14) as $n) {
            $this->assertTrue($publicidad->has((string) $n), "Publicidad: está el artículo {$n}");
        }

        $derogados = collect(OrdenanzaBonGovern::articulos())->where('estado', 'derogado')->pluck('id')->all();
        $this->assertSame(array_map('strval', range(58, 67)), $derogados, 'El capítulo IV de Bon Govern (circulación) está derogado');

        $this->puedeVer(4, '/normativa')->assertSee('Ordenanza General de Circulación')->assertSee('Ordenanza de publicidad dinámica');
        $this->puedeVer(4, '/normativa/circulacio')->assertSee('Article 50.');
        $this->puedeVer(4, '/normativa/publicitat')->assertSee('Article 8. Prohibicions');
        $this->puedeVer(4, '/normativa/bon-govern')->assertSee('⚠ Derogados · 10');
    }

    public function test_una_norma_que_no_existe_da_404_y_apagado_no_se_abre(): void
    {
        $this->como(4)->get('/normativa/no-existe')->assertNotFound();
        $this->guardarReglas(['dashboard' => ['modulos' => ['normativa' => false]]]);
        $this->como(4)->get('/normativa/vmp')->assertRedirect()->assertSessionHasErrors();
    }
}
