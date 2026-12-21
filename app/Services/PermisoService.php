<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\DestinatariosAvisos;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Permisos (familiar, mudanza… de la lista de tipos): días libres por un motivo concreto. No gastan días de ningún
 * cupo: al aprobarlos, los turnos de trabajo del tramo pasan a «permiso» en el cuadrante y dejan de contar en la
 * dotación. El agente adjunta un documento que lo justifica o, si no tiene, explica por qué. Lo aprueban o lo deniegan
 * (con motivo) el administrador, los responsables del cuadrante o su responsable directo. Se puede pedir después
 * del día (no se pudo ir y se registra al día siguiente). Quien gestiona el cuadrante lo registra en nombre de otro
 * agente sin documento y queda aprobado.
 */
class PermisoService extends AusenciaService
{
    public const TABLA = 'app_solicitudes_permiso';

    public const KIND = 'permiso';

    public const COLECCION = 'solicitudesPermiso';

    /** Carpeta del disco uploads con los documentos (una subcarpeta por permiso). */
    public const CARPETA = 'permisos';

    /** Tamaño máximo del documento, en KB (como la regla «max» de la validación). */
    public const MAX_KB = 20480;

    /** Tramo más largo que se puede pedir de una vez. */
    private const MAX_DIAS = 366;

    public function puedeVer(Policia $user, int $solicitanteId): bool
    {
        return parent::puedeVer($user, $solicitanteId) || self::puedePedirPorOtros($user);
    }

    public function crear(Policia $user, int $tipoId, string $ini, string $fin, ?UploadedFile $documento, string $motivo): object
    {
        $motivo = trim($motivo);
        $this->validar((int) $user->id, $tipoId, $ini, $fin);
        self::assertDocumentoOMotivo($documento !== null, $motivo);

        $id = DB::transaction(function () use ($user, $tipoId, $ini, $fin, $documento, $motivo) {
            $id = $this->insertar($user, ['tipo_permiso_id' => $tipoId, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => $motivo !== '' ? $motivo : null]);
            $this->guardarDocumento($id, $documento);

            return $id;
        });
        $s = $this->find($id);
        $this->avisarPendiente($user, $id, "Nueva solicitud de permiso de Nº {$user->etiqueta()} ({$this->nombreTipo($s)}): ".$this->rango($s).'.',
            $this->avisos->texto('permiso.pendiente', $this->datosTelegram($s)), 'permisos');

        return $this->find($id);
    }

    /**
     * El administrador o un responsable del cuadrante registra el permiso de otro agente: el documento no es
     * obligatorio, se comprueban las mismas reglas que si lo pidiera él y queda aprobado y aplicado al guardarlo.
     */
    public function registrarDeOtro(Policia $autor, int $agenteId, int $tipoId, string $ini, string $fin, ?UploadedFile $documento, string $motivo): object
    {
        if ($agenteId === (int) $autor->id) {
            return $this->crear($autor, $tipoId, $ini, $fin, $documento, $motivo);
        }
        $agente = $this->agenteEnNombreDe($autor, $agenteId);
        $motivo = trim($motivo);

        return $this->registrarEnNombreDe($autor, $agente, function () use ($agente, $tipoId, $ini, $fin, $motivo) {
            $this->validar((int) $agente->id, $tipoId, $ini, $fin);

            return ['tipo_permiso_id' => $tipoId, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => $motivo !== '' ? $motivo : null];
        }, $documento);
    }

    /**
     * Como la base, pero guarda también el documento dentro de la misma transacción.
     *
     * @param  \Closure(): array<string, mixed>  $preparar
     */
    protected function registrarEnNombreDe(Policia $autor, Policia $agente, \Closure $preparar, ?UploadedFile $documento = null): object
    {
        if ($documento === null) {
            return parent::registrarEnNombreDe($autor, $agente, $preparar);
        }

        return parent::registrarEnNombreDe($autor, $agente, function () use ($preparar, $documento) {
            $fila = $preparar();
            $this->documentoPendiente = $documento;

            return $fila;
        });
    }

