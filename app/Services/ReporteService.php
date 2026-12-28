<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use App\Support\Prioridad;
use App\Support\RelacionHorasExtra;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reportes (reportes.js + renderTurnosExtraReporte, renderProlongacionReporte, renderReporte de especiales).
 * Cada reporte devuelve "partidas" seleccionables; el resumen agrupa por agente con sus líneas y horas.
 * Partida: [id, lugar, detalle, fecha, horario, horas, dias?, agentes => [pid...], hecha? (el turno ya ha terminado)]
 * Las de horas extra llevan además clase, ini, fin y torn, para la hoja mensual (RelacionHorasExtra).
 */
class ReporteService
{
    public const TIPOS = [
        'turnos-extra' => ['Horas extra', 'Turnos extra cubiertos (Sa Pobla y otros municipios), servicios especiales (VioGén, etc.) y prolongaciones aprobadas, juntos o por separado.'],
        'policia-tutor' => ['Policía tutor', 'Horas de policía tutor. Filtra por fechas, selecciona periodos y genera el resumen.'],
    ];

    /** Lo que junta el reporte de horas extra: su filtro «Qué incluir». */
    public const CLASES_EXTRA = ['extra' => 'Turnos extra', 'especiales' => 'Servicios especiales', 'prolongaciones' => 'Prolongaciones'];

    private static function bool(mixed $v): bool
    {
        return $v === true || $v === 't' || $v === 1 || $v === '1';
    }

    public static function etiqueta(?Policia $p, int $pid): string
    {
        if (! $p) {
            return "Agente {$pid}";
        }
        $num = $p->numero_interno ?: ($p->username ?: (string) $p->id);

        return $p->nombre ? "{$num} · {$p->nombre}" : (string) $num;
    }

    /** @param  list<string>|null  $clases  en horas extra, qué incluir (claves de CLASES_EXTRA); null = todo */
    public function partidas(string $tipo, ?string $desde, ?string $hasta, ?array $clases = null): array
    {
        if ($desde && $hasta && $hasta < $desde) {
            return [];
        }

        return match ($tipo) {
            'turnos-extra' => $this->horasExtra($desde, $hasta, $clases ?? array_keys(self::CLASES_EXTRA)),
            'policia-tutor' => $this->tutor($desde, $hasta),
            default => [],
        };
    }

    /** @param  list<string>  $clases */
    private function horasExtra(?string $desde, ?string $hasta, array $clases): array
    {
        $out = [...(in_array('extra', $clases, true) ? $this->turnosExtra($desde, $hasta) : []), ...(in_array('especiales', $clases, true) ? $this->especificos($desde, $hasta) : []),
            ...(in_array('prolongaciones', $clases, true) ? $this->prolongaciones($desde, $hasta) : [])];
        usort($out, fn ($a, $b) => strcmp($b['ini'], $a['ini']));

        return $out;
    }

    private function turnosExtra(?string $desde, ?string $hasta): array
    {
        $out = [];
        $q = DB::table('app_vacantes')->when($desde, fn ($q) => $q->where('fecha', '>=', $desde))->when($hasta, fn ($q) => $q->where('fecha', '<=', $hasta))->orderByDesc('fecha')->orderBy('id');
        foreach ($q->get()->groupBy(fn ($v) => substr($v->fecha, 0, 10).'|'.$v->turno) as $k => $vs) {
            $pend = $vs->filter(fn ($v) => $v->policia_asignado_id === null && ! self::bool($v->cubierto_manual));
            $asig = $vs->pluck('policia_asignado_id')->filter()->map(fn ($x) => (int) $x)->values()->all();
            if (! $asig || ! ($pend->isEmpty() || $vs->contains(fn ($v) => self::bool($v->cubierto_manual)))) {
                continue;
            }
            [$fecha, $turno] = explode('|', $k, 2);
            $b = $vs->first();
            $motivo = TurnoExtraService::motivoVisible($b->motivo) ?: ($b->solicitud_ap_id ? 'AP' : ($b->solicitud_baja_id ? 'Baja' : ($b->solicitud_vacaciones_id ? 'Vacaciones' : '')));
            $plazas = $vs->contains(fn ($v) => self::bool($v->sin_limite_plazas)) ? null : $vs->count();
            $out[] = ['id' => 'L'.$b->id, 'lugar' => 'Sa Pobla', 'detalle' => trim('Local'.($motivo ? ' · '.$motivo : '')), 'fecha' => Fechas::corta($fecha), 'clase' => 'extra', 'ini' => $fecha, 'fin' => $fecha, 'torn' => RelacionHorasExtra::tornLocal($turno, $motivo),
                'horario' => CuadranteMensual::labelTurno($turno), 'horas' => Prioridad::horasExtraLocal($turno), 'agentes' => $asig, 'plazas' => $plazas,
                'hecha' => HojaHorasExtraService::terminado(HojaHorasExtraService::asigLocal($b))];
        }
        $ts = DB::table('turnos_municipales')->when($desde, fn ($q) => $q->where('fecha_fin', '>=', $desde))->when($hasta, fn ($q) => $q->where('fecha_inicio', '<=', $hasta))->get();
        $insc = DB::table('turnos_municipales_inscripciones')->whereIn('turno_municipal_id', $ts->pluck('id')->all() ?: [0])->where('estado', 'asignado')->get()->groupBy('turno_municipal_id');
        foreach ($ts as $t) {
            $asig = collect($insc[$t->id] ?? [])->pluck('policia_id')->map(fn ($x) => (int) $x)->unique()->values()->all();
            $cub = $t->cubierto_en || ($t->plazas !== null && count($asig) >= (int) $t->plazas);
            if (! $asig || ! $cub) {
                continue;
            }
            $d0 = substr($t->fecha_inicio, 0, 10);
            $d1 = substr((string) ($t->fecha_fin ?: $t->fecha_inicio), 0, 10);
            $out[] = ['id' => 'M'.$t->id, 'lugar' => $t->municipio ?: '—', 'detalle' => trim('Otro municipio'.($t->detalle ? ' · '.$t->detalle : '')), 'clase' => 'extra', 'ini' => $d0, 'fin' => $d1, 'torn' => mb_strtoupper($t->municipio ?: 'Altre municipi'),
                'fecha' => Fechas::corta($d0).($d1 !== $d0 ? ' – '.Fechas::corta($d1) : ''), 'horario' => ($t->hora_inicio ?: '—').'–'.($t->hora_fin ?: '—'),
                'horas' => Prioridad::horasMunicipal($t), 'agentes' => $asig, 'plazas' => $t->plazas,
                'hecha' => HojaHorasExtraService::terminado(HojaHorasExtraService::asigMun($t, 0))];
        }

        return $out;
    }

