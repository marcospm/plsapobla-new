<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Prioridad;
use App\Support\Reglas;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Hojas de horas extra (hojaHorasExtraService.js): el agente rellena una hoja oficial por cada turno extra
 * asignado, por cada servicio especial (horas de especialidad) aprobado y por cada prolongación de jornada aprobada; al enviarla queda
 * para quien gestiona los turnos extra, que la marca como procesada. Enviada, el agente la puede corregir o cancelar el envío;
 * procesada, solo la corrige el administrador o un responsable del cuadrante.
 * Se enciende en Configuraciones → Complementos. Apagada (por defecto) se rellena en papel: la app solo lo recuerda.
 */
class HojaHorasExtraService
{
    public const TABLA = 'app_hojas_horas_extra';

    /** De qué sale cada hoja => módulo de Configuraciones que la enciende. */
    public const ORIGENES = ['local' => 'turnosExtra', 'municipal' => 'turnosExtra', 'especifico' => 'turnosEspecificos', 'prolongacion' => 'prolongacion'];

    /** Los que son una solicitud con sus horas (y no una plaza de turno extra). */
    private const DE_SOLICITUD = ['especifico', 'prolongacion'];

    /** Dónde se ve el turno de cada hoja. */
    private const ENLACES = ['local' => '/turnos-extra/local-', 'municipal' => '/turnos-extra/mun-', 'especifico' => '/turnos-especificos/', 'prolongacion' => '/prolongacion/'];

    /** Días hacia atrás que se miran al avisar de las hojas que faltan, por si algún día no se lanzó la tarea. */
    private const DIAS_AVISO = 3;

    public const DIAS = ['dilluns' => ['Lunes', 'DILLUNS', 1], 'dimarts' => ['Martes', 'DIMARTS', 2], 'dimecres' => ['Miércoles', 'DIMECRES', 3],
        'dijous' => ['Jueves', 'DIJOUS', 4], 'divendres' => ['Viernes', 'DIVENDRES', 5], 'dissabte' => ['Sábado', 'DISSABTE', 6], 'diumenge' => ['Domingo', 'DIUMENGE', 0]];

    public const TIPOS_HORAS = ['laborals' => ['Laborables', 'LABORALS'], 'festives' => ['Festivos', 'FESTIVES'], 'prolongacio' => ['Prolongación de jornada', 'PROLONGACIÓ JORNADA']];

    public const TIPOS_COMP = ['cobrament' => ['Cobro', 'COBRAMENT'], 'diesLliures' => ['Días libres', 'DIES LLIURES']];

    /** valor => [grupo, grupo PDF, etiqueta, etiqueta PDF] */
    public const OPCIONES = [
        'fest_6_25_1' => ['Festivos, sábados y domingos', 'FESTIUS, DISSABTES I DIUMENGES', 'Hasta 6 horas: 25% y un día de compensación', 'FINS A 6 HORES: 25% I UN DIA DE COMPENSACIÓ'],
        'fest_12_50_1' => ['Festivos, sábados y domingos', 'FESTIUS, DISSABTES I DIUMENGES', 'Hasta 12 horas: 50% y un día de compensación', 'FINS A 12 HORES: 50% I UN DIA DE COMPENSACIÓ'],
        'fest_25_2' => ['Festivos, sábados y domingos', 'FESTIUS, DISSABTES I DIUMENGES', '25% y dos días de compensación', '25% I DOS DIES DE COMPENSACIÓ'],
        'lab_6_25_1' => ['Laborables', 'LABORALS', 'Hasta 6 horas: 25% y un día de compensación', 'FINS A 6 HORES: 25% I UN DIA DE COMPENSACIÓ'],
        'lab_12_50_1' => ['Laborables', 'LABORALS', 'Hasta 12 horas: 50% y un día de compensación', 'FINS A 12 HORES: 50% I UN DIA DE COMPENSACIÓ'],
        'lab_2' => ['Laborables', 'LABORALS', 'Dos días de compensación', 'DOS DIES DE COMPENSACIÓ'],
        'pro_3' => ['Prolongación de jornada', 'PROLONGACIÓ DE JORNADA', 'Hasta 3 horas', 'FINS A 3 HORES'],
        'pro_mas3' => ['Prolongación de jornada', 'PROLONGACIÓ DE JORNADA', 'Más de 3 horas', 'MÉS DE 3 HORES'],
    ];

