<?php

namespace App\Support\Normativa;

/**
 * Ordenanza municipal guardada en un JSON (generado a partir de los PDF del BOIB) artículo por artículo, con las
 * modificaciones posteriores ya incorporadas. Cada ordenanza concreta da su archivo, sus datos y sus sinónimos.
 */
abstract class OrdenanzaUnificada
{
    public const CLAVE = '';

    /** Archivo JSON, en esta misma carpeta. */
    protected const ARCHIVO = '';

    /** @var array{titulo: string, corto: string, boletin: string, url: string, revisado: string} */
    public const META = ['titulo' => '', 'corto' => '', 'boletin' => '', 'url' => '', 'revisado' => ''];

    /** @var array<string, array{0: string, 1: string}> */
    public const AVISOS = [];

    /** @var array<string, list<array{id: string, capitulo: string, seccion: string, titulo: string, texto: string, cambios: list<string>, estado: string, contraste: ?string, referencia: string}>> */
    private static array $cache = [];

    /**
     * Artículos con su capítulo y sección, y lo que ha cambiado de cada uno.
     *
     * @return list<array{id: string, capitulo: string, seccion: string, titulo: string, texto: string, cambios: list<string>, estado: string, contraste: ?string, referencia: string}>
     */
    public static function articulos(): array
    {
        return self::$cache[static::class] ??= array_map(fn (array $a) => static::ajustar([
            'id' => $a['id'],
            'capitulo' => $a['capitulo'] !== '' ? $a['capitulo'] : 'Exposició de motius',
            'seccion' => $a['seccion'],
            'titulo' => $a['titulo'],
            'texto' => $a['texto'],
            'cambios' => $a['cambios'] ?? [],
            'estado' => '',
            'contraste' => null,
            'referencia' => '',
        ]), json_decode((string) file_get_contents(__DIR__.'/'.static::ARCHIVO), true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * Para que cada ordenanza marque o anote algún artículo (p. ej. uno derogado por otra ordenanza).
     *
     * @param  array{id: string, capitulo: string, seccion: string, titulo: string, texto: string, cambios: list<string>, estado: string, contraste: ?string, referencia: string}  $articulo
     * @return array{id: string, capitulo: string, seccion: string, titulo: string, texto: string, cambios: list<string>, estado: string, contraste: ?string, referencia: string}
     */
    protected static function ajustar(array $articulo): array
    {
        return $articulo;
    }

    /** @return list<array{boletin: string, que: string, url: string}> */
    abstract public static function publicaciones(): array;

    /** @return list<list<string>> */
    abstract public static function sinonimos(): array;

    /** @return list<string> */
    abstract public static function atajos(): array;

    /** Normativa estatal o autonómica que la complementa: estas ordenanzas no la llevan. */
    public static function complemento(): array
    {
        return [];
    }
}
