<?php

namespace App\Services;

use App\Support\CuadranteRepository;
use App\Support\Fechas;
use App\Support\PdfCuadrante;
use DateTimeImmutable;
use Generator;
use Illuminate\Database\Connection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PDO;
use Pdo\Mysql;
use RuntimeException;
use Throwable;

/**
 * Copia diaria de la base de datos en Google Drive (php artisan copia:base): un dump SQL normal comprimido (.sql.gz), que
 * se abre con cualquier programa de MySQL. Lleva una sentencia por línea y acaba con el recuento, que demuestra que está entero.
 * Al lado deja el cuadrante en PDF, una hoja por mes, para poder consultarlo aunque la app no funcione.
 */
class CopiaBaseService
{
    public const TABLA = 'app_copias_base';

    /** Todas las copias de los últimos días y, de más atrás, la primera de cada mes durante un año. */
    public const DIAS = 30;

    public const MESES = 12;

    /** Horas sin una copia buena a partir de las que se avisa al administrador en Inicio. */
    private const HORAS_AVISO = 36;

    /** Tablas de usar y tirar: se copia su estructura, no lo que tienen. */
    private const SIN_DATOS = ['cache', 'cache_locks', 'sessions'];

    private const BYTES_POR_INSERT = 524288;

    public function __construct(private GoogleDriveService $drive, private CuadranteRepository $cuadrantes) {}

    /**
     * Las variables que faltan para poder hacer copias.
     *
     * @return list<string>
     */
    public static function faltan(): array
    {
        $faltan = array_filter(['client_id', 'client_secret', 'refresh_token'], fn ($k) => trim((string) config("services.google_drive.{$k}")) === '');

        return array_map(fn ($k) => 'GOOGLE_DRIVE_'.strtoupper($k), array_values($faltan));
    }

    /**
     * Hace la copia, la sube y borra las antiguas. Queda anotada, haya ido bien o mal.
     *
     * @return array{archivo: string, bytes: int, tablas: int, filas: int, detalle: string|null} detalle: por qué no lleva el PDF del cuadrante
     */
    public function hacer(): array
    {
        $turno = Cache::lock('copia-base', 900);
        if (! $turno->get()) {
            throw new RuntimeException('Ya se está haciendo una copia. Espera unos minutos.');
        }
        $ruta = tempnam(sys_get_temp_dir(), 'copia');
        try {
            if ($faltan = self::faltan()) {
                throw new RuntimeException('Falta configurar: '.implode(', ', $faltan).'.');
            }
            $ahora = new DateTimeImmutable('now', Fechas::tz());
            $nombre = 'copia-'.$ahora->format('Y-m-d-Hi').'.sql.gz';
            $this->exportar($ruta);
            $recuento = $this->comprobar($ruta);
            clearstatcache(true, $ruta);
            $hecha = ['archivo' => $nombre, 'bytes' => (int) filesize($ruta)] + $recuento;
            $this->drive->subir($ruta, $nombre, $ahora->format('Y-m-d'));
            $anotada = $this->anotar(true, $hecha);
        } catch (Throwable $e) {
            rescue(fn () => $this->anotar(false, ['detalle' => mb_substr(self::motivo($e), 0, 255)]));
            throw $e;
        } finally {
            @unlink($ruta);
            $turno->release();
        }
        // La copia nueva ya está a salvo: si falla la limpieza, no se pierde nada y se reintenta mañana.
        rescue(fn () => $this->borrarAntiguas());

        $detalle = $this->guardarCuadrante($ahora, $anotada);
        rescue(fn () => $this->ordenarCarpetas());

        return $hecha + ['detalle' => $detalle];
    }