    /** Opciones de cuando las jornadas eran de 8 horas (hasta 4 y hasta 8) => la que las sustituye. */
    public const OPCIONES_DE_ANTES = ['fest_4_25_1' => 'fest_6_25_1', 'fest_8_50_1' => 'fest_12_50_1', 'lab_4_25_1' => 'lab_6_25_1', 'lab_8_50_1' => 'lab_12_50_1'];

    public function __construct(private TurnoExtraService $te, private Reglas $reglas, private Ausencias $ausencias, private AppState $state, private Avisos $avisos) {}

    /** ¿Se rellena en la app? Interruptor de Configuraciones, apagado por defecto. */
    public static function activa(): bool
    {
        return (app(AppState::class)->rules()['complementos']['hojaHorasExtra'] ?? false) === true;
    }

    /** Lo que se dice de la hoja al final de un aviso: $enLaApp si se rellena aquí; si no, que la haga en papel. */
    public static function recordatorio(string $enLaApp): string
    {
        return self::activa() ? $enLaApp : 'Recuerda rellenar la hoja de horas extra, como siempre.';
    }

    /**
     * Las opciones de la hoja. Si se rellenó con las de antes, salen con el texto que tenía al firmarla.
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function opciones(string $marcada = ''): array
    {
        if (! isset(self::OPCIONES_DE_ANTES[$marcada])) {
            return self::OPCIONES;
        }
        $out = [];
        foreach (self::OPCIONES as $k => $o) {
            $antes = array_search($k, self::OPCIONES_DE_ANTES, true);
            $out[$antes ?: $k] = $antes ? str_replace(['Hasta 6 ', 'Hasta 12 ', 'FINS A 6 ', 'FINS A 12 '], ['Hasta 4 ', 'Hasta 8 ', 'FINS A 4 ', 'FINS A 8 '], $o) : $o;
        }

        return $out;
    }

    public function puedeGestionar(Policia $u): bool
    {
        return $this->te->puedeGestionar($u);
    }

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    public static function datos(object $h): array
    {
        $d = is_string($h->datos) ? json_decode($h->datos, true) : (array) $h->datos;

        return is_array($d) ? $d : [];
    }

    public function puedeVer(object $h, Policia $u): bool
    {
        return (int) $h->policia_id === (int) $u->id || ($this->puedeGestionar($u) && in_array($h->estado, ['enviada', 'procesada'], true));
    }

    /** Enviada, la corrige el agente; procesada, solo el administrador o un responsable del cuadrante. */
    public function puedeCorregirProcesada(object $h, Policia $u): bool
    {
        return $h->estado === 'procesada' && $u->gestionaCuadrante();
    }

    public function puedeCancelarEnvio(object $h, Policia $u): bool
    {
        return $h->estado === 'enviada' && (int) $h->policia_id === (int) $u->id;
    }

    /** Turnos extra asignados del agente (Sa Pobla y otros municipios), sus servicios especiales y sus prolongaciones aprobadas. */
    public function asignaciones(int $pid): Collection
    {
        $out = collect();
        foreach (DB::table('app_vacantes')->where('policia_asignado_id', $pid)->orderByDesc('fecha')->get() as $v) {
            $out->push($this->asigLocal($v));
        }
        foreach (DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
            ->where('i.policia_id', $pid)->where('i.estado', 'asignado')->orderByDesc('t.fecha_inicio')->get(['t.*']) as $t) {
            $out->push($this->asigMun($t, $pid));
        }
        foreach ($this->especificos($pid)->orderByDesc('s.fecha')->get() as $s) {
            $out->push($this->asigEspecifico($s));
        }
        foreach ($this->prolongaciones($pid)->orderByDesc('fecha')->get() as $s) {
            $out->push(self::asigProlongacion($s));
        }

        return $out->sortByDesc('fecha')->values();
    }

