<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AusenciaService;
use App\Services\PermisoService;
use App\Services\TipoPermisoService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Permisos: mismas pantallas que AP, bajas… con el tipo de permiso y el documento que lo justifica (o el motivo de no
 * tenerlo). El administrador y los responsables del cuadrante los registran en nombre de otro agente, sin documento.
 */
class PermisoController extends AusenciaController
{
    public function __construct(private PermisoService $permisos) {}

    protected function servicio(): AusenciaService
    {
        return $this->permisos;
    }

    protected function cfg(): array
    {
        return [
            'ruta' => 'permisos', 'modo' => 'rango', 'clave' => 'permiso', 'excluir' => 'permisoId', 'permiso' => true,
            'titulo' => 'Permisos', 'corto' => 'Permiso', 'nueva' => 'Pedir permiso', 'boton' => 'Pedir permiso',
            'aplicada' => 'Si se aprueba, los turnos del periodo se marcan como permiso',
            'flujoAprobacion' => true,
            // Se puede registrar después: si hoy no se ha podido ir, se pide mañana y queda en el cuadrante.
            'fechasPasadas' => true,
            'creada' => 'Solicitud de permiso enviada. Queda pendiente hasta que la apruebe el administrador o un responsable del cuadrante.',
            'creadaAprobada' => 'Permiso registrado y aprobado.',
            'eligeAgente' => 'Si eliges a otro agente, el permiso queda aprobado y aplicado al guardarlo (el documento no es obligatorio) y se le avisa.',
            'aprobada' => 'Permiso aprobado y aplicado.', 'confirmarAprobar' => '¿Aprobar este permiso? Sus turnos de trabajo se marcan como permiso en el cuadrante.',
            'confirmarCancelarAprobada' => '¿Cancelar el permiso aprobado? Se restaurarán los turnos de trabajo.',
        ];
    }

    protected function crear(Policia $user, array $data): object
    {
        $agenteId = (int) ($data['policia_id'] ?? 0);
        $args = [(int) $data['tipo_permiso_id'], $data['fecha_inicio'], $data['fecha_fin'], $data['documento'] ?? null, (string) ($data['motivo'] ?? '')];
        if ($agenteId > 0 && $agenteId !== (int) $user->id) {
            return $this->permisos->registrarDeOtro($user, $agenteId, ...$args);
        }

        return $this->permisos->crear($user, ...$args);
    }

    public function create(Request $request)
    {
        $fecha = (string) $request->query('fecha', '');

        return view('ausencias.nueva', ['cfg' => $this->cfg(), 'hoy' => Fechas::hoy(), 's' => null, 'tipos' => TipoPermisoService::nombres(),
            'fechaInicial' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $fecha : '',
            'agentes' => $this->puedeElegirAgente($request->user()) ? $this->plantilla() : null]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(self::reglas() + ['policia_id' => ['nullable', 'integer']], self::mensajes());
        try {
            $s = $this->crear($request->user(), $data);
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route('permisos.show', $s->id)
            ->with('status', $s->estado === 'aprobada' ? $this->cfg()['creadaAprobada'] : $this->cfg()['creada']);
    }

    public function edit(Request $request, int $id)
    {
        $s = $this->permisos->find($id) ?? abort(404);
        if (! $this->permisos->puedeEditar($s, $request->user())) {
            return redirect()->route('permisos.show', $id)->withErrors(['solicitud' => 'Solo se puede editar un permiso pendiente. Si ya está resuelto, cancélalo y pide otro.']);
        }

        return view('ausencias.nueva', ['cfg' => ['nueva' => 'Editar permiso'] + $this->cfg(), 'hoy' => Fechas::hoy(), 's' => $s, 'tipos' => TipoPermisoService::nombres()]);
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate(self::reglas(), self::mensajes());
        try {
            $this->permisos->editar($request->user(), $id, (int) $data['tipo_permiso_id'], $data['fecha_inicio'], $data['fecha_fin'], $data['documento'] ?? null, (string) ($data['motivo'] ?? ''));
        } catch (ErrorNegocio $e) {
            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route('permisos.show', $id)->with('status', 'Solicitud actualizada. Sigue pendiente de aprobación.');
    }

    /** Descarga el documento del permiso: el agente y quien gestiona el cuadrante. El responsable del agente ve la solicitud, no el documento. */
    public function documento(Request $request, int $id): StreamedResponse
    {
        $s = $this->permisos->find($id) ?? abort(404);
        abort_unless($this->permisos->puedeVer($request->user(), (int) $s->solicitante_id) && ! $request->user()->soloLeeLasDe((int) $s->solicitante_id), 403);
        $ruta = PermisoService::rutaDocumento($s);
        abort_unless($ruta && Storage::disk('uploads')->exists($ruta), 404);

        // Siempre como descarga: un documento puede ser de cualquier tipo (también HTML) y no se abre en la app.
        return Storage::disk('uploads')->download($ruta, (string) ($s->documento_nombre ?: basename($ruta)), ['X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array<string, list<string>> */
    private static function reglas(): array
    {
        return [
            'tipo_permiso_id' => ['required', 'integer'],
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d'],
            'documento' => ['nullable', 'file', 'max:'.PermisoService::MAX_KB],
            'motivo' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    private static function mensajes(): array
    {
        $mb = (int) (PermisoService::MAX_KB / 1024);

        return [
            'tipo_permiso_id.required' => 'Elige el tipo de permiso.',
            'documento.max' => "El documento no puede pasar de {$mb} MB.",
            'documento.uploaded' => "No se ha podido subir el documento. Comprueba que no pase de {$mb} MB.",
            'documento.file' => 'No se ha podido subir el documento.',
        ];
    }
}
