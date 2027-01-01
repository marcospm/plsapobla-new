<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Prioridad para horas extra (policiaPrioridadService.js, Art. 12): menos horas de cobertura en el año;
 * empate → mayor antigüedad (fecha más antigua); después, menor número de agente; después, quien no está en prácticas.
 */
class Prioridad
{
    public static function redondear(float $h): float
    {
        return round($h * 10) / 10;
    }

    public static function formatoHoras(float $h): string
    {
        $v = self::redondear($h);

        return floor($v) == $v ? (string) (int) $v : str_replace('.', ',', (string) $v);
    }

    private static function minutosHm(?string $hm): ?int
    {
        return preg_match('/^(\d{1,2}):(\d{2})$/', trim((string) $hm), $m) ? (int) $m[1] * 60 + (int) $m[2] : null;
    }

    public static function horasEntre(?string $ini, ?string $fin): float
    {
        $a = self::minutosHm($ini);
        $b = self::minutosHm($fin);
        if ($a === null || $b === null) {
            return 0;
        }
        $m = $b - $a;

        return self::redondear(($m <= 0 ? $m + 1440 : $m) / 60);
    }

    /** Día/noche = 12 h; rango extra@HH:MM-HH:MM = su duración. */
    public static function horasExtraLocal(?string $turno): float
    {
        if (preg_match('/^extra@(\d{2}:\d{2})-(\d{2}:\d{2})$/', (string) $turno, $m)) {
            return self::horasEntre($m[1], $m[2]) ?: 12;
        }

        return 12;
    }

    /** Horas de un turno en otro municipio: las de su horario, por cada día que se hace. */
    public static function horasMunicipal(object $t): float
    {
        return self::redondear(self::horasEntre($t->hora_inicio, $t->hora_fin) * count(self::diasMunicipal($t)));
    }

    /**
     * Días en que empieza el servicio en otro municipio. El horario es el de cada día; si pasa de medianoche, el último
     * día es solo cuando acaba la última noche: del 8 al 9 de 20:00 a 02:00 es una noche, la del 8.
     *
     * @param  object  $t  con fecha_inicio, fecha_fin, hora_inicio y hora_fin
     * @return list<string>
     */
    public static function diasMunicipal(object $t): array
    {
        $dia = substr((string) $t->fecha_inicio, 0, 10);
        $ultimo = max($dia, substr((string) ($t->fecha_fin ?: $t->fecha_inicio), 0, 10));
        $a = self::minutosHm($t->hora_inicio);
        $b = self::minutosHm($t->hora_fin);
        if ($ultimo > $dia && $a !== null && $b !== null && $b <= $a) {
            $ultimo = date('Y-m-d', strtotime("{$ultimo} -1 day"));
        }
        for ($dias = []; $dia <= $ultimo && count($dias) < 62; $dia = date('Y-m-d', strtotime("{$dia} +1 day"))) {
            $dias[] = $dia;
        }

        return $dias;
    }

    /**
     * Horas de cobertura por agente en el año.
     *
     * @return array<int, array{extra: float, mun: float, prol: float, esp: float, total: float}>
     */
    public static function stats(int $anio): array
    {
        return self::statsEntre("{$anio}-01-01", "{$anio}-12-31");
    }

    /** Igual que stats() pero para cualquier periodo (balance de servicios por mes). */
    public static function statsEntre(string $ini, string $fin): array
    {
        $out = [];
        $sumar = function (int $pid, string $k, float $h) use (&$out) {
            $out[$pid] ??= ['extra' => 0.0, 'mun' => 0.0, 'prol' => 0.0, 'esp' => 0.0, 'total' => 0.0];
            $out[$pid][$k] += $h;
        };

        foreach (DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->whereBetween('fecha', [$ini, $fin])->get(['policia_asignado_id', 'turno']) as $v) {
            $sumar((int) $v->policia_asignado_id, 'extra', self::horasExtraLocal($v->turno));
        }
        $rows = DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
            ->where('i.estado', 'asignado')->where('t.fecha_inicio', '<=', $fin)->where('t.fecha_fin', '>=', $ini)
            ->get(['i.policia_id', 't.fecha_inicio', 't.fecha_fin', 't.hora_inicio', 't.hora_fin']);
        foreach ($rows as $r) {
            // Solo los días de ese periodo: uno que pasa de un mes (o de un año) a otro suma en cada uno lo suyo.
            $dias = array_filter(self::diasMunicipal($r), fn (string $f) => $f >= $ini && $f <= $fin);
            $sumar((int) $r->policia_id, 'mun', self::horasEntre($r->hora_inicio, $r->hora_fin) * count($dias));
        }
        foreach (['app_solicitudes_prolongacion' => 'prol', 'app_solicitudes_turno_especifico' => 'esp'] as $tabla => $k) {
            // Una prolongación solo suma si quien la aprobó marcó «Cuenta para horas extra».
            $q = DB::table($tabla)->where('estado', 'aprobada')->whereBetween('fecha', [$ini, $fin])
                ->when($k === 'prol', fn ($q) => $q->where('cuenta_para_prioridad', true));
            foreach ($q->get(['solicitante_id', 'minutos']) as $s) {
                $sumar((int) $s->solicitante_id, $k, self::redondear(((int) $s->minutos) / 60));
            }
        }
        foreach ($out as &$st) {
            foreach ($st as $k => $v) {
                $st[$k] = self::redondear($v);
            }
            $st['total'] = self::redondear($st['extra'] + $st['mun'] + $st['prol'] + $st['esp']);
        }

        return $out;
    }

