<?php

namespace App\Support;

use App\Services\CambioTurnoService;

/**
 * Colores de las etiquetas de estado, iguales en toda la aplicación:
 * espera (ámbar) · ok (verde) · no (rojo) · neutro (gris) · info (azul).
 */
class Estados
{
    /** @var array<string, string> estado => tono */
    public const TONOS = [
        'pendiente_aprobacion' => 'espera',
        'pendiente_destinatario' => 'espera',
        'pendiente_aprobaciones' => 'espera',
        'enviada' => 'espera',
        'sin_leer' => 'espera',
        'seguimiento' => 'espera',
        'aprobada' => 'ok',
        'procesada' => 'ok',
        'cubierto' => 'ok',
        'leida' => 'ok',
        'rechazada' => 'no',
        'cancelada' => 'neutro',
        'deshecha' => 'neutro',
        'borrador' => 'neutro',
        'cerrado' => 'neutro',
        'sin_rellenar' => 'neutro',
        'abierto' => 'info',
    ];

    /** @var array<string, string> estado => etiqueta para solicitudes (AP, bajas, material, prolongaciones…) */
    public const ETIQUETAS = [
        'pendiente_aprobacion' => 'Pendiente de aprobación',
        'aprobada' => 'Aprobada',
        'rechazada' => 'Rechazada',
        'cancelada' => 'Cancelada',
        'deshecha' => 'Deshecho',
        'enviada' => 'Enviada',
        'procesada' => 'Procesada',
        'borrador' => 'Borrador',
        'sin_rellenar' => 'Sin rellenar',
        'abierto' => 'Abierto',
        'cubierto' => 'Cubierto',
        'cerrado' => 'Cerrado',
        'seguimiento' => 'En seguimiento',
        'leida' => 'Leída',
        'sin_leer' => 'Sin leer',
    ];

    public static function tono(string $estado): string
    {
        return self::TONOS[$estado] ?? 'neutro';
    }

    /** Etiqueta del estado; $tipo 'cambio' usa los textos de los cambios de turno («Aprobado y aplicado»…). */
    public static function etiqueta(string $estado, string $tipo = 'solicitud'): string
    {
        if ($tipo === 'cambio' && isset(CambioTurnoService::ESTADOS[$estado])) {
            return CambioTurnoService::ESTADOS[$estado][0];
        }

        return self::ETIQUETAS[$estado] ?? ucfirst(str_replace('_', ' ', $estado));
    }
}
