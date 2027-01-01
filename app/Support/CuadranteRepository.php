<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lecturas de Supabase para la vista mensual del cuadrante.
 */
class CuadranteRepository
{
    /**
     * Datos de varios meses leídos de una vez (vistasMensuales): mientras está puesto, cada mes los toma de aquí en
     * lugar de volver a la base. Así 24 meses son unas pocas consultas, no unas 250.
     *
     * @var array{dias: array<string, list<array>>, ausencias: list<array>, caps: list<object>, payload: mixed, tutor: list<object>, asignadas: list<object>}|null
     */
    private ?array $lote = null;

    /**
     * La vista mensual de $meses meses seguidos desde $desdeMes (AAAA-MM), igual que vistaMensual() de cada uno pero
     * leyendo la base una sola vez.
     *
     * @return list<array> una vista por mes, en orden
     */
    public function vistasMensuales(string $desdeMes, int $meses, string $hoy): array
    {
        $ini = $desdeMes.'-01';
        $fin = date('Y-m-t', strtotime($ini.' +'.max(0, $meses - 1).' months'));
        $dias = [];
        foreach ($this->diasEntre($ini, $fin) as $d) {
            $dias[substr((string) $d['fecha'], 0, 7)][] = $d;
        }
        $this->lote = ['dias' => $dias, 'ausencias' => $this->ausenciasEntre($ini, $fin), 'caps' => $this->capsSinFiltrar(),
            'payload' => rescue(fn () => $this->payload(), null), 'tutor' => rescue(fn () => $this->tutorEntre($ini, $fin), []),
            'asignadas' => rescue(fn () => $this->asignadasEntre($ini, $fin), [])];
        try {
            $out = [];
            $mes = new \DateTimeImmutable($ini);
            for ($i = 0; $i < $meses; $i++, $mes = $mes->modify('+1 month')) {
                $out[] = $this->vistaMensual((int) $mes->format('Y'), (int) $mes->format('n'), $hoy);
            }

            return $out;
        } finally {
            $this->lote = null;
        }
    }

    /** $publica: consulta sin sesión (vista.html): sin nombres ni motivos, solo números y turnos. */
    public function vistaMensual(int $year, int $month, string $hoy, bool $publica = false): array
    {
        $nDays = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $mesInicio = sprintf('%04d-%02d-01', $year, $month);
        $mesFin = sprintf('%04d-%02d-%02d', $year, $month, $nDays);

        $dias = $this->lote !== null ? ($this->lote['dias'][substr($mesInicio, 0, 7)] ?? []) : $this->diasEntre($mesInicio, $mesFin);
        $ausencias = $this->ausenciasEntre($mesInicio, $mesFin);

        // Cap de Policía: subinspectores activos sin grupo (no tienen turno).
        $caps = collect($this->capsSinFiltrar())
            // Fuera la cuenta técnica "admin" (esCuentaAdminSistema en la app original).
            ->reject(fn ($r) => strtolower(trim((string) $r->username)) === 'admin' || strtolower(trim((string) $r->nombre)) === 'admin')
            ->map(fn ($r) => $publica ? ['nombre' => null, 'username' => null] + (array) $r : (array) $r)
            ->values()
            ->all();

        $vista = CuadranteMensual::build($year, $month, $hoy, $dias, $ausencias, $caps, $this->ordenMiembros());
        $vista['ultimaActualizacion'] = $dias ? max(array_column($dias, 'actualizado_en')) : null;
        $this->marcarTutorYAjustes($vista, $mesInicio, $mesFin, $publica);
        $this->marcarServiciosExtra($vista, $mesInicio, $mesFin);
        $this->marcarDotacion($vista, $dias, $ausencias, $mesInicio, $mesFin);

        return $vista;
    }