    /** Documento que se guarda en cuanto la fila tiene id (registrar en nombre de otro). */
    private ?UploadedFile $documentoPendiente = null;

    protected function insertar(Policia $user, array $fila): int
    {
        $id = parent::insertar($user, $fila);
        if ($this->documentoPendiente) {
            $doc = $this->documentoPendiente;
            $this->documentoPendiente = null;
            $this->guardarDocumento($id, $doc);
        }

        return $id;
    }

    /**
     * Cambia un permiso pendiente con las mismas reglas que al pedirlo. Si no se adjunta otro documento, se queda el
     * que tenía. El agente que edita lo suyo tiene que seguir teniendo documento o motivo.
     */
    public function editar(Policia $user, int $id, int $tipoId, string $ini, string $fin, ?UploadedFile $documento, string $motivo): object
    {
        $motivo = trim($motivo);
        $previo = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        $s = $this->editarPendiente($user, $id, function (Policia $agente) use ($user, $previo, $tipoId, $ini, $fin, $documento, $motivo) {
            $this->validar((int) $agente->id, $tipoId, $ini, $fin, (int) $previo->id);
            if ((int) $agente->id === (int) $user->id) {
                self::assertDocumentoOMotivo($documento !== null || ! empty($previo->documento_ruta), $motivo);
            }
            if ($documento) {
                $this->guardarDocumento((int) $previo->id, $documento);
            }

            return ['tipo_permiso_id' => $tipoId, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => $motivo !== '' ? $motivo : null];
        });
        if ($documento && ! empty($previo->documento_ruta)) {
            Storage::disk('uploads')->delete(self::CARPETA.'/'.$previo->documento_ruta);
        }

        return $s;
    }

    public function aprobar(Policia $user, int $id): object
    {
        $s = $this->cargarPendiente($id, $user, 'aprobar');
        $this->resolver($user, $id, 'aprobar');
        $s = $this->find($id);
        $f = 'del '.Fechas::corta($s->fecha_inicio).' al '.Fechas::corta($s->fecha_fin);
        $tipo = $this->nombreTipo($s);
        $propia = (int) $user->id === (int) $s->solicitante_id;
        $this->avisos->campana((int) $s->solicitante_id, 'success',
            $this->textoAprobada("Tu permiso ({$tipo}) {$f} ha sido aprobado.", "Se te ha registrado un permiso ({$tipo}) {$f}"), "/permisos/{$id}", 'permisos');
        if (! $propia) {
            $this->avisos->telegram(Policia::find($s->solicitante_id),
                $this->avisos->texto($this->registradaPor ? 'permiso.registrada' : 'permiso.aprobada', $this->datosTelegram($s)), 'permisos');
        }

        return $s;
    }

