<?php

namespace App\Support\Normativa;

/** Ordenança municipal de Publicitat Dinàmica de sa Pobla (BOIB núm. 108, 26/07/2012): reparto de propaganda. */
class OrdenanzaPublicitat extends OrdenanzaUnificada
{
    public const CLAVE = 'publicitat';

    protected const ARCHIVO = 'publicitat.json';

    /** @var array{titulo: string, corto: string, boletin: string, url: string, revisado: string} */
    public const META = [
        'titulo' => 'Ordenança municipal de Publicitat Dinàmica de sa Pobla',
        'corto' => 'Ordenanza de publicidad dinámica (reparto de propaganda)',
        'boletin' => 'BOIB núm. 108, de 26 de juliol de 2012',
        'url' => '',
        'revisado' => '2026-12-19',
    ];

    public static function publicaciones(): array
    {
        return [['boletin' => 'BOIB núm. 108, 26/07/2012', 'que' => 'Text original (aprovat pel Ple el 12/07/2012).', 'url' => '']];
    }

    public static function sinonimos(): array
    {
        return [
            ['publicidad', 'publicitat', 'propaganda', 'anuncio', 'anuncios', 'anunci', 'reclamo'],
            ['folleto', 'folletos', 'octavilla', 'octavillas', 'fullet', 'fullets', 'flyer', 'flyers', 'imprès', 'impresos', 'impreso'],
            ['buzón', 'buzones', 'bústia', 'bústies', 'buzoneo'], ['parabrisas', 'parabrises', 'vehicles estacionats', 'coches aparcados'],
            ['repartir', 'reparto', 'repartidor', 'repartidores', 'distribució', 'distribución', 'agents publicitaris'],
            ['megafonía', 'megafonia', 'altavoz', 'altaveu', 'oral', 'vehicles a motor'],
            ['pegar', 'pegatina', 'pegatinas', 'cartel', 'carteles', 'fixar', 'situar o fixar'],
            ['fachada', 'fachadas', 'façana', 'façanes', 'portal', 'portales', 'zaguans'],
            ['farola', 'farolas', 'semáforo', 'semáforos', 'semàfors', 'mobiliari urbà', 'mobiliario urbano', 'árbol', 'arbolat'],
            ['permiso', 'autorización', 'autorització', 'declaración responsable', 'declaració responsable', 'licencia', 'llicència'],
            ['seguro', 'assegurança', 'responsabilidad civil', 'responsabilitat civil'], ['tasa', 'taxa', 'taxes', 'pagar'],
            ['multa', 'multas', 'sanción', 'sanciones', 'sanció', 'sancions', 'infracción', 'infraccions', 'euros'],
            ['leve', 'lleu', 'lleus'], ['grave', 'greu', 'greus'], ['muy grave', 'molt greu', 'molt greus'],
            ['empresa', 'empresas', 'anunciante', 'anunciant', 'responsable', 'responsables'],
            ['campo', 'rústica', 'zona rústica', 'fuera del pueblo'], ['pueblo', 'casc urbà', 'casco urbano'],
            ['papel', 'paper', 'reciclado', 'reciclat'], ['basura', 'residus', 'residuos', 'brutícia', 'suciedad'],
        ];
    }

    public static function atajos(): array
    {
        return ['folletos', 'buzón', 'parabrisas', 'pegar carteles', 'megafonía', 'permiso', 'multa', 'zona rústica'];
    }
}
