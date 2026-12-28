<?php

namespace App\Support;

use App\Models\Policia;
use Closure;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ejecuta un cambio del agente conectado dentro de una transacción.
 * Los permisos los comprueba la aplicación antes de llamar (la base de datos ya no lo hace).
 * Un error de la base se traduce a un mensaje para el usuario.
 */
class ComoUsuario
{
    /** Veces que se intenta guardar si otra persona guarda en el mismo instante. */
    private const INTENTOS = 25;

    /** Igual que run(): se mantiene para las escrituras que la app ya ha autorizado. */
    public static function autorizado(Policia $user, Closure $fn): mixed
    {
        return self::run($user, $fn);
    }

    public static function run(Policia $user, Closure $fn): mixed
    {
        return self::transaccion($fn);
    }

    /**
     * Transacción que se repite entera si choca con otra persona que guarda en el mismo instante (las dos cogen el mismo
     * número de solicitud, o se bloquean la una a la otra). Dentro de otra transacción no se puede repetir solo una parte:
     * el choque sube hasta la de fuera, que es la que vuelve a empezar. $fn no debe acumular en variables de fuera.
     */
    public static function transaccion(Closure $fn): mixed
    {
        for ($intento = 1; ; $intento++) {
            try {
                return DB::transaction(fn () => $fn());
            } catch (QueryException|DeadlockException $e) {
                if (self::chocaConOtro($e)) {
                    if (DB::transactionLevel() > 0) {
                        throw $e;
                    }
                    if ($intento < self::INTENTOS) {
                        usleep(random_int(5, 25) * 1000 * min($intento, 6));

                        continue;
                    }
                }
                throw new ErrorNegocio(self::mensaje($e), previous: $e);
            }
        }
    }

    /** Mismo número (clave primaria repetida, 1062) o bloqueo mutuo (1213): repitiéndolo, sale bien. */
    private static function chocaConOtro(Throwable $e): bool
    {
        if ($e instanceof DeadlockException) {
            return true;
        }
        $codigo = $e instanceof QueryException ? (int) ($e->errorInfo[1] ?? 0) : 0;

        return $codigo === 1213 || ($codigo === 1062 && str_contains($e->getMessage(), 'PRIMARY'));
    }

    /**
     * Administrador que está actuando como $user en esta sesión (o null).
     * Solo cuenta si $user es el usuario de la sesión y el administrador sigue activo.
     */
    public static function impersonador(Policia $user): ?Policia
    {
        try {
            if (! app()->bound('request') || ! request()->hasSession() || (int) Auth::id() !== (int) $user->id) {
                return null;
            }
            $id = (int) request()->session()->get('impersonador_id', 0);
        } catch (Throwable) {
            return null;
        }
        if (! $id || $id === (int) $user->id) {
            return null;
        }
        $admin = Policia::find($id);

        return $admin && $admin->isAdmin() && ! $admin->eliminado && $admin->activo ? $admin : null;
    }

    /** Mensaje para el usuario a partir de un error de la base de datos, sin detalles técnicos. */
    public static function mensaje(Throwable $e): string
    {
        report($e);
        if (self::chocaConOtro($e)) {
            return 'Hay varias personas guardando a la vez y no se ha podido guardar. Vuelve a intentarlo.';
        }
        // Clave duplicada (SQLSTATE 23000, error 1062): otra persona ha guardado lo mismo a la vez.
        if ($e instanceof QueryException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
            return 'Ya existe un registro igual. Recarga la página y vuelve a intentarlo.';
        }

        return 'No se pudo guardar por un problema de la base de datos. Avisa al administrador.';
    }
}
