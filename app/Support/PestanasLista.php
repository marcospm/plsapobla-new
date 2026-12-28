<?php

namespace App\Support;

use App\Models\Policia;
use Illuminate\Http\Request;

/**
 * Pestañas de los listados en los que se mezcla lo propio con lo de otros: «Lo mío», la que sale al entrar, y la de los
 * demás según lo que esa persona pueda ver (?ver=otros). Quien solo ve lo suyo no tiene pestañas.
 */
final class PestanasLista
{
    /** ¿Se enseña lo de los demás? */
    public readonly bool $otros;

    /** Nombre de la segunda pestaña, o null si no hay pestañas. */
    public readonly ?string $etiqueta;

    /** @param  string|null  $etiqueta  la de la segunda pestaña; null si solo ve lo suyo */
    public function __construct(Request $request, Policia $u, ?string $etiqueta)
    {
        // La cuenta técnica «admin» no tiene nada suyo: ve directamente lo de todos.
        $soloOtros = $etiqueta !== null && $u->esCuentaAdmin();
        // Un enlace guardado de antes, con el agente elegido, sigue llevando a ese agente.
        $elegida = $request->query('ver') === 'otros' || (! $request->has('ver') && $request->has('agente'));
        $this->otros = $soloOtros || ($etiqueta !== null && $elegida);
        $this->etiqueta = $soloOtros ? null : $etiqueta;
    }

    /** Quien gestiona el cuadrante ve lo de todos; quien tiene agentes a su cargo, también lo de ellos; los demás, solo lo suyo. */
    public static function etiquetaDe(Policia $u): ?string
    {
        return match (true) {
            $u->gestionaCuadrante() => 'De todos',
            $u->idsACargo() !== [] => 'De mis agentes',
            default => null,
        };
    }
}
