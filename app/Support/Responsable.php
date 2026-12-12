<?php

namespace App\Support;

use App\Models\Policia;

/**
 * Responsable de un policía: el de «depende de» en la tabla de policías. Quien no depende de nadie
 * (p. ej. el jefe) no tiene a quién pedir aprobación: sus solicitudes se aprueban al enviarlas.
 */
class Responsable
{
    public static function tiene(Policia|int|null $p): bool
    {
        $p = $p instanceof Policia ? $p : ($p ? Policia::find($p) : null);

        return $p !== null && $p->depende_de_id !== null && (int) $p->depende_de_id !== (int) $p->id;
    }
}
