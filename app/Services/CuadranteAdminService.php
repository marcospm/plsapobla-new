<?php

namespace App\Services;

use App\Http\Controllers\OrdenServicioController;
use App\Models\Policia;
use App\Support\AgendaAgentes;
use App\Support\AnioCupo;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\CuadranteRepository;
use App\Support\ErrorNegocio;
use App\Support\Estados;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Prioridad;
use App\Support\Reglas;
use App\Support\UnaVez;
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
        PeriodosExtraService::TABLA => 'plazos de turnos extra',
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
        'turnos_extra' => ['Turnos extra (Sa Pobla y otro municipio)', ['app_hojas_horas_extra', RepartoExtraService::PREFERENCIAS, RepartoExtraService::MAXIMOS, PeriodosExtraService::TABLA, TurnoExtraService::TABLA, 'turnos_municipales_inscripciones', 'turnos_municipales']],
        'hojas_servicio' => ['Hojas de servicio', ['app_hojas_servicio', 'app_hojas_servicio_previstas']],
        'ordenes' => ['Órdenes de servicio (con sus PDF)', ['ordenes_servicio']],
        'informes' => ['Informes de fin de semana', ['app_informes_fin_de_semana']],
        'sugerencias' => ['Sugerencias', ['app_sugerencias']],
        'avisos' => ['Avisos', ['app_notificaciones', PendientesService::LEIDAS, 'app_avisos_turno']],
        'ajustes' => ['Ajustes a mano del cuadrante', []],
    ];

    /** Al conservar estas cosas, los días del cuadrante con ese tipo se quedan como están. */
    private const TIPO_DIA_CONSERVABLE = ['vacaciones' => 'vacaciones', 'ap' => 'ap', 'bajas' => 'baja', 'permisos' => 'permiso', 'compensaciones' => 'compensacion'];

    /** Horas de un Día o una Tarde: lo que pase de aquí no es cambiar el horario, son horas extra. */
    private const MAX_HORAS_TURNO = 12;

    public const MODOS = [
        'dia' => ['Día', '06:00–18:00'], 'noche' => ['Tarde', '18:00–06:00'],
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
        $this->state->actualizar($u, function (array &$pl) use ($grupos, $grupoId, $fase, $ini, $fin, $pids) {
            // Los días regenerados ya no llevan el ajuste a mano que tenían: quitarlo devolvería un turno de antes.
            foreach (array_keys($pl['meta']['ajustesManuales'] ?? []) as $k) {
                [$pid, $dia] = explode('|', (string) $k) + [1 => ''];
                if (in_array((int) $pid, $pids, true) && $dia >= $ini && $dia <= $fin) {
                    unset($pl['meta']['ajustesManuales'][$k]);
                }
            }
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
            'dia' => [['trabajo', 'dia']], 'noche' => [['trabajo', 'noche']],
            'libre' => [['libre', null]], 'vacaciones' => [['vacaciones', null]], 'ap' => [['ap', null]],
            'compensacion' => [['compensacion', null]], 'baja' => [['baja', null]], 'permiso' => [['permiso', null]],
            default => throw new ErrorNegocio('Elige qué poner en ese día.'),
        };
    }

    public function diasDe(int $pid, string $f): Collection
    {
        return UnaVez::leer("dias|{$pid}|{$f}", fn () => DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $f)->orderBy('d.id')->get(['d.*']));
    }

    /**
     * Lo que lleva el día sin contar los turnos extra asignados: su turno, su ausencia o nada.
     *
     * @return Collection<int, object>
     */
    private function diasPropios(int $pid, string $f): Collection
    {
        $extras = UnaVez::leer("extras|{$pid}|{$f}", fn () => TurnoExtraService::asignadosEl($pid, $f));

        return $this->diasDe($pid, $f)->reject(fn ($d) => $d->tipo === 'trabajo' && $extras->has(trim((string) $d->turno)))->values();
    }

    /**
     * ¿Ese día le toca trabajar por su cuadrante? También si está de AP, de baja… con un turno debajo o si se le puso
     * libre a mano: volver a ponerle el turno no es un turno extra. Si ese turno se movió a otro día, ya no lo tiene.
     */
    private function tieneTurnoPropio(int $pid, string $f): bool
    {
        if ($this->diasPropios($pid, $f)->contains(fn ($d) => $d->turno && $d->turno !== 'libre')) {
            return true;
        }
        $aj = $this->ajuste($pid, $f);

        return ($aj['modo'] ?? null) === 'libre' && empty($aj['movido'])
            && collect((array) $aj['antes'])->contains(fn ($r) => ! empty($r['turno']) && $r['tipo'] !== 'libre');
    }

    /**
     * Turnos del agente que se pueden mover a un día libre: los de un mes antes y después, sin horas extra ese día.
     *
     * @return array<string, string> fecha => turno con su horario
     */
    public function turnosParaMover(int $pid, string $f): array
    {
        $f = self::fecha($f, 'Fecha no válida.');
        $rango = [(new DateTimeImmutable($f))->modify('-30 days')->format('Y-m-d'), (new DateTimeImmutable($f))->modify('+30 days')->format('Y-m-d')];
        $conExtra = DB::table(TurnoExtraService::TABLA)->where('policia_asignado_id', $pid)->whereBetween('fecha', $rango)->pluck('fecha')->map(fn ($x) => substr((string) $x, 0, 10))->all();
        $ajustes = (array) ($this->state->meta()['ajustesManuales'] ?? []);

        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->where('c.policia_id', $pid)
            ->whereBetween('d.fecha', $rango)->orderBy('d.fecha')->get(['d.fecha', 'd.tipo', 'd.turno', 'd.hora_inicio', 'd.hora_fin'])
            ->groupBy(fn ($d) => substr((string) $d->fecha, 0, 10))
            ->filter(fn ($dias, $x) => $x !== $f && $dias->count() === 1 && $dias[0]->tipo === 'trabajo' && in_array(CuadranteMensual::normalizar($dias[0]->turno), ['dia', 'noche'], true)
                && ! in_array($x, $conExtra, true) && (empty($ajustes["{$pid}|{$x}"]['movido']) || ! $this->ajuste($pid, $x)))
            ->map(fn ($dias) => (string) CuadranteMensual::conHorario($dias[0]->turno, $dias[0]->hora_inicio, $dias[0]->hora_fin))->all();
    }

    /** ¿Poner Día o Tarde ese día suma horas extra? (día libre, sin turno propio) */
    public function seriaExtra(int $pid, string $f): bool
    {
        return ! $this->tieneTurnoPropio($pid, self::fecha($f, 'Fecha no válida.'));
    }

    /** Ajuste guardado que sigue siendo el contenido real del día, sin contar los turnos extra (si otro flujo lo cambió, ya no cuenta). */
    public function ajuste(int $pid, string $f): ?array
    {
        $aj = $this->state->meta()['ajustesManuales']["{$pid}|{$f}"] ?? null;
        if (! $aj || ! isset(self::MODOS[$aj['modo'] ?? ''])) {
            return null;
        }
        $firma = fn ($rows) => collect($rows)->map(fn ($r) => $r[0].'|'.($r[1] ?? ''))->sort()->values()->all();

        // Con un turno extra asignado el día ya no lleva «libre», pero sigue siendo libre aparte de ese extra.
        $propios = $this->diasPropios($pid, $f)->map(fn ($d) => [$d->tipo, $d->turno])->all() ?: [['libre', null]];

        return $firma(self::filas($aj['modo'])) === $firma($propios) ? $aj : null;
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
     * Puede cruzar medianoche. No puede pasar de lo que dura un turno, salvo con $conHorasDeMas: ver separarHorasDeMas().
     *
     * @return array{0: string, 1: string}|null
     */
    public function horarioAMedida(string $modo, ?string $inicio, ?string $fin, bool $conHorasDeMas = false): ?array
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
        if (! $conHorasDeMas && self::minutosEntre($inicio, $fin) > self::MAX_HORAS_TURNO * 60) {
            throw new ErrorNegocio('Al mover un turno o cambiar varios días a la vez, no puede pasar de '.self::MAX_HORAS_TURNO.' h. Las horas de más ponlas con «Añadir horas extra», que se suman a sus horas extra.');
        }
        $normal = $modo === 'dia' ? ['06:00', '18:00'] : ['18:00', '06:00'];

        return [$inicio, $fin] === $normal ? null : [$inicio, $fin];
    }

    private static function minutos(string $hora): int
    {
        return (int) substr($hora, 0, 2) * 60 + (int) substr($hora, 3, 2);
    }

    private static function minutosEntre(string $inicio, string $fin): int
    {
        return (self::minutos($fin) - self::minutos($inicio) + 1440) % 1440;
    }

    /**
     * Una jornada de más de 12 h es su turno y, aparte, las horas de más, que son horas extra: 06:00–20:00 en un Día es su
     * Día y un extra de 18:00 a 20:00. Si dentro cabe el turno normal, ese es su turno; si no, las 12 primeras horas.
     *
     * @param  array{0: string, 1: string}  $horario
     * @return array{horario: array{0: string, 1: string}|null, deMas: list<array{fecha: string, turno: string}>}
     */
    private static function separarHorasDeMas(string $f, string $modo, array $horario): array
    {
        $turno = self::MAX_HORAS_TURNO * 60;
        $inicio = self::minutos($horario[0]);
        $fin = $inicio + self::minutosEntre(...$horario);
        if ($fin - $inicio <= $turno) {
            return ['horario' => $horario, 'deMas' => []];
        }
        $normal = $modo === 'dia' ? 6 * 60 : 18 * 60;
        $entra = $inicio <= $normal && $fin >= $normal + $turno ? $normal : $inicio;
        $hora = fn (int $min) => sprintf('%02d:%02d', intdiv($min, 60) % 24, $min % 60);
        $minimo = app(Reglas::class)->turnosExtra()['minMinutosRango'];
        $deMas = [];
        foreach ([[$inicio, $entra], [$entra + $turno, $fin]] as [$de, $a]) {
            if ($a <= $de) {
                continue;
            }
            if ($a - $de < $minimo) {
                throw new ErrorNegocio('Se pasa de '.self::MAX_HORAS_TURNO.' h en '.($a - $de)." min, y unas horas extra son como mínimo {$minimo} min. Acorta la jornada o alárgala más.");
            }
            $dia = $de >= 1440 ? (new DateTimeImmutable($f))->modify('+1 day')->format('Y-m-d') : $f;
            $deMas[] = ['fecha' => $dia, 'turno' => self::turnoDeHoras($hora($de), $hora($a), $dia)];
        }

        return ['horario' => $entra === $normal ? null : [$hora($entra), $hora($entra + $turno)], 'deMas' => $deMas];
    }

    /** @var list<int> plazas de turnos extra que han quedado libres con los ajustes de esta petición */
    public array $plazasLibres = [];

    /** Turno extra que ha puesto o cambiado el último ajuste (un Día o una Tarde en un día libre), o null. */
    public ?object $extraPuesto = null;

    /** @var list<object> horas extra puestas por alargar su jornada más de 12 h con el último ajuste */
    public array $horasDeMas = [];

    /** Horas extra que se han ido con el último ajuste, porque eran de una jornada alargada que ya no lo está. */
    public float $horasQuitadas = 0.0;

    /**
     * Pone a mano lo que lleva un día. AP, vacaciones, compensación y baja no se ponen a mano: se registran como si se
     * pidieran en nombre del agente desde su apartado (mismas reglas, aprobadas, en su lista) y se devuelven las
     * solicitudes creadas. Lo demás (día, tarde, libre) devuelve una lista vacía. Día o tarde donde le toca trabajar cambia
     * su turno (lo que pase de 12 h se le pone aparte, como horas extra); en un día libre es un turno extra, salvo
     * que sea un turno suyo que se mueve desde $moverDe, que queda libre.
     * $turno (AP y compensación en un día con varios turnos) y $anio (de qué año son los días de vacaciones), como en el formulario del apartado.
     *
     * @param  array<string, int>  $sustitutos  baja que se cubre por urgencia: quién hace cada turno, como turno extra
     * @param  bool  $forzar  «Asignar igualmente»: aunque no cumpla el descanso o las horas máximas
     * @return list<object>
     */
    public function aplicarAjuste(Policia $u, int $pid, string $f, string $modo, ?string $motivo, ?string $horaInicio = null, ?string $horaFin = null, ?int $tipoPermisoId = null, ?string $turno = null, ?int $anio = null, array $sustitutos = [], bool $forzar = false, ?string $moverDe = null): array
    {
        $this->diasCambiados = [];
        $creadas = $this->ponerAjuste($u, $pid, $f, $modo, $motivo, $horaInicio, $horaFin, $tipoPermisoId, $turno, $anio, $sustitutos, $forzar, $moverDe);
        $this->avisarDiasCambiados($u, $pid, (string) $motivo);

        return $creadas;
    }

    /**
     * Turnos propios cambiados a mano que aún no se han avisado: fecha => [lo que había, lo que hay].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private array $diasCambiados = [];

    /** Si con el último ajuste se ha avisado al agente de que le ha cambiado el turno. */
    public bool $avisado = false;

    /** Un solo aviso al agente con los días suyos, de hoy en adelante, que le han cambiado a mano. Lo que no cambia no se avisa. */
    private function avisarDiasCambiados(Policia $u, int $pid, string $motivo = ''): void
    {
        $dias = array_filter($this->diasCambiados, fn (array $d, string $f) => $f >= Fechas::hoy() && $d[0] !== $d[1], ARRAY_FILTER_USE_BOTH);
        $this->diasCambiados = [];
        if (! $dias || $pid === (int) $u->id) {
            return;
        }
        ksort($dias);
        $tramos = [];
        foreach ($dias as $f => [$antes, $ahora]) {
            $i = count($tramos) - 1;
            if ($i >= 0 && $tramos[$i]['ahora'] === $ahora && date('Y-m-d', strtotime("{$tramos[$i]['fin']} +1 day")) === $f) {
                $tramos[$i]['fin'] = $f;
                $tramos[$i]['antes'] = $tramos[$i]['antes'] === $antes ? $antes : null;
            } else {
                $tramos[] = ['ini' => $f, 'fin' => $f, 'antes' => $antes, 'ahora' => $ahora];
            }
        }
        $texto = array_map(fn (array $t) => ($t['ini'] === $t['fin'] ? 'el '.Fechas::corta($t['ini']) : 'del '.Fechas::corta($t['ini']).' al '.Fechas::corta($t['fin']))
            .", {$t['ahora']}".($t['antes'] !== null ? " (antes, {$t['antes']})" : ''), array_slice($tramos, 0, 6));
        $mas = count($tramos) > 6 ? '; y más días' : '';
        $motivo = mb_substr(trim($motivo), 0, 300);
        app(Avisos::class)->campana($pid, 'warning', 'Ha cambiado tu turno en el cuadrante: '.implode('; ', $texto).$mas.'.'.($motivo !== '' ? " Motivo: {$motivo}" : ''),
            '/cuadrante?mes='.substr((string) array_key_first($dias), 0, 7), 'cuadrante');
        $this->avisado = true;
    }

    /**
     * Lo que hay en unas filas del cuadrante, en una palabra: «Día», «Libre», «AP»…
     *
     * @param  iterable<object|array<string, mixed>>  $filas
     */
    private static function textoDia(iterable $filas): string
    {
        $textos = [];
        foreach ($filas as $fila) {
            $r = (array) $fila;
            $textos[] = match (true) {
                AusenciaDesdeCuadrante::esAusencia((string) $r['tipo']) => self::MODOS[$r['tipo']][0],
                $r['tipo'] !== 'trabajo' || empty($r['turno']) => 'Libre',
                default => CuadranteMensual::labelTurno(CuadranteMensual::conHorario($r['turno'], $r['hora_inicio'] ?? null, $r['hora_fin'] ?? null)),
            };
        }

        return implode(' + ', array_unique($textos)) ?: 'Libre';
    }

    /**
     * @param  array<string, int>  $sustitutos
     * @return list<object>
     */
    private function ponerAjuste(Policia $u, int $pid, string $f, string $modo, ?string $motivo, ?string $horaInicio, ?string $horaFin, ?int $tipoPermisoId, ?string $turno, ?int $anio, array $sustitutos, bool $forzar, ?string $moverDe): array
    {
        $this->assertAjustar($u);
        $this->extraPuesto = null;
        $this->horasDeMas = [];
        $this->horasQuitadas = 0.0;
        $f = self::fecha($f, 'Fecha no válida.');
        $nuevas = self::filas($modo);
        $horario = $this->horarioAMedida($modo, $horaInicio, $horaFin, $moverDe === null);
        $p = Policia::find($pid);
        if (! $p || $p->eliminado) {
            throw new ErrorNegocio('Ese agente no existe.');
        }
        $nota = mb_substr(trim((string) $motivo), 0, 300);
        $deMas = [];
        if (AusenciaDesdeCuadrante::esAusencia($modo)) {
            $creadas = ComoUsuario::transaccion(function () use ($u, $pid, $modo, $f, $nota, $sustitutos, $forzar, $tipoPermisoId, $turno, $anio) {
                if ($modo === 'baja' && $sustitutos) {
                    return [app(BajaService::class)->registrarCubierta($u, $pid, $f, $f, $nota, $sustitutos, $forzar)];
                }
                $this->quitarHorasDeMas($u, $pid, $f);

                return app(AusenciaDesdeCuadrante::class)->poner($u, $pid, $modo, $f, $f, $nota, $tipoPermisoId, $turno, $anio)['creadas'];
            });
            $this->auditarAusencia($u, $p, $modo, $f, $f, $nota, $creadas);

            return $creadas;
        }
        if ($modo !== 'libre') {
            $nuevo = $horario ? "{$modo}@{$horario[0]}-{$horario[1]}" : $modo;
            if ($moverDe !== null) {
                $this->moverTurno($u, $p, $moverDe, $f, $modo, $nuevo, $horario, $nota, $forzar);

                return [];
            }
            if (! $this->tieneTurnoPropio($pid, $f)) {
                $this->ponerExtra($u, $p, $f, $horario ? self::turnoDeHoras($horario[0], $horario[1], $f) : $modo, $nota, $forzar);

                return [];
            }
            $jornada = $horario;
            if ($horario) {
                ['horario' => $horario, 'deMas' => $deMas] = self::separarHorasDeMas($f, $modo, $horario);
                $nuevo = $horario ? "{$modo}@{$horario[0]}-{$horario[1]}" : $modo;
            }
            if ($deMas && $this->yaTiene($pid, $f, $modo, $horario)
                && $this->horasDeMasDe($pid, $f)->map(fn ($x) => substr((string) $x->fecha, 0, 10).$x->turno)->all() === array_map(fn ($x) => $x['fecha'].$x['turno'], $deMas)) {
                throw new ErrorNegocio('Ya tiene esa jornada, con las horas de más sumadas como horas extra.');
            }
            ComoUsuario::transaccion(function () use ($u, $p, $pid, $f, $modo, $horario, $jornada, $nuevo, $nota, $deMas, $forzar) {
                $this->horasDeMas = [];
                $this->quitarHorasDeMas($u, $pid, $f);
                $datos = new AgendaAgentes([$pid], [$f]);
                TurnoExtraService::assertCabeEnCuadrante($datos->conDia($pid, $f, TurnoExtraService::asignadosEl($pid, $f)->keys()->all())->sinTutor(), $p, $f, $nuevo, $forzar);
                $this->sustituirDia($u, $p, $f, $modo, $horario, $nota);
                foreach ($deMas as $x) {
                    // Si ya tenía puestas esas mismas horas extra, son aparte: no se van con la jornada.
                    if (! TurnoExtraService::asignadosEl($pid, $x['fecha'])->has($x['turno'])) {
                        $id = app(TurnoExtraService::class)->anadirHoras($u, $pid, $x['fecha'], $x['turno'], $nota, $forzar);
                        $this->horasDeMas[] = DB::table(TurnoExtraService::TABLA)->where('id', $id)->first();
                    }
                }
                if ($this->horasDeMas) {
                    $ids = array_map(fn ($x) => (int) $x->id, $this->horasDeMas);
                    $this->state->actualizar($u, function (array &$pl) use ($pid, $f, $ids, $jornada) {
                        $pl['meta']['ajustesManuales']["{$pid}|{$f}"] += ['deMas' => $ids, 'jornada' => $jornada];
                    });
                }
            });

            return [];
        }
        $this->quitarHorasDeMas($u, $pid, $f);
        // El turno extra que tuviera asignado ese día queda libre (y no vuelve al quitar el ajuste).
        array_push($this->plazasLibres, ...app(TurnoExtraService::class)->liberarPorAjuste($u, $p, $f));
        $this->sustituirDia($u, $p, $f, $modo, $horario, $nota);

        return [];
    }

    /**
     * Las horas extra que tiene un día por haberle alargado la jornada más de 12 h: van con ella.
     *
     * @return Collection<int, object>
     */
    public function horasDeMasDe(int $pid, string $f): Collection
    {
        $ids = (array) ($this->state->meta()['ajustesManuales']["{$pid}|{$f}"]['deMas'] ?? []);

        return $ids ? DB::table(TurnoExtraService::TABLA)->whereIn('id', $ids)->where('policia_asignado_id', $pid)
            ->whereBetween('fecha', [$f, (new DateTimeImmutable($f))->modify('+1 day')->format('Y-m-d')])->orderBy('id')->get()
            ->filter(fn ($x) => TurnoExtraService::esDelCuadrante($x))->values() : collect();
    }

    /** La jornada alargada de ese día cambia o se quita: sus horas de más dejan de contar, salen del cuadrante y se avisa al agente. */
    public function quitarHorasDeMas(Policia $u, int $pid, string $f): void
    {
        if (! isset($this->state->meta()['ajustesManuales']["{$pid}|{$f}"]['deMas'])) {
            return;
        }
        foreach ($this->horasDeMasDe($pid, $f) as $x) {
            app(TurnoExtraService::class)->quitarHoras($u, (int) $x->id);
            $this->horasQuitadas += Prioridad::horasExtraLocal($x->turno);
        }
        $this->state->actualizar($u, function (array &$pl) use ($pid, $f) {
            unset($pl['meta']['ajustesManuales']["{$pid}|{$f}"]['deMas'], $pl['meta']['ajustesManuales']["{$pid}|{$f}"]['jornada']);
        });
    }

    /**
     * ¿Su turno de ese día ya es ese, con ese horario?
     *
     * @param  array{0: string, 1: string}|null  $horario
     */
    private function yaTiene(int $pid, string $f, string $modo, ?array $horario): bool
    {
        $propios = $this->diasPropios($pid, $f);
        $d = $propios->first();

        return $propios->count() === 1 && $d->tipo === 'trabajo'
            && CuadranteMensual::conHorario($d->turno, $d->hora_inicio, $d->hora_fin) === ($horario ? "{$modo}@{$horario[0]}-{$horario[1]}" : $modo);
    }

    /** Un Día o una Tarde en un día libre: horas extra, o el nuevo horario del turno extra que ya tenía a esas horas. */
    private function ponerExtra(Policia $u, Policia $p, string $f, string $turno, string $nota, bool $forzar): void
    {
        $pid = (int) $p->id;
        $te = app(TurnoExtraService::class);
        $extras = TurnoExtraService::asignadosEl($pid, $f);
        if ($extras->has($turno)) {
            throw new ErrorNegocio("Nº {$p->numero_interno} ya tiene ".CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($f).' como turno extra.');
        }
        [$ini, $fin] = Jornada::intervalo($f, $turno);
        $unico = $extras->count() === 1 ? $extras->first() : null;
        [$entra, $sale] = $unico ? Jornada::intervalo($f, (string) $unico->turno) : [$fin, $ini];
        if ($unico && $entra < $fin && $ini < $sale) {
            $te->cambiarHorarioExtra($u, $unico, $turno, $forzar);
            $id = (int) $unico->id;
        } else {
            $id = $te->anadirHoras($u, $pid, $f, $turno, $nota, $forzar);
        }
        $this->extraPuesto = DB::table(TurnoExtraService::TABLA)->where('id', $id)->first();
    }

    /**
     * Un turno suyo que pasa de un día a otro que tenía libre: no suma horas extra, porque el día de antes queda libre.
     *
     * @param  array{0: string, 1: string}|null  $horario
     */
    private function moverTurno(Policia $u, Policia $p, string $de, string $f, string $modo, string $nuevo, ?array $horario, string $nota, bool $forzar): void
    {
        $pid = (int) $p->id;
        $de = self::fecha($de, 'Elige qué día deja de trabajar.');
        if ($this->tieneTurnoPropio($pid, $f) || TurnoExtraService::asignadosEl($pid, $f)->isNotEmpty() || ! empty($this->ajuste($pid, $f)['movido'])) {
            throw new ErrorNegocio('Un turno solo se puede mover a un día libre sin horas extra. Si ese día ya se movió otro turno, quita antes ese ajuste.');
        }
        if ($ausencia = (new AgendaAgentes([$pid], [$f]))->ausencia($pid, $f)) {
            throw new ErrorNegocio("Nº {$p->numero_interno} está de {$ausencia} el ".Fechas::corta($f).'.');
        }
        $viejo = $this->turnosParaMover($pid, $f)[$de] ?? throw new ErrorNegocio('Elige qué día deja de trabajar: uno suyo, sin horas extra y a menos de 30 días.');
        $dura = fn (string $turno, string $dia) => Jornada::intervalo($dia, $turno)[1]->getTimestamp() - Jornada::intervalo($dia, $turno)[0]->getTimestamp();
        if ($dura($nuevo, $f) > $dura($viejo, $de)) {
            throw new ErrorNegocio('El turno que se mueve no puede durar más que el que deja ('.CuadranteMensual::labelTurno($viejo).' del '.Fechas::corta($de).'). Las horas de más ponlas con «Añadir horas extra».');
        }
        TurnoExtraService::assertCabeEnCuadrante((new AgendaAgentes([$pid], [$f, $de]))->conDia($pid, $de, []), $p, $f, $nuevo, $forzar);
        ComoUsuario::transaccion(function () use ($u, $p, $de, $f, $modo, $horario, $nota) {
            $this->sustituirDia($u, $p, $de, 'libre', null, trim('Turno movido al '.Fechas::corta($f).'. '.$nota), $f);
            $this->sustituirDia($u, $p, $f, $modo, $horario, trim('Turno movido del '.Fechas::corta($de).'. '.$nota), $de);
        });
    }

    /** Turno extra de una hora a otra; las 12 h de un Día o una Tarde son ese turno. */
    public static function turnoDeHoras(?string $inicio, ?string $fin, string $f): string
    {
        return match ([$inicio, $fin]) {
            ['06:00', '18:00'] => 'dia', ['18:00', '06:00'] => 'noche',
            default => TurnoExtraService::turnoDe('rango', null, $inicio, $fin, $f),
        };
    }

    /**
     * Añade horas extra a un agente, en un día libre o además de su turno.
     *
     * @return int la plaza de turno extra creada
     */
    public function anadirHoras(Policia $u, int $pid, string $f, ?string $inicio, ?string $fin, ?string $motivo, bool $forzar = false): int
    {
        $this->assertAjustar($u);
        $f = self::fecha($f, 'Fecha no válida.');

        return app(TurnoExtraService::class)->anadirHoras($u, $pid, $f, self::turnoDeHoras($inicio, $fin, $f), mb_substr(trim((string) $motivo), 0, 300), $forzar);
    }

    /**
     * Lo que pasaría al añadirle esas horas, para verlo antes de guardar.
     *
     * @return array{texto: string, problema: ?string, forzable: bool}
     */
    public function resumenHoras(Policia $p, string $f, ?string $inicio, ?string $fin): array
    {
        $pid = (int) $p->id;
        $f = self::fecha($f, 'Fecha no válida.');
        $turno = self::turnoDeHoras($inicio, $fin, $f);
        $datos = new AgendaAgentes([$pid], [$f]);
        $hace = $datos->agenda($pid, $f);
        $ausencia = $datos->ausencia($pid, $f);
        $no = match (true) {
            $ausencia !== null => ['motivo' => 'Ese día está de '.$ausencia.': primero hay que cancelar esa ausencia', 'forzable' => false],
            $datos->cuadrante($pid, $f) === null => ['motivo' => 'No tiene cuadrante ese día', 'forzable' => false],
            default => $datos->motivoNoCabe($p, $f, $turno),
        };
        $suma = Prioridad::formatoHoras(Prioridad::horasExtraLocal($turno));
        $texto = ($hace ? 'Hace '.implode(' + ', array_map([CuadranteMensual::class, 'labelTurno'], $hace)).'. ' : ($ausencia === null ? 'Ese día libra. ' : ''))
            .(! $no || $no['forzable'] ? "Con {$inicio}–{$fin} serán ".Prioridad::formatoHoras($datos->horasSeguidas($pid, $f, $turno))." h seguidas. Se suman {$suma} h extra." : '');

        return ['texto' => trim($texto), 'problema' => $no ? $no['motivo'].'.' : null, 'forzable' => $no['forzable'] ?? false];
    }

    /**
     * Cambia el turno del día por $modo, sin tocar las horas extra que tenga además, y guarda cómo estaba para «Quitar ajuste».
     *
     * @param  array{0: string, 1: string}|null  $horario
     * @param  string|null  $movido  turno que se mueve: el otro día (de dónde viene o a dónde va)
     */
    private function sustituirDia(Policia $u, Policia $p, string $f, string $modo, ?array $horario, string $nota, ?string $movido = null): void
    {
        $pid = (int) $p->id;
        $nuevas = self::filas($modo);
        $antes = null;
        ComoUsuario::run($u, function () use ($pid, $f, $nuevas, $horario, &$antes) {
            $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id')
                ?? throw new ErrorNegocio('Ese agente no tiene cuadrante en esa fecha.');
            $existentes = $this->diasPropios($pid, $f);
            $this->diasCambiados[$f] = [$this->diasCambiados[$f][0] ?? self::textoDia($existentes), ''];
            $antes = $existentes->map(fn ($d) => ['cuadranteId' => (int) $d->cuadrante_id, 'tipo' => $d->tipo, 'turno' => $d->turno,
                'horaInicio' => $d->hora_inicio ?? null, 'horaFin' => $d->hora_fin ?? null])->all();
            DB::table('app_cuadrante_dias')->whereIn('id', $existentes->pluck('id'))->delete();
            $id = $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias');
            foreach ($nuevas as [$tipo, $turno]) {
                DB::table('app_cuadrante_dias')->insert(['id' => $id++, 'cuadrante_id' => $cuad, 'fecha' => $f, 'tipo' => $tipo, 'turno' => $turno,
                    'hora_inicio' => $horario[0] ?? null, 'hora_fin' => $horario[1] ?? null, 'actualizado_en' => now()]);
            }
        });
        $this->state->actualizar($u, function (array &$pl) use ($pid, $f, $modo, $nota, $u, $antes, $horario, $movido) {
            $k = "{$pid}|{$f}";
            $previo = $pl['meta']['ajustesManuales'][$k] ?? null;
            $pl['meta']['ajustesManuales'][$k] = ['modo' => $modo, 'motivo' => $nota, 'at' => date(DATE_ATOM), 'actorId' => (int) $u->id,
                'antes' => $previo['antes'] ?? $antes] + ($horario ? ['horaInicio' => $horario[0], 'horaFin' => $horario[1]] : [])
                + (($movido ??= $previo['movido'] ?? null) ? ['movido' => $movido] : []);
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $this->diasCambiados[$f][1] = self::textoDia($this->diasPropios($pid, $f));
        $label = self::MODOS[$modo][0].($horario ? " {$horario[0]}–{$horario[1]}" : '');
        $this->auditar($u, "ajuste_{$modo}", $pid, (string) $p->numero_interno, "{$label} · {$p->numero_interno} · {$f}",
            "Tipo de cambio: {$label}".($horario ? ' (horario a medida)' : '').". Agente {$p->numero_interno}, día {$f}. ".($nota !== '' ? "Motivo: {$nota}" : 'Sin motivo.'));
        // Un AP, vacaciones, compensación o baja aprobada de ese día deja de cubrirlo.
        if (app(AusenciaDesdeCuadrante::class)->liberarDia($u, $pid, $f, ahora: $this->diasCambiados[$f][1])) {
            unset($this->diasCambiados[$f]);
            $this->avisado = true;
        }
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
     * si antes había una ausencia, su solicitud ya no está aprobada y vuelve el turno de trabajo. Las horas extra que
     * tenía por alargar la jornada se van con ella; las que se pusieron aparte se quedan. Un turno que se movió vuelve entero: los dos días.
     */
    public function quitarAjuste(Policia $u, int $pid, string $f): void
    {
        $this->assertAjustar($u);
        $f = self::fecha($f, 'Fecha no válida.');
        $aj = $this->state->meta()['ajustesManuales']["{$pid}|{$f}"] ?? throw new ErrorNegocio('Ese día no tiene un ajuste manual.');
        if (! $this->ajuste($pid, $f)) {
            throw new ErrorNegocio('Ese día ha cambiado después del ajuste manual: ya no se puede quitar. Pon a mano lo que haga.');
        }
        $dias = [$f];
        if ($otro = $aj['movido'] ?? null) {
            if (($this->ajuste($pid, $otro)['movido'] ?? null) !== $f) {
                throw new ErrorNegocio('Ese turno se movió con el '.Fechas::corta($otro).', que ha cambiado después. Pon a mano lo que haga cada día.');
            }
            $dias[] = $otro;
        }
        $this->horasQuitadas = 0.0;
        $this->diasCambiados = [];
        ComoUsuario::transaccion(function () use ($u, $pid, $dias) {
            foreach ($dias as $dia) {
                $antes = self::textoDia($this->diasPropios($pid, $dia));
                $avisado = app(AusenciaDesdeCuadrante::class)->liberarDia($u, $pid, $dia);
                $this->restaurarDia($u, $pid, $dia);
                if (! $avisado) {
                    $this->diasCambiados[$dia] = [$antes, self::textoDia($this->diasPropios($pid, $dia))];
                }
            }
        });
        $this->avisarDiasCambiados($u, $pid);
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
        $this->quitarHorasDeMas($u, $pid, $f);
        ComoUsuario::run($u, function () use ($pid, $f, $aj) {
            $existentes = $this->diasPropios($pid, $f);
            $extras = TurnoExtraService::asignadosEl($pid, $f)->keys()->all();
            $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id');
            if (! $cuad && $aj['antes']) {
                throw new ErrorNegocio('No hay cuadrante que cubra esa fecha.');
            }
            $soloExtras = (new AgendaAgentes([$pid], [$f]))->conDia($pid, $f, $extras)->sinTutor();
            DB::table('app_cuadrante_dias')->whereIn('id', $existentes->pluck('id'))->delete();
            $id = $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias');
            foreach ((array) $aj['antes'] as $r) {
                // Una ausencia que ya no tiene solicitud aprobada no vuelve al cuadrante: vuelve su turno de trabajo.
                if (AusenciaDesdeCuadrante::esAusencia((string) $r['tipo']) && ! app(AusenciaDesdeCuadrante::class)->aprobadaCubre((string) $r['tipo'], $pid, $f)) {
                    $r['tipo'] = empty($r['turno']) ? 'libre' : 'trabajo';
                }
                if ($extras && $r['tipo'] === 'libre') {
                    continue;
                }
                $suyo = $extras && ! empty($r['turno']) ? (string) CuadranteMensual::conHorario($r['turno'], $r['horaInicio'] ?? null, $r['horaFin'] ?? null) : null;
                if ($suyo !== null && ($no = $soloExtras->imposible($pid, $f, $suyo) ?? ($soloExtras->juntaDiaYTarde($pid, $f, $suyo) ? 'Serían 24 h seguidas' : null))) {
                    throw new ErrorNegocio('Su turno de antes no cabe con las horas extra que tiene ese día: '.lcfirst($no).'. Quita primero las horas extra.');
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
     * Día y Tarde se saltan los días libres: esos serían turnos extra y se ponen de uno en uno.
     *
     * @param  list<int>  $pids
     * @return array{hechos: int, solicitudes: int, errores: list<string>}
     */
    public function aplicarVarios(Policia $u, array $pids, string $desde, string $hasta, string $modo, ?string $motivo, ?string $horaInicio = null, ?string $horaFin = null, ?int $tipoPermisoId = null, ?int $anio = null, bool $forzar = false): array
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
            $this->diasCambiados = [];
            for ($d = new DateTimeImmutable($desde); $d->format('Y-m-d') <= $hasta; $d = $d->modify('+1 day')) {
                try {
                    if ($modo !== 'libre' && ! $this->tieneTurnoPropio($pid, $d->format('Y-m-d'))) {
                        throw new ErrorNegocio('libra ese día y se ha saltado. Si va a trabajar, ponlo con «Añadir horas extra».');
                    }
                    $this->ponerAjuste($u, $pid, $d->format('Y-m-d'), $modo, $motivo, $horaInicio, $horaFin, null, null, null, [], $forzar, null);
                    $hechos++;
                } catch (ErrorNegocio $e) {
                    unset($this->diasCambiados[$d->format('Y-m-d')]);
                    $errores[] = 'Nº '.$num.' · '.Fechas::corta($d->format('Y-m-d')).': '.$e->getMessage();
                }
            }
            $this->avisarDiasCambiados($u, $pid, (string) $motivo);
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
