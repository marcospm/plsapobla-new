<?php

namespace App\Support;

/**
 * Dirección de un archivo de public/ (CSS, JS, imágenes…) con ?v= huella de su contenido. El navegador lo guarda
 * 7 días (.htaccess): al cambiar el archivo cambia la huella y se descarga el nuevo en el siguiente deploy, sin
 * depender de la fecha que le ponga el servidor al desplegar.
 *
 * En producción las huellas salen de bootstrap/cache/recursos.php, que calcula `php artisan recursos:huellas` al
 * construir (script «wasmer-build»); si falta un archivo en esa lista, o fuera de producción, se calcula al vuelo.
 */
class Recurso
{
    /** Extensiones que llevan huella (las mismas que .htaccess guarda 7 días). */
    private const EXTENSIONES = ['css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico', 'woff', 'woff2'];

    /** @var array<string, string> Huellas ya calculadas en esta petición (ruta => huella). */
    private static array $huellas = [];

    private static bool $cargadas = false;

    public static function url(string $ruta): string
    {
        $ruta = ltrim($ruta, '/');
        $huella = self::huella($ruta);

        return asset($ruta).($huella !== '' ? '?v='.$huella : '');
    }

    public static function huella(string $ruta): string
    {
        $ruta = ltrim($ruta, '/');
        if (! self::$cargadas) {
            self::$cargadas = true;
            $archivo = self::archivoHuellas();
            if (app()->isProduction() && is_file($archivo)) {
                self::$huellas = (array) require $archivo;
            }
        }
        if (! isset(self::$huellas[$ruta])) {
            $archivo = public_path($ruta);
            self::$huellas[$ruta] = is_file($archivo) ? substr((string) md5_file($archivo), 0, 12) : '';
        }

        return self::$huellas[$ruta];
    }

    public static function archivoHuellas(): string
    {
        return base_path('bootstrap/cache/recursos.php');
    }

    /**
     * Huellas de todos los archivos de public/ con una extensión de EXTENSIONES.
     *
     * @return array<string, string> ruta relativa a public/ (con «/») => huella
     */
    public static function calcularTodas(): array
    {
        $base = public_path();
        $out = [];
        $archivos = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
        foreach ($archivos as $f) {
            if (! $f->isFile() || ! in_array(strtolower($f->getExtension()), self::EXTENSIONES, true)) {
                continue;
            }
            $ruta = str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
            $out[$ruta] = substr((string) md5_file($f->getPathname()), 0, 12);
        }
        ksort($out);

        return $out;
    }

    /** Para las pruebas: olvida lo calculado en esta petición. */
    public static function olvidar(): void
    {
        self::$huellas = [];
        self::$cargadas = false;
    }
}
