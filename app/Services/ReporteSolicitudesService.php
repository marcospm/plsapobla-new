<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use App\Support\Prioridad;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Reporte «Permisos, ausencias y cambios»: AP, vacaciones, cambios de turno, compensación, bajas, permisos y prolongaciones que no cuentan para las horas extra de toda la
 * plantilla en un solo listado, filtrable por tipo, agente, estado y fechas. Como los demás reportes, devuelve
 * líneas seleccionables y un resumen por agente. Solo lo ven el administrador y los responsables del
 * cuadrante (las bajas son datos delicados).
 */
class ReporteSolicitudesService
{
    /** @var array<string, array{0: string, 1: string}> tipo => [etiqueta, tabla] */
    public const TIPOS = [
        'ap' => ['AP', 'app_solicitudes_ap'],
        'vacaciones' => ['Vacaciones', 'app_solicitudes_vacaciones'],
        'cambios' => ['Cambio de turno', 'app_solicitudes_cambio'],
        'compensacion' => ['Compensación', 'app_solicitudes_compensacion'],
        'bajas' => ['Baja', 'app_solicitudes_baja'],
        'permisos' => ['Permiso', 'app_solicitudes_permiso'],
        'prolongaciones' => ['Prolongación que no cuenta para horas extra', ProlongacionService::TABLA],
    ];

    /** @var array<string, string> Estados del filtro: los «pendiente…» de cada tipo cuentan como «pendiente». */
    public const ESTADOS = [
        'pendiente' => 'Pendiente',
        'aprobada' => 'Aprobada',
        'rechazada' => 'Rechazada',
        'cancelada' => 'Cancelada',
    ];

    public const TITULO = 'Permisos, ausencias y cambios';

    public const DESCRIPCION = 'AP, vacaciones, cambios de turno, compensación, bajas, permisos y prolongaciones que no cuentan para las horas extra. Filtra por agente, estado y fechas.';

    public static function puedeVer(Policia $user): bool
    {
        return $user->gestionaCuadrante();
    }

