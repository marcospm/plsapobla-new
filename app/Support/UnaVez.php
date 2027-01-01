<?php

namespace App\Support;

use Closure;

/**
 * Mientras se prepara una pantalla que solo mira, cada dato se lee de la base una vez aunque lo pidan varios sitios.
 * Fuera de mientras() no se guarda nada: lo que se acaba de cambiar se vuelve a leer siempre.
 */
class UnaVez
{
    /** @var array<string, mixed>|null */
    private static ?array $leido = null;

    /**
     * Hace $fn recordando lo que lee. Solo para mirar: dentro no se puede guardar nada.
     *
     * @template T
     *
     * @param  Closure(): T  $fn
     * @return T
     */
    public static function mientras(Closure $fn): mixed
    {
        if (self::$leido !== null) {
            return $fn();
        }
        self::$leido = [];
        try {
            return $fn();
        } finally {
            self::$leido = null;
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $leer
     * @return T
     */
    public static function leer(string $clave, Closure $leer): mixed
    {
        if (self::$leido === null) {
            return $leer();
        }
        if (! array_key_exists($clave, self::$leido)) {
            self::$leido[$clave] = $leer();
        }

        return self::$leido[$clave];
    }
}
