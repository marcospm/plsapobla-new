<?php

namespace App\Support\Normativa;

/**
 * Ordenança municipal de Bon Govern, Civisme i Convivència Ciutadana de sa Pobla, en una sola fuente: el texto
 * original (BOIB 4/2011) con las modificaciones posteriores ya incorporadas, cada una anotada en su artículo.
 * El texto está en bon-govern.json (generado a partir de los PDF del BOIB), artículo por artículo.
 */
class OrdenanzaBonGovern extends OrdenanzaUnificada
{
    public const CLAVE = 'bon-govern';

    protected const ARCHIVO = 'bon-govern.json';

    /** @var array{titulo: string, corto: string, boletin: string, url: string, revisado: string} */
    public const META = [
        'titulo' => 'Ordenança municipal de Bon Govern, Civisme i Convivència Ciutadana de sa Pobla',
        'corto' => 'Ordenanza de Bon Govern (civismo y convivencia)',
        'boletin' => 'BOIB núm. 4, de 6 de gener de 2011, amb les modificacions de 2011, 2017 i 2023',
        'url' => '',
        'revisado' => '2026-12-19',
    ];

    /**
     * No se contrasta con la normativa estatal; solo se marca lo que ya no está en vigor.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const AVISOS = [
        'derogado' => ['Derogado', 'Ya no está en vigor: lo sustituye la Ordenanza General de Circulación.'],
    ];

    /**
     * Publicaciones que forman el texto vigente.
     *
     * @return list<array{boletin: string, que: string, url: string}>
     */
    public static function publicaciones(): array
    {
        return [
            ['boletin' => 'BOIB núm. 4, 06/01/2011', 'que' => 'Text original (aprovat pel Ple el 28/12/2010).', 'url' => ''],
            ['boletin' => 'BOIB núm. 192, 24/12/2011', 'que' => 'Afegeix l’art. 17.3 i l’apartat J de l’art. 19 (vel integral, passamuntanyes, casc integral) i dona nova redacció a l’art. 29.2.', 'url' => ''],
            ['boletin' => 'BOIB núm. 6, 14/01/2017', 'que' => 'Afegeix l’art. 117 bis (alimentar animals a la via pública) i la lletra e) de l’art. 119.', 'url' => 'http://www.caib.es/eboibfront/pdf/ca/2017/6/969500'],
            ['boletin' => 'BOIB núm. 152, 14/12/2017', 'que' => 'Afegeix la lletra f) de l’art. 119 (falta lleu genèrica de la secció d’animals).', 'url' => 'http://www.caib.es/eboibfront/pdf/ca/2017/152/996377'],
            ['boletin' => 'BOIB núm. 133, 28/09/2023', 'que' => 'Nova redacció de l’art. 75 (horaris dels establiments oberts al públic).', 'url' => 'https://www.caib.es/eboibfront/pdf/ca/2023/133/1145314'],
        ];
    }

    /** El capítulo IV («La circulació», arts. 58 a 67) lo deroga la Ordenanza General de Circulación. */
    protected static function ajustar(array $articulo): array
    {
        if (str_starts_with($articulo['capitulo'], 'Capítol IV:')) {
            $articulo['estado'] = 'derogado';
            $articulo['contraste'] = 'Derogado: la disposición derogatoria de la Ordenanza General de Circulación deroga expresamente el capítulo IV de esta ordenanza. Busca en la Ordenanza de Circulación.';
            $articulo['referencia'] = 'Ordenanza General de Circulación, BOIB 134/2024; texto refundido BOIB 62/2026';
        }

        return $articulo;
    }

