<?php

namespace App\Support;

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\NotificacionController;
use App\Services\FarmaciasGuardiaService;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Str;

/**
 * Reglas de Configuraciones (meta.rules) con los mismos valores por defecto que rulesService.js.
 */
class Reglas
{
    /** Estado actual, pedido en cada uso: quien guarde esta clase (un controlador reutilizado) no se queda con reglas antiguas. */
    private function state(): AppState
    {
        return app(AppState::class);
    }

    public function ap(): array
    {
        $r = (array) ($this->state()->rules()['ap'] ?? []);

        return [
            'diasApDefecto' => self::nonNegInt($r['diasApDefecto'] ?? null, 5),
            'minHorasAntelacion' => self::nonNegInt($r['minHorasAntelacion'] ?? null, 24),
            'maxHorasAntelacion' => self::nonNegInt($r['maxHorasAntelacion'] ?? null, 24 * 30),
            'minAgentesEnTurno' => self::nonNegInt($r['minAgentesEnTurno'] ?? null, 3),
        ];
    }

    /**
     * Reglas de vacaciones; con $p, aplica la cuota propia del agente (días por bloque / bloques).
     * Igual que getRules().vacaciones y getRulesForPolicia().
     */
    public function vacaciones(?object $p = null): array
    {
        $v = (array) ($this->state()->rules()['vacaciones'] ?? []);
        $dpb = self::nonNegInt($v['diasPorBloque'] ?? null, 2);
        $bloques = self::nonNegInt($v['maxBloquesAnualesDefecto'] ?? null, 5);
        $r = [
            'diasPorBloque' => $dpb,
            'maxBloquesAnualesDefecto' => $bloques,
            'maxPersonasPorGrupo' => self::nonNegInt($v['maxPersonasPorGrupo'] ?? null, 2),
            'minDotacionPorTurno' => self::nonNegInt($v['minDotacionPorTurno'] ?? null, 3),
            'diasVacacionesDefecto' => self::nonNegInt($v['diasVacacionesDefecto'] ?? null, $bloques * $dpb),
            'cuotaPropia' => false,
        ];
        if ($p) {
            $propioDpb = self::intEnRango($p->dias_por_bloque ?? null, 1, 30);
            $propioBloques = self::intEnRango($p->bloques_anuales_defecto ?? null, 1, 50);
            if ($propioDpb !== null || $propioBloques !== null) {
                $r['diasPorBloque'] = $propioDpb ?? $r['diasPorBloque'];
                $r['maxBloquesAnualesDefecto'] = $propioBloques ?? $r['maxBloquesAnualesDefecto'];
                $r['diasVacacionesDefecto'] = $r['maxBloquesAnualesDefecto'] * $r['diasPorBloque'];
                $r['cuotaPropia'] = true;
            }
        }

        return $r;
    }

    /**
     * Quién puede crear / asignar turnos extra además de admin y responsables del cuadrante, duración mínima de un rango
     * y días antes desde los que se avisa de un turno convocado sin asignar (0 = no avisar).
     *
     * @return array{creadoresIds: list<int>, asignadoresIds: list<int>, minMinutosRango: int, diasAvisoSinAsignar: int}
     */
    public function turnosExtra(): array
    {
        $r = (array) ($this->state()->rules()['turnosExtra'] ?? []);
        $ids = fn ($v) => array_values(array_unique(array_filter(array_map('intval', (array) $v), fn ($n) => $n > 0)));

        return [
            'creadoresIds' => $ids($r['creadoresIds'] ?? []),
            'asignadoresIds' => $ids($r['asignadoresIds'] ?? []),
            'minMinutosRango' => self::intEnRango($r['minMinutosRango'] ?? null, 0, 720) ?? 30,
            'diasAvisoSinAsignar' => self::intEnRango($r['diasAvisoSinAsignar'] ?? null, 0, 60) ?? 10,
        ];
    }

