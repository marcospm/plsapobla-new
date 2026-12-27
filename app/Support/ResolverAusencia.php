<?php

namespace App\Support;

use App\Models\Policia;
use App\Services\ApService;
use App\Services\CuadranteAdminService;
use App\Services\PoliciaTutorService;
use App\Services\VacacionesService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Aprueba, rechaza o cancela un AP, baja, vacaciones o compensación (antes la función SQL app_resolver_ausencia).
 * La solicitud y los días del cuadrante cambian juntos: llamar dentro de una transacción (ComoUsuario::run).
 * Al aprobar se guarda el tipo anterior del día; al cancelar una aprobada se restaura.
 */
class ResolverAusencia
{
    private const TABLAS = [
        'ap' => 'app_solicitudes_ap',
        'baja' => 'app_solicitudes_baja',
        'vacaciones' => 'app_solicitudes_vacaciones',
        'compensacion' => 'app_solicitudes_compensacion',
        'permiso' => 'app_solicitudes_permiso',
    ];

    private const ACTIVAS = ['pendiente_aprobacion', 'aprobada'];

    public function __construct(private AppState $state) {}

    public function __invoke(Policia $actor, string $kind, int $id, string $accion, ?string $motivo = null): void
    {
        $kind = strtolower($kind);
        $accion = strtolower($accion);
        $tabla = self::TABLAS[$kind] ?? throw new ErrorNegocio('Tipo de ausencia desconocido.');
        if (! in_array($accion, ['aprobar', 'cancelar', 'rechazar'], true)) {
            throw new ErrorNegocio('Acción desconocida.');
        }
        $motivo = $motivo !== null ? trim($motivo) : null;

        $sol = DB::table($tabla)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Solicitud no encontrada.');
        $pid = (int) $sol->solicitante_id;
        $solicitante = Policia::query()->whereKey($pid)->lockForUpdate()->first();

        // Aprueban, rechazan y cancelan lo de los demás el administrador y los responsables del cuadrante (también lo suyo).
        $esMando = $actor->gestionaCuadrante();

        if (in_array($accion, ['aprobar', 'rechazar'], true) && ! $esMando) {
            throw new ErrorNegocio('No tienes permiso para esta acción.');
        }
        if ($accion === 'cancelar') {
            if ($pid !== (int) $actor->id && ! $esMando) {
                throw new ErrorNegocio('No tienes permiso para cancelar esta solicitud.');
            }
            if ((string) $motivo === '' && Ausencias::pideMotivoCancelacion($sol, $actor)) {
                throw new ErrorNegocio('Indica el motivo de la cancelación.');
            }
            if (! in_array($sol->estado, self::ACTIVAS, true)) {
                throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
            }
        } elseif ($sol->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if ($accion === 'rechazar' && (string) $motivo === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }

        [$ini, $fin, $turno] = in_array($kind, ['ap', 'compensacion'], true)
            ? [$sol->fecha, $sol->fecha, $sol->turno]
            : [$sol->fecha_inicio, $sol->fecha_fin, null];
        if (! $ini || ! $fin) {
            throw new ErrorNegocio('La solicitud no tiene fechas.');
        }
        $ini = substr((string) $ini, 0, 10);
        $fin = substr((string) $fin, 0, 10);

        if ($accion === 'aprobar') {
            $this->comprobarSolapes($kind, $id, $pid, $ini, $fin);
            // Se le pudo asignar un turno extra después de pedirla. La baja lo libera sola (BajaService).
            if ($kind !== 'baja' && ($extra = app(Ausencias::class)->extraAsignado($pid, $ini, $fin))) {
                throw new ErrorNegocio('Nº '.($solicitante?->etiqueta() ?? $pid)." tiene un turno extra asignado {$extra}. Desasígnalo antes en la ficha del turno.");
            }
            $this->comprobarCupo($kind, $id, $sol, $solicitante, $ini, $fin);

            $n = $this->dias($pid, $ini, $fin, $turno)->where('tipo', 'trabajo')
                ->update(['tipo_anterior' => DB::raw('tipo'), 'tipo' => $kind, 'actualizado_en' => now()]);
            if ($n === 0) {
                throw new ErrorNegocio('El turno ya no está asignado en el cuadrante.');
            }
            DB::table($tabla)->where('id', $id)->update(['estado' => 'aprobada', 'aprobada_en' => now(), 'aprobada_por_id' => $actor->id, 'aplicada_en' => now()]);
            if ($kind === 'vacaciones') {
                app(PoliciaTutorService::class)->quitarPorVacaciones($id);
            }
        } elseif ($accion === 'rechazar') {
            DB::table($tabla)->where('id', $id)->update(['estado' => 'rechazada', 'rechazada_en' => now(), 'rechazada_por_id' => $actor->id, 'motivo_rechazo' => $motivo]);
        } else {
            if ($sol->estado === 'aprobada' && ! empty($sol->desde_cuadrante)) {
                // Puesta desde el cuadrante general: el día vuelve a como estaba antes del ajuste.
                app(CuadranteAdminService::class)->restaurarDias($actor, $pid, $ini, $fin, $kind);
            } elseif ($sol->estado === 'aprobada') {
                $this->dias($pid, $ini, $fin, $turno)->where('tipo', $kind)
                    ->update(['tipo' => DB::raw("coalesce(tipo_anterior, 'trabajo')"), 'tipo_anterior' => null, 'actualizado_en' => now()]);
            }
            DB::table($tabla)->where('id', $id)->update(['estado' => 'cancelada', 'motivo_cancelacion' => $motivo ?: null, 'cancelada_en' => now(), 'cancelada_por_id' => $actor->id]);
            if ($kind === 'vacaciones' && $sol->estado === 'aprobada') {
                app(PoliciaTutorService::class)->reponerTrasVacaciones($id);
            }
        }
    }

    /**
     * Días del cuadrante del agente entre dos fechas (y del turno, si se indica).
     * Sin JOIN: en un UPDATE de una sola tabla MySQL asigna de izquierda a derecha (tipo_anterior antes que tipo).
     */
    private function dias(int $pid, string $ini, string $fin, ?string $turno): Builder
    {
        return DB::table('app_cuadrante_dias')
            ->whereIn('cuadrante_id', DB::table('app_cuadrantes')->select('id')->where('policia_id', $pid))
            ->whereBetween('fecha', [$ini, $fin])
            ->when($turno !== null, fn ($q) => $q->whereRaw('trim(turno) = ?', [trim((string) $turno)]));
    }

    private function comprobarSolapes(string $kind, int $id, int $pid, string $ini, string $fin): void
    {
        $otras = fn (string $k) => DB::table(self::TABLAS[$k])->where('solicitante_id', $pid)->whereIn('estado', self::ACTIVAS)
            ->when($k === $kind, fn ($q) => $q->where('id', '!=', $id));
        $hay = $otras('ap')->whereBetween('fecha', [$ini, $fin])->exists()
            || $otras('compensacion')->whereBetween('fecha', [$ini, $fin])->exists()
            || $otras('baja')->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists()
            || $otras('vacaciones')->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists()
            || $otras('permiso')->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists();
        if ($hay) {
            throw new ErrorNegocio('Hay otra ausencia activa en esas fechas.');
        }
    }

    private function comprobarCupo(string $kind, int $id, object $sol, ?Policia $p, string $ini, string $fin): void
    {
        $anio = (int) substr($ini, 0, 4);
        $pid = (int) $sol->solicitante_id;
        $rules = $this->state->rules();

        $cuota = fn (string $col) => DB::table('app_cuotas')->where('policia_id', $pid)->where('anio', $anio)->value($col);
        $entero = fn ($v) => is_numeric($v) ? (int) $v : null;

        if ($kind === 'compensacion') {
            // No caducan: cuentan los de todos los años.
            $otras = DB::table(self::TABLAS['compensacion'])->where('solicitante_id', $pid)->where('id', '!=', $id)->whereIn('estado', self::ACTIVAS)->count();
            if ($otras + 1 > (int) ($p?->dias_compensacion ?? 0)) {
                throw new ErrorNegocio('No le quedan días de compensación.');
            }
        } elseif ($kind === 'ap') {
            // El AP gasta días del año que indica la solicitud (puede ser el anterior al de su fecha).
            $anio = ApService::anioDe($sol);
            $cuota = fn (string $col) => DB::table('app_cuotas')->where('policia_id', $pid)->where('anio', $anio)->value($col);
            $cupo = AnioCupo::conCupo($anio) || ! $p
                ? $entero($p?->dias_ap_defecto) ?? $entero($cuota('dias_ap')) ?? $entero($rules['ap']['diasApDefecto'] ?? null) ?? 5
                : app(ApService::class)->totalDias($p, $anio);
            $usados = ApService::delAnio(DB::table(self::TABLAS['ap']), $anio)->where('solicitante_id', $pid)->where('id', '!=', $id)
                ->whereIn('estado', self::ACTIVAS)->count();
            if ($usados + 1 > $cupo) {
                throw new ErrorNegocio("No quedan días de AP en {$anio}.");
            }
        } elseif ($kind === 'vacaciones') {
            // Igual que el AP: los días son del año que indica la solicitud.
            $anio = VacacionesService::anioDe($sol);
            if (! AnioCupo::conCupo($anio)) {
                return;
            }
            $cuota = fn (string $col) => DB::table('app_cuotas')->where('policia_id', $pid)->where('anio', $anio)->value($col);
            $propio = null;
            if ($p && ($p->bloques_anuales_defecto !== null || $p->dias_por_bloque !== null)) {
                $propio = ($entero($p->bloques_anuales_defecto) ?? $entero($rules['vacaciones']['maxBloquesAnualesDefecto'] ?? null) ?? 5)
                    * ($entero($p->dias_por_bloque) ?? $entero($rules['vacaciones']['diasPorBloque'] ?? null) ?? 2) ?: null;
            }
            $cupo = $propio ?? $entero($cuota('dias_vacaciones')) ?? $entero($rules['vacaciones']['diasVacacionesDefecto'] ?? null) ?? 10;
            $usados = (int) DB::table(self::TABLAS['vacaciones'])->where('solicitante_id', $pid)->where('id', '!=', $id)
                ->where('anio', $anio)->whereIn('estado', self::ACTIVAS)
                ->sum(DB::raw('coalesce(dias_bloque, datediff(fecha_fin, fecha_inicio) + 1)'));
            $bloque = $entero($sol->dias_bloque ?? null) ?? ((int) ((strtotime($fin) - strtotime($ini)) / 86400) + 1);
            if ($usados + $bloque > $cupo) {
                throw new ErrorNegocio("No quedan días de vacaciones en {$anio}.");
            }
        }
    }
}