    /**
     * El cuadrante de un agente entre dos fechas, tal como lo ve en el cuadrante, con sus turnos asignados en otros municipios.
     *
     * @return list<array{fecha: string, codigo: string, clase: string, estilo: string, texto: string, municipios: list<string>}>
     */
    public function diasDelAgente(int $pid, string $desde, string $hasta, string $hoy): array
    {
        $municipios = DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
            ->where('i.policia_id', $pid)->where('i.estado', 'asignado')->where('t.fecha_inicio', '<=', $hasta)->where('t.fecha_fin', '>=', $desde)
            ->orderBy('t.fecha_inicio')->get(['t.municipio', 't.fecha_inicio', 't.fecha_fin', 't.hora_inicio', 't.hora_fin']);
        $out = [];
        for ($mes = new \DateTimeImmutable(substr($desde, 0, 7).'-01'); $mes->format('Y-m-d') <= $hasta; $mes = $mes->modify('+1 month')) {
            $vista = $this->vistaMensual((int) $mes->format('Y'), (int) $mes->format('n'), $hoy);
            $fila = collect($vista['filas'])->firstWhere('policiaId', $pid);
            foreach ($vista['columnas'] as $col) {
                $f = $col['fecha'];
                if ($f < $desde || $f > $hasta) {
                    continue;
                }
                $c = $fila['celdas'][$col['day']] ?? null;
                $out[] = ['fecha' => $f, 'codigo' => $c['codigo'] ?? '—', 'clase' => $c['clase'] ?? 'celda-vacia', 'estilo' => $c ? CuadranteMensual::estiloCombo($c) : '',
                    'texto' => explode(' · Ajuste manual', (string) ($c['title'] ?? ''))[0] ?: 'Sin cuadrante',
                    'municipios' => $municipios->filter(fn ($t) => in_array($f, Prioridad::diasMunicipal($t), true))
                        ->map(fn ($t) => "{$t->municipio} ({$t->hora_inicio}–{$t->hora_fin})")->values()->all()];
            }
        }

        return $out;
    }

    /**
     * Los de un agente desactivado, solo hasta ayer: lo que ya hizo se conserva.
     *
     * @return list<array> días del cuadrante entre dos fechas, de los agentes no eliminados
     */
    private function diasEntre(string $ini, string $fin): array
    {
        return DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->whereBetween('d.fecha', [$ini, $fin])
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->where(fn ($q) => $q->whereNull('p.activo')->orWhere('p.activo', true)->orWhere('d.fecha', '<', Fechas::hoy()))
            ->select([
                'p.id as policia_id',
                'p.numero_interno',
                'c.id as cuadrante_id',
                'c.fecha_inicio',
                'c.fecha_fin',
                DB::raw('COALESCE(c.grupo_id, p.grupo) as grupo_id'),
                'd.fecha',
                'd.tipo',
                'd.turno',
                'd.hora_inicio',
                'd.hora_fin',
                'd.actualizado_en',
                'p.activo',
            ])
            ->orderBy('d.fecha')
            ->orderBy('d.id')
            ->get()
            // Día o tarde con horario a medida: «noche@14:00-18:00» (se ve en la celda y cuenta igual en la dotación).
            ->map(fn ($r) => ['turno' => $r->tipo === 'trabajo' ? CuadranteMensual::conHorario($r->turno, $r->hora_inicio, $r->hora_fin) : $r->turno] + (array) $r)
            ->all();
    }

    /** @return list<array{policia_id:mixed, fecha_inicio:mixed, fecha_fin:mixed, tipo:string}> bajas y vacaciones aprobadas que tocan esas fechas */
    private function ausenciasEntre(string $ini, string $fin): array
    {
        if ($this->lote !== null) {
            return array_values(array_filter($this->lote['ausencias'],
                fn ($a) => substr((string) $a['fecha_inicio'], 0, 10) <= $fin && substr((string) $a['fecha_fin'], 0, 10) >= $ini));
        }
        $ausencias = [];
        foreach (['app_solicitudes_baja' => 'baja', 'app_solicitudes_vacaciones' => 'vacaciones'] as $tabla => $tipo) {
            $rows = DB::table($tabla)
                ->where('estado', 'aprobada')
                ->where('fecha_inicio', '<=', $fin)
                ->where('fecha_fin', '>=', $ini)
                ->get(['solicitante_id as policia_id', 'fecha_inicio', 'fecha_fin']);
            foreach ($rows as $r) {
                $ausencias[] = (array) $r + ['tipo' => $tipo];
            }
        }

        return $ausencias;
    }