    /**
     * Jornada máxima seguida (Art. 1) y descanso mínimo entre jornadas, en horas. Con $momento, si cae dentro de una
     * excepción por fechas (Configuraciones → Jornada y turnos), manda el valor de la excepción.
     *
     * @return array{maxHoras: int, minHorasDescanso: int}
     */
    public function jornada(DateTimeInterface|string|null $momento = null): array
    {
        $r = (array) ($this->state()->rules()['jornada'] ?? []);
        $excepcion = $this->excepcionEn($momento);

        return [
            'maxHoras' => $excepcion['maxHoras'] ?? self::intEnRango($r['maxHoras'] ?? null, 1, 24) ?? 16,
            'minHorasDescanso' => $excepcion['minHorasDescanso'] ?? self::intEnRango($r['minHorasDescanso'] ?? null, 0, 24) ?? 11,
        ];
    }

    /**
     * Policías mínimos de servicio en Día o Noche: por debajo, el cuadrante marca el «!». Con fecha (y turno), si el
     * inicio del turno cae dentro de una excepción por fechas, manda el valor de la excepción.
     */
    public function dotacionMinima(?string $fecha = null, ?string $turno = null): int
    {
        $momento = $fecha === null ? null : ($turno !== null && $turno !== '' ? Fechas::inicioTurno(substr($fecha, 0, 10), $turno) : substr($fecha, 0, 10));

        return $this->excepcionEn($momento)['minPoliciasTurno']
            ?? self::intEnRango($this->state()->rules()['cuadrante']['minPoliciasTurno'] ?? null, 1, 50) ?? 3;
    }

    /**
     * Policías mínimos para las leyendas: la cifra fija y, si hay excepciones con otro mínimo que aún no han acabado,
     * el aviso de que esos días manda el de la excepción (p. ej. «3 (5 del 24/07 al 26/07)»).
     */
    public function textoDotacionMinima(): string
    {
        $ahora = (new DateTimeImmutable('now', Fechas::tz()))->format('Y-m-d H:i');
        $otras = array_filter($this->excepcionesJornada(), fn (array $e) => $e['minPoliciasTurno'] !== null && $e['hasta'] >= $ahora);
        $partes = array_map(fn (array $e) => $e['minPoliciasTurno'].' del '.Fechas::corta($e['desde']).' al '.Fechas::corta($e['hasta']), array_slice(array_values($otras), 0, 3));

        return $this->dotacionMinima().($partes ? ' ('.implode('; ', $partes).(count($otras) > 3 ? '…' : '').')' : '');
    }

    /** Jornada máxima más alta que puede aplicarse algún día (la fija o la de una excepción): tope de los formularios. */
    public function maxHorasPosible(): int
    {
        return max([$this->jornada()['maxHoras'], ...array_map(fn (array $e) => $e['maxHoras'] ?? 0, $this->excepcionesJornada())]);
    }

    /**
     * Excepciones por fechas de la jornada máxima, el descanso mínimo y la dotación mínima, ordenadas por inicio.
     * Las fechas van en hora local («Y-m-d H:i») y los dos extremos cuentan; un valor null deja el fijo.
     *
     * @return list<array{desde: string, hasta: string, maxHoras: ?int, minHorasDescanso: ?int, minPoliciasTurno: ?int, motivo: string}>
     */
    public function excepcionesJornada(): array
    {
        $out = [];
        foreach ((array) ($this->state()->rules()['excepcionesJornada'] ?? []) as $e) {
            if (! is_array($e)) {
                continue;
            }
            $desde = self::fechaHora($e['desde'] ?? null);
            $hasta = self::fechaHora($e['hasta'] ?? null);
            if ($desde === null || $hasta === null || $hasta < $desde) {
                continue;
            }
            $out[] = [
                'desde' => $desde,
                'hasta' => $hasta,
                'maxHoras' => self::intEnRango($e['maxHoras'] ?? null, 1, 24),
                'minHorasDescanso' => self::intEnRango($e['minHorasDescanso'] ?? null, 0, 24),
                'minPoliciasTurno' => self::intEnRango($e['minPoliciasTurno'] ?? null, 1, 50),
                'motivo' => mb_substr(trim((string) ($e['motivo'] ?? '')), 0, 120),
            ];
        }
        usort($out, fn ($a, $b) => [$a['desde'], $a['hasta']] <=> [$b['desde'], $b['hasta']]);

        return $out;
    }

