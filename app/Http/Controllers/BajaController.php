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
    /** Lo que se añade al mensaje si otro agente la cubre por urgencia. */
    private string $cubierta = '';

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
            'creadaAprobada' => 'Baja creada y aprobada.'.$this->cubierta,
            'eligeAgente' => 'Si eliges a otro agente, la baja queda aprobada y aplicada al guardarla (sin paso de aprobación) y se le avisa.',
            'aprobada' => 'Baja aprobada y aplicada.', 'confirmarAprobar' => '¿Aprobar y aplicar esta baja?',
            'confirmarCancelarAprobada' => '¿Cancelar la baja aprobada? Se restaurarán los turnos de trabajo. '.BajaService::AL_DESHACER,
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
        $deOtro = $agenteId > 0 && $agenteId !== (int) $user->id;
        if (request()->boolean('cubrir')) {
            if (! $deOtro) {
                throw new ErrorNegocio('Para cubrir tu propia baja por urgencia, ponla desde el cuadrante general, en «Poner una ausencia».');
            }
            if (! BajaService::puedeRegistrarDeOtros($user)) {
                throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede registrar bajas de otros agentes.');
            }
            $sustituto = (int) request()->input('sustituto');
            $s = $this->bajas->registrarCubierta($user, $agenteId, $data['fecha_inicio'], $data['fecha_fin'], $data['motivo'], $sustituto, request()->boolean('cubrir_forzar'));
            $this->cubierta = ' '.BajaService::textoCubierta([$sustituto]);

            return $s;
        }
        if ($deOtro) {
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
