<?php

namespace App\Services;

use App\Support\CuadranteRepository;
use App\Support\Fechas;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use Throwable;

/**
 * TEMPORAL: cuánto tarda la app en hablar con MySQL, separando la red, abrir la conexión y consultar. Sirve para saber
 * por qué producción tarda segundos con una sola consulta; se quita cuando esté resuelto. Solo lee.
 */
class DiagnosticoBaseService
{
    /** Conexiones nuevas y consultas sencillas que se miden cada vez. */
    private const REPETICIONES = 3;

    private const NORMAL = 'diagnostico_normal';

    private const REUTILIZABLE = 'diagnostico_reutilizable';

    /**
     * @return list<array{grupo: string, medida: string, valor: string}>
     */
    public function medir(): array
    {
        $antes = defined('LARAVEL_START') ? (microtime(true) - LARAVEL_START) * 1000 : null;
        $filas = [];
        $anotar = function (string $grupo, string $medida, string $valor) use (&$filas): void {
            $filas[] = ['grupo' => $grupo, 'medida' => $medida, 'valor' => $valor];
        };

        if ($antes !== null) {
            $anotar('Esta visita', 'Hasta empezar a medir (arranque, sesión y primera conexión)', self::ms($antes));
        }
        $anotar('Red', 'Llegar al servidor de MySQL (sin cifrar ni identificarse)', $this->cronometrar($this->alcanzarServidor(...)));

        for ($i = 1; $i <= self::REPETICIONES; $i++) {
            $anotar('Conexión nueva', "Conectar, intento {$i}", $this->cronometrar(fn () => $this->conexion(self::NORMAL, [PDO::ATTR_PERSISTENT => false])->getPdo()));
            $anotar('Conexión nueva', "Primera consulta, intento {$i}", $this->cronometrar(fn () => DB::connection(self::NORMAL)->select('select 1')));
        }
        for ($i = 1; $i <= self::REPETICIONES; $i++) {
            $anotar('Ya conectado', "Consulta mínima {$i}", $this->cronometrar(fn () => DB::connection(self::NORMAL)->select('select 1')));
        }
        [$anio, $mes] = array_map('intval', explode('-', substr(Fechas::hoy(), 0, 7)));
        $anotar('Ya conectado', 'Montar el cuadrante de este mes', $this->cronometrar(fn () => app(CuadranteRepository::class)->vistaMensual($anio, $mes, Fechas::hoy())));

        $anotar('Conexión reutilizable', 'Conectar', $this->cronometrar(fn () => $this->conexion(self::REUTILIZABLE, [PDO::ATTR_PERSISTENT => true])->getPdo()));
        $anotar('Conexión reutilizable', '¿Venía abierta de una visita anterior?', $this->reutilizada());

        $anotar('Servidor', 'La app reutiliza la conexión', (config('database.connections.'.config('database.default').'.options')[PDO::ATTR_PERSISTENT] ?? false) ? 'Sí' : 'No');
        $anotar('Servidor', 'Conexiones abiertas / máximo', rescue(fn () => DB::selectOne("show global status like 'Threads_connected'")->Value.' / '.DB::scalar('select @@max_connections'), 'No disponible'));
        $anotar('Servidor', 'Proceso de PHP', (string) getmypid());
        $anotar('Servidor', 'Versión de la base', rescue(fn () => (string) DB::scalar('select version()'), 'No disponible'));
        DB::purge(self::NORMAL);
        DB::purge(self::REUTILIZABLE);

        return $filas;
    }

    /**
     * Conexión aparte con los mismos datos que la de la app, abierta de cero.
     *
     * @param  array<int, mixed>  $opciones
     */
    private function conexion(string $nombre, array $opciones = []): Connection
    {
        $config = (array) config('database.connections.'.config('database.default'));
        $config['options'] = $opciones + ($config['options'] ?? []);

        return DB::connectUsing($nombre, $config, true);
    }

    /** Una marca que solo dura lo que la conexión: si ya estaba, la conexión es la de otra visita. */
    private function reutilizada(): string
    {
        return rescue(function (): string {
            $conexion = DB::connection(self::REUTILIZABLE);
            $visitas = (int) $conexion->scalar('select coalesce(@diagnostico_visitas, 0)');
            $conexion->statement('set @diagnostico_visitas = '.($visitas + 1));

            return $visitas > 0 ? "Sí (usada {$visitas} ".($visitas === 1 ? 'vez' : 'veces').' antes)' : 'No, es nueva';
        }, 'Error');
    }

    private function alcanzarServidor(): void
    {
        $config = (array) config('database.connections.'.config('database.default'));
        $socket = stream_socket_client('tcp://'.$config['host'].':'.$config['port'], $codigo, $mensaje, 10);
        if ($socket !== false) {
            fclose($socket);
        }
    }

    /** Tiempo de una operación, o «Error» si falla (el detalle queda en los logs, no en pantalla). */
    private function cronometrar(Closure $operacion): string
    {
        $inicio = hrtime(true);
        try {
            $operacion();
        } catch (Throwable $e) {
            report($e);

            return 'Error';
        }

        return self::ms((hrtime(true) - $inicio) / 1e6);
    }

    private static function ms(float $ms): string
    {
        return number_format($ms, 1, ',', '.').' ms';
    }
}
