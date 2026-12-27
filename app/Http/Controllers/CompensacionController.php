<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AusenciaService;
use App\Services\CompensacionService;
use App\Services\DiasCompensacionService;

class CompensacionController extends AusenciaController
{
    public function __construct(private CompensacionService $comp) {}

    protected function servicio(): AusenciaService
    {
        return $this->comp;
    }

    protected function cfg(): array
    {
        return [
            'ruta' => 'compensacion', 'modo' => 'turno', 'clave' => 'compensacion', 'excluir' => 'compensacionId',
            'titulo' => 'Días de compensación', 'corto' => 'Compensación', 'nueva' => 'Nuevo día de compensación',
            'flujoAprobacion' => true,
            'boton' => 'Pedir compensación', 'aplicada' => 'Si se aprueba, se marca en el cuadrante como DC',
            'creada' => 'Solicitud de compensación enviada. Queda pendiente de aprobación.', 'creadaAprobada' => 'Día de compensación creado y aprobado.',
            'aprobada' => 'Día de compensación aprobado y aplicado.', 'confirmarAprobar' => '¿Aprobar este día de compensación? Se aplicará en el cuadrante.',
            'confirmarCancelarAprobada' => '¿Cancelar el día aprobado? Se restaurará el turno de trabajo.',
            'varios' => 'tienes varios turnos; elige cuál quieres compensar.',
            'motivoObligatorio' => false,
            'eligeAgente' => 'Si eliges a otro agente, el día queda aprobado y aplicado al guardarlo (con las mismas reglas que si lo pidiera él) y se le avisa.',
        ];
    }

    protected function resumen(Policia $user): ?string
    {
        $s = $this->comp->saldo($user);

        return 'Saldo: te quedan <strong>'.DiasCompensacionService::texto($s['restantes'], $s['minutos']).'</strong>. No caducan.';
    }

    /** Con policia_id de otro agente, en su nombre (lo comprueba el servicio: admin o responsable del cuadrante). */
    protected function crear(Policia $user, array $data): object
    {
        $agenteId = (int) ($data['policia_id'] ?? 0);
        if ($agenteId > 0 && $agenteId !== (int) $user->id) {
            return $this->comp->crearEnNombreDe($user, $agenteId, $data['fecha'], $data['turno'], (string) ($data['motivo'] ?? ''));
        }

        return $this->comp->crear($user, $data['fecha'], $data['turno'], (string) ($data['motivo'] ?? ''));
    }
}