    /**
     * Turnos extra terminados y servicios especiales y prolongaciones aprobados del agente sin la hoja enviada, el más antiguo
     * primero. Con la hoja apagada, ninguno: no hay nada que rellenar en la app.
     */
    public function porRellenar(Policia $u): Collection
    {
        return self::activa() ? $this->terminadosSinEnviar($u) : collect();
    }

    /** Los de porRellenar(), se rellene la hoja aquí o en papel. Van con el botón de Configuraciones de cada tipo de turno. */
    private function terminadosSinEnviar(Policia $u): Collection
    {
        $activos = array_filter(self::ORIGENES, fn (string $modulo) => $this->state->moduloVisible($modulo));
        // La cuenta «admin» no es un agente: no hace turnos.
        if ($u->esCuentaAdmin() || ! $activos) {
            return collect();
        }
        $faltan = $this->asignaciones((int) $u->id)->filter(fn (array $a) => isset($activos[$a['origen']]) && self::terminado($a));
        if ($faltan->isEmpty()) {
            return $faltan;
        }
        $hechas = DB::table(self::TABLA)->where('policia_id', $u->id)->whereIn('estado', ['enviada', 'procesada'])->get(['origen', 'referencia_id'])
            ->mapWithKeys(fn ($h) => ["{$h->origen}|{$h->referencia_id}" => true]);

        return $faltan->reject(fn (array $a) => isset($hechas["{$a['origen']}|{$a['referencia_id']}"]))->sortBy('fecha')->values();
    }

    public static function asigLocal(object $v): array
    {
        preg_match('/^extra@(\d{2}:\d{2})-(\d{2}:\d{2})$/', (string) $v->turno, $m);

        return ['origen' => 'local', 'referencia_id' => (int) $v->id, 'policia_id' => (int) $v->policia_asignado_id, 'fecha' => substr($v->fecha, 0, 10), 'fecha_fin' => substr($v->fecha, 0, 10),
            'turno' => $v->turno, 'municipio' => 'Sa Pobla', 'hora_inicio' => $m[1] ?? null, 'hora_fin' => $m[2] ?? null, 'motivo' => (string) $v->motivo];
    }

    public static function asigMun(object $t, int $pid): array
    {
        $ok = preg_match('/^\d{2}:\d{2}$/', (string) $t->hora_inicio) && preg_match('/^\d{2}:\d{2}$/', (string) $t->hora_fin);

        return ['origen' => 'municipal', 'referencia_id' => (int) $t->id, 'policia_id' => $pid, 'fecha' => substr($t->fecha_inicio, 0, 10), 'fecha_fin' => substr($t->fecha_fin, 0, 10),
            'turno' => $ok ? "extra@{$t->hora_inicio}-{$t->hora_fin}" : 'extra', 'municipio' => $t->municipio, 'hora_inicio' => $t->hora_inicio, 'hora_fin' => $t->hora_fin, 'motivo' => (string) $t->detalle];
    }

    private function especificos(int $pid): Builder
    {
        return DB::table(TurnoEspecificoService::TABLA.' as s')->leftJoin('app_especialidades as e', 'e.id', '=', 's.especialidad_id')
            ->where('s.solicitante_id', $pid)->where('s.estado', 'aprobada')->select('s.*', 'e.nombre as esp_nombre');
    }

