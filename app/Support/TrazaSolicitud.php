<?php

namespace App\Support;

use App\Models\Policia;

/**
 * Pasos de una solicitud con quién y cuándo, como en los cambios de turno: quién la registró (si fue en nombre
 * del agente), quién la aprobó, rechazó, canceló o retiró, y cuándo. Para <x-pasos> en la ficha de AP,
 * compensación, bajas, vacaciones, prolongaciones, servicios especiales y material.
 */
class TrazaSolicitud
{
    /**
     * @param  string  $aprobar  texto del paso de aprobación («El administrador o un responsable del cuadrante la aprueba»)
     * @return list<array{texto: string, estado: string, nota?: string}>
     */
    public static function pasos(object $s, string $aprobar): array
    {
        $estado = (string) $s->estado;
        $pendiente = $estado === 'pendiente_aprobacion';
        $aprobada = $estado === 'aprobada' || ! empty($s->aprobada_en);
        $cerrada = in_array($estado, ['rechazada', 'cancelada'], true);
        $registrador = self::policia($s->registrado_por_id ?? $s->creado_por_id ?? null);
        $enNombre = $registrador && (int) $registrador->id !== (int) $s->solicitante_id;
        $aprobador = self::policia($s->aprobada_por_id ?? null);
        $mismoPaso = $enNombre && $aprobador && (int) $aprobador->id === (int) $registrador->id;

        if ($mismoPaso) {
            // Registrada en nombre del agente: queda aprobada al guardarla.
            $pasos = [['texto' => 'Registrada en nombre del agente por '.self::nombre($registrador).', aprobada y aplicada', 'estado' => 'hecho', 'nota' => self::cuando($s->aprobada_en ?? $s->creado_en ?? null)]];
        } else {
            $pasos = [['texto' => $enNombre ? 'Registrada en nombre del agente por '.self::nombre($registrador) : 'Solicitud enviada', 'estado' => 'hecho', 'nota' => self::cuando($s->creado_en ?? null)]];
            $pasos[] = ['texto' => $aprobador ? $aprobar.' · aprobada por '.self::nombre($aprobador) : $aprobar,
                'estado' => $aprobada ? 'hecho' : ($cerrada ? 'cancelado' : ($pendiente ? 'actual' : 'pendiente')),
                'nota' => $aprobada ? self::cuando($s->aprobada_en ?? null) : ''];
        }

        if ($estado === 'rechazada') {
            $pasos[] = ['texto' => 'Rechazada'.self::por($s->rechazada_por_id ?? null), 'estado' => 'error', 'nota' => self::cuando($s->rechazada_en ?? null)];
        } elseif ($estado === 'cancelada') {
            $cancelador = self::policia($s->cancelada_por_id ?? null);
            $texto = match (true) {
                $cancelador && (int) $cancelador->id === (int) $s->solicitante_id && ! $aprobada => 'Retirada por el agente',
                $aprobada => 'Deshecha'.self::por($s->cancelada_por_id ?? null),
                default => 'Cancelada'.self::por($s->cancelada_por_id ?? null),
            };
            $pasos[] = ['texto' => $texto, 'estado' => 'error', 'nota' => self::cuando($s->cancelada_en ?? null)];
        }

        return $pasos;
    }

    /** «Nº 105». */
    public static function nombre(Policia $p): string
    {
        return 'Nº '.$p->etiqueta();
    }

    private static function policia(mixed $id): ?Policia
    {
        return $id ? Policia::find((int) $id) : null;
    }

    private static function por(mixed $id): string
    {
        $p = self::policia($id);

        return $p ? ' por '.self::nombre($p) : '';
    }

    /** «lunes 12/03/2027 09:41»; vacío si no se sabe. */
    private static function cuando(mixed $f): string
    {
        return $f ? Fechas::conDia(Fechas::deBd((string) $f)->format('Y-m-d')).' '.Fechas::deBd((string) $f)->format('H:i') : '';
    }
}
