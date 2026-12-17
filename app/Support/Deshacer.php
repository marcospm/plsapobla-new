<?php

namespace App\Support;

/**
 * Botón «Deshacer» que sale junto al mensaje de lo que se acaba de hacer (partials/mensajes).
 * Se guarda en la sesión flash 'deshacer' y apunta a la acción que ya existe para deshacerlo
 * (cancelar una solicitud aprobada, desasignar, quitar un ajuste…), así que respeta sus permisos.
 */
class Deshacer
{
    /** Motivo que se guarda al deshacer una aprobación desde este botón. */
    public const MOTIVO = 'Deshecho justo después de aprobarlo.';

    /**
     * @param  array<string, string|int>  $campos  campos ocultos del formulario
     * @return array{url: string, campos: array<string, string|int>, pregunta: string, texto: string}
     */
    public static function datos(string $url, array $campos, string $pregunta, string $texto = 'Deshacer'): array
    {
        return ['url' => $url, 'campos' => $campos, 'pregunta' => $pregunta, 'texto' => $texto];
    }
}
