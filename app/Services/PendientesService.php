<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lo que espera una respuesta del usuario (pendientesService.js). */
class PendientesService
{
    /** Tipo de pendiente => módulo del menú del inicio que lo contiene. */
    public const MODULO_DE_TIPO = ['ap' => 'ap', 'bajas' => 'bajas', 'compensacion' => 'compensacion', 'vacaciones' => 'vacaciones', 'permisos' => 'permisos', 'cambios' => 'cambios',
        'prolongacion' => 'prolongacion', 'turnos-especificos' => 'turnosEspecificos', 'vestuario' => 'vestuario', 'armamento' => 'armamento',
        'sugerencias' => 'sugerencias', 'hojasHorasExtra' => 'hojasHorasExtra'];

    /**
     * Pendientes que el usuario puede abrir: los de un módulo apagado no se enseñan, salvo al admin.
     *
     * @return list<array{tipo: string, titulo: string, detalle: string, url: string, id?: int, acciones?: list<string>, diaEspecial?: string}>
     */
    public function visibles(Policia $u): array
    {
        $items = rescue(fn () => $this->items($u), [], true);
        if ($u->isAdmin()) {
            return $items;
        }
        $state = app(AppState::class);

        return array_values(array_filter($items, function ($p) use ($state) {
            $modulo = self::MODULO_DE_TIPO[$p['tipo']] ?? '';

            return ! isset(AppState::MODULOS[$modulo]) || $state->moduloVisible($modulo);
        }));
    }

