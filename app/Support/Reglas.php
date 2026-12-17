<?php

namespace App\Support;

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
     * Quién puede crear / asignar turnos extra además de admin y supervisor, y duración mínima de un rango.
     *
     * @return array{creadoresIds: list<int>, asignadoresIds: list<int>, minMinutosRango: int}
     */
    public function turnosExtra(): array
    {
        $r = (array) ($this->state()->rules()['turnosExtra'] ?? []);
        $ids = fn ($v) => array_values(array_unique(array_filter(array_map('intval', (array) $v), fn ($n) => $n > 0)));

        return [
            'creadoresIds' => $ids($r['creadoresIds'] ?? []),
            'asignadoresIds' => $ids($r['asignadoresIds'] ?? []),
            'minMinutosRango' => self::intEnRango($r['minMinutosRango'] ?? null, 0, 720) ?? 30,
        ];
    }

    /**
     * Jornada máxima seguida (Art. 1) y descanso mínimo entre jornadas, en horas.
     *
     * @return array{maxHoras: int, minHorasDescanso: int}
     */
    public function jornada(): array
    {
        $r = (array) ($this->state()->rules()['jornada'] ?? []);

        return [
            'maxHoras' => self::intEnRango($r['maxHoras'] ?? null, 1, 24) ?? 16,
            'minHorasDescanso' => self::intEnRango($r['minHorasDescanso'] ?? null, 0, 24) ?? 11,
        ];
    }

    /** Policías mínimos de servicio en Día o Noche: por debajo, el cuadrante marca el «!». */
    public function dotacionMinima(): int
    {
        return self::intEnRango($this->state()->rules()['cuadrante']['minPoliciasTurno'] ?? null, 1, 50) ?? 3;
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
     * Avisos automáticos de Telegram de cada turno: minutos antes de empezar (órdenes e instrucciones
     * previstas) y minutos antes de acabar (recordatorio del parte diario).
     *
     * @return array{minutosAntesInicio: int, minutosAntesFin: int}
     */
    public function avisosTurno(): array
    {
        $r = (array) ($this->state()->rules()['avisosTurno'] ?? []);

        return [
            'minutosAntesInicio' => self::intEnRango($r['minutosAntesInicio'] ?? null, 0, 720) ?? 10,
            'minutosAntesFin' => self::intEnRango($r['minutosAntesFin'] ?? null, 0, 720) ?? 60,
        ];
    }

    /** Minutos sin uso tras los que se cierra la sesión. */
    public function minutosInactividad(): int
    {
        return self::intEnRango($this->state()->rules()['sesion']['minutosInactividad'] ?? null, 1, 480) ?? 5;
    }

    public function turnoEspecifico(): array
    {
        $r = (array) ($this->state()->rules()['turnoEspecifico'] ?? []);

        return [
            'maxHorasPlazoSolicitud' => self::nonNegInt($r['maxHorasPlazoSolicitud'] ?? null, 6),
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

        return ['minAgentesEnTurno' => self::nonNegInt($r['minAgentesEnTurno'] ?? null, 1)];
    }

    /** Festivo oficial o evento de alta asistencia marcado en Configuraciones. */
    public function esDiaEspecial(string $fecha): bool
    {
        return $this->diasEspeciales($fecha) !== [];
    }

    /**
     * Festivos y eventos de Configuraciones que caen ese día (puede haber uno de cada).
     *
     * @return list<array{fecha: string, tipo: 'festivo'|'evento', etiqueta: string}>
     */
    public function diasEspeciales(string $fecha): array
    {
        $out = [];
        foreach ((array) ($this->state()->rules()['diasEspeciales'] ?? []) as $d) {
            if (is_array($d) && substr((string) ($d['fecha'] ?? ''), 0, 10) === substr($fecha, 0, 10)) {
                $out[] = ['fecha' => substr($fecha, 0, 10), 'tipo' => ($d['tipo'] ?? '') === 'evento' ? 'evento' : 'festivo', 'etiqueta' => trim((string) ($d['etiqueta'] ?? ''))];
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
        $partes = array_map(fn (array $d) => $d['tipo'].($d['etiqueta'] !== '' ? ': '.$d['etiqueta'] : ''), $this->diasEspeciales($fecha));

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

    public function telegram(): array
    {
        $tg = (array) ($this->state()->rules()['telegram'] ?? []);
        // Datos del bot: los de Configuraciones; si están vacíos, los de las variables de entorno.
        $dato = fn (string $clave, string $env) => trim((string) ($tg[$clave] ?? '')) !== '' ? trim((string) $tg[$clave]) : trim((string) config("services.telegram.{$env}"));

        return [
            'enabled' => is_bool($tg['enabled'] ?? null) ? $tg['enabled'] : true,
            'redirectAll' => ($tg['redirectAll'] ?? false) === true,
            'redirectChatId' => self::chatId($tg['redirectChatId'] ?? null),
            'notifyGrupoProlongacion' => ($tg['notifyGrupoProlongacion'] ?? false) === true,
            'botToken' => $dato('botToken', 'bot_token'),
            'botUsername' => ltrim($dato('botUsername', 'bot_username'), '@') ?: 'plsapobla_bot',
            'chatGrupo' => self::chatId($dato('chatGrupo', 'chat_id')),
            'webhookSecret' => $dato('webhookSecret', 'webhook_secret'),
        ];
    }

    /** Preferencias de avisos del agente (meta.notifPrefsByUser). */
    public function prefsAvisos(int $policiaId): array
    {
        $p = (array) ($this->state()->meta()['notifPrefsByUser'][(string) $policiaId] ?? []);

        return [
            'appEnabled' => ($p['appEnabled'] ?? true) !== false,
            'appByKey' => (array) ($p['appByKey'] ?? []),
            'telegramByKey' => (array) ($p['telegramByKey'] ?? []),
        ];
    }

    /** Copia de seguridad de chat IDs guardada en meta (la usa la app original). */
    public function chatIdRespaldo(int $policiaId): ?string
    {
        return self::chatId($this->state()->meta()['policiasTelegramChatIds'][(string) $policiaId] ?? null);
    }

    public function nextId(string $coleccion): int
    {
        return (int) ($this->state()->payload()['nextIds'][$coleccion] ?? 1);
    }

    public static function chatId(mixed $v): ?string
    {
        $s = trim((string) $v);

        return preg_match('/^(-?\d+|@[A-Za-z0-9_]{4,})$/', $s) ? $s : null;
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
