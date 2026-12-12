<?php

namespace App\Support;

use App\Models\Policia;
use Closure;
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
    /** Igual que run(): se mantiene para las escrituras que la app ya ha autorizado. */
    public static function autorizado(Policia $user, Closure $fn): mixed
    {
        return self::run($user, $fn);
    }

    public static function run(Policia $user, Closure $fn): mixed
    {
        try {
            return DB::transaction(fn () => $fn());
        } catch (QueryException $e) {
            throw new ErrorNegocio(self::mensaje($e), previous: $e);
        }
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
        // Clave duplicada (SQLSTATE 23000, error 1062): otra persona ha guardado lo mismo a la vez.
        if ($e instanceof QueryException && (int) ($e->errorInfo[1] ?? 0) === 1062) {
            return 'Ya existe un registro igual. Recarga la página y vuelve a intentarlo.';
        }

        return 'No se pudo guardar por un problema de la base de datos. Avisa al administrador.';
    }
}
