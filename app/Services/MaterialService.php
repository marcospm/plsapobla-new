<?php

namespace App\Services;

use App\Http\Controllers\ConfiguracionController;
use App\Models\Policia;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Peticiones de vestuario y armamento (materialSolicitudService.js). */
class MaterialService
{
    public const TIPOS = [
        'vestuario' => ['tabla' => 'app_solicitudes_vestuario', 'rol' => 'ROLE_RESPONSABLE_VESTUARIO', 'nombre' => 'vestuario', 'talla' => true],
        'armamento' => ['tabla' => 'app_solicitudes_armamento', 'rol' => 'ROLE_RESPONSABLE_ARMAMENTO', 'nombre' => 'armamento', 'talla' => false, 'tallaOpcional' => true],
    ];

    /** Plantilla leída para saber quién es responsable de vestuario y de armamento. */
    private ?Collection $plantilla = null;

    public function __construct(private AppState $state, private Ausencias $ausencias, private Avisos $avisos) {}

    private static function cfg(string $tipo): array
    {
        return self::TIPOS[$tipo] ?? throw new ErrorNegocio('Tipo de material no válido.');
    }

    /** Catálogo activo: valor => [etiqueta, requiereDetalle]. Siempre incluye «Otro» con descripción. */
    public function catalogo(string $tipo): array
    {
        self::cfg($tipo);
        $out = [];
        // Mismo catálogo que edita Configuraciones (por defecto: prendas de vestuario; armamento vacío).
        foreach (ConfiguracionController::articulos($this->state->rules(), $tipo) as $a) {
            if ($a['activo']) {
                $out[$a['value']] = [$a['label'], $a['requiereDetalle']];
            }
        }

        return $out;
    }

    public function responsables(string $tipo): Collection
    {
        $c = self::cfg($tipo);
        // Como idsResponsableMaterial(): la lista de Configuraciones manda; el rol solo cuenta si la lista está vacía.
        $ids = array_values(array_filter(array_map('intval', (array) ($this->state->rules()[$tipo]['destinatariosIds'] ?? [])), fn ($n) => $n > 0));

        // La plantilla se lee una vez aunque se pregunte por vestuario y por armamento.
        $this->plantilla ??= Policia::query()->get();

        return $this->plantilla->filter(fn ($p) => ! $p->eliminado && (bool) $p->activo
            && ($ids ? in_array((int) $p->id, $ids, true) : in_array($c['rol'], $p->roles(), true)))->values();
    }

    public function esResponsable(string $tipo, Policia $u): bool
    {
        return $this->responsables($tipo)->contains('id', $u->id);
    }

    public function puedeVerHistorial(string $tipo, Policia $u): bool
    {
        return $this->esResponsable($tipo, $u) || $u->gestionaCuadrante();
    }

    public function puedeVer(string $tipo, object $s, Policia $u): bool
    {
        return (int) $s->solicitante_id === (int) $u->id || $this->esResponsable($tipo, $u) || $u->gestionaCuadrante();
    }

    public static function lineas(object $s): array
    {
        $l = is_string($s->lineas) ? json_decode($s->lineas, true) : (array) $s->lineas;

        return is_array($l) ? $l : [];
    }

    public function crear(string $tipo, Policia $u, string $fecha, array $filas, ?string $obs, bool $firmado): int
    {
        $c = self::cfg($tipo);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $fecha < Fechas::hoy()) {
            throw new ErrorNegocio("No puedes solicitar {$c['nombre']} con fecha pasada.");
        }
        $lineas = $this->lineasValidas($tipo, $filas);
        if (! $firmado) {
            throw new ErrorNegocio('Debes firmar la petición marcando la casilla de firma.');
        }
        $id = ComoUsuario::run($u, function () use ($c, $u, $fecha, $lineas, $obs, $tipo) {
            $id = $this->ausencias->siguienteId($c['tabla'], $tipo === 'vestuario' ? 'solicitudesVestuario' : 'solicitudesArmamento');
            DB::table($c['tabla'])->insert(['id' => $id, 'solicitante_id' => $u->id, 'fecha' => $fecha, 'lineas' => json_encode(array_values($lineas), JSON_UNESCAPED_UNICODE),
                'observaciones' => mb_substr(trim((string) $obs), 0, 1000), 'firmado_agente' => true, 'firmado_en' => now(), 'estado' => 'pendiente_aprobacion', 'creado_en' => now()]);

            return $id;
        });
        $num = $u->etiqueta();
        $s = $this->cargar($tipo, $id);
        $texto = $this->avisos->texto('material.nueva', self::datosTelegram($tipo, $s) + ['agente' => $num, 'observaciones' => $s->observaciones]);
        foreach ($this->responsables($tipo)->reject(fn ($p) => (int) $p->id === (int) $u->id) as $r) {
            $this->avisos->campana((int) $r->id, 'info', "Nueva petición de {$c['nombre']} de Nº {$num} (".Fechas::corta($fecha).').', "/{$tipo}/{$id}", $tipo);
            $this->avisos->telegram($r, $texto, $tipo, TelegramBotService::tecladoMaterial($tipo, $id, (int) $r->id));
        }

