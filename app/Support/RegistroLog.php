<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Lee el registro de la aplicación (storage/logs/laravel.log) para la pantalla «Registro de errores» del admin: cada entrada con su
 * fecha, nivel, mensaje, tipo de excepción, referencia del error (la que ve el agente en «Algo ha fallado») y traza.
 */
class RegistroLog
{
    /** Bytes del final del archivo que se leen: lo más reciente. Un registro más grande se enseña recortado. */
    public const MAXIMO_BYTES = 5 * 1024 * 1024;

    /** Líneas de la traza que se guardan de cada entrada. */
    private const LINEAS_TRAZA = 60;

    /** Niveles que cuentan como error. */
    public const NIVELES_ERROR = ['error', 'critical', 'alert', 'emergency'];

    public function ruta(): string
    {
        return (string) config('logging.channels.single.path', storage_path('logs/laravel.log'));
    }

    public function tamano(): int
    {
        return is_file($this->ruta()) ? (int) filesize($this->ruta()) : 0;
    }

    public function recortado(): bool
    {
        return $this->tamano() > self::MAXIMO_BYTES;
    }

    /**
     * Entradas del registro, la más reciente primero.
     *
     * @return Collection<int, array{fecha: string, nivel: string, mensaje: string, tipo: ?string, ref: ?string, url: ?string, lugar: ?string, traza: string}>
     */
    public function entradas(): Collection
    {
        $texto = $this->leerFinal();
        if ($texto === '') {
            return collect();
        }
        $trozos = preg_split('/^(?=\[\d{4}-\d{2}-\d{2}[ T][^\]]*\] [\w-]+\.\w+: )/m', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return collect($trozos)->map(fn (string $t) => $this->entrada($t))->filter()->reverse()->values();
    }

    /** Vacía el registro (el archivo queda, sin contenido). */
    public function vaciar(): void
    {
        if (is_file($this->ruta())) {
            file_put_contents($this->ruta(), '');
        }
    }

    private function leerFinal(): string
    {
        $tamano = $this->tamano();
        if ($tamano === 0) {
            return '';
        }
        $h = fopen($this->ruta(), 'rb');
        if ($h === false) {
            return '';
        }
        $desde = max(0, $tamano - self::MAXIMO_BYTES);
        fseek($h, $desde);
        $texto = (string) stream_get_contents($h);
        fclose($h);
        // Si empieza a mitad de una entrada, esa se descarta.
        if ($desde > 0 && preg_match('/^\[\d{4}-\d{2}-\d{2}[ T]/m', $texto, $m, PREG_OFFSET_CAPTURE)) {
            $texto = substr($texto, $m[0][1]);
        }

        return $texto;
    }

    /** @return array{fecha: string, nivel: string, mensaje: string, tipo: ?string, ref: ?string, url: ?string, lugar: ?string, traza: string}|null */
    private function entrada(string $t): ?array
    {
        if (! preg_match('/^\[([^\]]+)\] [\w-]+\.(\w+): (.*)$/s', rtrim($t), $m)) {
            return null;
        }
        $cuerpo = $m[3];
        $primeraLinea = strtok($cuerpo, "\n") ?: '';
        $mensaje = trim((string) preg_replace('/\s+(\{".*|\[\]\s*\[\]|\[\])\s*$/s', '', $primeraLinea));
        $tipo = $lugar = null;
        if (preg_match('/\[object\] \(([A-Za-z0-9_\\\\]+)\(code: [^)]*\): .*? at (\S+:\d+)\)/s', $cuerpo, $e)) {
            $tipo = str_replace('\\\\', '\\', $e[1]);
            $lugar = str_replace('\\\\', '\\', $e[2]);
        }
        $traza = str_contains($cuerpo, '[stacktrace]')
            ? implode("\n", array_slice(explode("\n", trim(substr($cuerpo, strpos($cuerpo, '[stacktrace]') + 12))), 0, self::LINEAS_TRAZA))
            : '';

        return [
            'fecha' => $m[1],
            'nivel' => strtolower($m[2]),
            'mensaje' => mb_substr($mensaje, 0, 2000),
            'tipo' => $tipo,
            'ref' => preg_match('/"ref":"([A-Z0-9]+)"/', $cuerpo, $r) ? $r[1] : null,
            'url' => preg_match('/"url":"((?:[^"\\\\]|\\\\.)*)"/', $cuerpo, $u) ? stripslashes($u[1]) : null,
            'lugar' => $lugar,
            'traza' => $traza,
        ];
    }
}