    public function rechazar(Policia $user, int $id, string $motivo): object
    {
        $this->cargarPendiente($id, $user, 'denegar');
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $this->resolver($user, $id, 'rechazar', $motivo);
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'warning',
            "Tu permiso ({$this->nombreTipo($s)}) del ".Fechas::corta($s->fecha_inicio).' al '.Fechas::corta($s->fecha_fin).' ha sido rechazado. Motivo: '.trim((string) $s->motivo_rechazo), "/permisos/{$id}", 'permisos');
        $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('permiso.rechazada', $this->datosTelegram($s)), 'permisos');

        return $s;
    }

    public function cancelar(Policia $user, int $id, string $motivo): object
    {
        $s = $this->cargarCancelable($id, $user, $motivo);
        $porSolicitante = (int) $s->solicitante_id === (int) $user->id;
        $this->resolver($user, $id, 'cancelar', $motivo);
        $s = $this->find($id);
        if ($porSolicitante) {
            $this->avisos->telegramVarios(DestinatariosAvisos::filtrar('permisos', 'telegram', $this->avisos->aprobadores((int) $s->solicitante_id)),
                $this->avisos->texto('permiso.cancelada_agente', $this->datosTelegram($s)), 'permisos');
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning',
                "Tu permiso ({$this->nombreTipo($s)}) del ".Fechas::corta($s->fecha_inicio).' al '.Fechas::corta($s->fecha_fin).' ha sido cancelado: '.$s->motivo_cancelacion, "/permisos/{$id}", 'permisos');
            $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('permiso.cancelada', $this->datosTelegram($s)), 'permisos');
        }

        return $s;
    }

    /** Ruta del documento en el disco uploads, o null si el permiso no tiene. */
    public static function rutaDocumento(object $s): ?string
    {
        return empty($s->documento_ruta) ? null : self::CARPETA.'/'.$s->documento_ruta;
    }

    public function nombreTipo(object $s): string
    {
        return (string) (DB::table(TipoPermisoService::TABLA)->where('id', $s->tipo_permiso_id)->value('nombre') ?? 'Permiso');
    }

    /**
     * Reglas del permiso para el agente: fechas válidas, un tipo de la lista, algún turno de trabajo en el tramo y
     * ninguna otra ausencia (ni otro permiso) en esas fechas. Puede ser de días ya pasados.
     */
    private function validar(int $pid, int $tipoId, string $ini, string $fin, ?int $excluir = null): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new ErrorNegocio('Indica la fecha de inicio y la de fin del permiso.');
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha de fin no puede ser anterior a la de inicio.');
        }
        if ((strtotime($fin) - strtotime($ini)) / 86400 + 1 > self::MAX_DIAS) {
            throw new ErrorNegocio('El permiso no puede pasar de un año. Pídelo por tramos.');
        }
        if (! DB::table(TipoPermisoService::TABLA)->where('id', $tipoId)->exists()) {
            throw new ErrorNegocio('Elige el tipo de permiso.');
        }
        $turnos = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->whereBetween('d.fecha', [$ini, $fin])->where('d.tipo', 'trabajo')->whereNotNull('d.turno')->exists();
        if (! $turnos) {
            throw new ErrorNegocio('No tienes turnos de trabajo asignados en ese periodo.');
        }
        $this->ausencias->assertSinConflictos('permiso', $pid, $ini, $fin, $excluir ? ['permisoId' => $excluir] : []);
    }

    /** Sin documento, hay que explicar por qué (mínimo 5 caracteres). */
    private static function assertDocumentoOMotivo(bool $hayDocumento, string $motivo): void
    {
        if (! $hayDocumento && mb_strlen($motivo) < 5) {
            throw new ErrorNegocio('Adjunta el documento que justifica el permiso o, si no tienes, explica por qué (mínimo 5 caracteres).');
        }
    }

    /** Guarda el documento en uploads/permisos/{id}/ con su nombre original (limpio) y lo apunta en el permiso. */
    private function guardarDocumento(int $id, ?UploadedFile $documento): void
    {
        if (! $documento) {
            return;
        }
        if (! $documento->isValid()) {
            throw new ErrorNegocio('No se ha podido subir el documento. Vuelve a intentarlo.');
        }
        $original = trim((string) $documento->getClientOriginalName()) ?: 'documento';
        $ext = strtolower((string) $documento->getClientOriginalExtension());
        $base = Str::slug(pathinfo($original, PATHINFO_FILENAME)) ?: 'documento';
        $archivo = Str::random(8).'-'.mb_substr($base, 0, 60).($ext !== '' ? '.'.preg_replace('/[^a-z0-9]/', '', $ext) : '');
        if (! Storage::disk('uploads')->putFileAs(self::CARPETA.'/'.$id, $documento, $archivo)) {
            report(new \RuntimeException('No se pudo guardar el documento de un permiso en el disco uploads.'));
            throw new ErrorNegocio('No se ha podido guardar el documento. Vuelve a intentarlo.');
        }
        $ruta = $id.'/'.$archivo;
        DB::table(self::TABLA)->where('id', $id)->update(['documento_ruta' => $ruta, 'documento_nombre' => mb_substr($original, 0, 250)]);
    }

    /** @return array<string, string|null> */
    protected function datosTelegram(object $s): array
    {
        return parent::datosTelegram($s) + ['tipo' => $this->nombreTipo($s)];
    }

    private function rango(object $s): string
    {
        return Fechas::corta($s->fecha_inicio).' – '.Fechas::corta($s->fecha_fin);
    }
}