    /**
     * Palabras equivalentes para el buscador (castellano, catalán y cómo se dice en la calle).
     *
     * @return list<list<string>>
     */
    public static function sinonimos(): array
    {
        return [
            ['ruido', 'ruidos', 'renou', 'renous', 'soroll', 'sorolls', 'molestias', 'molèsties', 'acústica', 'decibelios'],
            ['música', 'musica', 'altaveu', 'altavoz', 'equip de música'],
            ['perro', 'perros', 'ca', 'cans', 'gos', 'gossos', 'canino'], ['gato', 'gatos', 'moix', 'moixos'],
            ['paloma', 'palomas', 'colom', 'coloms'], ['gaviota', 'gaviotas', 'gavina', 'gavines'],
            ['animal', 'animales', 'animals', 'mascota', 'mascotas'],
            ['excrementos', 'excrements', 'cacas', 'deposiciones', 'defecar'], ['orinar', 'mear', 'pixar', 'miccionar'],
            ['basura', 'basuras', 'fems', 'escombraries', 'residus', 'residuos', 'deixalles'],
            ['contenedor', 'contenedores', 'contenidor', 'contenidors'],
            ['botellón', 'botellon', 'botellot', 'beber en la calle', 'begudes alcohòliques', 'alcohol'],
            ['horario', 'horarios', 'horari', 'horaris', 'cierre', 'tancament', 'apertura', 'obertura'],
            ['bar', 'bares', 'cafeteria', 'cafeteries', 'restaurant', 'restaurante', 'discoteca', 'discoteques', 'local'],
            ['terraza', 'terrazas', 'terrassa', 'terrasses', 'mesas y sillas', 'taules i cadires', 'vetlador', 'vetladors'],
            ['grafiti', 'grafitis', 'pintada', 'pintadas', 'pintades', 'graffiti', 'pintar', 'dibuixar', 'empastifar', 'escriure a les parets'],
            ['patinete', 'patinetes', 'patinet', 'patinets', 'monopatín', 'monopatins', 'patines', 'patins', 'skate'],
            ['bicicleta', 'bicicletas', 'bicicletes', 'bici'],
            ['cartel', 'carteles', 'cartell', 'cartells', 'publicidad', 'publicitat', 'propaganda', 'octavillas', 'fullets'],
            ['venta ambulante', 'venda ambulant', 'ambulant', 'vendedor ambulante', 'top manta'],
            ['mercado', 'mercadillo', 'mercat', 'mercats'],
            ['fuego', 'fuegos', 'foc', 'focs', 'hoguera', 'foguera', 'barbacoa'], ['petardos', 'petards', 'pirotecnia', 'pirotècnia', 'coets'],
            ['obras', 'obra', 'obres', 'enderrocs', 'escombros', 'runa', 'contenedor de obra', 'sacs'],
            ['solar', 'solares', 'solars', 'parcela'], ['fachada', 'fachadas', 'façana', 'façanes'],
            ['alarma', 'alarmas', 'alarmes'], ['vado', 'vados', 'gual', 'guals'],
            ['aparcar', 'estacionar', 'estacionament', 'aparcamiento', 'aparcament'],
            ['vehículo abandonado', 'vehicle abandonat', 'abandonado', 'abandonat'],
            ['menor', 'menores', 'menors', 'niños', 'nens', 'infants'], ['mendicidad', 'mendicitat', 'pedir dinero', 'almoina'],
            ['multa', 'multas', 'sanción', 'sanciones', 'sanció', 'sancions', 'infracción', 'infraccions', 'euros'],
            ['leve', 'lleu', 'lleus', 'faltas leves', 'faltes lleus'], ['grave', 'greu', 'greus'], ['muy grave', 'molt greu', 'molt greus'],
            ['policía', 'policia local', 'agentes', 'agents'], ['alcalde', 'batle', 'batlia'],
            ['parque', 'parques', 'parc', 'parcs', 'jardín', 'jardines', 'jardí', 'jardins', 'plaza', 'plaça'],
            ['fuente', 'fuentes', 'font', 'fonts'], ['árbol', 'árboles', 'arbre', 'arbres'],
            ['vía pública', 'via pública', 'calle', 'calles', 'carrer', 'carrers', 'acera', 'vorera'],
            ['burka', 'velo integral', 'vel integral', 'pasamontañas', 'passamuntanyes', 'casco integral', 'casc integral'],
            ['fiesta', 'fiestas', 'festa', 'festes', 'verbena'], ['humo', 'humos', 'fum', 'fums', 'olor', 'olores', 'olors'],
            ['cementerio', 'cementiri', 'cementiris', 'funeraria'], ['torrente', 'torrents', 'albufera'],
            ['comida', 'alimentos', 'aliments', 'dar de comer', 'donar aliments', 'alimentar'],
            ['tienda', 'comercio', 'comerç', 'comerços', 'establecimiento', 'establiments'],
        ];
    }

    /** @return list<string> */
    public static function atajos(): array
    {
        return ['ruido', 'perro', 'botellón', 'horario', 'terraza', 'basura', 'grafiti', 'orinar', 'venta ambulante', 'multa'];
    }
}
