<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Texto con formato sencillo (mensajes generales y servicios del informe de fin de semana): negrita, cursiva, subrayado, listas, enlaces y unos pocos colores.
 * Lo que llega del editor se limpia con una lista blanca: cualquier otra etiqueta se quita (dejando su texto) y no
 * pasa ningún atributo salvo el enlace (http, https o mailto) y el color, que se guarda como clase «mg-color-…».
 * Los textos antiguos, sin etiquetas, se enseñan tal cual con sus saltos de línea.
 */
class TextoConFormato
{
    /** Colores que se pueden elegir: nombre => color (legibles sobre fondo claro). */
    public const COLORES = ['rojo' => '#b91c1c', 'azul' => '#1d4ed8', 'verde' => '#15803d', 'naranja' => '#c2410c', 'morado' => '#7e22ce'];

    /** Etiquetas que se conservan, con la que se guarda. */
    private const ETIQUETAS = ['b' => 'strong', 'strong' => 'strong', 'i' => 'em', 'em' => 'em', 'u' => 'u', 'ul' => 'ul', 'ol' => 'ol', 'li' => 'li', 'p' => 'p', 'div' => 'p', 'br' => 'br'];

    /** ¿Lleva formato (etiquetas HTML) o es texto llano? */
    public static function tieneFormato(string $texto): bool
    {
        return (bool) preg_match('/<\s*\/?\s*[a-z][a-z0-9]*[\s>\/]/i', $texto);
    }

    /** Lo que se guarda: el texto llano tal cual, o el HTML limpio. */
    public static function limpiar(string $entrada): string
    {
        $entrada = trim($entrada);
        if (! self::tieneFormato($entrada)) {
            return $entrada;
        }
        $raiz = self::raiz($entrada);
        $html = $raiz ? self::hijos($raiz) : '';
        // Fuera párrafos y saltos vacíos al principio y al final.
        $html = preg_replace('#^(\s|<br>|<p>(\s|<br>)*</p>)+|(\s|<br>|<p>(\s|<br>)*</p>)+$#u', '', $html);

        return trim((string) $html);
    }

    /** HTML seguro para enseñar: el texto llano con sus saltos de línea, o el HTML limpio. */
    public static function html(?string $texto): string
    {
        $texto = (string) $texto;

        return self::tieneFormato($texto) ? self::limpiar($texto) : nl2br(e($texto), false);
    }

