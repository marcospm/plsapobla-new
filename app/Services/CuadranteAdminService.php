<?php

namespace App\Services;

use App\Http\Controllers\OrdenServicioController;
use App\Models\Policia;
use App\Support\AnioCupo;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\CuadranteRepository;
use App\Support\ErrorNegocio;
use App\Support\Estados;
use App\Support\Fechas;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Cuadrantes (cuadranteService.js + ajusteManualService.js), solo administrador:
 * generar el ciclo 2+4 (Día → Tarde → 4 libres) por grupo o para todo el plantel, borrar y ajustar días a mano.
 */
class CuadranteAdminService
{
    /** Ciclo de 6 días: [tipo, turno]. */
    public const CICLO = [['trabajo', 'dia'], ['trabajo', 'noche'], ['libre', null], ['libre', null], ['libre', null], ['libre', null]];

    public const REFERENCIA = '2027-01-01';

    /**
     * Lo que «Restablecer el cuadrante» vacía entero: todo lo que no es configuración, cuadrante ni ficha de policía.
     * Se queda: policías (con su cuota, especialidades y periodos de tutor), grupos, configuración, puntos del mapa,
     * cuadrantes (rehechos desde el ciclo) y la auditoría.
     *
     * @var array<string, string> tabla => concepto
     */
    public const TABLAS_RESTABLECER = [
        'app_solicitudes_cambio' => 'cambios de turno',
        'app_solicitudes_baja' => 'bajas',
        'app_solicitudes_permiso' => 'permisos',
        'app_solicitudes_vacaciones' => 'vacaciones',
        'app_solicitudes_ap' => 'AP',
        'app_solicitudes_compensacion' => 'compensaciones',
        'app_solicitudes_prolongacion' => 'prolongaciones',
        'app_solicitudes_turno_especifico' => 'servicios especiales',
        'app_solicitudes_armamento' => 'solicitudes de armamento',
        'app_solicitudes_vestuario' => 'solicitudes de vestuario',
        'app_hojas_horas_extra' => 'hojas de horas extra',
        RepartoExtraService::PREFERENCIAS => 'preferencias de turnos extra',
        RepartoExtraService::MAXIMOS => 'con cuántos turnos extra se conforma cada agente',
        TurnoExtraService::TABLA => 'plazas de turnos extra',
        'turnos_municipales_inscripciones' => 'apuntados a otro municipio',
        'turnos_municipales' => 'turnos de otro municipio',
        'app_hojas_servicio' => 'hojas de servicio',
        'app_hojas_servicio_previstas' => 'instrucciones de hojas de servicio',
        'ordenes_servicio' => 'órdenes de servicio',
        'app_informes_fin_de_semana' => 'informes de fin de semana',
        'app_sugerencias' => 'sugerencias',
        'app_notificaciones' => 'avisos',
        PendientesService::LEIDAS => 'solicitudes marcadas como leídas',
        'app_avisos_turno' => 'avisos de turno enviados',
        'app_mensajes_generales_leidos' => 'lecturas de mensajes generales',
        'app_mensajes_generales' => 'mensajes generales',
    ];

    /**
     * Lo que se puede marcar para NO borrar al restablecer para pruebas: clave => [etiqueta, tablas de TABLAS_RESTABLECER].
     * «ajustes» no tiene tabla: son los ajustes a mano guardados en la configuración.
     *
     * @var array<string, array{0: string, 1: list<string>}>
     */
    public const CONSERVABLES_RESTABLECER = [
        'cambios' => ['Cambios de turno', ['app_solicitudes_cambio']],
        'vacaciones' => ['Vacaciones', ['app_solicitudes_vacaciones']],
        'ap' => ['AP', ['app_solicitudes_ap']],
        'bajas' => ['Bajas', ['app_solicitudes_baja']],
        'permisos' => ['Permisos', ['app_solicitudes_permiso']],
        'compensaciones' => ['Compensaciones', ['app_solicitudes_compensacion']],
        'prolongaciones' => ['Prolongaciones', ['app_solicitudes_prolongacion']],
        'turnos_especificos' => ['Horas de servicios especiales', ['app_solicitudes_turno_especifico']],
        'armamento_vestuario' => ['Armamento y vestuario', ['app_solicitudes_armamento', 'app_solicitudes_vestuario']],
        'turnos_extra' => ['Turnos extra (Sa Pobla y otro municipio)', ['app_hojas_horas_extra', RepartoExtraService::PREFERENCIAS, RepartoExtraService::MAXIMOS, TurnoExtraService::TABLA, 'turnos_municipales_inscripciones', 'turnos_municipales']],
        'hojas_servicio' => ['Hojas de servicio', ['app_hojas_servicio', 'app_hojas_servicio_previstas']],
        'ordenes' => ['Órdenes de servicio (con sus PDF)', ['ordenes_servicio']],
        'informes' => ['Informes de fin de semana', ['app_informes_fin_de_semana']],
        'sugerencias' => ['Sugerencias', ['app_sugerencias']],
        'avisos' => ['Avisos', ['app_notificaciones', PendientesService::LEIDAS, 'app_avisos_turno']],
        'ajustes' => ['Ajustes a mano del cuadrante', []],
    ];

    /** Al conservar estas cosas, los días del cuadrante con ese tipo se quedan como están. */
    private const TIPO_DIA_CONSERVABLE = ['vacaciones' => 'vacaciones', 'ap' => 'ap', 'bajas' => 'baja', 'permisos' => 'permiso', 'compensaciones' => 'compensacion'];

    public const MODOS = [
        'dia' => ['Día', 'Cambio de turno · 06:00–18:00'], 'noche' => ['Tarde', 'Cambio de turno · 18:00–06:00'], 'doble' => ['Día y tarde', 'Dos turnos seguidos, sin límite'],
        'libre' => ['Libre', 'Sin servicio'], 'vacaciones' => ['Vacaciones', 'Se registra en Vacaciones, con sus reglas'], 'ap' => ['AP', 'Se registra en AP, con sus reglas'],
        'compensacion' => ['Compensación', 'Se registra en Compensación, con sus reglas'], 'baja' => ['Baja', 'Se registra en Bajas, con sus reglas'],
        'permiso' => ['Permiso', 'Se registra en Permisos, con el tipo que elijas'],
    ];

    public function __construct(private AppState $state, private Ausencias $ausencias) {}

    private function assertAdmin(Policia $u): void
    {
        if (! $u->isAdmin()) {
            throw new ErrorNegocio('Solo el administrador puede gestionar los cuadrantes.');
        }
    }

    /** Ajustar días a mano: el admin y los «Responsables del cuadrante» de Configuraciones. */
    public static function puedeAjustar(?Policia $u): bool
    {
        return $u !== null && ! $u->eliminado
            && ($u->isAdmin() || in_array((int) $u->id, app(Reglas::class)->ajustadoresCuadrante(), true));
    }