    /** Como turno lleva el nombre de la especialidad. Los registrados antes de pedir las horas solo tienen duración. */
    public static function asigEspecifico(object $s): array
    {
        $esp = trim((string) $s->esp_nombre) ?: 'Servicio especial';
        $detalle = trim((string) $s->motivo);
        $fecha = substr($s->fecha, 0, 10);

        return ['origen' => 'especifico', 'referencia_id' => (int) $s->id, 'policia_id' => (int) $s->solicitante_id, 'fecha' => $fecha, 'fecha_fin' => $fecha,
            'turno' => mb_substr($esp, 0, 40), 'municipio' => 'Sa Pobla', 'hora_inicio' => $s->hora_inicio, 'hora_fin' => $s->hora_fin, 'motivo' => $esp.($detalle !== '' ? ": {$detalle}" : ''),
            'minutos' => (int) $s->minutos, 'reportado' => $s->origen !== 'asignacion'];
    }

    private function prolongaciones(int $pid): Builder
    {
        return DB::table(ProlongacionService::TABLA)->where('solicitante_id', $pid)->where('estado', 'aprobada');
    }

    /** Su fecha es la del día en que empieza de verdad: tras un turno de noche, el siguiente. */
    public static function asigProlongacion(object $s): array
    {
        $fecha = substr((string) ($s->dia_inicio ?? null ?: $s->fecha), 0, 10);

        return ['origen' => 'prolongacion', 'referencia_id' => (int) $s->id, 'policia_id' => (int) $s->solicitante_id, 'fecha' => $fecha, 'fecha_fin' => $fecha,
            'turno' => 'Prolongación', 'municipio' => 'Sa Pobla', 'hora_inicio' => $s->hora_inicio, 'hora_fin' => $s->hora_fin, 'motivo' => trim((string) $s->motivo),
            'minutos' => (int) $s->minutos, 'reportado' => $s->origen !== 'asignacion'];
    }

    /** Cómo se lee el turno de una asignación o de una hoja guardada: sus horas, la especialidad o el nombre del turno. */
    public static function textoTurno(array|object $a): string
    {
        $a = (array) $a;
        $horas = $a['hora_inicio'] ? $a['hora_inicio'].'–'.$a['hora_fin'] : null;
        if (in_array($a['origen'], self::DE_SOLICITUD, true)) {
            return $a['turno'].($horas ? " · {$horas}" : '');
        }

        return $horas ?? CuadranteMensual::labelTurno($a['turno']);
    }

    /** La asignación tiene que seguir existiendo y ser del agente. */
    public function asignacion(string $origen, int $ref, int $pid): ?array
    {
        if ($origen === 'local') {
            $v = DB::table('app_vacantes')->where('id', $ref)->where('policia_asignado_id', $pid)->first();

            return $v ? $this->asigLocal($v) : null;
        }
        if ($origen === 'municipal') {
            $t = DB::table('turnos_municipales')->where('id', $ref)->first();
            $mia = $t && DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $ref)->where('policia_id', $pid)->where('estado', 'asignado')->exists();

            return $mia ? $this->asigMun($t, $pid) : null;
        }
        if ($origen === 'especifico') {
            $s = $this->especificos($pid)->where('s.id', $ref)->first();

            return $s ? $this->asigEspecifico($s) : null;
        }
        if ($origen === 'prolongacion') {
            $s = $this->prolongaciones($pid)->where('id', $ref)->first();

            return $s ? self::asigProlongacion($s) : null;
        }

