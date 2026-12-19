<?php

namespace App\Support\Normativa;

/**
 * Ordenança General de Circulació de sa Pobla, texto refundido (BOIB núm. 62, 16/05/2026) con la modificación del
 * art. 50 (zona de estacionamiento regulado: 90 minutos y nuevas calles) ya incorporada.
 */
class OrdenanzaCirculacio extends OrdenanzaUnificada
{
    public const CLAVE = 'circulacio';

    protected const ARCHIVO = 'circulacio.json';

    /** @var array{titulo: string, corto: string, boletin: string, url: string, revisado: string} */
    public const META = [
        'titulo' => 'Text refós de l\'Ordenança General de Circulació de l\'Ajuntament de sa Pobla',
        'corto' => 'Ordenanza General de Circulación',
        'boletin' => 'Text refós, BOIB núm. 62, de 16 de maig de 2026',
        'url' => 'https://www.caib.es/eboibfront/pdf/ca/2026/62/1219405',
        'revisado' => '2026-12-19',
    ];

    public static function publicaciones(): array
    {
        return [
            ['boletin' => 'BOIB núm. 134, 12/10/2024', 'que' => 'Ordenança General de Circulació original. Deroga el capítol IV de l’Ordenança de Bon Govern.', 'url' => ''],
            ['boletin' => 'BOIB núm. 62, 16/05/2026', 'que' => 'Modifica l’art. 50 (temps màxim de 60 a 90 minuts i noves zones) i publica el text refós.', 'url' => 'https://www.caib.es/eboibfront/pdf/ca/2026/62/1219405'],
        ];
    }

    /** El art. 50 lleva anotada la modificación de 2026. */
    protected static function ajustar(array $articulo): array
    {
        if ($articulo['id'] === '50') {
            $articulo['cambios'][] = 'Apartats 3 (90 minuts) i 7 (zones) modificats (BOIB 62, 16/05/2026)';
        }

        return $articulo;
    }

    public static function sinonimos(): array
    {
        return [
            ['aparcar', 'aparcado', 'aparcamiento', 'estacionar', 'estacionament', 'estacionamiento', 'aparcament'],
            ['parar', 'parada', 'parades'], ['doble fila', 'doble filera'], ['zona azul', 'zona blava', 'control horari', 'estacionament regulat'],
            ['minutos', 'minuts', 'tiempo máximo', 'temps màxim'], ['residentes', 'residents', 'acire', 'targeta'],
            ['vado', 'vados', 'gual', 'guals', 'entrada de vehículos', 'reserva d\'estacionament'],
            ['carga y descarga', 'càrrega i descàrrega', 'carga', 'descarga', 'càrrega', 'descàrrega', 'repartidor'],
            ['minusválidos', 'discapacidad', 'mobilitat reduïda', 'movilidad reducida', 'pmr'],
            ['grúa', 'grua', 'retirada', 'retirar', 'depósito', 'dipòsit'], ['inmovilizar', 'inmovilización', 'immobilització', 'immobilitzar', 'cepo'],
            ['velocidad', 'velocitat', 'km/h', 'quilòmetres per hora', 'límite'], ['peatón', 'peatones', 'vianant', 'vianants', 'persones vianants'],
            ['acera', 'aceras', 'vorera', 'voreres'], ['paso de peatones', 'pas de vianants', 'passos de vianants', 'cebra'],
            ['moto', 'motos', 'motocicleta', 'motocicletes', 'ciclomotor', 'ciclomotors', 'dues rodes'],
            ['bicicleta', 'bicicletas', 'bicicletes', 'bici', 'ciclista', 'ciclistes'], ['patinete', 'patinetes', 'patinet', 'patinets', 'vmp', 'vehicles de mobilitat personal'],
            ['camión', 'camiones', 'camió', 'camions', 'pesado', 'pesats', 'tonelades', 'toneladas'], ['autobús', 'autobusos', 'bus', 'taxi', 'taxis'],
            ['señal', 'señales', 'senyal', 'senyals', 'senyalització', 'señalización', 'semáforo', 'semàfors'],
            ['obras', 'obres', 'contenedor', 'contenidor', 'contenidors', 'ocupación de la vía', 'ocupació'],
            ['fiesta', 'fiestas', 'festa', 'festes', 'prueba deportiva', 'proves esportives', 'carrera', 'corte de calle', 'tall'],
            ['multa', 'multas', 'sanción', 'sanciones', 'sanció', 'sancions', 'infracción', 'infraccions', 'denuncia', 'denúncia', 'euros'],
            ['leve', 'lleu', 'lleus'], ['grave', 'greu', 'greus'], ['muy grave', 'molt greu', 'molt greus'],
            ['alcohol', 'alcoholemia', 'drogas', 'drogues', 'estupefaents'], ['ruido', 'soroll', 'sorolls', 'escape', 'tub d\'escapament', 'renou'],
            ['abandonado', 'abandonat', 'vehicle abandonat', 'vehículo abandonado'], ['policía', 'policia local', 'agentes', 'agents'],
            ['calle peatonal', 'zona de vianants', 'zona peatonal', 'illa de vianants'], ['plaza', 'plaça'], ['calle', 'carrer', 'carrers'],
        ];
    }

    public static function atajos(): array
    {
        return ['zona azul', 'vado', 'carga y descarga', 'doble fila', 'grúa', 'moto en la acera', 'velocidad', 'camión', 'multa', 'residentes'];
    }
}