    private function assertAjustar(Policia $u): void
    {
        if (! self::puedeAjustar($u)) {
            throw new ErrorNegocio('No tienes permiso para ajustar días del cuadrante.');
        }
    }

    private static function fecha(string $f, string $msg = 'Indica fecha de inicio y fin.'): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio($msg);
        }

        return $f;
    }

    private static function dias(string $ini, string $fin): int
    {
        return (int) (new DateTimeImmutable($ini))->diff(new DateTimeImmutable($fin))->days + 1;
    }

    /** Letra del día en la posición $i del ciclo empezando en la fase $fase: D, T o L. */
    public static function codigo(int $fase, int $i = 0): string
    {
        [$tipo, $turno] = self::CICLO[((($fase + $i) % 6) + 6) % 6];

        return $tipo === 'trabajo' ? ($turno === 'dia' ? 'D' : 'T') : 'L';
    }

    /** Nombre del primer día de una fase, tal como se lee en pantalla. */
    public static function nombreFase(int $fase): string
    {
        return ['Día (06–18)', 'Tarde (18–06)', '1.er día libre de 4', '2.º día libre de 4', '3.er día libre de 4', 'Último día libre (al siguiente entra de Día)'][((($fase % 6) + 6) % 6)];
    }

    /**
     * Las 6 formas de entrar en el ciclo, con una muestra.
     *
     * @return array<int, array{titulo: string, muestra: list<string>}>
     */
    public static function fases(): array
    {
        $out = [];
        foreach (array_keys(self::CICLO) as $off) {
            $out[$off] = ['titulo' => self::nombreFase($off), 'muestra' => array_map(fn ($i) => self::codigo($off, $i), range(0, 5))];
        }

        return $out;
    }

    /** Fase para que el ciclo empiece en $ini y siga alineado con la fase que el grupo tiene en $ref. */
    public static function faseAlineada(int $faseEnRef, string $ini, string $ref = self::REFERENCIA): int
    {
        $diff = (int) (new DateTimeImmutable($ini))->diff(new DateTimeImmutable($ref))->format('%r%a');

        return ((($faseEnRef - $diff) % 6) + 6) % 6;
    }

    /** Grupos con sus agentes (ficha del policía + meta.gruposCuadrante). */
    public function grupos(): Collection
    {
        $meta = collect($this->state->meta()['gruposCuadrante'] ?? [])->keyBy(fn ($g) => (int) ($g['id'] ?? 0));
        $agentes = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->whereNotNull('grupo')->sinCuentaAdmin()->get();

        return $agentes->groupBy('grupo')->map(function ($miembros, $gid) use ($meta) {
            $orden = array_flip(array_map('intval', $meta[$gid]['miembros'] ?? []));

            return ['id' => (int) $gid, 'faseOffset' => (int) ($meta[$gid]['faseOffset'] ?? 0),
                'miembros' => $miembros->sortBy(fn ($p) => [$orden[$p->id] ?? 999, str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT)])->values()];
        })->sortKeys()->values();
    }

    /** Solicitudes vivas o extras asignados en el periodo para estos agentes (se perderían al regenerar). */
    public function conflictos(array $pids, string $ini, string $fin): array
    {
        $vivas = ['pendiente_aprobacion', 'aprobada', 'pendiente_destinatario', 'pendiente_aprobaciones'];
        $n = [];
        $n['AP'] = DB::table('app_solicitudes_ap')->whereIn('solicitante_id', $pids)->whereIn('estado', $vivas)->whereBetween('fecha', [$ini, $fin])->count();
        $n['compensación'] = DB::table('app_solicitudes_compensacion')->whereIn('solicitante_id', $pids)->whereIn('estado', $vivas)->whereBetween('fecha', [$ini, $fin])->count();
        foreach (['app_solicitudes_baja' => 'bajas', 'app_solicitudes_vacaciones' => 'vacaciones', 'app_solicitudes_permiso' => 'permisos'] as $t => $k) {
            $n[$k] = DB::table($t)->whereIn('solicitante_id', $pids)->whereIn('estado', $vivas)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->count();
        }
        $n['cambios de turno'] = DB::table('app_solicitudes_cambio')->where(fn ($q) => $q->whereIn('solicitante_id', $pids)->orWhereIn('destinatario_id', $pids))->whereIn('estado', $vivas)
            ->where(fn ($q) => $q->whereBetween('fecha_solicitante', [$ini, $fin])->orWhereBetween('fecha_destinatario', [$ini, $fin]))->count();
        $n['turnos extra asignados'] = DB::table('app_vacantes')->whereIn('policia_asignado_id', $pids)->whereBetween('fecha', [$ini, $fin])->count();

        return array_filter($n);
    }

    /** Quita los días del agente en el periodo y recorta/borra cuadrantes que se queden vacíos. */
    private function quitarRango(int $pid, string $ini, string $fin): void
    {
        $cuads = DB::table('app_cuadrantes')->where('policia_id', $pid)->pluck('id');
        if ($cuads->isEmpty()) {
            return;
        }
        DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->whereBetween('fecha', [$ini, $fin])->delete();
        foreach ($cuads as $cid) {
            $r = DB::table('app_cuadrante_dias')->where('cuadrante_id', $cid)->selectRaw('min(fecha) as a, max(fecha) as b')->first();
            $r->a ? DB::table('app_cuadrantes')->where('id', $cid)->update(['fecha_inicio' => $r->a, 'fecha_fin' => $r->b])
                : DB::table('app_cuadrantes')->where('id', $cid)->delete();
        }
    }

    private function generarAgente(int $pid, string $ini, string $fin, int $fase, ?int $grupo): int
    {
        $this->quitarRango($pid, $ini, $fin);
        $cid = $this->ausencias->siguienteId('app_cuadrantes', 'cuadrantes');
        DB::table('app_cuadrantes')->insert(['id' => $cid, 'policia_id' => $pid, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'orden_turnos' => json_encode(['dia', 'noche']),
            'orden_turnos_label' => 'Día → Tarde (06–18, luego 18–06)', 'fase_offset' => $fase, 'grupo_id' => $grupo, 'turno_fijo' => 'dia', 'creado_en' => now()]);
        $id = $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias');
        $filas = [];
        $d = new DateTimeImmutable($ini);
        for ($i = 0; $d->format('Y-m-d') <= $fin; $i++, $d = $d->modify('+1 day')) {
            [$tipo, $turno] = self::CICLO[($i + $fase) % 6];
            $filas[] = ['id' => $id++, 'cuadrante_id' => $cid, 'fecha' => $d->format('Y-m-d'), 'tipo' => $tipo, 'turno' => $turno, 'actualizado_en' => now()];
        }
        foreach (array_chunk($filas, 500) as $lote) {
            DB::table('app_cuadrante_dias')->insert($lote);
        }

        return count($filas);
    }

    /**
     * Genera el ciclo de un grupo (o de todos, alineados con la fase guardada). Sustituye lo que hubiera en el periodo.
     * Si hay solicitudes vivas o extras asignados en el periodo hay que confirmarlo con $forzar.
     *
     * @return array{agentes: int, dias: int, inicio: array<int, int>} inicio: fase del primer día por grupo
     */
    public function generar(Policia $u, ?int $grupoId, string $ini, string $fin, ?int $fase, bool $forzar): array
    {
        $this->assertAdmin($u);
        $ini = self::fecha($ini);
        $fin = self::fecha($fin);
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha fin no puede ser anterior a la fecha inicio.');
        }
        if (self::dias($ini, $fin) > 400) {
            throw new ErrorNegocio('El periodo no puede superar 400 días. Hazlo por tramos.');
        }
        $grupos = $this->grupos();
        if ($grupoId !== null) {
            $grupos = $grupos->where('id', $grupoId)->values();
            if ($grupos->isEmpty()) {
                throw new ErrorNegocio('Ese grupo no tiene agentes. Asígnale el grupo en la ficha de cada policía.');
            }
        } elseif ($grupos->isEmpty()) {
            throw new ErrorNegocio('No hay grupos: asigna el grupo en la ficha de cada policía.');
        }
        $pids = $grupos->flatMap(fn ($g) => $g['miembros']->pluck('id'))->map(fn ($i) => (int) $i)->all();
        $conf = $this->conflictos($pids, $ini, $fin);
        if ($conf && ! $forzar) {
            throw new ErrorNegocio('En ese periodo hay '.collect($conf)->map(fn ($n, $k) => "{$n} {$k}")->implode(', ').'. Al regenerar se perderían sus marcas en el cuadrante. Marca «Regenerar igualmente» si estás seguro.');
        }
        $total = 0;
        $inicio = [];
        ComoUsuario::run($u, function () use ($grupos, $grupoId, $ini, $fin, $fase, &$total, &$inicio) {
            Bloqueo::tomar('cuadrante-generar');
            [$total, $inicio] = [0, []];
            foreach ($grupos as $g) {
                $f = $grupoId !== null && $fase !== null ? (($fase % 6) + 6) % 6 : self::faseAlineada($g['faseOffset'], $ini);
                $inicio[$g['id']] = $f;
                foreach ($g['miembros'] as $p) {
                    $total += $this->generarAgente((int) $p->id, $ini, $fin, $f, $g['id']);
                }
            }
        });
        // Guarda la fase de referencia del grupo (la que tendría el 01/01/2027) para alinear tramos futuros.
        $this->state->actualizar($u, function (array &$pl) use ($grupos, $grupoId, $fase, $ini) {
            $meta = collect($pl['meta']['gruposCuadrante'] ?? [])->keyBy(fn ($g) => (int) ($g['id'] ?? 0))->all();
            foreach ($grupos as $g) {
                $fRef = $grupoId !== null && $fase !== null ? ((($fase + (int) (new DateTimeImmutable($ini))->diff(new DateTimeImmutable(self::REFERENCIA))->format('%r%a')) % 6) + 6) % 6 : $g['faseOffset'];
                $meta[$g['id']] = ['id' => $g['id'], 'miembros' => $g['miembros']->pluck('id')->map(fn ($i) => (int) $i)->all(), 'faseOffset' => $fRef,
                    'turno' => 'dia_noche', 'ordenKey' => 'dia_noche', 'label' => "Grupo {$g['id']} · Día → Tarde · fase {$fRef}"];
            }
            ksort($meta);
            $pl['meta']['gruposCuadrante'] = array_values($meta);
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $this->auditar($u, $grupoId ? 'generar_cuadrante_grupo' : 'generar_cuadrante_todo', null, null,
            'Generar cuadrante '.($grupoId ? "del grupo {$grupoId}" : 'de todo el plantel')." · {$ini} → {$fin}",
            count($pids).' agentes, '.$total.' días.'.($conf ? ' Se regeneró con: '.collect($conf)->map(fn ($n, $k) => "{$n} {$k}")->implode(', ').'.' : ''));

        return ['agentes' => count($pids), 'dias' => $total, 'inicio' => $inicio];
    }

    /** Borra cuadrantes: alcance todo | grupo | agente. Los grupos de la ficha no se tocan. */
    public function eliminar(Policia $u, string $alcance, ?int $grupoId, ?int $pid): array
    {
        $this->assertAdmin($u);
        $q = DB::table('app_cuadrantes');
        $etq = match ($alcance) {
            'todo' => 'todo el plantel',
            'grupo' => $grupoId ? "grupo {$grupoId}" : throw new ErrorNegocio('Elige un grupo.'),
            'agente' => $pid ? 'Nº '.(Policia::whereKey($pid)->value('numero_interno') ?? $pid) : throw new ErrorNegocio('Elige un agente.'),
            default => throw new ErrorNegocio('Indica si quieres borrar todo, un grupo o un agente.'),
        };
        $ids = match ($alcance) {
            'todo' => $q->pluck('id'),
            'grupo' => $q->where('grupo_id', $grupoId)->pluck('id'),
            'agente' => $q->where('policia_id', $pid)->pluck('id'),
        };
        if ($ids->isEmpty()) {
            throw new ErrorNegocio($alcance === 'todo' ? 'No hay cuadrante generado.' : 'No tiene cuadrante generado.');
        }
        $pids = DB::table('app_cuadrantes')->whereIn('id', $ids)->distinct()->pluck('policia_id')->map(fn ($i) => (int) $i)->all();
        $dias = 0;
        ComoUsuario::run($u, function () use ($ids, &$dias) {
            $dias = DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $ids)->delete();
            DB::table('app_cuadrantes')->whereIn('id', $ids)->delete();
        });
        $this->state->actualizar($u, function (array &$pl) use ($pids) {
            foreach (array_keys($pl['meta']['ajustesManuales'] ?? []) as $k) {
                if (in_array((int) explode('|', $k)[0], $pids, true)) {
                    unset($pl['meta']['ajustesManuales'][$k]);
                }
            }
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $this->auditar($u, "eliminar_cuadrante_{$alcance}", $alcance === 'agente' ? $pid : null, $alcance === 'agente' ? $etq : null,
            "Eliminar cuadrante de {$etq} · ".count($pids).' agentes', "Días borrados: {$dias}. Las solicitudes no se han modificado.");

        return ['agentes' => count($pids), 'dias' => $dias];
    }

    /**
     * Restablecer para pruebas (Configuraciones): el cuadrante vuelve al ciclo tal como se generó y se vacía todo lo
     * demás (ver TABLAS_RESTABLECER, más los PDF de las órdenes y los ajustes a mano). Configuración, grupos y fichas
     * de policía no se tocan.
     * Lo marcado en $conservar (claves de CONSERVABLES_RESTABLECER) no se borra, y sus días del cuadrante se quedan
     * como están en vez de rehacerse desde el ciclo.
     * La fase de cada cuadrante se deduce de sus propios días: la del ciclo con la que más coinciden.
     *
     * @param  list<string>  $conservar
     * @return array<string, int> lo borrado o rehecho, por concepto
     */
    public function restablecerParaPruebas(Policia $u, array $conservar = []): array
    {
        $this->assertAdmin($u);
        $conservar = array_values(array_intersect(array_keys(self::CONSERVABLES_RESTABLECER), $conservar));
        $tablasConservadas = collect($conservar)->flatMap(fn ($k) => self::CONSERVABLES_RESTABLECER[$k][1])->all();
        $n = [];
        ComoUsuario::run($u, function () use (&$n, $conservar, $tablasConservadas) {
            Bloqueo::tomar('cuadrante-generar');

            $n['cuadrantes'] = 0;
            $n['dias'] = 0;
            $diasConservados = $this->diasConservadosAlRestablecer($conservar);
            $id = $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias');
            foreach (DB::table('app_cuadrantes')->orderBy('id')->get() as $c) {
                $ini = substr((string) $c->fecha_inicio, 0, 10);
                $fin = substr((string) $c->fecha_fin, 0, 10);
                $fase = self::faseDeSusDias((int) $c->id, $ini, (int) $c->fase_offset);
                $protegidos = $diasConservados[(int) $c->policia_id] ?? [];
                $existentes = DB::table('app_cuadrante_dias')->where('cuadrante_id', $c->id)->get(['id', 'fecha']);
                $seQuedan = [];
                $borrar = [];
                foreach ($existentes as $e) {
                    $f = substr((string) $e->fecha, 0, 10);
                    if (isset($protegidos[$f])) {
                        $seQuedan[$f] = true;
                    } else {
                        $borrar[] = $e->id;
                    }
                }
                foreach (array_chunk($borrar, 1000) as $lote) {
                    DB::table('app_cuadrante_dias')->whereIn('id', $lote)->delete();
                }
                $filas = [];
                $d = new DateTimeImmutable($ini);
                for ($i = 0; $d->format('Y-m-d') <= $fin; $i++, $d = $d->modify('+1 day')) {
                    if (isset($seQuedan[$d->format('Y-m-d')])) {
                        continue;
                    }
                    [$tipo, $turno] = self::CICLO[($i + $fase) % 6];
                    $filas[] = ['id' => $id++, 'cuadrante_id' => $c->id, 'fecha' => $d->format('Y-m-d'), 'tipo' => $tipo, 'turno' => $turno, 'actualizado_en' => now()];
                }
                foreach (array_chunk($filas, 500) as $lote) {
                    DB::table('app_cuadrante_dias')->insert($lote);
                }
                DB::table('app_cuadrantes')->where('id', $c->id)->update(['fase_offset' => $fase]);
                $n['cuadrantes']++;
                $n['dias'] += count($filas);
            }
            $archivosOrdenes = in_array('ordenes', $conservar, true) ? [] : DB::table('ordenes_servicio')->pluck('storage_path')->filter()->all();
            $borrarDocumentosPermisos = ! in_array('permisos', $conservar, true);
            // Las hojas de horas extra van con su turno: las de servicios especiales, con los servicios especiales, y las de prolongación, con las prolongaciones.
            $deCada = ['turnos_extra' => ['local', 'municipal'], 'turnos_especificos' => ['especifico'], 'prolongaciones' => ['prolongacion']];
            $hojas = DB::table(HojaHorasExtraService::TABLA)->whereNotIn('origen', array_merge([], ...array_values(array_intersect_key($deCada, array_flip($conservar)))));
            foreach (self::TABLAS_RESTABLECER as $tabla => $concepto) {
                if ($tabla === HojaHorasExtraService::TABLA) {
                    $n[$concepto] = $hojas->delete();
                } elseif (! in_array($tabla, $tablasConservadas, true)) {
                    $n[$concepto] = DB::table($tabla)->delete();
                }
            }
            // Los días de compensación concedidos se quedan, aunque ya no exista la hoja de la que venían.
            DB::table(DiasCompensacionService::TABLA)->whereNotNull('hoja_id')->whereNotIn('hoja_id', DB::table(HojaHorasExtraService::TABLA)->select('id'))->update(['hoja_id' => null]);
            DB::afterCommit(function () use ($archivosOrdenes, $borrarDocumentosPermisos) {
                foreach ($archivosOrdenes as $ruta) {
                    Storage::disk('uploads')->delete(OrdenServicioController::CARPETA.'/'.$ruta);
                }
                if ($borrarDocumentosPermisos) {
                    Storage::disk('uploads')->deleteDirectory(PermisoService::CARPETA);
                }
            });
        });
        $this->state->actualizar($u, function (array &$pl) use (&$n, $conservar) {
            if (! in_array('ajustes', $conservar, true)) {
                $n['ajustes a mano'] = count($pl['meta']['ajustesManuales'] ?? []);
                $pl['meta']['ajustesManuales'] = [];
            }
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $detalle = collect($n)->map(fn ($v, $k) => "{$k}: {$v}")->implode(', ')
            .($conservar ? '. Conservado: '.collect($conservar)->map(fn ($k) => self::CONSERVABLES_RESTABLECER[$k][0])->implode(', ') : '');
        Log::info('Restablecer para pruebas', $n + ['por' => $u->id]);
        $this->auditar($u, 'restablecer_pruebas', null, null, 'Restablecer el cuadrante para pruebas', $detalle.'.');

        return $n;
    }

    /**
     * Días del cuadrante que no se rehacen al restablecer porque son de algo que se conserva: vacaciones, AP, bajas y
     * compensaciones (por su tipo de día), los dos días de los dos agentes de un cambio de turno aplicado, los días
     * con un turno extra asignado y los días con un ajuste a mano.
     *
     * @param  list<string>  $conservar
     * @return array<int, array<string, true>> policía => fecha => true
     */
    private function diasConservadosAlRestablecer(array $conservar): array
    {
        $dias = [];
        $tipos = array_values(array_intersect_key(self::TIPO_DIA_CONSERVABLE, array_flip($conservar)));
        if ($tipos) {
            DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->whereIn('d.tipo', $tipos)
                ->get(['c.policia_id', 'd.fecha'])->each(function ($d) use (&$dias) {
                    $dias[(int) $d->policia_id][substr((string) $d->fecha, 0, 10)] = true;
                });
        }
        if (in_array('cambios', $conservar, true)) {
            $aplicados = DB::table('app_solicitudes_cambio')->where(fn ($q) => $q->whereNotNull('aplicada_en')->orWhere('estado', 'aprobada'))
                ->get(['solicitante_id', 'destinatario_id', 'fecha_solicitante', 'fecha_destinatario']);
            foreach ($aplicados as $s) {
                foreach ([$s->solicitante_id, $s->destinatario_id] as $pid) {
                    foreach ([$s->fecha_solicitante, $s->fecha_destinatario] as $f) {
                        if ($pid && $f) {
                            $dias[(int) $pid][substr((string) $f, 0, 10)] = true;
                        }
                    }
                }
            }
        }
        if (in_array('turnos_extra', $conservar, true)) {
            DB::table(TurnoExtraService::TABLA)->whereNotNull('policia_asignado_id')->get(['policia_asignado_id', 'fecha'])->each(function ($v) use (&$dias) {
                $dias[(int) $v->policia_asignado_id][substr((string) $v->fecha, 0, 10)] = true;
            });
        }
        if (in_array('ajustes', $conservar, true)) {
            foreach (array_keys($this->state->meta()['ajustesManuales'] ?? []) as $clave) {
                [$pid, $f] = array_pad(explode('|', (string) $clave, 2), 2, '');
                if ($f !== '') {
                    $dias[(int) $pid][$f] = true;
                }
            }
        }

        return $dias;
    }

    /** Fase del ciclo con la que más coinciden los días de trabajo y libres que tiene el cuadrante (sin días, la guardada). */
    private static function faseDeSusDias(int $cuadranteId, string $ini, int $porDefecto): int
    {
        $base = new DateTimeImmutable($ini);
        $votos = array_fill(0, 6, 0);
        foreach (DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuadranteId)->whereIn('tipo', ['trabajo', 'libre'])->get(['fecha', 'tipo', 'turno']) as $d) {
            $i = (int) $base->diff(new DateTimeImmutable(substr((string) $d->fecha, 0, 10)))->format('%r%a');
            foreach (array_keys($votos) as $fase) {
                [$tipo, $turno] = self::CICLO[((($i + $fase) % 6) + 6) % 6];
                if ($d->tipo === $tipo && ($tipo === 'libre' || $d->turno === $turno)) {
                    $votos[$fase]++;
                }
            }
        }
        if (max($votos) === 0) {
            return (($porDefecto % 6) + 6) % 6;
        }

        return (int) array_search(max($votos), $votos, true);
    }

    private function auditar(Policia $u, string $accion, ?int $objId, ?string $objLabel, string $resumen, string $detalle): void
    {
        try {
            DB::table('app_auditoria')->insert(['accion' => $accion, 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username, 'objetivo_id' => $objId,
                'objetivo_label' => $objLabel, 'resumen' => $resumen, 'detalle' => $detalle, 'canal' => 'app']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ---------------------------------------------------------------- ajuste manual

    private static function filas(string $modo): array
    {
        return match ($modo) {
            'dia' => [['trabajo', 'dia']], 'noche' => [['trabajo', 'noche']], 'doble' => [['trabajo', 'dia'], ['trabajo', 'noche']],
            'libre' => [['libre', null]], 'vacaciones' => [['vacaciones', null]], 'ap' => [['ap', null]],
            'compensacion' => [['compensacion', null]], 'baja' => [['baja', null]], 'permiso' => [['permiso', null]],
            default => throw new ErrorNegocio('Elige qué poner en ese día.'),
        };
    }

    public function diasDe(int $pid, string $f): Collection
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->where('c.policia_id', $pid)->where('d.fecha', $f)->orderBy('d.id')->get(['d.*']);
    }

    /** Ajuste guardado que sigue siendo el contenido real del día (si otro flujo lo cambió, ya no cuenta). */
    public function ajuste(int $pid, string $f): ?array
    {
        $aj = $this->state->meta()['ajustesManuales']["{$pid}|{$f}"] ?? null;
        if (! $aj || ! isset(self::MODOS[$aj['modo'] ?? ''])) {
            return null;
        }
        $firma = fn ($rows) => collect($rows)->map(fn ($r) => $r[0].'|'.($r[1] ?? ''))->sort()->values()->all();

        return $firma(self::filas($aj['modo'])) === $firma($this->diasDe($pid, $f)->map(fn ($d) => [$d->tipo, $d->turno])) ? $aj : null;
    }

    /** Aviso de cupo (AP, vacaciones, compensación) antes de un ajuste manual. Si la app no lleva el cupo de ese año, restantes es null y quedan los gastados. */
    public function cupo(Policia $p, string $f, string $modo): ?array
    {
        $anio = (int) substr($f, 0, 4);
        $ya = $this->diasDe((int) $p->id, $f)->contains('tipo', $modo);
        $conCupo = AnioCupo::conCupo($anio);

        return match ($modo) {
            'ap' => ['etiqueta' => 'AP', 'restantes' => app(ApService::class)->llevaCupo($anio) ? app(ApService::class)->diasRestantes($p, $anio) : null, 'usados' => app(ApService::class)->diasUsados((int) $p->id, $anio), 'ya' => $ya],
            'vacaciones' => ['etiqueta' => 'vacaciones', 'restantes' => $conCupo ? app(VacacionesService::class)->diasRestantes($p, $anio) : null, 'usados' => app(VacacionesService::class)->diasUsados((int) $p->id, $anio), 'ya' => $ya],
            'compensacion' => ['etiqueta' => 'compensación', 'restantes' => ($s = app(CompensacionService::class)->saldo($p))['restantes'], 'minutos' => $s['minutos'], 'ya' => $ya],
            default => null,
        };
    }

    /**
     * Horario a medida para un día o una tarde puestos a mano: ['14:00', '18:00'] o null (horario normal).
     * Puede cruzar medianoche y no puede pasar de la jornada máxima.
     *
     * @return array{0: string, 1: string}|null
     */
    public function horarioAMedida(string $modo, ?string $inicio, ?string $fin, ?string $fecha = null): ?array
    {
        $inicio = trim((string) $inicio);
        $fin = trim((string) $fin);
        if ($inicio === '' && $fin === '') {
            return null;
        }
        if (! in_array($modo, ['dia', 'noche'], true)) {
            throw new ErrorNegocio('El horario a medida solo se puede poner en un día o una tarde.');
        }
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $inicio) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $fin)) {
            throw new ErrorNegocio('Indica la hora de inicio y la de fin de la jornada (HH:MM).');
        }
        if ($inicio === $fin) {
            throw new ErrorNegocio('La hora de inicio y la de fin no pueden ser la misma.');
        }
        $min = fn ($h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
        $dur = ($min($fin) - $min($inicio) + 1440) % 1440;
        // Sin fecha (comprobación previa de un ajuste de varios días) vale la jornada más alta posible: cada día se vuelve a mirar con la suya.
        $max = $fecha !== null ? $this->reglas()->jornada("{$fecha} {$inicio}")['maxHoras'] : $this->reglas()->maxHorasPosible();
        if ($dur > $max * 60) {
            throw new ErrorNegocio("La jornada no puede pasar de {$max} h (Art. 1).");
        }
        $normal = $modo === 'dia' ? ['06:00', '18:00'] : ['18:00', '06:00'];

        return [$inicio, $fin] === $normal ? null : [$inicio, $fin];
    }

    /** @var list<int> plazas de turnos extra que han quedado libres con los ajustes de esta petición */
    public array $plazasLibres = [];

    /**
     * Pone a mano lo que lleva un día. AP, vacaciones, compensación y baja no se ponen a mano: se registran como si se
     * pidieran en nombre del agente desde su apartado (mismas reglas, aprobadas, en su lista) y se devuelven las
     * solicitudes creadas. Lo demás (día, tarde, doble, libre) solo cambia el cuadrante y devuelve una lista vacía.
     * $turno (AP y compensación en un día con varios turnos) y $anio (de qué año son los días de vacaciones), como en el formulario del apartado.
     *
     * @param  array<string, int>  $sustitutos  baja que se cubre por urgencia: quién hace cada turno, como turno extra
     * @return list<object>
     */
    public function aplicarAjuste(Policia $u, int $pid, string $f, string $modo, ?string $motivo, ?string $horaInicio = null, ?string $horaFin = null, ?int $tipoPermisoId = null, ?string $turno = null, ?int $anio = null, array $sustitutos = [], bool $forzar = false): array
    {
        $this->assertAjustar($u);
        $f = self::fecha($f, 'Fecha no válida.');
        $nuevas = self::filas($modo);
        $horario = $this->horarioAMedida($modo, $horaInicio, $horaFin, $f);
        $p = Policia::find($pid);
        if (! $p || $p->eliminado) {
            throw new ErrorNegocio('Ese agente no existe.');
        }
        $nota = mb_substr(trim((string) $motivo), 0, 300);
        if (AusenciaDesdeCuadrante::esAusencia($modo)) {
            $creadas = $modo === 'baja' && $sustitutos
                ? [app(BajaService::class)->registrarCubierta($u, $pid, $f, $f, $nota, $sustitutos, $forzar)]
                : app(AusenciaDesdeCuadrante::class)->poner($u, $pid, $modo, $f, $f, $nota, $tipoPermisoId, $turno, $anio)['creadas'];
            $this->auditarAusencia($u, $p, $modo, $f, $f, $nota, $creadas);

            return $creadas;
        }
        // El turno extra que tuviera asignado y ya no esté en el día queda libre (y no vuelve al quitar el ajuste).
        array_push($this->plazasLibres, ...app(TurnoExtraService::class)->liberarPorAjuste($u, $p, $f, array_column($nuevas, 1)));
        $antes = null;
        ComoUsuario::run($u, function () use ($pid, $f, $nuevas, $horario, &$antes) {
            $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id')
                ?? throw new ErrorNegocio('Ese agente no tiene cuadrante en esa fecha.');
            $existentes = $this->diasDe($pid, $f);
            $antes = $existentes->map(fn ($d) => ['cuadranteId' => (int) $d->cuadrante_id, 'tipo' => $d->tipo, 'turno' => $d->turno,
                'horaInicio' => $d->hora_inicio ?? null, 'horaFin' => $d->hora_fin ?? null])->all();
            DB::table('app_cuadrante_dias')->whereIn('id', $existentes->pluck('id'))->delete();
            $id = $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias');
            foreach ($nuevas as [$tipo, $turno]) {
                DB::table('app_cuadrante_dias')->insert(['id' => $id++, 'cuadrante_id' => $cuad, 'fecha' => $f, 'tipo' => $tipo, 'turno' => $turno,
                    'hora_inicio' => $horario[0] ?? null, 'hora_fin' => $horario[1] ?? null, 'actualizado_en' => now()]);
            }
        });
        $this->state->actualizar($u, function (array &$pl) use ($pid, $f, $modo, $nota, $u, $antes, $horario) {
            $k = "{$pid}|{$f}";
            $previo = $pl['meta']['ajustesManuales'][$k] ?? null;
            $pl['meta']['ajustesManuales'][$k] = ['modo' => $modo, 'motivo' => $nota, 'at' => date(DATE_ATOM), 'actorId' => (int) $u->id,
                'antes' => $previo['antes'] ?? $antes] + ($horario ? ['horaInicio' => $horario[0], 'horaFin' => $horario[1]] : []);
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $label = self::MODOS[$modo][0].($horario ? " {$horario[0]}–{$horario[1]}" : '');
        $this->auditar($u, "ajuste_{$modo}", $pid, (string) $p->numero_interno, "{$label} · {$p->numero_interno} · {$f}",
            "Tipo de cambio: {$label}".($horario ? ' (horario a medida)' : '').". Agente {$p->numero_interno}, día {$f}. ".($nota !== '' ? "Motivo: {$nota}" : 'Sin motivo.'));
        // Un AP, vacaciones, compensación o baja aprobada de ese día deja de cubrirlo.
        app(AusenciaDesdeCuadrante::class)->liberarDia($u, $pid, $f);

        return [];
    }

    /**
     * Auditoría de un AP, vacaciones, compensación o baja puesta desde el cuadrante (también sale en el historial del día).
     *
     * @param  list<object>  $creadas
     */
    private function auditarAusencia(Policia $u, Policia $p, string $modo, string $ini, string $fin, string $nota, array $creadas): void
    {
        if (! $creadas) {
            return;
        }
        $label = self::MODOS[$modo][0];
        $dias = $ini === $fin ? $ini : "{$ini} – {$fin}";
        $this->auditar($u, "ajuste_{$modo}", (int) $p->id, (string) $p->numero_interno, "{$label} · {$p->numero_interno} · {$dias}",
            "Tipo de cambio: {$label}, registrado desde el cuadrante como en nombre del agente (solicitud ".collect($creadas)->map(fn ($s) => "#{$s->id}")->implode(', ')."). Agente {$p->numero_interno}, {$dias}. "
            .($nota !== '' ? "Motivo: {$nota}" : 'Sin motivo.'));
    }

    /**
     * Devuelve el día a como estaba antes del primer ajuste manual. Lo puesto desde el cuadrante deja de cubrir ese día:
     * si antes había una ausencia, su solicitud ya no está aprobada y vuelve el turno de trabajo.
     */
    public function quitarAjuste(Policia $u, int $pid, string $f): void
    {
        $this->assertAjustar($u);
        $f = self::fecha($f, 'Fecha no válida.');
        $aj = $this->state->meta()['ajustesManuales']["{$pid}|{$f}"] ?? throw new ErrorNegocio('Ese día no tiene un ajuste manual.');
        if ($p = Policia::find($pid)) {
            array_push($this->plazasLibres, ...app(TurnoExtraService::class)->liberarPorAjuste($u, $p, $f, array_column((array) $aj['antes'], 'turno')));
        }
        app(AusenciaDesdeCuadrante::class)->liberarDia($u, $pid, $f);
        $this->restaurarDia($u, $pid, $f);
    }

    /**
     * Al cancelar una solicitud puesta desde el cuadrante: cada día que siga teniendo ese ajuste vuelve a como estaba
     * antes. Los días que después se cambiaron a otra cosa se dejan como están.
     */
    public function restaurarDias(Policia $u, int $pid, string $ini, string $fin, string $modo): void
    {
        for ($d = new DateTimeImmutable($ini); $d->format('Y-m-d') <= $fin; $d = $d->modify('+1 day')) {
            $f = $d->format('Y-m-d');
            if (($this->ajuste($pid, $f)['modo'] ?? null) === $modo) {
                $this->restaurarDia($u, $pid, $f);
            }
        }
    }

    private function restaurarDia(Policia $u, int $pid, string $f): void
    {
        $aj = $this->state->meta()['ajustesManuales']["{$pid}|{$f}"] ?? throw new ErrorNegocio('Ese día no tiene un ajuste manual.');
        ComoUsuario::run($u, function () use ($pid, $f, $aj) {
            $existentes = $this->diasDe($pid, $f);
            $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id');
            if (! $cuad && $aj['antes']) {
                throw new ErrorNegocio('No hay cuadrante que cubra esa fecha.');
            }
            DB::table('app_cuadrante_dias')->whereIn('id', $existentes->pluck('id'))->delete();
            $id = $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias');
            foreach ((array) $aj['antes'] as $r) {
                // Una ausencia que ya no tiene solicitud aprobada no vuelve al cuadrante: vuelve su turno de trabajo.
                if (AusenciaDesdeCuadrante::esAusencia((string) $r['tipo']) && ! app(AusenciaDesdeCuadrante::class)->aprobadaCubre((string) $r['tipo'], $pid, $f)) {
                    $r['tipo'] = empty($r['turno']) ? 'libre' : 'trabajo';
                }
                $c = DB::table('app_cuadrantes')->where('id', $r['cuadranteId'] ?? 0)->exists() ? $r['cuadranteId'] : $cuad;
                DB::table('app_cuadrante_dias')->insert(['id' => $id++, 'cuadrante_id' => $c, 'fecha' => $f, 'tipo' => $r['tipo'], 'turno' => $r['turno'] ?? null,
                    'hora_inicio' => $r['horaInicio'] ?? null, 'hora_fin' => $r['horaFin'] ?? null, 'actualizado_en' => now()]);
            }
        });
        $this->state->actualizar($u, function (array &$pl) use ($pid, $f) {
            unset($pl['meta']['ajustesManuales']["{$pid}|{$f}"]);
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $num = Policia::whereKey($pid)->value('numero_interno');
        $this->auditar($u, 'ajuste_restaurar', $pid, (string) $num, "Restaurar ciclo · {$num} · {$f}", "Tipo de cambio: restaurar el ciclo. Agente {$num}, día {$f}. Se quitó el ajuste manual.");
    }

    /**
     * Mismo ajuste para varios agentes y/o varios días seguidos. Sigue con el resto si uno falla.
     *
     * AP, vacaciones, compensación y baja: se registran como en nombre de cada agente desde su apartado (vacaciones y
     * bajas, una solicitud del tramo; AP y compensación, una por turno de trabajo) y se cuentan en «solicitudes».
     *
     * @param  list<int>  $pids
     * @return array{hechos: int, solicitudes: int, errores: list<string>}
     */
    public function aplicarVarios(Policia $u, array $pids, string $desde, string $hasta, string $modo, ?string $motivo, ?string $horaInicio = null, ?string $horaFin = null, ?int $tipoPermisoId = null, ?int $anio = null): array
    {
        $this->horarioAMedida($modo, $horaInicio, $horaFin);
        $this->assertAjustar($u);
        $desde = self::fecha($desde, 'Fecha de inicio no válida.');
        $hasta = self::fecha($hasta, 'Fecha de fin no válida.');
        if ($hasta < $desde) {
            throw new ErrorNegocio('La fecha de fin no puede ser anterior a la de inicio.');
        }
        $pids = array_values(array_unique(array_filter(array_map('intval', $pids))));
        if (! $pids) {
            throw new ErrorNegocio('Elige al menos un agente.');
        }
        self::filas($modo);
        $dias = self::dias($desde, $hasta);
        if ($dias > 62 || $dias * count($pids) > 400) {
            throw new ErrorNegocio('Demasiados días a la vez: como mucho 62 días y 400 días-agente. Hazlo por tramos.');
        }
        $hechos = 0;
        $solicitudes = 0;
        $errores = [];
        $nota = mb_substr(trim((string) $motivo), 0, 300);
        foreach ($pids as $pid) {
            $num = Policia::whereKey($pid)->value('numero_interno') ?? $pid;
            if (AusenciaDesdeCuadrante::esAusencia($modo)) {
                try {
                    $p = Policia::find($pid) ?? throw new ErrorNegocio('Ese agente no existe.');
                    $r = app(AusenciaDesdeCuadrante::class)->poner($u, $pid, $modo, $desde, $hasta, $nota, $tipoPermisoId, null, $anio);
                    $this->auditarAusencia($u, $p, $modo, $desde, $hasta, $nota, $r['creadas']);
                    $solicitudes += count($r['creadas']);
                    $errores = [...$errores, ...$r['errores']];
                } catch (ErrorNegocio $e) {
                    $errores[] = "Nº {$num}: ".AusenciaDesdeCuadrante::sinNumero($e->getMessage());
                }

                continue;
            }
            for ($d = new DateTimeImmutable($desde); $d->format('Y-m-d') <= $hasta; $d = $d->modify('+1 day')) {
                try {
                    $this->aplicarAjuste($u, $pid, $d->format('Y-m-d'), $modo, $motivo, $horaInicio, $horaFin);
                    $hechos++;
                } catch (ErrorNegocio $e) {
                    $errores[] = 'Nº '.$num.' · '.Fechas::corta($d->format('Y-m-d')).': '.$e->getMessage();
                }
            }
        }

        return ['hechos' => $hechos, 'solicitudes' => $solicitudes, 'errores' => $errores];
    }

    /**
     * Lo que ha pasado con el día de un agente: ajustes a mano (auditoría), solicitudes que lo tocan y turnos extra.
     *
     * @return list<array{cuando: string, texto: string, url: ?string}>
     */
    public function historialDia(int $pid, string $f): array
    {
        $f = self::fecha($f, 'Fecha no válida.');
        $num = (string) Policia::whereKey($pid)->value('numero_interno');
        $out = [];
        $cuando = fn ($v) => $v ? (new DateTimeImmutable((string) $v))->setTimezone(Fechas::tz())->format('d/m/Y H:i') : '';
        foreach (DB::table('app_auditoria')->where('objetivo_id', $pid)->where(fn ($q) => $q->where('resumen', 'like', "%{$f}%")->orWhere('detalle', 'like', "%{$f}%"))
            ->where('accion', 'like', 'ajuste%')->orderByDesc('creado_en')->limit(20)->get() as $a) {
            $out[] = ['orden' => (string) $a->creado_en, 'cuando' => $cuando($a->creado_en), 'texto' => $a->resumen.' (por '.($a->actor_label ?: '—').')', 'url' => null];
        }
        $estado = fn ($e) => Estados::etiqueta((string) $e);
        foreach (['app_solicitudes_ap' => ['AP', 'ap.show'], 'app_solicitudes_compensacion' => ['Compensación', 'compensacion.show']] as $tabla => [$nombre, $ruta]) {
            foreach (DB::table($tabla)->where('solicitante_id', $pid)->where('fecha', $f)->get() as $s) {
                $out[] = ['orden' => (string) ($s->creado_en ?? ''), 'cuando' => $cuando($s->creado_en ?? null), 'texto' => "{$nombre}: ".$estado($s->estado), 'url' => route($ruta, $s->id)];
            }
        }
        foreach (['app_solicitudes_baja' => ['Baja', 'bajas.show'], 'app_solicitudes_vacaciones' => ['Vacaciones', 'vacaciones.show'], 'app_solicitudes_permiso' => ['Permiso', 'permisos.show']] as $tabla => [$nombre, $ruta]) {
            foreach (DB::table($tabla)->where('solicitante_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->get() as $s) {
                $out[] = ['orden' => (string) ($s->creado_en ?? ''), 'cuando' => $cuando($s->creado_en ?? null),
                    'texto' => "{$nombre} ".Fechas::corta($s->fecha_inicio).' – '.Fechas::corta($s->fecha_fin).': '.$estado($s->estado), 'url' => route($ruta, $s->id)];
            }
        }
        foreach (DB::table(CambioTurnoService::TABLA)->where(fn ($q) => $q->where('solicitante_id', $pid)->orWhere('destinatario_id', $pid))
            ->where(fn ($q) => $q->where('fecha_solicitante', $f)->orWhere('fecha_destinatario', $f))->get() as $s) {
            $out[] = ['orden' => (string) ($s->creado_en ?? ''), 'cuando' => $cuando($s->creado_en ?? null),
                'texto' => "Cambio de turno #{$s->id}: ".(CambioTurnoService::ESTADOS[$s->estado][0] ?? $s->estado), 'url' => route('cambios.show', $s->id)];
        }
        foreach (DB::table(TurnoExtraService::TABLA)->where('policia_asignado_id', $pid)->where('fecha', $f)->get() as $v) {
            $out[] = ['orden' => (string) ($v->asignado_en ?? ''), 'cuando' => $cuando($v->asignado_en ?? null),
                'texto' => 'Turno extra asignado ('.CuadranteMensual::labelTurno($v->turno).')', 'url' => route('turnos-extra.show', 'local-'.$v->id)];
        }
        usort($out, fn ($a, $b) => strcmp($b['orden'], $a['orden']));

        return array_map(fn ($x) => ['cuando' => $x['cuando'], 'texto' => $x['texto'], 'url' => $x['url']], $out);
    }

    /**
     * Para el ajuste de un día: el agente 3 días antes y 3 después, la dotación de ese día y si su turno cuenta ahora.
     *
     * @return array{alrededor: list<array{fecha: string, codigo: string, clase: string, elegido: bool}>, dotacion: array<string, array{disponibles: int, minimo: int, programado: bool}>, cuenta: array<string, bool>}
     */
    public function contextoAjuste(int $pid, string $f): array
    {
        $f = self::fecha($f, 'Fecha no válida.');
        $base = new DateTimeImmutable($f);
        $ini = $base->modify('-3 days')->format('Y-m-d');
        $fin = $base->modify('+3 days')->format('Y-m-d');
        $repo = app(CuadranteRepository::class);
        $celdas = [];
        $dotacion = [];
        $cuenta = ['dia' => false, 'noche' => false];
        foreach (array_unique([substr($ini, 0, 7), substr($f, 0, 7), substr($fin, 0, 7)]) as $ym) {
            $vista = $repo->vistaMensual((int) substr($ym, 0, 4), (int) substr($ym, 5, 2), Fechas::hoy());
            $fila = collect($vista['filas'])->firstWhere('policiaId', $pid);
            foreach ($vista['columnas'] as $col) {
                if ($col['fecha'] < $ini || $col['fecha'] > $fin) {
                    continue;
                }
                $c = $fila['celdas'][$col['day']] ?? null;
                $celdas[$col['fecha']] = ['fecha' => $col['fecha'], 'codigo' => $c['codigo'] ?? '—', 'clase' => $c['clase'] ?? 'celda-vacia', 'elegido' => $col['fecha'] === $f];
                if ($col['fecha'] === $f) {
                    foreach (['dia', 'noche'] as $t) {
                        $tot = $col['dotacion']['totales'][$t] ?? null;
                        $dotacion[$t] = ['disponibles' => (int) ($tot['disponibles'] ?? 0), 'minimo' => (int) ($tot['minimo'] ?? $this->reglas()->dotacionMinima($f, $t)), 'programado' => $tot !== null];
                        $trabaja = $this->diasDe($pid, $f)->contains(fn ($d) => $d->tipo === 'trabajo' && CuadranteMensual::normalizar($d->turno) === $t);
                        $ausente = collect($tot['ausentes'] ?? [])->contains(fn ($a) => (int) $a['policiaId'] === $pid);
                        $cuenta[$t] = $trabaja && ! $ausente && ($c['codigo'] ?? '') !== 'PT';
                    }
                }
            }
        }
        ksort($celdas);

        return ['alrededor' => array_values($celdas), 'dotacion' => $dotacion, 'cuenta' => $cuenta];
    }

    private function reglas(): Reglas
    {
        return app(Reglas::class);
    }

    /** Resumen por agente para la pantalla de cuadrantes. */
    public function resumen(): Collection
    {
        return DB::table('app_cuadrantes as c')->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->groupBy('c.policia_id', 'p.numero_interno', 'p.nombre', 'p.grupo')
            ->selectRaw('c.policia_id, p.numero_interno, p.nombre, p.grupo, min(c.fecha_inicio) as desde, max(c.fecha_fin) as hasta, count(*) as tramos')
            ->get()->sortBy(fn ($r) => [$r->grupo ?? 999, str_pad((string) $r->numero_interno, 10, '0', STR_PAD_LEFT)])->values();
    }
}