    private function prolongaciones(?string $desde, ?string $hasta): array
    {
        $q = DB::table('app_solicitudes_prolongacion')->where('estado', 'aprobada')->when($desde, fn ($q) => $q->where('fecha', '>=', $desde))->when($hasta, fn ($q) => $q->where('fecha', '<=', $hasta))->orderByDesc('fecha')->orderByDesc('id');

        // cuentaExtra: si quien la aprobó marcó «Cuenta para horas extra» (solo esas suman en la prioridad).
        return $q->get()->map(fn ($s) => ['id' => 'P'.$s->id, 'lugar' => 'Prolongación', 'detalle' => trim((string) $s->motivo),
            'fecha' => Fechas::corta($s->fecha), 'horario' => ProlongacionService::horario($s) ?? CuadranteMensual::labelTurno($s->turno), 'horas' => Prioridad::redondear(((int) $s->minutos) / 60), 'agentes' => [(int) $s->solicitante_id],
            'clase' => 'prolongaciones', 'ini' => substr($s->fecha, 0, 10), 'fin' => substr($s->fecha, 0, 10), 'torn' => 'PROLONGACIÓ', 'hecha' => HojaHorasExtraService::terminado(HojaHorasExtraService::asigProlongacion($s)),
            'cuentaExtra' => self::bool($s->cuenta_para_prioridad ?? false)])->all();
    }

    private function especificos(?string $desde, ?string $hasta): array
    {
        $q = DB::table('app_solicitudes_turno_especifico as s')->leftJoin('app_especialidades as e', 'e.id', '=', 's.especialidad_id')->where('s.estado', 'aprobada')
            ->when($desde, fn ($q) => $q->where('s.fecha', '>=', $desde))->when($hasta, fn ($q) => $q->where('s.fecha', '<=', $hasta))->orderByDesc('s.fecha')->orderByDesc('s.id')->select('s.*', 'e.nombre as esp_nombre');

        return $q->get()->map(fn ($s) => ['id' => 'E'.$s->id, 'lugar' => $s->esp_nombre ?: 'Especialidad', 'detalle' => trim((string) $s->motivo), 'clase' => 'especiales',
            'ini' => substr($s->fecha, 0, 10), 'fin' => substr($s->fecha, 0, 10), 'torn' => mb_strtoupper($s->esp_nombre ?: 'Torn especial'), 'hecha' => HojaHorasExtraService::terminado(HojaHorasExtraService::asigEspecifico($s)),
            'fecha' => Fechas::corta($s->fecha), 'horario' => ProlongacionService::horario($s) ?? Prioridad::formatoHoras(((int) $s->minutos) / 60).' h', 'horas' => Prioridad::redondear(((int) $s->minutos) / 60), 'agentes' => [(int) $s->solicitante_id]])->all();
    }

