<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga en CSV de una tabla de la app. Se abre bien en Excel en español: UTF-8 con BOM y punto y coma.
 */
class Csv
{
    /**
     * @param  list<string>  $cabecera
     * @param  iterable<array<int, scalar|null>>  $filas
     */
    public static function descargar(string $nombre, array $cabecera, iterable $filas): StreamedResponse
    {
        $nombre = preg_replace('/[^A-Za-z0-9._-]+/', '-', $nombre).'.csv';

        return response()->streamDownload(function () use ($cabecera, $filas) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $cabecera, ';', '"', '');
            foreach ($filas as $fila) {
                fputcsv($out, array_map(fn ($v) => self::celda($v), array_values($fila)), ';', '"', '');
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }

    /** Evita que Excel interprete como fórmula un texto que empieza por =, +, - o @. */
    private static function celda(mixed $v): string
    {
        if (is_float($v)) {
            return str_replace('.', ',', (string) round($v, 2));
        }
        $s = (string) $v;

        return $s !== '' && in_array($s[0], ['=', '+', '-', '@'], true) && ! is_numeric($s) ? "'".$s : $s;
    }
}