    /**
     * Valores de las excepciones que cubren ese momento (si se solapan, gana la que empieza más tarde en cada cifra).
     * Una fecha sin hora cuenta como las 12:00 de ese día; sin momento no se aplica ninguna.
     *
     * @return array{maxHoras?: int, minHorasDescanso?: int, minPoliciasTurno?: int}
     */
    private function excepcionEn(DateTimeInterface|string|null $momento): array
    {
        if ($momento === null || $momento === '') {
            return [];
        }
        if ($momento instanceof DateTimeInterface) {
            $clave = DateTimeImmutable::createFromInterface($momento)->setTimezone(Fechas::tz())->format('Y-m-d H:i');
        } else {
            $clave = preg_match('/^\d{4}-\d{2}-\d{2}$/', $momento) ? $momento.' 12:00' : self::fechaHora($momento);
            if ($clave === null) {
                return [];
            }
        }
        $valores = [];
        foreach ($this->excepcionesJornada() as $e) {
            if ($clave >= $e['desde'] && $clave <= $e['hasta']) {
                foreach (['maxHoras', 'minHorasDescanso', 'minPoliciasTurno'] as $k) {
                    if ($e[$k] !== null) {
                        $valores[$k] = $e[$k];
                    }
                }
            }
        }

        return $valores;
    }