    /** ¿Queda algo que leer (no solo etiquetas o espacios)? */
    public static function estaVacio(string $texto): bool
    {
        return trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], ' ', $texto)), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{A0}") === '';
    }

    /**
     * El texto línea a línea (cada párrafo, salto o punto de una lista), solo con negrita, cursiva y subrayado.
     *
     * @return list<array{html: string, numerada: bool}>
     */
    public static function lineas(string $texto): array
    {
        $lineas = [['html' => '', 'numerada' => false]];
        if (! self::tieneFormato($texto)) {
            $lineas = array_map(fn ($l) => ['html' => e($l), 'numerada' => false], preg_split('/\r?\n/', $texto));
        } elseif ($raiz = self::raiz(self::limpiar($texto))) {
            self::recorrer($raiz, [], false, $lineas);
        }
        $out = [];
        foreach ($lineas as $l) {
            // Los guiones o números puestos a mano sobran: cada línea ya sale como un punto. «20.30» o «3.000» no son de una lista.
            $html = $l['numerada'] ? $l['html'] : preg_replace('/^((?:<[^>]+>|\s)*)(?:[-*•·]|\d+[.)](?!\d))\s*/u', '$1', $l['html']);
            if (! self::estaVacio($html)) {
                $out[] = ['html' => trim($html), 'numerada' => $l['numerada']];
            }
        }

        return $out;
    }

    /**
     * @param  list<string>  $abiertas  negrita, cursiva o subrayado en que está lo que se recorre
     * @param  list<array{html: string, numerada: bool}>  $lineas
     */
    private static function recorrer(DOMNode $nodo, array $abiertas, bool $numerada, array &$lineas): void
    {
        foreach ($nodo->childNodes as $hijo) {
            if ($hijo instanceof DOMText) {
                $html = htmlspecialchars($hijo->nodeValue ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                foreach (array_reverse($abiertas) as $tag) {
                    $html = "<{$tag}>{$html}</{$tag}>";
                }
                $lineas[count($lineas) - 1]['html'] .= $html;
            } elseif ($hijo instanceof DOMElement) {
                $tag = strtolower($hijo->tagName);
                $bloque = in_array($tag, ['p', 'ul', 'ol', 'li', 'br'], true);
                if ($bloque) {
                    $lineas[] = ['html' => '', 'numerada' => $tag === 'li' ? $numerada : false];
                }
                self::recorrer($hijo, in_array($tag, ['strong', 'em', 'u'], true) ? [...$abiertas, $tag] : $abiertas, $tag === 'ol' || ($tag !== 'ul' && $numerada), $lineas);
                if ($bloque && $tag !== 'br') {
                    $lineas[] = ['html' => '', 'numerada' => false];
                }
            }
        }
    }

    private static function raiz(string $html): ?DOMElement
    {
        $doc = new DOMDocument;
        $previo = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="raiz">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previo);

        return $doc->getElementById('raiz');
    }

    private static function hijos(DOMNode $nodo): string
    {
        $out = '';
        foreach ($nodo->childNodes as $hijo) {
            $out .= self::nodo($hijo);
        }

        return $out;
    }

    private static function nodo(DOMNode $nodo): string
    {
        if ($nodo instanceof DOMText) {
            return htmlspecialchars($nodo->nodeValue ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8', false);
        }
        if (! $nodo instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($nodo->tagName);
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'template', 'head', 'title', 'noscript', 'svg', 'math'], true)) {
            return '';
        }
        $dentro = self::hijos($nodo);
        if ($tag === 'a') {
            $href = trim($nodo->getAttribute('href'));
            if (! preg_match('#^(https?://|mailto:)[^\s"<>]+$#i', $href)) {
                return $dentro;
            }

            return '<a href="'.htmlspecialchars($href, ENT_QUOTES | ENT_HTML5, 'UTF-8').'" target="_blank" rel="noopener noreferrer">'.$dentro.'</a>';
        }
        if (in_array($tag, ['span', 'font'], true)) {
            $clase = preg_match('/\bmg-color-([a-z]+)\b/', $nodo->getAttribute('class'), $m) && isset(self::COLORES[$m[1]]) ? $m[1] : null;
            $color = $clase ?? self::nombreColor($nodo->getAttribute('color') ?: self::colorDeEstilo($nodo->getAttribute('style')));

            return $color && $dentro !== '' ? '<span class="mg-color-'.$color.'">'.$dentro.'</span>' : $dentro;
        }
        if (! isset(self::ETIQUETAS[$tag])) {
            return $dentro;
        }
        $propia = self::ETIQUETAS[$tag];
        if ($propia === 'br') {
            return '<br>';
        }
        // Un párrafo con listas u otros párrafos dentro no se envuelve (no sería HTML válido).
        if ($propia === 'p' && preg_match('#<(ul|ol|p)>#', $dentro)) {
            return $dentro;
        }

        return "<{$propia}>{$dentro}</{$propia}>";
    }

    private static function colorDeEstilo(string $estilo): string
    {
        return preg_match('/(?:^|;)\s*color\s*:\s*([^;]+)/i', $estilo, $m) ? trim($m[1]) : '';
    }

    /** Nombre del color de la lista que corresponde a «#b91c1c», «rgb(185, 28, 28)» o la clase; null si no es de la lista. */
    private static function nombreColor(string $valor): ?string
    {
        $valor = strtolower(trim($valor));
        if (preg_match('/^rgb\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)\s*\)$/', $valor, $m)) {
            $valor = sprintf('#%02x%02x%02x', $m[1], $m[2], $m[3]);
        }
        $nombre = array_search($valor, self::COLORES, true);

        return $nombre === false ? null : $nombre;
    }
}