    /** @return list<object> subinspectores activos sin grupo (sin quitar aún la cuenta «admin») */
    private function capsSinFiltrar(): array
    {
        if ($this->lote !== null) {
            return $this->lote['caps'];
        }

        return DB::table('policias')
            ->where('categoria', 'Subinspector')
            ->whereNull('grupo')
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->get(['id as policia_id', 'numero_interno', 'nombre', 'username'])
            ->all();
    }

    /**
     * payload de cuadrante_app_state (orden de los grupos, ajustes a mano…): el que ya ha leído AppState en esta
     * petición, sin volver a la base.
     */
    private function payload(): mixed
    {
        if ($this->lote !== null) {
            return $this->lote['payload'];
        }

        return app(AppState::class)->payload();
    }

    /** Última lectura de policía tutor (fechas => filas): el mes la pide dos veces (marcas y dotación). */
    private ?array $tutorLeido = null;

    /** @return list<object> policía tutor que toca esas fechas */
    private function tutorEntre(string $ini, string $fin): array
    {
        if ($this->lote !== null) {
            return array_values(array_filter($this->lote['tutor'],
                fn ($t) => substr((string) $t->fecha_inicio, 0, 10) <= $fin && substr((string) $t->fecha_fin, 0, 10) >= $ini));
        }
        if (($this->tutorLeido['clave'] ?? null) !== "{$ini}|{$fin}") {
            $this->tutorLeido = ['clave' => "{$ini}|{$fin}", 'filas' => DB::table('app_policia_tutor')->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->get()->all()];
        }

        return $this->tutorLeido['filas'];
    }

    /** @return list<object> plazas de turno extra asignadas entre esas fechas */
    private function asignadasEntre(string $ini, string $fin): array
    {
        if ($this->lote !== null) {
            return array_values(array_filter($this->lote['asignadas'],
                fn ($v) => substr((string) $v->fecha, 0, 10) >= $ini && substr((string) $v->fecha, 0, 10) <= $fin));
        }

        return DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->whereBetween('fecha', [$ini, $fin])->get(['policia_asignado_id', 'fecha', 'turno'])->all();
    }

    /** Orden de los miembros dentro de cada grupo, guardado en cuadrante_app_state.payload.meta. */
    private function ordenMiembros(): array
    {
        try {
            $payload = $this->payload();
            $data = is_string($payload) ? json_decode($payload, true) : (array) $payload;
            $grupos = $data['meta']['gruposCuadrante'] ?? $data['gruposCuadrante'] ?? [];
        } catch (Throwable) {
            return [];
        }

        $orden = [];
        foreach ((array) $grupos as $g) {
            foreach (array_values((array) ($g['miembros'] ?? [])) as $i => $mid) {
                $orden[(int) ($g['id'] ?? 0).':'.(int) $mid] = $i;
            }
        }

        return $orden;
    }