    private function tutor(?string $desde, ?string $hasta): array
    {
        $out = [];
        $q = DB::table('app_policia_tutor')->when($desde, fn ($q) => $q->where(fn ($w) => $w->where('fecha_fin', '>=', $desde)->orWhereNull('fecha_fin')))->when($hasta, fn ($q) => $q->where('fecha_inicio', '<=', $hasta))->orderByDesc('fecha_inicio');
        foreach ($q->get() as $t) {
            $a = max(substr($t->fecha_inicio, 0, 10), $desde ?: '0000-00-00');
            $fin = substr((string) ($t->fecha_fin ?: $t->fecha_inicio), 0, 10);
            $b = min($fin, $hasta ?: '9999-12-31');
            if ($b < $a) {
                continue;
            }
            $dias = (int) (new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->days + 1;
            $hd = Prioridad::horasEntre($t->hora_inicio, $t->hora_fin);
            $ini = substr($t->fecha_inicio, 0, 10);
            $out[] = ['id' => 'T'.$t->id, 'lugar' => 'Policía tutor', 'detalle' => '', 'fecha' => Fechas::corta($ini).($fin !== $ini ? ' – '.Fechas::corta($fin) : ''),
                'horario' => ($t->hora_inicio ?: '—').'–'.($t->hora_fin ?: '—'), 'dias' => $dias, 'horas' => Prioridad::redondear($dias * $hd), 'agentes' => [(int) $t->policia_id]];
        }

        return $out;
    }

    /**
     * Fechas de los botones rápidos del filtro.
     *
     * @return array<string, array{0: string, 1: string}> nombre => [desde, hasta]
     */
    public static function periodos(string $fecha): array
    {
        $hoy = new DateTimeImmutable($fecha);
        $pasado = $hoy->modify('first day of last month');

        return ['Hoy' => [$hoy->format('Y-m-d'), $hoy->format('Y-m-d')], 'Este mes' => [$hoy->format('Y-m-01'), $hoy->format('Y-m-t')],
            'Mes pasado' => [$pasado->format('Y-m-01'), $pasado->format('Y-m-t')], 'Este año' => [$hoy->format('Y-01-01'), $hoy->format('Y-12-31')]];
    }

    /** Resumen por agente de las partidas seleccionadas (orden: más horas primero). En horas extra, «hechas» son las de turnos ya terminados. */
    public function resumen(array $partidas): array
    {
        $pol = Policia::whereIn('id', collect($partidas)->pluck('agentes')->flatten()->unique()->all() ?: [0])->get()->keyBy('id');
        $map = [];
        $tot = $hechas = 0.0;
        $n = 0;
        foreach ($partidas as $it) {
            foreach ($it['agentes'] as $pid) {
                $map[$pid] ??= ['pid' => $pid, 'label' => self::etiqueta($pol[$pid] ?? null, $pid), 'total' => 0, 'horas' => 0.0, 'hechas' => 0.0, 'dias' => 0, 'lineas' => []];
                $map[$pid]['total']++;
                $map[$pid]['horas'] = Prioridad::redondear($map[$pid]['horas'] + $it['horas']);
                if ($it['hecha'] ?? true) {
                    $map[$pid]['hechas'] = Prioridad::redondear($map[$pid]['hechas'] + $it['horas']);
                    $hechas = Prioridad::redondear($hechas + $it['horas']);
                }
                $map[$pid]['dias'] += $it['dias'] ?? 0;
                $map[$pid]['lineas'][] = $it;
                $tot = Prioridad::redondear($tot + $it['horas']);
                $n++;
            }
        }
        $ag = array_values($map);
        usort($ag, fn ($a, $b) => [$b['horas'], $b['total'], $a['label']] <=> [$a['horas'], $a['total'], $b['label']]);

        return ['agentes' => $ag, 'totalHoras' => $tot, 'hechas' => $hechas, 'asignaciones' => $n, 'partidas' => count($partidas)];
    }

    /** Balance de servicios: horas por tipo y agente (en el mes, o en el año en curso). */
    public function balance(?string $mes, string $q = '', string $cat = 'all', ?int $anio = null): array
    {
        $anio ??= (int) substr(Fechas::hoy(), 0, 4);
        [$ini, $fin] = $mes ? ["{$mes}-01", date('Y-m-t', strtotime("{$mes}-01"))] : ["{$anio}-01-01", "{$anio}-12-31"];
        $stats = Prioridad::statsEntre($ini, $fin);
        $pol = Policia::where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->where('activo', true)->sinCuentaAdmin()->get()->all();
        $pol = Prioridad::ordenar($pol, $stats, fn ($p) => $p);
        $filas = [];
        foreach ($pol as $i => $p) {
            $filas[] = ['p' => $p, 's' => $stats[(int) $p->id] ?? Prioridad::vacio(), 'prioridad' => $i + 1];
        }
        if ($cat !== 'all') {
            $filas = array_values(array_filter($filas, fn ($r) => $r['p']->categoria === $cat));
        }
        if ($q !== '') {
            $filas = array_values(array_filter($filas, fn ($r) => str_contains(mb_strtolower("{$r['p']->numero_interno} {$r['p']->nombre} {$r['p']->username}"), mb_strtolower($q))));
        }

        return ['filas' => $filas, 'ini' => $ini, 'fin' => $fin];
    }
}
