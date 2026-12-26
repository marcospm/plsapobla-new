<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\CuadranteRepository;
use App\Support\Fechas;
use App\Support\Jornada;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Sabre\VObject\Component\VCalendar;

/**
 * «Mi cuadrante» como calendario iCal, para verlo en Google Calendar o en el iPhone (complemento «Mis calendarios»).
 * Cada agente crea su enlace privado; Google y Apple lo vuelven a leer cuando quieren (suelen tardar horas), así que se
 * genera al momento con lo que haya en el cuadrante. Sin notas, sin datos de compañeros y sin motivos de los ajustes.
 */
class CuadranteEnCalendarioService
{
    public const TABLA = 'app_cuadrante_suscripciones';

    /** Meses que lleva el calendario, contando el anterior al de hoy. */
    private const MESES = 14;

    private const AUSENCIAS = ['celda-ap', 'celda-compensacion', 'celda-baja', 'celda-vacaciones', 'celda-permiso'];

    /** El enlace del agente, o null si no lo ha creado. */
    public static function enlaceDe(int $policiaId): ?string
    {
        $token = DB::table(self::TABLA)->where('policia_id', $policiaId)->value('token');

        return $token ? route('cuadrante.calendario', $token) : null;
    }

    /** Crea el enlace; si ya tenía, se queda el mismo. */
    public static function crear(int $policiaId): void
    {
        DB::table(self::TABLA)->insertOrIgnore(['policia_id' => $policiaId, 'token' => Str::random(40), 'created_at' => now(), 'updated_at' => now()]);
    }

    public static function borrar(int $policiaId): void
    {
        DB::table(self::TABLA)->where('policia_id', $policiaId)->delete();
    }

    /** El agente del enlace, si sigue activo y el complemento y «Mi cuadrante» están encendidos. */
    public static function agenteDe(string $token): ?Policia
    {
        $agente = Policia::find(DB::table(self::TABLA)->where('token', $token)->value('policia_id'));
        $vale = $agente && ! $agente->eliminado && $agente->activo && CalendarioExternoService::activo() && app(AppState::class)->moduloVisible('miCuadrante');

        return $vale ? $agente : null;
    }

    public function ics(Policia $agente): string
    {
        $cal = new VCalendar;
        $cal->PRODID = '-//Policia Local de Sa Pobla//Mi cuadrante//ES';
        $cal->add('METHOD', 'PUBLISH');
        $cal->add('X-WR-CALNAME', 'Mi cuadrante');
        $cal->add('X-WR-TIMEZONE', (string) config('cuadrante.timezone'));
        $cal->add('REFRESH-INTERVAL', 'PT1H', ['VALUE' => 'DURATION']);
        $cal->add('X-PUBLISHED-TTL', 'PT1H');

        $utc = new DateTimeZone('UTC');
        $veces = [];
        foreach ($this->eventos((int) $agente->id) as $e) {
            $clave = $e['fecha'].'-'.Str::slug($e['titulo']);
            $veces[$clave] = ($veces[$clave] ?? 0) + 1;
            $evento = $cal->add('VEVENT', ['SUMMARY' => trim("{$e['titulo']} {$e['horas']}"), 'UID' => "{$agente->id}-{$clave}-{$veces[$clave]}@policialocalsapobla", 'DTSTAMP' => new DateTimeImmutable('now', $utc)]);
            if ($e['hasta'] !== null) {
                $evento->add('DTSTART', str_replace('-', '', $e['fecha']), ['VALUE' => 'DATE']);
                $evento->add('DTEND', (new DateTimeImmutable($e['hasta']))->modify('+1 day')->format('Ymd'), ['VALUE' => 'DATE']);
                $evento->add('TRANSP', 'TRANSPARENT');
            } else {
                $evento->add('DTSTART', $e['inicio']->setTimezone($utc));
                $evento->add('DTEND', $e['fin']->setTimezone($utc));
            }
        }

        return $cal->serialize();
    }