    /**
     * Policía tutor («PT» sobre turnos y libres, no sobre ausencias) y marca de los días ajustados a mano.
     * Si ese día además tiene asignado un turno extra, se ven las dos cosas («PT+T*»).
     */
    private function marcarTutorYAjustes(array &$vista, string $ini, string $fin, bool $publica = false): void
    {
        $tutor = [];
        try {
            foreach ($this->tutorEntre($ini, $fin) as $t) {
                $tutor[(int) $t->policia_id][] = $t;
            }
        } catch (Throwable $e) {
            report($e);
        }
        $extras = $tutor ? $this->extrasAsignados($ini, $fin) : [];
        $ajustes = [];
        try {
            $raw = $this->payload();
            $ajustes = (array) ((is_string($raw) ? json_decode($raw, true) : (array) $raw)['meta']['ajustesManuales'] ?? []);
        } catch (Throwable $e) {
            report($e);
        }
        $mes = substr($ini, 0, 8);
        foreach ($vista['filas'] as &$fila) {
            $pid = (int) $fila['policiaId'];
            foreach ($fila['celdas'] as $day => &$c) {
                if (! $c) {
                    continue;
                }
                $f = $mes.sprintf('%02d', $day);
                foreach ($tutor[$pid] ?? [] as $t) {
                    if ($f >= substr($t->fecha_inicio, 0, 10) && $f <= substr($t->fecha_fin, 0, 10)
                        && ! in_array($c['clase'], ['celda-ap', 'celda-compensacion', 'celda-baja', 'celda-vacaciones', 'celda-permiso'], true)) {
                        $c = ['codigo' => 'PT', 'clase' => 'celda-tutor', 'title' => "Policía tutor {$t->hora_inicio}–{$t->hora_fin}"];
                        if ($suyos = $extras["{$pid}|{$f}"] ?? []) {
                            $c = self::tutorConExtra($c, array_keys($suyos));
                        }
                    }
                }
                // AP, vacaciones, compensación, baja y permiso son solicitudes de su lista: solo su color, sin marca de ajuste.
                if (isset($ajustes["{$pid}|{$f}"]) && ! $publica && ! in_array($c['clase'] ?? '', ['celda-ap', 'celda-compensacion', 'celda-baja', 'celda-vacaciones', 'celda-permiso'], true)) {
                    $c['manual'] = true;
                    $c['ajuste'] = self::detalleAjuste((array) $ajustes["{$pid}|{$f}"]);
                    $c['title'] = ($c['title'] ?? '').' · Ajuste manual'.(! empty($ajustes["{$pid}|{$f}"]['motivo']) ? ': '.$ajustes["{$pid}|{$f}"]['motivo'] : '');
                }
            }
            unset($c);
        }
        unset($fila);
    }

    /**
     * Qué había ese día antes del primer ajuste a mano, para enseñarlo al lado de lo que hay ahora.
     *
     * @param  array<string, mixed>  $ajuste
     * @return array{antes: string, motivo: string, movido: string}
     */
    private static function detalleAjuste(array $ajuste): array
    {
        $ausencias = ['ap' => 'AP', 'baja' => 'Baja', 'vacaciones' => 'Vacaciones', 'compensacion' => 'Compensación', 'permiso' => 'Permiso'];
        $antes = collect((array) ($ajuste['antes'] ?? []))->map(function ($r) use ($ausencias) {
            $turno = empty($r['turno']) || $r['turno'] === 'libre' ? null : CuadranteMensual::labelTurno(CuadranteMensual::conHorario($r['turno'], $r['horaInicio'] ?? null, $r['horaFin'] ?? null));
            $ausencia = $ausencias[$r['tipo'] ?? ''] ?? null;

            return $ausencia !== null ? $ausencia.($turno ? " en su turno de {$turno}" : '') : ($turno ?? 'Día libre');
        })->unique()->implode(' + ');

        return ['antes' => $antes ?: 'No consta', 'motivo' => trim((string) ($ajuste['motivo'] ?? '')), 'movido' => empty($ajuste['movido']) ? '' : Fechas::conDia((string) $ajuste['movido'])];
    }

    /** @return array<string, array<string, true>> «agente|fecha» => turnos extra que tiene asignados ese día (dia o noche) */
    private function extrasAsignados(string $ini, string $fin): array
    {
        $extras = [];
        foreach (rescue(fn () => $this->asignadasEntre($ini, $fin), []) as $v) {
            $turno = CuadranteMensual::normalizar($v->turno);
            if (in_array($turno, ['dia', 'noche'], true)) {
                $extras[(int) $v->policia_asignado_id.'|'.substr((string) $v->fecha, 0, 10)][$turno] = true;
            }
        }

        return $extras;
    }