        return $id;
    }

    /**
     * Artículos del catálogo con cantidad (y talla o descripción si hace falta), sin repetir.
     *
     * @param  array<int, array<string, mixed>>  $filas
     * @return array<string, array<string, mixed>>
     */
    private function lineasValidas(string $tipo, array $filas): array
    {
        $c = self::cfg($tipo);
        $cat = $this->catalogo($tipo);
        $lineas = [];
        foreach ($filas as $r) {
            $art = trim((string) ($r['articulo'] ?? ''));
            $cant = (int) ($r['cantidad'] ?? 0);
            if ($art === '' || ! isset($cat[$art]) || $cant <= 0) {
                continue;
            }
            [$label, $det] = $cat[$art];
            $talla = mb_substr(trim((string) ($r['talla'] ?? '')), 0, 40);
            $detalle = mb_substr(trim((string) ($r['detalle'] ?? '')), 0, 200);
            if ($c['talla'] && $talla === '') {
                throw new ErrorNegocio("Indica la talla / referencia de: {$label}.");
            }
            if ($det && $detalle === '') {
                throw new ErrorNegocio("Describe el artículo «{$label}».");
            }
            if ($cant > 99) {
                throw new ErrorNegocio("Cantidad no válida en «{$label}».");
            }
            $lineas[$art.'|'.$detalle] = ['articulo' => $art, 'label' => $label, 'cantidad' => $cant, 'talla' => $talla, 'detalle' => $det ? $detalle : null, 'requiereDetalle' => $det];
        }
        if (! $lineas) {
            throw new ErrorNegocio($c['talla'] ? 'Indica al menos un artículo con cantidad y talla / referencia.' : 'Indica al menos un artículo con cantidad.');
        }

        return $lineas;
    }

    /**
     * Datos comunes de los textos de Telegram de una petición.
     *
     * @return array{material: string, seccion: string, fecha: string, articulos: string}
     */
    private static function datosTelegram(string $tipo, object $s): array
    {
        return [
            'material' => self::cfg($tipo)['nombre'], 'seccion' => ucfirst(self::cfg($tipo)['nombre']), 'fecha' => Fechas::conDia(substr((string) $s->fecha, 0, 10)),
            'articulos' => collect(self::lineas($s))->map(fn ($l) => "• {$l['cantidad']} × {$l['label']}".(! empty($l['talla']) ? " ({$l['talla']})" : '').(! empty($l['detalle']) ? " – {$l['detalle']}" : ''))->implode("\n"),
        ];
    }

    /** La petición tal como está ahora en la base (para el bot de Telegram). */
    public function find(string $tipo, int $id): ?object
    {
        return DB::table(self::cfg($tipo)['tabla'])->where('id', $id)->first();
    }

    /** ¿Puede esta persona aprobar o rechazar ahora esta petición? */
    public function puedeResolver(string $tipo, object $s, Policia $u): bool
    {
        return $s->estado === 'pendiente_aprobacion' && $this->esResponsable($tipo, $u)
            && ! ((int) $s->solicitante_id === (int) $u->id && $this->responsables($tipo)->contains(fn ($p) => (int) $p->id !== (int) $u->id));
    }

    private function cargar(string $tipo, int $id): object
    {
        return DB::table(self::cfg($tipo)['tabla'])->where('id', $id)->first() ?? throw new ErrorNegocio('Solicitud no encontrada.');
    }

    public function resolver(string $tipo, Policia $u, int $id, bool $aprobar, ?string $motivo): void
    {
        $c = self::cfg($tipo);
        $s = $this->cargar($tipo, $id);
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->esResponsable($tipo, $u)) {
            throw new ErrorNegocio("Solo el responsable de {$c['nombre']} puede ".($aprobar ? 'aprobar.' : 'rechazar.'));
        }
        // Una petición propia la resuelve otro responsable, si lo hay.
        if ((int) $s->solicitante_id === (int) $u->id && $this->responsables($tipo)->contains(fn ($p) => (int) $p->id !== (int) $u->id)) {
            throw new ErrorNegocio("Es tu propia petición: la tiene que resolver otro responsable de {$c['nombre']}.");
        }
        if (! $aprobar && trim((string) $motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $cambios = $aprobar ? ['estado' => 'aprobada', 'aprobada_en' => now(), 'aprobada_por_id' => $u->id]
            : ['estado' => 'rechazada', 'rechazada_en' => now(), 'rechazada_por_id' => $u->id, 'motivo_rechazo' => trim($motivo)];
        ComoUsuario::autorizado($u, fn () => DB::table($c['tabla'])->where('id', $id)->where('estado', 'pendiente_aprobacion')->update($cambios))
            || throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
        $txt = $aprobar ? 'aprobada' : 'rechazada';
        $this->avisos->campana((int) $s->solicitante_id, $aprobar ? 'success' : 'warning', "Tu petición de {$c['nombre']} del ".Fechas::corta($s->fecha)." ha sido {$txt}.".($aprobar ? '' : ' Motivo: '.trim((string) $motivo)), "/{$tipo}/{$id}", $tipo);
        $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto($aprobar ? 'material.aprobada' : 'material.rechazada',
            self::datosTelegram($tipo, $s) + ['motivo_rechazo' => trim((string) $motivo)]), $tipo);
    }

    /**
     * Retirar la suya mientras está solicitada: el agente. Cancelar la de otro pendiente o deshacer una aprobada:
     * el administrador y los responsables del cuadrante.
     */
    public function puedeCancelar(string $tipo, object $s, Policia $u): bool
    {
        return match ($s->estado) {
            'aprobada' => $u->gestionaCuadrante(),
            'pendiente_aprobacion' => (int) $s->solicitante_id === (int) $u->id || $u->gestionaCuadrante(),
            default => false,
        };
    }

    /**
     * El responsable de vestuario (o de armamento) registra una petición en nombre de otro agente: mismas
     * comprobaciones de artículos, sin firma del agente, y queda aprobada al guardarla. Se avisa al agente.
     */
    public function crearEnNombreDe(string $tipo, Policia $autor, int $agenteId, string $fecha, array $filas, ?string $obs): int
    {
        $c = self::cfg($tipo);
        if (! $this->esResponsable($tipo, $autor)) {
            throw new ErrorNegocio("Solo el responsable de {$c['nombre']} puede registrar peticiones en nombre de otro agente.");
        }
        $agente = Policia::query()->whereKey($agenteId)->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->first() ?? throw new ErrorNegocio('Agente no encontrado o inactivo.');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $fecha < Fechas::hoy()) {
            throw new ErrorNegocio("No se puede registrar {$c['nombre']} con fecha pasada.");
        }
        $lineas = $this->lineasValidas($tipo, $filas);
        $id = ComoUsuario::autorizado($autor, function () use ($c, $autor, $agente, $fecha, $lineas, $obs, $tipo) {
            $id = $this->ausencias->siguienteId($c['tabla'], $tipo === 'vestuario' ? 'solicitudesVestuario' : 'solicitudesArmamento');
            DB::table($c['tabla'])->insert(['id' => $id, 'solicitante_id' => $agente->id, 'fecha' => $fecha, 'lineas' => json_encode(array_values($lineas), JSON_UNESCAPED_UNICODE),
                'observaciones' => mb_substr(trim((string) $obs), 0, 1000), 'firmado_agente' => false, 'estado' => 'aprobada', 'creado_en' => now(),
                'aprobada_en' => now(), 'aprobada_por_id' => $autor->id, 'registrado_por_id' => $autor->id]);

            return $id;
        });
        $s = $this->cargar($tipo, $id);
        $this->avisos->campana((int) $agente->id, 'success', "Se te ha registrado una petición de {$c['nombre']} del ".Fechas::corta($fecha)
            ." (la ha registrado y aprobado Nº {$autor->etiqueta()}).", "/{$tipo}/{$id}", $tipo);
        $this->avisos->telegram($agente, $this->avisos->texto('material.aprobada', self::datosTelegram($tipo, $s) + ['motivo_rechazo' => '']), $tipo);

        return $id;
    }

    public function cancelar(string $tipo, Policia $u, int $id): void
    {
        $c = self::cfg($tipo);
        $s = $this->cargar($tipo, $id);
        if (! $this->puedeCancelar($tipo, $s, $u)) {
            throw new ErrorNegocio($s->estado === 'aprobada'
                ? 'Solo el administrador o un responsable del cuadrante puede deshacer una petición ya aprobada.'
                : 'Solo se puede retirar una petición que todavía está solicitada.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table($c['tabla'])->where('id', $id)->where('estado', $s->estado)
            ->update(['estado' => 'cancelada', 'cancelada_en' => now(), 'cancelada_por_id' => $u->id]))
            || throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
        $deshecha = $s->estado === 'aprobada';
        $datos = self::datosTelegram($tipo, $s) + ['quien' => $u->etiqueta(), 'agente' => Policia::find($s->solicitante_id)?->etiqueta() ?? (string) $s->solicitante_id];
        if ((int) $s->solicitante_id !== (int) $u->id) {
            $this->avisos->campana((int) $s->solicitante_id, 'warning', 'Tu petición de '.$c['nombre'].' del '.Fechas::corta($s->fecha).' ha sido '.($deshecha ? 'deshecha' : 'cancelada').'.', "/{$tipo}/{$id}", $tipo);
            $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('material.cancelada.agente', $datos + ['como' => $deshecha ? 'deshecha' : 'cancelada']), $tipo);
        }
        foreach ($this->responsables($tipo)->reject(fn ($p) => (int) $p->id === (int) $u->id) as $r) {
            $this->avisos->campana((int) $r->id, 'warning', 'Nº '.$u->etiqueta().' ha '.($deshecha ? 'deshecho' : 'cancelado')." la petición de {$c['nombre']} del ".Fechas::corta($s->fecha).'.', "/{$tipo}/{$id}", $tipo);
            $this->avisos->telegram($r, $this->avisos->texto('material.cancelada.responsable', $datos + ['como' => $deshecha ? 'deshecho' : 'cancelado']), $tipo);
        }
    }
}