    /**
     * Lo que suma cada día a las horas extra de cada agente, con lo mismo que cuenta statsEntre(). Un servicio de varios días
     * en otro municipio suma en cada uno las horas de ese día. En «sinContar», las prolongaciones que no suman.
     *
     * @return array<string, array{suma: float, sinContar: float}> por «agente|fecha»
     */
    public static function porDia(string $ini, string $fin): array
    {
        $out = [];
        $sumar = function (int $pid, string $fecha, string $k, float $h) use (&$out) {
            $clave = $pid.'|'.substr($fecha, 0, 10);
            $out[$clave] ??= ['suma' => 0.0, 'sinContar' => 0.0];
            $out[$clave][$k] = self::redondear($out[$clave][$k] + $h);
        };
        foreach (DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->whereBetween('fecha', [$ini, $fin])->get(['policia_asignado_id', 'fecha', 'turno']) as $v) {
            $sumar((int) $v->policia_asignado_id, (string) $v->fecha, 'suma', self::horasExtraLocal($v->turno));
        }
        foreach (DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
            ->where('i.estado', 'asignado')->where('t.fecha_inicio', '<=', $fin)->where('t.fecha_fin', '>=', $ini)
            ->get(['i.policia_id', 't.fecha_inicio', 't.fecha_fin', 't.hora_inicio', 't.hora_fin']) as $t) {
            foreach (self::diasMunicipal($t) as $f) {
                if ($f >= $ini && $f <= $fin) {
                    $sumar((int) $t->policia_id, $f, 'suma', self::horasEntre($t->hora_inicio, $t->hora_fin));
                }
            }
        }
        foreach (DB::table('app_solicitudes_prolongacion')->where('estado', 'aprobada')->whereBetween('fecha', [$ini, $fin])->get(['solicitante_id', 'fecha', 'minutos', 'cuenta_para_prioridad']) as $s) {
            $sumar((int) $s->solicitante_id, (string) $s->fecha, $s->cuenta_para_prioridad ? 'suma' : 'sinContar', self::redondear(((int) $s->minutos) / 60));
        }
        foreach (DB::table('app_solicitudes_turno_especifico')->where('estado', 'aprobada')->whereBetween('fecha', [$ini, $fin])->get(['solicitante_id', 'fecha', 'minutos']) as $s) {
            $sumar((int) $s->solicitante_id, (string) $s->fecha, 'suma', self::redondear(((int) $s->minutos) / 60));
        }

        return $out;
    }

    /**
     * Si lo que lleva un día cuenta como horas extra, para quien gestiona el cuadrante. Un día sin servicio no dice nada.
     *
     * @param  array{suma: float, sinContar: float}|null  $dia  de porDia()
     */
    public static function textoDia(?array $dia, string $estado): ?string
    {
        $suma = $dia['suma'] ?? 0;
        $sinContar = $dia['sinContar'] ?? 0;
        if ($suma <= 0 && $sinContar <= 0 && $estado !== 'trabaja') {
            return null;
        }

        return ($suma > 0 ? 'Suma '.self::formatoHoras($suma).' h extra.' : 'No suma horas extra.')
            .($sinContar > 0 ? ' La prolongación de '.self::formatoHoras($sinContar).' h no cuenta.' : '');
    }

    public static function vacio(): array
    {
        return ['extra' => 0.0, 'mun' => 0.0, 'prol' => 0.0, 'esp' => 0.0, 'total' => 0.0];
    }

    private static function fechaAnt(object $p): ?string
    {
        return Antiguedad::fecha($p);
    }