    /** «2027-01-16T08:00» o «2027-01-16 08:00(:00)» → «2027-01-16 08:00»; null si no es una fecha y hora válida. */
    public static function fechaHora(mixed $v): ?string
    {
        if (! is_string($v) || ! preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?$/', trim($v), $m)) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "{$m[1]} {$m[2]}", Fechas::tz());

        return $d && $d->format('Y-m-d H:i') === "{$m[1]} {$m[2]}" ? "{$m[1]} {$m[2]}" : null;
    }

    /**
     * Quién puede ajustar días del cuadrante a mano además del administrador.
     *
     * @return list<int>
     */
    public function ajustadoresCuadrante(): array
    {
        $ids = (array) ($this->state()->rules()['cuadrante']['ajustadoresIds'] ?? []);

        return array_values(array_unique(array_filter(array_map('intval', $ids), fn ($n) => $n > 0)));
    }

    /**
     * Avisos automáticos de cada turno: minutos antes de empezar (órdenes e instrucciones
     * previstas) y minutos antes de acabar (recordatorio del parte diario).
     *
     * @return array{minutosAntesInicio: int, minutosAntesFin: int}
     */
    public function avisosTurno(): array
    {
        $r = (array) ($this->state()->rules()['avisosTurno'] ?? []);

        return [
            'minutosAntesInicio' => self::intEnRango($r['minutosAntesInicio'] ?? null, 0, 60) ?? 10,
            'minutosAntesFin' => self::intEnRango($r['minutosAntesFin'] ?? null, 0, 60) ?? 60,
        ];
    }

    /**
     * Recordatorio de hacer el informe de fin de semana: si se envía, qué día (0 = domingo) y a qué hora. Por defecto, el domingo a las 19:30.
     *
     * @return array{enviar: bool, dia: int, hora: string}
     */
    public function recordatorioInforme(): array
    {
        $r = (array) ($this->state()->rules()['informeFinDeSemana']['recordatorio'] ?? []);

        return [
            'enviar' => ($r['enviar'] ?? true) !== false,
            'dia' => self::intEnRango($r['dia'] ?? null, 0, 6) ?? 0,
            'hora' => in_array($r['hora'] ?? null, self::horasRecordatorio(), true) ? $r['hora'] : '19:30',
        ];
    }

    /**
     * Horas que se pueden elegir: cada media hora, que es cuando se lanza la tarea en producción (app.yaml).
     *
     * @return list<string>
     */
    public static function horasRecordatorio(): array
    {
        return array_map(fn (int $i) => sprintf('%02d:%02d', intdiv($i, 2), $i % 2 * 30), range(0, 47));
    }

    /**
     * Comprueba lo elegido en el formulario del recordatorio.
     *
     * @param  array<string, mixed>  $in
     * @return array{enviar: bool, dia: int, hora: string}
     */
    public static function validarRecordatorioInforme(array $in): array
    {
        $dia = self::intEnRango($in['dia'] ?? null, 0, 6);
        if ($dia === null || ! in_array($in['hora'] ?? null, self::horasRecordatorio(), true)) {
            throw new ErrorNegocio('Recordatorio del informe de fin de semana: elige un día de la semana y una hora de la lista.');
        }

        return ['enviar' => ! empty($in['enviar']), 'dia' => $dia, 'hora' => $in['hora']];
    }

    /** Días sin pedir el código por correo al entrar: el margen de quien ya había entrado y lo que se recuerda cada dispositivo. */
    public function diasCodigoEntrar(): int
    {
        return self::intEnRango($this->state()->rules()['login']['diasCodigo'] ?? null, 1, LoginController::MAX_DIAS) ?? 30;
    }

    /** Horas sin uso tras las que se cierra la sesión. La cookie de la sesión dura más (config/session.php). */
    public function horasInactividad(): int
    {
        return self::intEnRango($this->state()->rules()['sesion']['horasInactividad'] ?? null, 1, 24) ?? 23;
    }

    public function turnoEspecifico(): array
    {
        $r = (array) ($this->state()->rules()['turnoEspecifico'] ?? []);

        return [
            'asignadoresIds' => array_values(array_filter(array_map('intval', (array) ($r['asignadoresIds'] ?? [])), fn ($n) => $n > 0)),
        ];
    }

    public function prolongacion(): array
    {
        $r = (array) ($this->state()->rules()['prolongacion'] ?? []);

        return ['maxHorasPlazoSolicitud' => self::nonNegInt($r['maxHorasPlazoSolicitud'] ?? null, 6)];
    }

    public function compensacion(): array
    {
        $r = (array) ($this->state()->rules()['compensacion'] ?? []);

        return ['minAgentesEnTurno' => self::nonNegInt($r['minAgentesEnTurno'] ?? null, 1), 'horasPorDia' => max(1, self::nonNegInt($r['horasPorDia'] ?? null, 12))];
    }

    /** Festivo oficial o evento (de alta asistencia o no) marcado en Configuraciones. */
    public function esDiaEspecial(string $fecha): bool
    {
        return $this->diasEspeciales($fecha) !== [];
    }

    /** Festivo o evento de alta asistencia: la tarde de ese día no se puede compensar. Un evento normal no limita. */
    public function esFestivoOAltaAsistencia(string $fecha): bool
    {
        foreach ($this->diasEspeciales($fecha) as $d) {
            if ($d['tipo'] === 'festivo' || $d['altaAsistencia']) {
                return true;
            }
        }

        return false;
    }

    /**
     * ¿Es un evento de alta asistencia? Los guardados antes de existir la casilla cuentan como tal, porque ya limitaban.
     *
     * @param  array<string, mixed>  $dia  fila de diasEspeciales
     */
    public static function altaAsistencia(array $dia): bool
    {
        return ($dia['tipo'] ?? '') === 'evento' && ($dia['altaAsistencia'] ?? true) === true;
    }

    /**
     * Festivos y eventos de Configuraciones que caen ese día (puede haber uno de cada).
     *
     * @return list<array{fecha: string, tipo: 'festivo'|'evento', etiqueta: string, altaAsistencia: bool}>
     */
    public function diasEspeciales(string $fecha): array
    {
        $out = [];
        foreach ((array) ($this->state()->rules()['diasEspeciales'] ?? []) as $d) {
            if (is_array($d) && substr((string) ($d['fecha'] ?? ''), 0, 10) === substr($fecha, 0, 10)) {
                $out[] = ['fecha' => substr($fecha, 0, 10), 'tipo' => ($d['tipo'] ?? '') === 'evento' ? 'evento' : 'festivo', 'etiqueta' => trim((string) ($d['etiqueta'] ?? '')),
                    'altaAsistencia' => self::altaAsistencia($d)];
            }
        }

        return $out;
    }

    /** Motivos de rechazo de fábrica (Configuraciones → Motivos de rechazo). */
    public const MOTIVOS_RECHAZO = [
        'No se cubre la dotación mínima ese día.',
        'Fuera del plazo de antelación.',
        'Ya hay demasiadas ausencias ese día.',
        'Necesidades del servicio.',
    ];

    /** Qué avisos de AEMET se notifican. */
    public const NIVELES_AEMET = ['todos' => 'Todos', 'graves' => 'Solo naranja y rojo', 'no' => 'Ninguno'];

    /** Clave de NIVELES_AEMET; por defecto, todos. */
    public function nivelesAemet(): string
    {
        $v = $this->state()->rules()['aemet']['niveles'] ?? null;

        return is_string($v) && isset(self::NIVELES_AEMET[$v]) ? $v : 'todos';
    }

    /** Municipio que sale al entrar en «Farmacias de guardia». */
    public function municipioFarmacias(): string
    {
        $m = (string) ($this->state()->rules()['farmacias']['municipio'] ?? '');

        return FarmaciasGuardiaService::municipioValido($m) ? $m : FarmaciasGuardiaService::MUNICIPIO;
    }

    /**
     * Motivos de rechazo ya escritos que se ofrecen al rechazar (se pueden editar antes de enviar).
     *
     * @return list<string>
     */
    public function motivosRechazo(): array
    {
        $guardados = $this->state()->rules()['motivosRechazo'] ?? null;
        if (! is_array($guardados)) {
            return self::MOTIVOS_RECHAZO;
        }

        return array_values(array_unique(array_filter(array_map(fn ($m) => mb_substr(trim((string) $m), 0, 200), $guardados), fn ($m) => $m !== '')));
    }

    /** «Festivo: Navidad» (o «Festivo: … y evento: …»), o null si ese día no es festivo ni evento. */
    public function etiquetaDiaEspecial(string $fecha): ?string
    {
        $partes = array_map(fn (array $d) => $d['tipo'].($d['altaAsistencia'] ? ' de alta asistencia' : '').($d['etiqueta'] !== '' ? ': '.$d['etiqueta'] : ''), $this->diasEspeciales($fecha));

        return $partes ? Str::ucfirst(implode(' y ', $partes)) : null;
    }

    /** Aviso para quien aprueba («Cae en festivo: Navidad (…).»), o null si ese día no es festivo ni evento. */
    public function avisoDiaEspecial(string $fecha): ?string
    {
        $etiqueta = $this->etiquetaDiaEspecial($fecha);

        return $etiqueta ? 'Cae en '.Str::lcfirst($etiqueta).' (Configuraciones → Festivos y eventos).' : null;
    }

    /** @return array{inicio:?string, fin:?string} */
    public function santAntoni(): array
    {
        $sa = (array) ($this->state()->rules()['santAntoni'] ?? []);
        $f = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? substr($v, 0, 10) : null;

        return ['inicio' => $f($sa['inicio'] ?? null), 'fin' => $f($sa['fin'] ?? null)];
    }

    /** Preferencias de avisos del agente (meta.notifPrefsByUser): campana y móvil. */
    public function prefsAvisos(int $policiaId): array
    {
        $p = (array) ($this->state()->meta()['notifPrefsByUser'][(string) $policiaId] ?? []);

        // Los cambios de turno de los demás iban con «cambios»: quien los quitó de la app no los vuelve a recibir.
        $app = (array) ($p['appByKey'] ?? []);
        if (isset($app['cambios'])) {
            $app += ['cambios-demas' => $app['cambios']];
        }

        return [
            'appEnabled' => ($p['appEnabled'] ?? true) !== false,
            'appByKey' => $app,
            // Al móvil, todos los tipos mientras no los desmarque (y solo si ha activado algún dispositivo), salvo los que van solo a la app.
            'movilByKey' => (array) ($p['movilByKey'] ?? []) + array_fill_keys(NotificacionController::SIN_MOVIL_DE_ENTRADA, false) + array_fill_keys(array_keys(NotificacionController::CLAVES), true),
        ];
    }

    public function nextId(string $coleccion): int
    {
        return (int) ($this->state()->payload()['nextIds'][$coleccion] ?? 1);
    }

    private static function posInt(mixed $v, int $def): int
    {
        return is_numeric($v) && (float) $v > 0 ? (int) floor((float) $v) : $def;
    }

    private static function intEnRango(mixed $v, int $min, int $max): ?int
    {
        if ($v === null || $v === '' || ! is_numeric($v)) {
            return null;
        }
        $n = (int) $v;

        return $n >= $min && $n <= $max ? $n : null;
    }

    private static function nonNegInt(mixed $v, int $def): int
    {
        if (is_numeric($v) && (float) $v >= 0) {
            return (int) floor((float) $v);
        }

        return $def;
    }
}