    /**
     * Sube el cuadrante en PDF. Si falla, la copia de la base ya hecha sigue valiendo: queda apuntado en ella y se avisa.
     *
     * @return string|null lo que ha fallado
     */
    private function guardarCuadrante(DateTimeImmutable $ahora, int $anotada): ?string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cuadrante');
        try {
            $pdf = $this->cuadrante($ahora);
            if ($pdf === null) {
                return null;
            }
            if (file_put_contents($ruta, $pdf) !== strlen($pdf)) {
                throw new RuntimeException('No se ha podido escribir el PDF: puede que no quede espacio en el servidor.');
            }
            $this->drive->subir($ruta, 'cuadrante-'.$ahora->format('Y-m-d-Hi').'.pdf', $ahora->format('Y-m-d'), GoogleDriveService::CUADRANTE, 'application/pdf');
        } catch (Throwable $e) {
            report($e);
            $detalle = mb_substr(self::motivo($e), 0, 255);
            rescue(fn () => DB::table(self::TABLA)->where('id', $anotada)->update(['detalle' => $detalle]));

            return $detalle;
        } finally {
            @unlink($ruta);
        }
        rescue(fn () => $this->limpiar(GoogleDriveService::CUADRANTE));

        return null;
    }

    /** El PDF con una hoja por cada mes que tiene cuadrante, del primero al último; null si no hay ninguno. */
    public function cuadrante(DateTimeImmutable $ahora): ?string
    {
        $limites = DB::table('app_cuadrante_dias')->selectRaw('min(fecha) as primero, max(fecha) as ultimo')->first();
        if (! $limites?->primero) {
            return null;
        }
        $desde = substr((string) $limites->primero, 0, 7);
        $hasta = substr((string) $limites->ultimo, 0, 7);
        $meses = ((int) substr($hasta, 0, 4) - (int) substr($desde, 0, 4)) * 12 + (int) substr($hasta, 5, 2) - (int) substr($desde, 5, 2) + 1;
        $vistas = array_values(array_filter($this->cuadrantes->vistasMensuales($desde, $meses, $ahora->format('Y-m-d')), fn (array $v) => $v['filas'] !== []));

        return $vistas ? PdfCuadrante::generar($vistas, 'Copia del '.$ahora->format('d/m/Y H:i')) : null;
    }

    /** Lo que ha fallado, en palabras que se pueden enseñar (sin direcciones ni claves). */
    public static function motivo(Throwable $e): string
    {
        return match (true) {
            $e instanceof RequestException => 'Google Drive ha respondido con un error (HTTP '.$e->response->status().($e->response->json('error.errors.0.reason') ? ', '.$e->response->json('error.errors.0.reason') : '').').',
            $e instanceof ConnectionException => 'No se ha podido conectar con Google Drive.',
            $e::class === RuntimeException::class => $e->getMessage(),
            default => 'Error inesperado: el detalle está en Registro de errores.',
        };
    }

    /**
     * Aviso para el administrador si hace demasiado que no hay una copia buena.
     *
     * @return array{num: int, texto: string}|null
     */
    public function aviso(): ?array
    {
        $copia = DB::table(self::TABLA)->where('ok', true)->orderByDesc('hecha_en')->orderByDesc('id')->first(['hecha_en', 'detalle']);
        $ultima = $copia?->hecha_en;
        if ($ultima === null) {
            return self::faltan() === [] ? ['num' => 1, 'texto' => 'aviso: aún no se ha hecho ninguna copia de la base de datos'] : null;
        }
        $horas = intdiv(time() - strtotime($ultima.' UTC'), 3600);
        if ($horas < self::HORAS_AVISO) {
            return $copia->detalle === null ? null : ['num' => 1, 'texto' => 'aviso: la última copia se ha quedado sin el cuadrante en PDF'];
        }
        $dias = max(1, intdiv($horas, 24));

        return ['num' => $dias, 'texto' => $dias === 1 ? 'día sin copia de la base de datos' : 'días sin copia de la base de datos'];
    }

    /**
     * @return Collection<int, object>
     */
    public function ultimas(int $cuantas = 15): Collection
    {
        return DB::table(self::TABLA)->orderByDesc('id')->limit($cuantas)->get()->each(function (object $c): void {
            $c->cuando = (new DateTimeImmutable($c->hecha_en.' UTC'))->setTimezone(Fechas::tz())->format('d/m/Y H:i');
        });
    }

    /**
     * Las copias que ya no hay que guardar.
     *
     * @param  list<array{id: string, nombre: string, fecha: string}>  $copias
     * @return list<array{id: string, nombre: string, fecha: string}>
     */
    public static function sobrantes(array $copias, string $hoy): array
    {
        $dia = new DateTimeImmutable($hoy);
        $desdeDiarias = $dia->modify('-'.self::DIAS.' days')->format('Y-m-d');
        $desdeMensuales = $dia->modify('first day of this month')->modify('-'.self::MESES.' months')->format('Y-m-d');
        usort($copias, fn ($a, $b) => [$a['fecha'], $a['nombre']] <=> [$b['fecha'], $b['nombre']]);
        $meses = [];
        $sobran = [];
        foreach ($copias as $c) {
            // Sin fecha reconocible no se toca.
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $c['fecha'])) {
                continue;
            }
            $mes = substr($c['fecha'], 0, 7);
            $primera = ! isset($meses[$mes]);
            $meses[$mes] = true;
            if ($c['fecha'] < $desdeDiarias && ! ($primera && $c['fecha'] >= $desdeMensuales)) {
                $sobran[] = $c;
            }
        }

        return $sobran;
    }

    /** Escribe en $ruta el dump comprimido de la base de la app. */
    public function exportar(string $ruta): void
    {
        $salida = gzopen($ruta, 'wb6');
        foreach ($this->sentencias() as $linea) {
            if (gzwrite($salida, $linea."\n") !== strlen($linea) + 1) {
                throw new RuntimeException('No se ha podido escribir la copia: puede que no quede espacio en el servidor.');
            }
        }
        if (! gzclose($salida)) {
            throw new RuntimeException('No se ha podido escribir la copia: puede que no quede espacio en el servidor.');
        }
    }

    /**
     * Lee la copia entera y mira que acabe donde debe.
     *
     * @return array{tablas: int, filas: int}
     */
    public function comprobar(string $ruta): array
    {
        $final = '';
        $entrada = gzopen($ruta, 'rb');
        while (! gzeof($entrada)) {
            $trozo = gzread($entrada, 1048576);
            if ($trozo === false || $trozo === '') {
                break;
            }
            $final = substr($final.$trozo, -200);
        }
        gzclose($entrada);
        if (! preg_match('/\n-- Fin: (\d+) tablas, (\d+) filas\n$/D', $final, $m)) {
            throw new RuntimeException('La copia está incompleta.');
        }

        return ['tablas' => (int) $m[1], 'filas' => (int) $m[2]];
    }

    /**
     * La base en SQL, una sentencia por línea, tal como estaba en un mismo instante aunque alguien la use a la vez.
     *
     * @return Generator<int, string>
     */
    private function sentencias(): Generator
    {
        $sinBuffer = PHP_VERSION_ID >= 80400 ? Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $pdo = $this->conexion()->getPdo();
        try {
            $pdo->exec("SET SESSION time_zone = '+00:00'");
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
            yield '-- Copia de la base de datos de plsapobla';
            yield 'SET NAMES utf8mb4;';
            yield "SET SESSION time_zone = '+00:00';";
            yield "SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO';";
            yield 'SET SESSION foreign_key_checks = 0;';
            $tablas = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
            $total = 0;
            foreach ($tablas as $tabla) {
                $nombre = self::nombre($tabla);
                $crear = (string) $pdo->query("SHOW CREATE TABLE {$nombre}")->fetch(PDO::FETCH_NUM)[1];
                yield preg_replace('/\s*\R\s*/', ' ', $crear).';';
                if (in_array($tabla, self::SIN_DATOS, true)) {
                    continue;
                }
                $columnas = self::columnas($crear);
                $esperadas = (int) $pdo->query("SELECT COUNT(*) FROM {$nombre}")->fetchColumn();

                // Sin buffer: las filas llegan de una en una, no toda la tabla a memoria.
                $pdo->setAttribute($sinBuffer, false);
                $filas = $pdo->query('SELECT '.implode(', ', array_map(self::leerColumna(...), array_keys($columnas), $columnas))." FROM {$nombre}");
                $inicio = "INSERT INTO {$nombre} (".implode(', ', array_map(self::nombre(...), array_keys($columnas))).') VALUES ';
                $tipos = array_values($columnas);
                $valores = '';
                $leidas = 0;
                while (($fila = $filas->fetch(PDO::FETCH_NUM)) !== false) {
                    $leidas++;
                    $valores .= ($valores === '' ? '(' : ', (').implode(', ', array_map(fn ($v, $tipo) => self::valor($pdo, $v, $tipo), $fila, $tipos)).')';
                    if (strlen($valores) >= self::BYTES_POR_INSERT) {
                        yield $inicio.$valores.';';
                        $valores = '';
                    }
                }
                $filas->closeCursor();
                $pdo->setAttribute($sinBuffer, true);
                if ($valores !== '') {
                    yield $inicio.$valores.';';
                }
                if ($leidas !== $esperadas) {
                    throw new RuntimeException("No se han podido leer todas las filas de {$tabla}.");
                }
                $total += $leidas;
            }
            yield '-- Fin: '.count($tablas)." tablas, {$total} filas";
        } finally {
            unset($pdo, $filas);
            DB::purge('copia_exportar');
        }
    }

    /** Conexión aparte, nunca reutilizada: cambia ajustes de la sesión que no deben llegar a las visitas. */
    private function conexion(): Connection
    {
        $config = (array) config('database.connections.'.config('database.default'));
        $config['options'] = [PDO::ATTR_PERSISTENT => false] + ($config['options'] ?? []);

        return DB::connectUsing('copia_exportar', $config, true);
    }

    /**
     * Columnas y su tipo, sin las calculadas (MySQL las rellena solo). Se sacan del CREATE TABLE: preguntarlas aparte
     * tarda segundos por tabla en Wasmer.
     *
     * @return array<string, string>
     */
    private static function columnas(string $crear): array
    {
        $columnas = [];
        preg_match_all('/^\s+`((?:[^`]|``)+)` (\w+)(.*)$/m', $crear, $lineas, PREG_SET_ORDER);
        foreach ($lineas as [, $nombre, $tipo, $resto]) {
            // Sin los textos entre comillas: un comentario o un valor por defecto no cuentan.
            if (! str_contains((string) preg_replace("/'(?:[^'\\\\]|''|\\\\.)*'/", '', $resto), 'GENERATED ALWAYS AS')) {
                $columnas[str_replace('``', '`', $nombre)] = strtolower($tipo);
            }
        }

        return $columnas;
    }

    private static function nombre(string $nombre): string
    {
        return '`'.str_replace('`', '``', $nombre).'`';
    }

    private static function binario(string $tipo): bool
    {
        return str_contains($tipo, 'binary') || str_contains($tipo, 'blob');
    }

    private static function leerColumna(string $columna, string $tipo): string
    {
        $nombre = self::nombre($columna);

        return match (true) {
            self::binario($tipo) => "HEX({$nombre})",
            $tipo === 'bit' => "{$nombre} + 0",
            $tipo === 'float' => "{$nombre} + 0e0",
            default => $nombre,
        };
    }

    private static function valor(PDO $pdo, mixed $valor, string $tipo): string
    {
        return match (true) {
            $valor === null => 'NULL',
            is_int($valor) => (string) $valor,
            is_float($valor) => var_export($valor, true),
            self::binario($tipo) => $valor === '' ? "''" : '0x'.$valor,
            default => $pdo->quote((string) $valor),
        };
    }

    private function borrarAntiguas(): void
    {
        $this->limpiar(GoogleDriveService::BASE);
        DB::table(self::TABLA)->where('hecha_en', '<', gmdate('Y-m-d H:i:s', time() - 400 * 86400))->delete();
    }

    /** Las copias sueltas, a la carpeta de su día; y fuera las carpetas que se han quedado sin ninguna. */
    private function ordenarCarpetas(): void
    {
        $copias = [...$this->drive->copias(GoogleDriveService::BASE), ...$this->drive->copias(GoogleDriveService::CUADRANTE)];
        $this->drive->ordenar($copias);
        $this->drive->quitarVacias([Fechas::hoy(), ...array_column($copias, 'fecha')]);
    }

    /** Borra de Drive las copias de una clase (la base o el cuadrante) que ya no hay que guardar. */
    private function limpiar(string $clase): void
    {
        foreach (self::sobrantes($this->drive->copias($clase), Fechas::hoy()) as $c) {
            $this->drive->borrar($c['id']);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function anotar(bool $ok, array $datos): int
    {
        return DB::table(self::TABLA)->insertGetId(['hecha_en' => gmdate('Y-m-d H:i:s'), 'ok' => $ok] + $datos);
    }
}