    /** Menos horas primero; a igualdad, el más antiguo (Antiguedad::comparar). */
    public static function comparar(object $a, object $b, array $stats): int
    {
        $ta = $stats[(int) $a->id]['total'] ?? 0;
        $tb = $stats[(int) $b->id]['total'] ?? 0;
        if ($ta != $tb) {
            return $ta <=> $tb;
        }

        return Antiguedad::comparar($a, $b);
    }

    /**
     * Una lista en el orden de prioridad. Si a alguien le falta la fecha de antigüedad puede no haber un orden único (el 1 va antes que el 2 y
     * el 2 que el 3 por número, y el 3 que el 1 por fecha). Por eso se parte siempre del número de agente: los mismos agentes
     * salen siempre igual, vengan como vengan.
     *
     * @template T
     *
     * @param  iterable<T>  $lista
     * @param  callable(T): object  $policia  el agente de cada elemento
     * @return list<T>
     */
    public static function ordenar(iterable $lista, array $stats, callable $policia): array
    {
        $lista = collect($lista)->values()->all();
        $base = fn (object $p) => [Antiguedad::numero($p), (int) $p->id];
        usort($lista, fn ($a, $b) => $base($policia($a)) <=> $base($policia($b)));
        usort($lista, fn ($a, $b) => self::comparar($policia($a), $policia($b), $stats));

        return $lista;
    }

    /**
     * Por qué $este va detrás de $delante (o por qué va primero, si $delante es null).
     * Misma regla que comparar(): horas y después antigüedad.
     */
    public static function motivoFrenteA(?object $delante, object $este, array $stats, int $anio): string
    {
        $st = $stats[(int) $este->id] ?? self::vacio();
        $h = self::formatoHoras((float) ($st['total'] ?? 0));
        if (! $delante) {
            return "Va primero: {$h} h de cobertura en {$anio}, las menos entre los que se pueden asignar.";
        }
        $sd = $stats[(int) $delante->id] ?? self::vacio();
        $hd = self::formatoHoras((float) ($sd['total'] ?? 0));
        $num = $delante->numero_interno ?: $delante->id;
        if (($st['total'] ?? 0) != ($sd['total'] ?? 0)) {
            return "Detrás de Nº {$num} porque tiene más horas ({$h} h frente a {$hd} h).";
        }
        $motivo = Antiguedad::motivo($delante, $este);

        return $motivo !== null
            ? "Empata en horas con Nº {$num} ({$h} h) y va detrás {$motivo}."
            : "Empata en horas, antigüedad, número y prácticas con Nº {$num}.";
    }

    /**
     * Ranking congelado al cubrir (mismo formato JSON que la app anterior).
     *
     * @param  array<int, array{policia: object, ok: bool, motivo: ?string, estado: string}>  $participantes
     */
    public static function snapshot(int $anio, array $stats, array $participantes): array
    {
        $ranking = [];
        $asignados = [];
        foreach ($participantes as $x) {
            $p = $x['policia'];
            $st = $stats[(int) $p->id] ?? self::vacio();
            $ranking[] = [
                'policiaId' => (int) $p->id, 'numeroInterno' => $p->numero_interno, 'nombre' => $p->nombre ?: $p->username,
                'totalCoberturas' => $st['total'], 'extra' => $st['extra'], 'mun' => $st['mun'], 'prol' => $st['prol'], 'esp' => $st['esp'],
                'antiguedad' => self::fechaAnt($p), 'enPracticas' => (bool) $p->en_practicas,
                'elegible' => $x['ok'], 'motivoNoElegible' => $x['ok'] ? null : ($x['motivo'] ?: 'No elegible'), 'estado' => $x['estado'],
            ];
            if ($x['estado'] === 'asignado') {
                $asignados[] = ['policiaId' => (int) $p->id, 'numeroInterno' => $p->numero_interno, 'nombre' => $p->nombre ?: $p->username];
            }
        }
        usort($ranking, function ($a, $b) {
            if ($a['elegible'] !== $b['elegible']) {
                return $a['elegible'] ? -1 : 1;
            }
            $pa = (object) ['id' => $a['policiaId'], 'fecha_antiguedad' => $a['antiguedad'], 'en_practicas' => $a['enPracticas'], 'numero_interno' => $a['numeroInterno']];
            $pb = (object) ['id' => $b['policiaId'], 'fecha_antiguedad' => $b['antiguedad'], 'en_practicas' => $b['enPracticas'], 'numero_interno' => $b['numeroInterno']];

            return self::comparar($pa, $pb, [$a['policiaId'] => ['total' => $a['totalCoberturas']], $b['policiaId'] => ['total' => $b['totalCoberturas']]]);
        });

        return ['cerradoEn' => date(DATE_ATOM), 'anio' => $anio, 'asignados' => $asignados, 'ranking' => $ranking];
    }
}
