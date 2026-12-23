<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AusenciaService;
use App\Services\BajaService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;

class BajaController extends AusenciaController
{
    public function __construct(private BajaService $bajas) {}

    protected function servicio(): AusenciaService
    {
        return $this->bajas;
    }

    protected function cfg(): array
    {
        return [
            'ruta' => 'bajas', 'modo' => 'rango', 'clave' => 'baja', 'excluir' => 'bajaId',
            'titulo' => 'Bajas', 'corto' => 'Baja', 'nueva' => 'Nueva baja',
            'boton' => 'Nueva baja', 'aplicada' => 'Si se aprueba, los turnos del periodo se marcan como baja',
            'flujoAprobacion' => true,
            // Una baja se suele registrar después: si te pones enfermo hoy, la registras mañana.
            'fechasPasadas' => true,
            'creada' => 'Solicitud de baja creada. Queda pendiente hasta que la apruebe el administrador o un responsable del cuadrante.',
            'creadaAprobada' => 'Baja creada y aprobada.',
            'eligeAgente' => 'Si eliges a otro agente, la baja queda aprobada y aplicada al guardarla (sin paso de aprobación) y se le avisa.',
            'aprobada' => 'Baja aprobada y aplicada.', 'confirmarAprobar' => '¿Aprobar y aplicar esta baja?',
            'confirmarCancelarAprobada' => '¿Cancelar la baja aprobada? Se restaurarán los turnos de trabajo.',
        ];
    }

    /** Admin y responsables del cuadrante registran bajas de otros (quedan aprobadas al guardarlas). */
    protected function puedeElegirAgente(Policia $user): bool
    {
        return BajaService::puedeRegistrarDeOtros($user);
    }

    protected function veTodas(Policia $user): bool
    {
        return parent::veTodas($user) || BajaService::puedeRegistrarDeOtros($user);
    }

    /** Con policia_id de otro agente, solo si quien envía puede registrar bajas de otros (lo comprueba el servicio). */
    protected function crear(Policia $user, array $data): object
    {
        $agenteId = (int) ($data['policia_id'] ?? 0);
        if ($agenteId > 0 && $agenteId !== (int) $user->id) {
            return $this->bajas->registrarDeOtro($user, $agenteId, $data['fecha_inicio'], $data['fecha_fin'], $data['motivo']);
        }

        return $this->bajas->crear($user, $data['fecha_inicio'], $data['fecha_fin'], $data['motivo']);
    }

    public function edit(Request $request, int $id)
    {
        $s = $this->bajas->find($id) ?? abort(404);
        if (! $this->bajas->puedeEditar($s, $request->user())) {
            return redirect()->route('bajas.show', $id)->withErrors(['solicitud' => 'No puedes editar esta solicitud.']);
        }

        return view('ausencias.nueva', ['cfg' => $this->cfg() + ['nueva' => 'Editar baja'], 'hoy' => Fechas::hoy(), 's' => $s]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate([
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d'],
            'motivo' => ['required', 'string', 'max:1000'],
        ]);
        try {
            $this->bajas->editar($request->user(), $id, $data['fecha_inicio'], $data['fecha_fin'], $data['motivo']);
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route('bajas.show', $id)->with('status', 'Solicitud actualizada.');
    }
}