    /**
     * @param  array{codigo: string, clase: string, title: string}  $tutor  celda «PT»
     * @param  list<string>  $turnos
     * @return array{codigo: string, clase: string, title: string, partes: list<array{codigo: string, clase: string}>}
     */
    private static function tutorConExtra(array $tutor, array $turnos): array
    {
        $partes = [['codigo' => 'PT', 'clase' => 'celda-parte-tutor']];
        foreach ($turnos as $turno) {
            $partes[] = ['codigo' => CuadranteMensual::codigo($turno).'*', 'clase' => "celda-parte-{$turno}"];
            $tutor['title'] .= ' + '.CuadranteMensual::labelTurno($turno).' (servicio extraordinario)';
        }

        return ['codigo' => implode('+', array_column($partes, 'codigo')), 'clase' => 'celda-combo', 'partes' => $partes, 'title' => $tutor['title']];
    }

    /**
     * Servicio extraordinario (esServicioExtraordinario del original): el día o la noche que el agente
     * hace porque cubre una plaza de turno extra se marca «D*» / «T*».
     */
    private function marcarServiciosExtra(array &$vista, string $ini, string $fin): void
    {
        $marcas = [];
        try {
            foreach ($this->asignadasEntre($ini, $fin) as $v) {
                $t = CuadranteMensual::normalizar($v->turno);
                if (in_array($t, ['dia', 'noche'], true)) {
                    $marcas[(int) $v->policia_asignado_id][(int) substr((string) $v->fecha, 8, 2)][$t] = true;
                }
            }
        } catch (Throwable $e) {
            report($e);

            return;
        }
        if (! $marcas) {
            return;
        }
        foreach ($vista['filas'] as &$fila) {
            foreach ($marcas[(int) $fila['policiaId']] ?? [] as $day => $turnos) {
                $c = &$fila['celdas'][$day];
                if (! $c || str_ends_with((string) $c['codigo'], '*')) {
                    unset($c);

                    continue;
                }
                $turno = $c['codigo'] === 'D' ? 'dia' : ($c['codigo'] === CuadranteMensual::codigo('noche') ? 'noche' : null);
                if ($turno && isset($turnos[$turno])) {
                    $c['codigo'] .= '*';
                    $c['title'] = ($c['title'] ?? '').' (servicio extraordinario)';
                }
                unset($c);
            }
        }
        unset($fila);
    }