    public function items(Policia $u): array
    {
        $nums = Policia::pluck('numero_interno', 'id');
        $out = [];
        $cambios = app(CambioTurnoService::class);
        $reglas = app(Reglas::class);
        $hay = $this->tablasConPendientes();
        foreach ($hay[CambioTurnoService::TABLA] ? DB::table(CambioTurnoService::TABLA)->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])->orderBy('id')->get() : [] as $s) {
            $item = null;
            if ($s->estado === 'pendiente_destinatario' && $cambios->puedeAceptar($s, $u)) {
                $item = ['tipo' => 'cambios', 'titulo' => 'Cambio de turno por responder', 'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' · '.Fechas::corta($s->fecha_solicitante), 'url' => route('cambios.show', $s->id), 'id' => (int) $s->id, 'acciones' => ['aceptar', 'rechazar']];
            } elseif ($s->estado === 'pendiente_aprobaciones' && $cambios->puedeAprobar($s, $u)) {
                $item = ['tipo' => 'cambios', 'titulo' => 'Cambio de turno por aprobar', 'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' ↔ Nº '.($nums[$s->destinatario_id] ?? '?').' · '.Fechas::corta($s->fecha_solicitante)
                    .(substr((string) $s->fecha_destinatario, 0, 10) !== substr((string) $s->fecha_solicitante, 0, 10) && $s->turno_destinatario !== 'libre' ? ' ↔ '.Fechas::corta($s->fecha_destinatario) : ''),
                    'url' => route('cambios.show', $s->id), 'id' => (int) $s->id, 'acciones' => ['aprobar', 'rechazar']];
            }
            if ($item) {
                // Cualquiera de las dos fechas del cambio que caiga en festivo o evento.
                $especiales = collect([$s->fecha_solicitante, $s->fecha_destinatario])->map(fn ($f) => substr((string) $f, 0, 10))->unique()
                    ->map(fn ($f) => ($e = $reglas->etiquetaDiaEspecial($f)) ? $e.' ('.Fechas::corta($f).')' : null)->filter()->values();
                if ($especiales->isNotEmpty()) {
                    $item['diaEspecial'] = $especiales->implode(' · ');
                }
                $out[] = $item;
            }
        }
        $aus = ['ap' => [ApService::class, 'AP por aprobar', 'fecha'], 'compensacion' => [CompensacionService::class, 'Compensación por aprobar', 'fecha'],
            'bajas' => [BajaService::class, 'Baja por aprobar', 'fecha_inicio'], 'vacaciones' => [VacacionesService::class, 'Vacaciones por aprobar', 'fecha_inicio'],
            'permisos' => [PermisoService::class, 'Permiso por aprobar', 'fecha_inicio']];
        foreach ($aus as $ruta => [$cls, $titulo, $col]) {
            if (! $hay[$cls::TABLA]) {
                continue;
            }
            $svc = app($cls);
            // También lo propio, si quien mira se lo puede aprobar (admin o responsable del cuadrante): está pendiente de él.
            foreach (DB::table($cls::TABLA)->where('estado', 'pendiente_aprobacion')->orderBy($col)->get() as $s) {
                if ($svc->puedeAprobar($s, $u)) {
                    $item = ['tipo' => $ruta, 'titulo' => $titulo, 'detalle' => self::quien($s, $u, $nums).' · '.Fechas::corta($s->{$col}), 'url' => route("{$ruta}.show", $s->id), 'id' => (int) $s->id, 'acciones' => ['aprobar', 'rechazar']];
                    if ($ruta === 'ap' && ($especial = $reglas->etiquetaDiaEspecial((string) $s->fecha))) {
                        $item['diaEspecial'] = $especial;
                    }
                    $out[] = $item;
                }
            }
        }
        foreach (['prolongacion' => [ProlongacionService::class, 'Prolongación por aprobar'], 'turnos-especificos' => [TurnoEspecificoService::class, 'Turno específico por aprobar']] as $ruta => [$cls, $titulo]) {
            if (! $hay[$cls::TABLA]) {
                continue;
            }
            $svc = app($cls);
            foreach (DB::table($cls::TABLA)->where('estado', 'pendiente_aprobacion')->orderBy('fecha')->get() as $s) {
                if ($svc->puedeAprobar($s, $u)) {
                    $out[] = ['tipo' => $ruta, 'titulo' => $titulo, 'detalle' => self::quien($s, $u, $nums).' · '.Fechas::corta($s->fecha), 'url' => route("{$ruta}.show", $s->id), 'id' => (int) $s->id, 'acciones' => ['aprobar', 'rechazar']];
                }
            }
        }
        $mat = app(MaterialService::class);
        foreach (['vestuario' => 'Vestuario por revisar', 'armamento' => 'Armamento por revisar'] as $tipo => $titulo) {
            if (! $mat->esResponsable($tipo, $u)) {
                continue;
            }
            foreach (DB::table(MaterialService::TIPOS[$tipo]['tabla'])->where('estado', 'pendiente_aprobacion')->orderBy('fecha')->get() as $s) {
                if ($mat->puedeResolver($tipo, $s, $u)) {
                    $out[] = ['tipo' => $tipo, 'titulo' => $titulo, 'detalle' => self::quien($s, $u, $nums).' · '.Fechas::corta($s->fecha), 'url' => route('material.show', [$tipo, $s->id]), 'id' => (int) $s->id, 'acciones' => ['aprobar', 'rechazar']];
                }
            }
        }
        $sug = app(SugerenciaService::class);
        foreach (DB::table(SugerenciaService::TABLA)->orderByDesc('id')->limit(200)->get() as $s) {
            if (! $sug->esDestinatario($s, $u) || SugerenciaService::leidaPor($s, (int) $u->id)) {
                continue;
            }
            $preview = preg_replace('/\s+/u', ' ', trim((string) $s->mensaje)) ?: '';
            if (mb_strlen($preview) > 120) {
                $preview = mb_substr($preview, 0, 120).'…';
            }
            $out[] = ['tipo' => 'sugerencias', 'titulo' => 'Sugerencia por leer', 'detalle' => $preview, 'url' => route('sugerencias.show', $s->id)];
        }
        $hojas = app(HojaHorasExtraService::class);
        if ($hojas->puedeGestionar($u) && ($n = DB::table(HojaHorasExtraService::TABLA)->where('estado', 'enviada')->count())) {
            $out[] = ['tipo' => 'hojasHorasExtra', 'titulo' => "{$n} hoja(s) de horas extra por procesar", 'detalle' => '', 'url' => route('hojas.pendientes')];
        }

        return $out;
    }

    /**
     * Qué tablas de solicitudes tienen alguna pendiente, con una sola consulta: las demás no hace falta leerlas.
     *
     * @return array<string, bool>
     */
    private function tablasConPendientes(): array
    {
        $estados = [CambioTurnoService::TABLA => ['pendiente_destinatario', 'pendiente_aprobaciones']]
            + array_fill_keys([ApService::TABLA, CompensacionService::TABLA, BajaService::TABLA, VacacionesService::TABLA,
                PermisoService::TABLA, ProlongacionService::TABLA, TurnoEspecificoService::TABLA], ['pendiente_aprobacion']);
        $consulta = DB::query();
        foreach ($estados as $tabla => $pendientes) {
            $consulta->selectSub(DB::table($tabla)->selectRaw('count(*)')->whereIn('estado', $pendientes), $tabla);
        }

        return array_map(fn ($n) => (int) $n > 0, (array) $consulta->first());
    }

    /**
     * «Nº 12», o «Nº 12 (tuya)» si la solicitud es de quien mira.
     *
     * @param  Collection<int, mixed>  $nums
     */
    private static function quien(object $s, Policia $u, $nums): string
    {
        return 'Nº '.($nums[$s->solicitante_id] ?? '?').((int) $s->solicitante_id === (int) $u->id ? ' (tuya)' : '');
    }
}