        return null;
    }

    /** Cuándo acaba el turno (la noche, al día siguiente). Si no tiene horas, al terminar su último día. */
    public static function fin(array $a): DateTimeImmutable
    {
        $deSolicitud = in_array($a['origen'], self::DE_SOLICITUD, true);
        if ($deSolicitud && $a['hora_inicio']) {
            return Jornada::intervalo($a['fecha'], "extra@{$a['hora_inicio']}-{$a['hora_fin']}")[1];
        }
        if ($deSolicitud) {
            // Lo que reporta el agente ya está hecho; lo que le asignan puede ser de un día que aún no ha llegado.
            $dia = new DateTimeImmutable($a['fecha'], Fechas::tz());

            return $a['reportado'] ? $dia : $dia->modify('+1 day');
        }
        if ($a['fecha_fin'] > $a['fecha'] && preg_match('/^\d{2}:\d{2}$/', (string) $a['hora_fin'])) {
            return new DateTimeImmutable("{$a['fecha_fin']} {$a['hora_fin']}", Fechas::tz());
        }
        try {
            return Jornada::intervalo($a['fecha'], (string) $a['turno'])[1];
        } catch (ErrorNegocio) {
            return (new DateTimeImmutable($a['fecha_fin'], Fechas::tz()))->modify('+1 day');
        }
    }

    /** ¿Ha acabado el turno? Entonces cuenta como hecho y, si falta la hoja, se le recuerda. */
    public static function terminado(array $a): bool
    {
        return self::fin($a) <= now();
    }

    /** Cuándo empieza el turno. Si no tiene horas, al empezar su día. */
    public static function inicio(array $a): DateTimeImmutable
    {
        if (preg_match('/^\d{2}:\d{2}$/', (string) $a['hora_inicio'])) {
            return new DateTimeImmutable("{$a['fecha']} {$a['hora_inicio']}", Fechas::tz());
        }
        $dia = new DateTimeImmutable($a['fecha'], Fechas::tz());

        return in_array($a['origen'], self::DE_SOLICITUD, true) ? $dia : (Fechas::inicioTurnoONull($a['fecha'], $a['turno']) ?? $dia);
    }

    /**
     * La hoja se puede rellenar y enviar desde la hora en que empieza el turno extra o las horas de servicios especiales que le han asignado.
     * La de una prolongación o de unas horas de servicios especiales que ha reportado él, desde que se aprueban (antes no hay asignación).
     */
    public static function rellenable(array $a): bool
    {
        return $a['origen'] === 'prolongacion' || ($a['origen'] === 'especifico' && $a['reportado']) || self::inicio($a) <= now();
    }

    public static function motivoTodaviaNo(array $a): string
    {
        return 'Podrás rellenar la hoja cuando empiece el turno: el '.self::inicio($a)->format('d/m/Y \a \l\a\s H:i').'.';
    }

    public function hojaDe(string $origen, int $ref, int $pid): ?object
    {
        return DB::table(self::TABLA)->where('origen', $origen)->where('referencia_id', $ref)->where('policia_id', $pid)->first();
    }

    private static function dias(string $ini, string $fin): array
    {
        $out = [];
        $d = new DateTimeImmutable($ini);
        $f = new DateTimeImmutable(max($ini, $fin));
        for ($i = 0; $d <= $f && $i < 62; $i++, $d = $d->modify('+1 day')) {
            $out[] = $d->format('Y-m-d');
        }

        return $out;
    }

    /** Datos propuestos a partir de la asignación (lo que el agente puede corregir). */
    public function inicial(array $a, Policia $p): array
    {
        [$any, $mes, $dia] = explode('-', $a['fecha']);
        $marcados = array_fill_keys(array_keys(self::DIAS), false);
        $festivo = false;
        foreach (self::dias($a['fecha'], $a['fecha_fin']) as $f) {
            $dow = (int) date('w', strtotime($f));
            foreach (self::DIAS as $k => [, , $n]) {
                if ($n === $dow) {
                    $marcados[$k] = true;
                }
            }
            $festivo = $festivo || $dow === 0 || $dow === 6 || $this->reglas->esDiaEspecial($f);
        }
        $n = CuadranteMensual::normalizar($a['turno']);
        $porDia = in_array($n, ['dia', 'noche'], true) ? 12.0 : Prioridad::horasEntre($a['hora_inicio'], $a['hora_fin']);
        $total = $porDia ? round($porDia * count(self::dias($a['fecha'], $a['fecha_fin'])), 2) : null;
        if (isset($a['minutos'])) {
            $total = round($a['minutos'] / 60, 2);
        }

        return [
            'any' => $any, 'mes' => $mes, 'dia' => $dia, 'nombre' => (string) $p->nombre, 'cpIntern' => (string) $p->numero_interno, 'categoria' => (string) $p->categoria,
            'dias' => $marcados, 'motivoTareas' => $a['motivo'], 'totalHores' => $total ? rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.') : '',
            'tipusHores' => $a['origen'] === 'prolongacion' ? 'prolongacio' : ($festivo ? 'festives' : 'laborals'), 'tipusCompensacio' => '',
            'opcio' => $a['origen'] === 'prolongacion' ? ($a['minutos'] > 180 ? 'pro_mas3' : 'pro_3') : '', 'signatura' => (string) $p->nombre, 'dataSignatura' => date('Y-m-d'),
        ];
    }

    /** Normaliza lo enviado por el formulario (todo opcional, con longitudes máximas). */
    public static function normalizar(array $r): array
    {
        $c = fn ($k, $max) => mb_substr(trim((string) ($r[$k] ?? '')), 0, $max);
        $dias = [];
        foreach (array_keys(self::DIAS) as $k) {
            $dias[$k] = ! empty($r['dias'][$k]);
        }
        $firma = substr((string) ($r['dataSignatura'] ?? ''), 0, 10);

        return [
            'any' => $c('any', 4), 'mes' => $c('mes', 2), 'dia' => $c('dia', 2), 'nombre' => $c('nombre', 160), 'cpIntern' => $c('cpIntern', 40), 'categoria' => $c('categoria', 80),
            'dias' => $dias, 'motivoTareas' => $c('motivoTareas', 2000), 'totalHores' => $c('totalHores', 20),
            'tipusHores' => isset(self::TIPOS_HORAS[$r['tipusHores'] ?? '']) ? $r['tipusHores'] : '',
            'tipusCompensacio' => isset(self::TIPOS_COMP[$r['tipusCompensacio'] ?? '']) ? $r['tipusCompensacio'] : '',
            'opcio' => isset(self::opciones((string) ($r['opcio'] ?? ''))[$r['opcio'] ?? '']) ? $r['opcio'] : '',
            'signatura' => $c('signatura', 160), 'dataSignatura' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $firma) ? $firma : '',
        ];
    }

    /** Guarda (borrador) o envía la hoja del agente asignado. */
    public function guardar(Policia $u, string $origen, int $ref, array $raw, bool $enviar): object
    {
        $a = $this->asignacion($origen, $ref, (int) $u->id) ?? throw new ErrorNegocio('Solo el agente asignado puede rellenar esta hoja (o la asignación ya no existe).');
        if (! self::rellenable($a)) {
            throw new ErrorNegocio(self::motivoTodaviaNo($a));
        }
        $datos = self::normalizar($raw);

        $id = ComoUsuario::run($u, function () use ($u, $a, $datos, $enviar) {
            Bloqueo::tomar("hoja|{$a['origen']}|{$a['referencia_id']}|{$u->id}");
            $h = DB::table(self::TABLA)->where('origen', $a['origen'])->where('referencia_id', $a['referencia_id'])->where('policia_id', $u->id)->lockForUpdate()->first();
            if ($h?->estado === 'procesada') {
                throw new ErrorNegocio('Esta hoja ya está procesada: solo la puede corregir el administrador o un responsable del cuadrante.');
            }
            // Una hoja ya enviada no se cambia en silencio: corregirla es volver a enviarla (y se revisa otra vez).
            if (! $enviar && $h?->estado === 'enviada') {
                throw new ErrorNegocio('Esta hoja ya está enviada. Para corregirla, usa «Guardar y reenviar».');
            }
            $fila = ['fecha' => $a['fecha'], 'fecha_fin' => $a['fecha_fin'], 'turno' => $a['turno'], 'municipio' => $a['municipio'], 'hora_inicio' => $a['hora_inicio'],
                'hora_fin' => $a['hora_fin'], 'motivo_turno' => $a['motivo'], 'datos' => json_encode($datos, JSON_UNESCAPED_UNICODE), 'actualizado_en' => now()];
            if ($enviar) {
                $fila += ['estado' => 'enviada', 'enviada_en' => now()];
            } else {
                $fila['estado'] = 'borrador';
            }
            if ($h) {
                DB::table(self::TABLA)->where('id', $h->id)->update($fila);

                return (int) $h->id;
            }
            $id = $this->ausencias->siguienteId(self::TABLA, 'hojasHorasExtra');
            DB::table(self::TABLA)->insert($fila + ['id' => $id, 'origen' => $a['origen'], 'referencia_id' => $a['referencia_id'], 'policia_id' => $u->id, 'creado_en' => now(), 'estado' => $fila['estado'] ?? 'borrador']);

            return $id;
        });

        return $this->find($id);
    }

    /** El agente retira una hoja enviada que aún no se ha procesado: vuelve a borrador, con lo que había escrito. */
    public function cancelarEnvio(Policia $u, int $id): object
    {
        ComoUsuario::run($u, function () use ($u, $id) {
            $h = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first();
            if (! $h || (int) $h->policia_id !== (int) $u->id) {
                throw new ErrorNegocio('Solo quien ha enviado la hoja puede cancelar el envío.');
            }
            if ($h->estado === 'procesada') {
                throw new ErrorNegocio('Esta hoja ya está procesada: pide el cambio al administrador o a un responsable del cuadrante.');
            }
            if (! $this->puedeCancelarEnvio($h, $u)) {
                throw new ErrorNegocio('Esta hoja no está enviada.');
            }
            DB::table(self::TABLA)->where('id', $id)->update(['estado' => 'borrador', 'enviada_en' => null, 'actualizado_en' => now()]);
        });

        return $this->find($id);
    }

    /** El administrador o un responsable del cuadrante corrige una hoja ya procesada, que sigue procesada. Queda en Auditoría. */
    public function corregirProcesada(Policia $u, int $id, array $raw): object
    {
        ComoUsuario::autorizado($u, function () use ($u, $id, $raw) {
            $h = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Hoja no encontrada.');
            if (! $u->gestionaCuadrante()) {
                throw new ErrorNegocio('Una hoja procesada solo la puede corregir el administrador o un responsable del cuadrante.');
            }
            if ($h->estado !== 'procesada') {
                throw new ErrorNegocio('Esta hoja no está procesada: la corrige el agente.');
            }
            $datos = self::normalizar($raw);
            DB::table(self::TABLA)->where('id', $id)->update(['datos' => json_encode($datos, JSON_UNESCAPED_UNICODE), 'actualizado_en' => now(),
                'compensacion' => $h->compensacion === 'gestionada' ? 'gestionada' : DiasCompensacionService::estadoAlProcesar($datos)]);
            $num = Policia::whereKey($h->policia_id)->value('numero_interno') ?: $h->policia_id;
            DB::table('app_auditoria')->insert(['accion' => 'hoja_extra_corregir', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username, 'objetivo_id' => $h->policia_id,
                'objetivo_label' => (string) $num, 'resumen' => "Hoja de horas extra corregida · {$num} · ".Fechas::corta($h->fecha),
                'detalle' => "Hoja #{$id}, ya procesada. Antes: ".json_encode(self::datos($h), JSON_UNESCAPED_UNICODE), 'canal' => 'app']);
        });

        return $this->find($id);
    }

    /**
     * Avisa (campana y móvil) a cada agente de los turnos que ya ha terminado y de los que falta la hoja (en la app o, si está
     * apagada, en papel). Una sola vez por turno.
     * Lo aprobado cuando ya estaba hecho no se repite: el aviso de la aprobación ya pide la hoja.
     *
     * @return int avisos enviados
     */
    public function avisarQueFaltan(): int
    {
        $desde = now(Fechas::tz())->subDays(self::DIAS_AVISO);
        // Un día más de margen al buscar: el turno de noche acaba al día siguiente.
        $dia = $desde->copy()->subDay()->format('Y-m-d');
        $hoy = now(Fechas::tz())->format('Y-m-d');
        $pids = DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->whereBetween('fecha', [$dia, $hoy])->pluck('policia_asignado_id')
            ->merge(DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
                ->where('i.estado', 'asignado')->whereBetween('t.fecha_fin', [$dia, $hoy])->pluck('i.policia_id'))
            ->merge(DB::table(TurnoEspecificoService::TABLA)->where('estado', 'aprobada')->whereBetween('fecha', [$dia, $hoy])->pluck('solicitante_id'))
            ->merge(DB::table(ProlongacionService::TABLA)->where('estado', 'aprobada')->whereBetween('fecha', [$dia, $hoy])->pluck('solicitante_id'))->unique();
        $agentes = Policia::query()->whereIn('id', $pids)->where('activo', true)->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->get();
        $n = 0;
        foreach ($agentes as $p) {
            foreach ($this->terminadosSinEnviar($p) as $a) {
                $fin = self::fin($a);
                if ($fin < $desde || $this->pedidaAlAprobar($a, $fin) || ! Cache::add("hoja-extra:{$a['origen']}:{$a['referencia_id']}:{$p->id}:{$a['fecha']}", true, now()->addDays(60))) {
                    continue;
                }
                [$texto, $enlace] = self::activa()
                    ? ['Tienes pendiente la hoja de horas extra del '.Fechas::corta($a['fecha']).' ('.self::textoTurno($a).($a['origen'] === 'municipal' ? ", {$a['municipio']}" : '').'). Rellénala y envíala.', "/hojas-horas-extra/{$a['origen']}/{$a['referencia_id']}"]
                    : ['Recuerda rellenar la hoja de horas extra del '.Fechas::corta($a['fecha']).', como siempre.', self::ENLACES[$a['origen']].$a['referencia_id']];
                $this->avisos->campana((int) $p->id, 'info', $texto, $enlace,
                    ['especifico' => 'turnos-especificos', 'prolongacion' => 'prolongacion'][$a['origen']] ?? 'turnos-extra');
                $n++;
            }
        }

        return $n;
    }

    /** ¿Se aprobó cuando ya había acabado? Entonces el aviso de la aprobación ya le ha pedido la hoja. */
    private function pedidaAlAprobar(array $a, DateTimeImmutable $fin): bool
    {
        $tabla = ['especifico' => TurnoEspecificoService::TABLA, 'prolongacion' => ProlongacionService::TABLA][$a['origen']] ?? null;
        $aprobada = $tabla ? DB::table($tabla)->where('id', $a['referencia_id'])->value('aprobada_en') : null;

        return $aprobada !== null && new DateTimeImmutable((string) $aprobada, new DateTimeZone((string) config('app.timezone'))) >= $fin;
    }

    public function procesar(Policia $u, int $id): object
    {
        if (! $this->puedeGestionar($u)) {
            throw new ErrorNegocio('No tienes permiso para procesar hojas de horas extra.');
        }
        $h = $this->find($id) ?? throw new ErrorNegocio('Hoja no encontrada.');
        if ($h->estado === 'procesada') {
            return $h;
        }
        if ($h->estado !== 'enviada') {
            throw new ErrorNegocio('Solo se puede procesar una hoja ya enviada.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->where('estado', 'enviada')
            ->update(['estado' => 'procesada', 'compensacion' => DiasCompensacionService::estadoAlProcesar(self::datos($h)), 'procesada_en' => now(), 'procesada_por_id' => $u->id, 'actualizado_en' => now()]))
            || throw new ErrorNegocio('La hoja cambió en otra sesión. Vuelve a abrirla.');

        return $this->find($id);
    }
}
