<?php

namespace App\Support;

use App\Models\Policia;

/**
 * Quién tiene que pedir aprobación. Todo lo aprueban el administrador y los responsables del cuadrante: «depende de»
 * solo deja leer las solicitudes de esos agentes (Policia::soloLeeLasDe). La única excepción es quien gestiona el cuadrante y no depende de
 * nadie (p. ej. el jefe): sus solicitudes se aprueban al enviarlas.
 */
class Responsable
{
    public static function tiene(Policia|int|null $p): bool
    {
        $p = $p instanceof Policia ? $p : ($p ? Policia::find($p) : null);

        if ($p === null) {
            return false;
        }

        return ! $p->gestionaCuadrante() || ($p->depende_de_id !== null && (int) $p->depende_de_id !== (int) $p->id);
    }
}