    /**
     * Líneas que cumplen los filtros, de la más reciente a la más antigua. «anio»: de qué año son los días que gastan los
     * AP y las vacaciones (los demás tipos no lo llevan).
     *
     * @param  list<string>  $tipos
     * @param  list<int>|null  $tiposPermiso  de los permisos, solo estos tipos (null = todos)
     * @return list<array{id: string, tipo: string, tipoLabel: string, fecha: string, orden: string, anio: ?int, detalle: string, estado: string, estadoLabel: string, dias: ?int, agentes: list<int>}>
     */
    public function lineas(array $tipos, ?int $agente, ?string $estado, ?string $desde, ?string $hasta, ?array $tiposPermiso = null): array
    {
        if ($desde && $hasta && $hasta < $desde) {
            return [];
        }
        $nums = Policia::pluck('numero_interno', 'id');
        $out = [];
        foreach (array_intersect(array_keys(self::TIPOS), $tipos) as $tipo) {
            $q = DB::table(self::TIPOS[$tipo][1])->orderByDesc('id');
            if ($estado) {
                $estado === 'pendiente' ? $q->where('estado', 'like', 'pendiente%') : $q->where('estado', $estado);
            }
            if ($tipo === 'permisos' && $tiposPermiso !== null) {
                $q->whereIn('tipo_permiso_id', $tiposPermiso);
            }
            $lineas = match ($tipo) {
                'ap', 'compensacion' => $this->deUnDia($q, $tipo, $agente, $desde, $hasta),
                'vacaciones', 'bajas', 'permisos' => $this->dePeriodo($q, $tipo, $agente, $desde, $hasta),
                'cambios' => $this->cambios($q, $agente, $desde, $hasta, $nums->all()),
                'prolongaciones' => $this->prolongaciones($q, $agente, $desde, $hasta),
            };
            array_push($out, ...$lineas);
        }
        usort($out, fn ($a, $b) => [$b['orden'], $a['tipo']] <=> [$a['orden'], $b['tipo']]);

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function deUnDia(Builder $q, string $tipo, ?int $agente, ?string $desde, ?string $hasta): array
    {
        $q->when($agente, fn ($w) => $w->where('solicitante_id', $agente))
            ->when($desde, fn ($w) => $w->where('fecha', '>=', $desde))
            ->when($hasta, fn ($w) => $w->where('fecha', '<=', $hasta));

        return $q->get()->map(fn ($s) => $this->linea($s, $tipo, substr($s->fecha, 0, 10), Fechas::corta($s->fecha),
            trim(CuadranteMensual::labelTurno($s->turno).($s->motivo ? ' · '.$s->motivo : '')), 1, [(int) $s->solicitante_id]))->all();
    }

    /**
     * Todas menos las aprobadas que cuentan para las horas extra, que salen en el reporte de horas extra. No gastan días:
     * las horas van en el detalle.
     *
     * @return list<array<string, mixed>>
     */
    private function prolongaciones(Builder $q, ?int $agente, ?string $desde, ?string $hasta): array
    {
        $q->where(fn ($w) => $w->where('estado', '<>', 'aprobada')->orWhereNull('cuenta_para_prioridad')->orWhere('cuenta_para_prioridad', false))
            ->when($agente, fn ($w) => $w->where('solicitante_id', $agente))
            ->when($desde, fn ($w) => $w->where('fecha', '>=', $desde))
            ->when($hasta, fn ($w) => $w->where('fecha', '<=', $hasta));

        return $q->get()->map(fn ($s) => $this->linea($s, 'prolongaciones', substr($s->fecha, 0, 10), Fechas::corta($s->fecha),
            implode(' · ', array_filter([Prioridad::formatoHoras(((int) $s->minutos) / 60).' h', ProlongacionService::horario($s) ?? CuadranteMensual::labelTurno($s->turno), trim((string) $s->motivo)])),
            null, [(int) $s->solicitante_id]))->all();
    }

    /**
     * Vacaciones, bajas y permisos: los días se cuentan dentro del periodo filtrado. Una baja sin fecha de fin cuenta
     * hasta «Hasta» o, si no hay, hasta hoy. De las bajas no se enseña el motivo; de los permisos, su tipo y si
     * llevan documento.
     *
     * @return list<array<string, mixed>>
     */
    private function dePeriodo(Builder $q, string $tipo, ?int $agente, ?string $desde, ?string $hasta): array
    {
        $q->when($agente, fn ($w) => $w->where('solicitante_id', $agente))
            ->when($desde, fn ($w) => $w->where(fn ($o) => $o->where('fecha_fin', '>=', $desde)->orWhereNull('fecha_fin')))
            ->when($hasta, fn ($w) => $w->where('fecha_inicio', '<=', $hasta));
        $out = [];
        $tiposPermiso = $tipo === 'permisos' ? TipoPermisoService::nombres() : [];
        foreach ($q->get() as $s) {
            $ini = substr($s->fecha_inicio, 0, 10);
            $fin = $s->fecha_fin ? substr($s->fecha_fin, 0, 10) : null;
            $a = max($ini, $desde ?: '0000-00-00');
            $b = min($fin ?? ($hasta ?: max(Fechas::hoy(), $ini)), $hasta ?: '9999-12-31');
            $dias = $b < $a ? 0 : (int) (new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->days + 1;
            $fecha = Fechas::corta($ini).($fin === null ? ' – sin fecha de fin' : ($fin !== $ini ? ' – '.Fechas::corta($fin) : ''));
            $detalle = match ($tipo) {
                'vacaciones' => 'Vacaciones',
                'permisos' => ($tiposPermiso[$s->tipo_permiso_id] ?? 'Permiso').(empty($s->documento_ruta) ? ' · sin documento' : ' · con documento'),
                default => 'Baja',
            };
            $out[] = $this->linea($s, $tipo, $ini, $fecha, $detalle, $dias, [(int) $s->solicitante_id]);
        }

        return $out;
    }

    /**
     * Un cambio sale una vez con los dos agentes. Si se filtra por agente, solo cuenta para él.
     *
     * @param  array<int, string|null>  $nums
     * @return list<array<string, mixed>>
     */
    private function cambios(Builder $q, ?int $agente, ?string $desde, ?string $hasta, array $nums): array
    {
        $q->when($agente, fn ($w) => $w->where(fn ($o) => $o->where('solicitante_id', $agente)->orWhere('destinatario_id', $agente)));
        if ($desde || $hasta) {
            $entre = fn ($w, string $col) => $w->when($desde, fn ($x) => $x->where($col, '>=', $desde))->when($hasta, fn ($x) => $x->where($col, '<=', $hasta));
            $q->where(fn ($w) => $w->where(fn ($x) => $entre($x, 'fecha_solicitante'))->orWhere(fn ($x) => $entre($x, 'fecha_destinatario')));
        }
        $num = fn ($id) => 'Nº '.($nums[(int) $id] ?? $id);
        $parte = fn ($id, $fecha, $turno) => $num($id).($fecha ? ' ('.Fechas::corta($fecha).' '.CuadranteMensual::labelTurno($turno).')' : '');

        return $q->get()->map(function ($s) use ($agente, $parte) {
            $fechas = array_filter([substr((string) $s->fecha_solicitante, 0, 10), substr((string) $s->fecha_destinatario, 0, 10)]);
            $orden = min($fechas);
            $fecha = implode(' · ', array_map(fn ($f) => Fechas::corta($f), array_values(array_unique($fechas))));
            $detalle = $parte($s->solicitante_id, $s->fecha_solicitante, $s->turno_solicitante).' ⇄ '.$parte($s->destinatario_id, $s->fecha_destinatario, $s->turno_destinatario);
            $agentes = $agente ? [$agente] : array_values(array_unique(array_filter([(int) $s->solicitante_id, (int) $s->destinatario_id])));

            return $this->linea($s, 'cambios', $orden, $fecha, $detalle, null, $agentes);
        })->all();
    }

    /**
     * @param  list<int>  $agentes
     * @return array<string, mixed>
     */
    private function linea(object $s, string $tipo, string $orden, string $fecha, string $detalle, ?int $dias, array $agentes): array
    {
        $estado = str_starts_with((string) $s->estado, 'pendiente') ? 'pendiente' : (string) $s->estado;
        $estados = $tipo === 'cambios' ? CambioTurnoService::ESTADOS : Ausencias::ESTADOS;
        $estadoLabel = ($estados[$s->estado][0] ?? ucfirst((string) $s->estado)).(in_array($s->deshecha ?? false, [true, 1, '1', 't'], true) ? ' (deshecho)' : '');

        return ['id' => $tipo.'-'.$s->id, 'tipo' => $tipo, 'tipoLabel' => self::TIPOS[$tipo][0], 'fecha' => $fecha, 'orden' => $orden,
            'anio' => match ($tipo) {
                'ap' => ApService::anioDe($s),
                'vacaciones' => VacacionesService::anioDe($s),
                default => null,
            },
            'detalle' => $detalle, 'estado' => $estado, 'estadoLabel' => $estadoLabel, 'dias' => $dias, 'agentes' => $agentes];
    }

    /**
     * Resumen por agente de las líneas elegidas: sus líneas, cuántas de cada tipo y los días (AP, vacaciones,
     * compensación, bajas y permisos). Primero quien más líneas tiene.
     *
     * @param  list<array<string, mixed>>  $lineas
     * @return array{agentes: list<array{label: string, total: int, dias: int, porTipo: array<string, int>, lineas: list<array<string, mixed>>}>, porTipo: array<string, int>, dias: int, lineas: int}
     */
    public function resumen(array $lineas): array
    {
        $pol = Policia::whereIn('id', collect($lineas)->pluck('agentes')->flatten()->unique()->all() ?: [0])->get()->keyBy('id');
        $map = [];
        $porTipo = [];
        $dias = 0;
        foreach ($lineas as $l) {
            $porTipo[$l['tipoLabel']] = ($porTipo[$l['tipoLabel']] ?? 0) + 1;
            foreach ($l['agentes'] as $pid) {
                $map[$pid] ??= ['label' => ReporteService::etiqueta($pol[$pid] ?? null, $pid), 'total' => 0, 'dias' => 0, 'porTipo' => [], 'lineas' => []];
                $map[$pid]['total']++;
                $map[$pid]['dias'] += $l['dias'] ?? 0;
                $map[$pid]['porTipo'][$l['tipoLabel']] = ($map[$pid]['porTipo'][$l['tipoLabel']] ?? 0) + 1;
                $map[$pid]['lineas'][] = $l;
                $dias += $l['dias'] ?? 0;
            }
        }
        $orden = array_flip(array_column(self::TIPOS, 0));
        $ordenar = function (array $cuentas) use ($orden): array {
            uksort($cuentas, fn ($a, $b) => $orden[$a] <=> $orden[$b]);

            return $cuentas;
        };
        $porTipo = $ordenar($porTipo);
        $agentes = array_map(fn ($a) => ['porTipo' => $ordenar($a['porTipo'])] + $a, array_values($map));
        usort($agentes, fn ($a, $b) => [$b['total'], $b['dias'], $a['label']] <=> [$a['total'], $a['dias'], $b['label']]);

        return ['agentes' => $agentes, 'porTipo' => $porTipo, 'dias' => $dias, 'lineas' => count($lineas)];
    }
}