    /**
     * Lo que sale en «Mi cuadrante» (los libres no), más sus turnos extra en otros municipios. Los turnos van con sus
     * horas, también escritas en el título; el que acaba al día siguiente se corta a las 00:00 para que no ocupe dos días. Las ausencias, de todo el día («hasta» es su último día) y juntas si son seguidas.
     *
     * @return list<array{fecha: string, titulo: string, horas: ?string, hasta: ?string, inicio: ?DateTimeImmutable, fin: ?DateTimeImmutable}>
     */
    public function eventos(int $policiaId): array
    {
        $hoy = Fechas::hoy();
        $desde = (new DateTimeImmutable(substr($hoy, 0, 7).'-01'))->modify('-1 month')->format('Y-m-d');
        $hasta = (new DateTimeImmutable($desde))->modify('+'.self::MESES.' months -1 day')->format('Y-m-d');

        $out = [];
        $ausencia = null;
        foreach (app(CuadranteRepository::class)->vistasMensuales(substr($desde, 0, 7), self::MESES, $hoy) as $vista) {
            $celdas = collect($vista['filas'])->firstWhere('policiaId', $policiaId)['celdas'] ?? [];
            foreach ($vista['columnas'] as $col) {
                $celda = $celdas[$col['day']] ?? null;
                $texto = explode(' · Ajuste manual', (string) ($celda['title'] ?? ''))[0];
                if (in_array($celda['clase'] ?? '', self::AUSENCIAS, true)) {
                    $titulo = $celda['clase'] === 'celda-ap' ? 'AP (asuntos propios)' : explode(' (', $texto)[0];
                    if ($ausencia !== null && $out[$ausencia]['titulo'] === $titulo && (new DateTimeImmutable($out[$ausencia]['hasta']))->modify('+1 day')->format('Y-m-d') === $col['fecha']) {
                        $out[$ausencia]['hasta'] = $col['fecha'];
                    } else {
                        $ausencia = array_push($out, self::deTodoElDia($col['fecha'], $titulo)) - 1;
                    }

                    continue;
                }
                $ausencia = null;
                if (! $celda || str_contains($celda['clase'], 'celda-libre') || str_contains($celda['clase'], 'celda-vacia')) {
                    continue;
                }
                foreach (explode(' + ', $texto) as $parte) {
                    $out[] = self::turno($col['fecha'], self::titulo($parte), $parte);
                }
            }
        }

        return array_merge($out, $this->enOtrosMunicipios($policiaId, $desde, $hasta));
    }

    /** «Tarde (18:00–06:00) (servicio extraordinario)» → «Turno extra de tarde». */
    private static function titulo(string $parte): string
    {
        $extra = str_contains($parte, 'servicio extraordinario');

        return match (true) {
            str_starts_with($parte, 'Policía tutor') => 'Policía tutor',
            str_starts_with($parte, 'Día') => $extra ? 'Turno extra de día' : 'Turno de día',
            str_starts_with($parte, 'Tarde') => $extra ? 'Turno extra de tarde' : 'Turno de tarde',
            default => 'Turno extra',
        };
    }

    /** @return array{fecha: string, titulo: string, horas: ?string, hasta: ?string, inicio: ?DateTimeImmutable, fin: ?DateTimeImmutable} con las horas del texto; sin ellas, todo el día */
    private static function turno(string $fecha, string $titulo, string $texto): array
    {
        if (! preg_match_all('/\d{2}:\d{2}/', $texto, $m) || count($m[0]) < 2) {
            return self::deTodoElDia($fecha, $titulo);
        }
        [$inicio, $fin] = Jornada::intervalo($fecha, "extra@{$m[0][0]}-{$m[0][1]}");
        $medianoche = $inicio->setTime(0, 0)->modify('+1 day');

        return ['fecha' => $fecha, 'titulo' => $titulo, 'horas' => "{$m[0][0]}–{$m[0][1]}", 'hasta' => null, 'inicio' => $inicio, 'fin' => min($fin, $medianoche)];
    }

    /** @return array{fecha: string, titulo: string, horas: null, hasta: string, inicio: null, fin: null} */
    private static function deTodoElDia(string $fecha, string $titulo): array
    {
        return ['fecha' => $fecha, 'titulo' => $titulo, 'horas' => null, 'hasta' => $fecha, 'inicio' => null, 'fin' => null];
    }

    /** @return list<array{fecha: string, titulo: string, horas: ?string, hasta: ?string, inicio: ?DateTimeImmutable, fin: ?DateTimeImmutable}> */
    private function enOtrosMunicipios(int $policiaId, string $desde, string $hasta): array
    {
        $out = [];
        $turnos = DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
            ->where('i.policia_id', $policiaId)->where('i.estado', 'asignado')->where('t.fecha_inicio', '<=', $hasta)->where('t.fecha_fin', '>=', $desde)
            ->orderBy('t.fecha_inicio')->get(['t.municipio', 't.fecha_inicio', 't.fecha_fin', 't.hora_inicio', 't.hora_fin']);
        foreach ($turnos as $t) {
            $dia = substr((string) $t->fecha_inicio, 0, 10);
            $ultimo = substr((string) $t->fecha_fin, 0, 10);
            // Si pasa de medianoche, el último día es cuando acaba, no otro turno más.
            if ($ultimo > $dia && $t->hora_inicio && $t->hora_fin && $t->hora_fin <= $t->hora_inicio) {
                $ultimo = (new DateTimeImmutable($ultimo))->modify('-1 day')->format('Y-m-d');
            }
            for (; $dia <= $ultimo; $dia = (new DateTimeImmutable($dia))->modify('+1 day')->format('Y-m-d')) {
                $out[] = self::turno($dia, "Turno extra en {$t->municipio}", "{$t->hora_inicio} {$t->hora_fin}");
            }
        }

        return $out;
    }
}