    /**
     * Día o Tarde con cuadrante programado y menos policías de servicio que el mínimo de Configuraciones (3 por defecto).
     * No cuentan AP, vacaciones, baja, compensación, permiso ni policía tutor (salvo en el turno extra que tenga asignado).
     */
    private function marcarDotacion(array &$vista, array $dias, array $ausencias, string $ini, string $fin): void
    {
        $tutor = [];
        try {
            foreach ($this->tutorEntre($ini, $fin) as $t) {
                $tutor[(int) $t->policia_id][] = [substr((string) $t->fecha_inicio, 0, 10), substr((string) $t->fecha_fin, 0, 10)];
            }
        } catch (Throwable) {
        }

        $overlay = [];
        foreach ($ausencias as $a) {
            $desde = substr((string) $a['fecha_inicio'], 0, 10);
            $hasta = substr((string) $a['fecha_fin'], 0, 10);
            if ($hasta < $ini || $desde > $fin) {
                continue;
            }
            $d = max($desde, $ini);
            $end = min($hasta, $fin);
            for ($guard = 0; $d <= $end && $guard < 40; $guard++) {
                $overlay[(int) $a['policia_id'].'|'.$d] = $a['tipo'];
                $d = (new \DateTimeImmutable($d))->modify('+1 day')->format('Y-m-d');
            }
        }

        $extras = $tutor ? $this->extrasAsignados($ini, $fin) : [];
        $tapadoPorTutor = function (int $pid, string $fecha, string $turno) use ($tutor, $extras): bool {
            if (isset($extras["{$pid}|{$fecha}"][$turno])) {
                return false;
            }
            foreach ($tutor[$pid] ?? [] as [$a, $b]) {
                if ($fecha >= $a && $fecha <= $b) {
                    return true;
                }
            }

            return false;
        };

        $conteo = [];
        $vistos = [];
        foreach ($dias as $dia) {
            $fecha = substr((string) $dia['fecha'], 0, 10);
            $turno = CuadranteMensual::normalizar($dia['turno'] ?? null);
            if (! in_array($turno, ['dia', 'noche'], true) || ($dia['tipo'] ?? '') === 'libre') {
                continue;
            }
            if (in_array($dia['activo'] ?? null, [false, 0, '0', 'f', 'false'], true)) {
                continue;
            }
            $pid = (int) $dia['policia_id'];
            $clave = "{$pid}|{$fecha}|{$turno}";
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $conteo[$fecha][$turno]['programado'] = ($conteo[$fecha][$turno]['programado'] ?? 0) + 1;
            $ausente = in_array($dia['tipo'] ?? '', ['ap', 'vacaciones', 'baja', 'compensacion', 'permiso'], true)
                || (isset($overlay["{$pid}|{$fecha}"]) && ! in_array($dia['tipo'] ?? '', ['ap', 'compensacion'], true));
            if (! $ausente && ($dia['tipo'] ?? '') === 'trabajo' && ! $tapadoPorTutor($pid, $fecha, $turno)) {
                $conteo[$fecha][$turno]['disponibles'] = ($conteo[$fecha][$turno]['disponibles'] ?? 0) + 1;
            } else {
                // Por qué no cuenta: es lo que habría que cubrir (para el motivo del turno extra).
                $tipo = $dia['tipo'] ?? '';
                $por = in_array($tipo, ['ap', 'vacaciones', 'baja', 'compensacion', 'permiso'], true) ? $tipo
                    : ($overlay["{$pid}|{$fecha}"] ?? ($tipo === 'trabajo' && $tapadoPorTutor($pid, $fecha, $turno) ? 'tutor' : null));
                if ($por) {
                    $conteo[$fecha][$turno]['ausentes'][] = ['policiaId' => $pid, 'tipo' => $por];
                }
            }
        }

        $reglas = app(Reglas::class);
        foreach ($vista['columnas'] as &$col) {
            $partes = [];
            $totales = [];
            foreach (['dia' => 'Día', 'noche' => 'Tarde'] as $turno => $label) {
                $info = $conteo[$col['fecha']][$turno] ?? null;
                if (! $info || ($info['programado'] ?? 0) < 1) {
                    continue;
                }
                $disponibles = $info['disponibles'] ?? 0;
                $minimo = $reglas->dotacionMinima($col['fecha'], $turno);
                $totales[$turno] = ['disponibles' => $disponibles, 'programado' => $info['programado'], 'minimo' => $minimo, 'ausentes' => $info['ausentes'] ?? []];
                if ($disponibles < $minimo) {
                    $partes[] = ['turno' => $turno, 'label' => $label, 'disponibles' => $disponibles, 'minimo' => $minimo, 'ausentes' => $info['ausentes'] ?? []];
                }
            }
            $col['dotacion'] = [
                'partes' => $partes,
                // Recuento de cada turno con cuadrante (para la fila de totales y el panel de Inicio).
                'totales' => $totales,
                'texto' => implode(' · ', array_map(fn ($p) => "{$p['label']}: {$p['disponibles']} policías (mínimo {$p['minimo']})", $partes)),
            ];
        }
        unset($col);
    }
}
