<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;

/**
 * Textos que en la base de datos van cifrados con la clave de la aplicación (APP_KEY): lo escrito en los informes de fin de
 * semana y en las hojas de servicio. Sin esa clave no se pueden recuperar.
 */
class TextoCifrado
{
    /** Así empieza siempre lo que cifra Laravel («{"iv":» en base64). */
    private const MARCA = 'eyJpdiI6';

    public static function cifrar(?string $texto): ?string
    {
        return $texto === null || $texto === '' ? $texto : Crypt::encryptString($texto);
    }

    /** @param  array<mixed>  $datos */
    public static function cifrarJson(array $datos): string
    {
        return Crypt::encryptString((string) json_encode($datos, JSON_UNESCAPED_UNICODE));
    }

    /** Lo guardado, ya legible. Lo que aún no esté cifrado se devuelve igual. */
    public static function leer(?string $guardado): ?string
    {
        return self::estaCifrado($guardado) ? Crypt::decryptString((string) $guardado) : $guardado;
    }

    public static function estaCifrado(?string $guardado): bool
    {
        return str_starts_with((string) $guardado, self::MARCA);
    }
}
