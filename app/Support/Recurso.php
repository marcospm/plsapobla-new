<?php

namespace App\Support;

/**
 * Dirección de un archivo de public/ (CSS, JS…) con ?v= huella de su contenido. El navegador lo guarda
 * 7 días (.htaccess): al cambiar el archivo cambia la huella y se descarga el nuevo, sin depender de la
 * fecha que le ponga el servidor al desplegar.
 */
class Recurso
{
    /** @var array<string, string> Huellas ya calculadas en esta petición (ruta => huella). */
    private static array $huellas = [];

    public static function url(string $ruta): string
    {
        $huella = self::huella($ruta);

        return asset($ruta).($huella !== '' ? '?v='.$huella : '');
    }

    public static function huella(string $ruta): string
    {
        if (! isset(self::$huellas[$ruta])) {
            $archivo = public_path($ruta);
            self::$huellas[$ruta] = is_file($archivo) ? substr((string) md5_file($archivo), 0, 12) : '';
        }

        return self::$huellas[$ruta];
    }
}
