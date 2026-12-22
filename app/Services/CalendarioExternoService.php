<?php

namespace App\Services;

use App\Support\AppState;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Reader;
use Throwable;

/**
 * Complemento «Mis calendarios» de «Mi cuadrante»: el agente pega la dirección iCal de su Google Calendar (la secreta)
 * o de un calendario público de Apple (iCloud), y sus eventos salen en su calendario mensual, como notas que no se
 * editan aquí. Se guarda la dirección cifrada y una
 * copia de los eventos (de dos meses atrás a un año vista), que se renueva si tiene más de media hora al abrir «Mi
 * cuadrante» (la página sale con la copia que haya y la pide después, sin esperar) o con «Actualizar ahora». Solo los ve el propio agente.
 */
class CalendarioExternoService
{
    public const TABLA = 'app_calendarios_externos';

    /** Calendarios que puede conectar un agente. */
    public const MAX_CALENDARIOS = 5;

    /** Minutos que vale la copia antes de volver a leer el calendario. */
    public const MINUTOS_COPIA = 30;

    /** Tamaño máximo del calendario que se descarga. */
    private const MAX_BYTES = 5 * 1024 * 1024;

    /** Eventos que se guardan, como mucho, de un calendario. */
    private const MAX_EVENTOS = 3000;

    /** ¿Está encendido el complemento en Configuraciones? Apagado por defecto. */
    public static function activo(): bool
    {
        return (app(AppState::class)->rules()['complementos']['calendarioGoogle'] ?? false) === true;
    }

    /**
     * La dirección en https si es de Google Calendar (https://calendar.google.com/calendar/ical/…/….ics) o un calendario
     * público de iCloud (webcal://pNN-caldav.icloud.com/published/…); si no, null. Así la app nunca descarga nada de
     * otro sitio.
     */
    public static function normalizar(string $url): ?string
    {
        $url = trim($url);
        if (str_starts_with(strtolower($url), 'webcal://')) {
            $url = 'https://'.substr($url, 9);
        }
        $p = parse_url($url);
        if (! is_array($p) || ($p['scheme'] ?? '') !== 'https' || isset($p['port']) || isset($p['user']) || isset($p['pass'])) {
            return null;
        }
        $host = strtolower($p['host'] ?? '');
        $ruta = $p['path'] ?? '';
        $google = $host === 'calendar.google.com' && str_starts_with($ruta, '/calendar/ical/') && str_ends_with($ruta, '.ics');
        $apple = preg_match('/^p\d{1,3}-caldav\.icloud\.com$/', $host) === 1 && str_starts_with($ruta, '/published/');

        return $google || $apple ? $url : null;
    }

    /**
     * Conecta un calendario: lo lee en ese momento (si no se puede, no se guarda) y devuelve cuántos eventos tiene.
     *
     * @throws RuntimeException con el mensaje para el agente
     */
    public function conectar(int $policiaId, string $nombre, string $url): int
    {
        $url = self::normalizar($url);
        if ($url === null) {
            throw new RuntimeException('Esa dirección no vale. De Google Calendar, la «Dirección secreta en formato iCal» (https://calendar.google.com/calendar/ical/…/basic.ics); de Apple, el enlace del calendario público (webcal://…icloud.com/published/…).');
        }
        if (DB::table(self::TABLA)->where('policia_id', $policiaId)->count() >= self::MAX_CALENDARIOS) {
            throw new RuntimeException('Ya tienes '.self::MAX_CALENDARIOS.' calendarios conectados: desconecta alguno antes de añadir otro.');
        }
        $eventos = self::eventos($this->descargar($url));
        DB::table(self::TABLA)->insert([
            'policia_id' => $policiaId, 'nombre' => mb_substr(trim($nombre) !== '' ? trim($nombre) : (str_contains($url, 'icloud.com') ? 'Calendario de Apple' : 'Google Calendar'), 0, 60),
            'url_cifrada' => Crypt::encryptString($url), 'eventos' => json_encode($eventos, JSON_UNESCAPED_UNICODE),
            'leido_en' => now(), 'error' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return count($eventos);
    }

    /** Vuelve a leer un calendario. Si falla, se queda la copia anterior y se apunta el error. */
    public function actualizar(object $calendario): bool
    {
        try {
            $eventos = self::eventos($this->descargar(Crypt::decryptString((string) $calendario->url_cifrada)));
            $calendario->eventos = json_encode($eventos, JSON_UNESCAPED_UNICODE);
            DB::table(self::TABLA)->where('id', $calendario->id)->update(['eventos' => $calendario->eventos,
                'leido_en' => now(), 'error' => null, 'updated_at' => now()]);

            return true;
        } catch (Throwable $e) {
            DB::table(self::TABLA)->where('id', $calendario->id)->update(['leido_en' => now(), 'updated_at' => now(),
                'error' => mb_substr($e instanceof RuntimeException ? $e->getMessage() : 'No se ha podido leer el calendario.', 0, 255)]);

            return false;
        }
    }

    /**
     * Renueva los calendarios del agente cuya copia tiene más de media hora (o todos, con $todos).
     *
     * @return bool si ha cambiado algún evento
     */
    public function actualizarSiToca(int $policiaId, bool $todos = false): bool
    {
        $limite = now()->subMinutes(self::MINUTOS_COPIA);
        $calendarios = DB::table(self::TABLA)->where('policia_id', $policiaId)
            ->when(! $todos, fn ($q) => $q->where(fn ($q) => $q->whereNull('leido_en')->orWhere('leido_en', '<', $limite)))
            ->get();
        $cambios = false;
        foreach ($calendarios as $calendario) {
            $antes = $calendario->eventos;
            $this->actualizar($calendario);
            $cambios = $cambios || $calendario->eventos !== $antes;
        }

        return $cambios;
    }

    /**
     * Calendarios del agente, para la pantalla de conectar (sin la dirección).
     *
     * @return list<array{id:int, nombre:string, eventos:int, leido_en:?string, error:?string, caducado:bool}>
     */
    public static function delAgente(int $policiaId): array
    {
        $limite = now()->subMinutes(self::MINUTOS_COPIA);

        return DB::table(self::TABLA)->where('policia_id', $policiaId)->orderBy('id')->get()
            ->map(fn (object $c) => ['id' => (int) $c->id, 'nombre' => (string) $c->nombre,
                'eventos' => count(json_decode((string) $c->eventos, true) ?: []),
                'leido_en' => $c->leido_en ? Carbon::parse($c->leido_en)->timezone(config('cuadrante.timezone'))->format('d/m/Y H:i') : null,
                'error' => $c->error, 'caducado' => ! $c->leido_en || Carbon::parse($c->leido_en)->lt($limite)])->all();
    }

    /**
     * Eventos del agente en un mes, por número de día.
     *
     * @return array<int, list<array{hora:?string, fin:?string, titulo:string, calendario:string}>>
     */
    public static function delMes(int $policiaId, string $mes): array
    {
        $out = [];
        DB::table(self::TABLA)->where('policia_id', $policiaId)->orderBy('id')->get(['nombre', 'eventos'])
            ->each(function (object $c) use ($mes, &$out) {
                foreach (json_decode((string) $c->eventos, true) ?: [] as $e) {
                    if (str_starts_with((string) $e['fecha'], $mes.'-')) {
                        $out[(int) substr($e['fecha'], 8, 2)][] = ['hora' => $e['hora'], 'fin' => $e['fin'], 'titulo' => $e['titulo'], 'calendario' => (string) $c->nombre];
                    }
                }
            });
        foreach ($out as &$dia) {
            usort($dia, fn ($a, $b) => [(int) ($a['hora'] !== null), $a['hora']] <=> [(int) ($b['hora'] !== null), $b['hora']]);
        }

        return $out;
    }

    /**
     * Eventos de un calendario iCal (con los que se repiten ya desplegados), de dos meses atrás a un año vista, en la
     * hora de aquí. Los de todo el día salen en cada día que ocupan; los que tienen hora, en el día que empiezan.
     *
     * @return list<array{fecha:string, hora:?string, fin:?string, titulo:string}>
     *
     * @throws RuntimeException si no es un calendario
     */
    public static function eventos(string $ics): array
    {
        try {
            $cal = Reader::read($ics, Reader::OPTION_FORGIVING);
        } catch (Throwable) {
            throw new RuntimeException('Lo que devuelve esa dirección no es un calendario.');
        }
        if (! $cal instanceof VCalendar) {
            throw new RuntimeException('Lo que devuelve esa dirección no es un calendario.');
        }
        $tz = new DateTimeZone((string) config('cuadrante.timezone'));
        $hoy = new DateTimeImmutable('today', $tz);
        $desde = $hoy->modify('-62 days');
        $hasta = $hoy->modify('+400 days');
        try {
            $cal = $cal->expand($desde->setTimezone(new DateTimeZone('UTC')), $hasta->setTimezone(new DateTimeZone('UTC')), $tz);
        } catch (Throwable) {
            throw new RuntimeException('No se han podido leer los eventos de ese calendario.');
        }

        $out = [];
        foreach ($cal->select('VEVENT') as $ev) {
            if (! isset($ev->DTSTART) || strtoupper((string) ($ev->STATUS ?? '')) === 'CANCELLED') {
                continue;
            }
            $titulo = mb_substr(trim((string) ($ev->SUMMARY ?? '')), 0, 150);
            $titulo = $titulo !== '' ? $titulo : '(Sin título)';
            if (! $ev->DTSTART->hasTime()) {
                $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $ev->DTSTART->getDateTime()->format('Y-m-d'), $tz);
                $fin = isset($ev->DTEND) ? DateTimeImmutable::createFromFormat('!Y-m-d', $ev->DTEND->getDateTime()->format('Y-m-d'), $tz) : $dia->modify('+1 day');
                for ($n = 0; $dia < $fin && $n < 62; $dia = $dia->modify('+1 day'), $n++) {
                    if ($dia >= $desde && $dia <= $hasta) {
                        $out[] = ['fecha' => $dia->format('Y-m-d'), 'hora' => null, 'fin' => null, 'titulo' => $titulo];
                    }
                }
            } else {
                $ini = DateTimeImmutable::createFromInterface($ev->DTSTART->getDateTime())->setTimezone($tz);
                $fin = isset($ev->DTEND) ? DateTimeImmutable::createFromInterface($ev->DTEND->getDateTime())->setTimezone($tz) : null;
                $out[] = ['fecha' => $ini->format('Y-m-d'), 'hora' => $ini->format('H:i'), 'fin' => $fin?->format('H:i'), 'titulo' => $titulo];
            }
            if (count($out) >= self::MAX_EVENTOS) {
                break;
            }
        }
        usort($out, fn ($a, $b) => [$a['fecha'], (int) ($a['hora'] !== null), $a['hora']] <=> [$b['fecha'], (int) ($b['hora'] !== null), $b['hora']]);

        return $out;
    }

    /**
     * Descarga el calendario con tiempo y tamaño máximos. Las redirecciones (iCloud manda a otro servidor suyo) solo se
     * siguen si van a otra dirección válida de Google o iCloud.
     */
    private function descargar(string $url): string
    {
        for ($saltos = 0; ; $saltos++) {
            try {
                $r = Http::timeout(8)->withOptions(['allow_redirects' => false])->accept('text/calendar')->get($url);
            } catch (Throwable) {
                throw new RuntimeException('El calendario no responde. Prueba otra vez dentro de un rato.');
            }
            if (! $r->redirect()) {
                break;
            }
            $siguiente = self::normalizar((string) $r->header('Location'));
            if ($saltos >= 3 || $siguiente === null) {
                throw new RuntimeException('Esa dirección no lleva a un calendario de Google o de Apple.');
            }
            $url = $siguiente;
        }
        if ($r->status() === 404 || $r->status() === 401 || $r->status() === 403) {
            throw new RuntimeException('No se puede leer ese calendario: puede que el enlace se haya cambiado o se haya dejado de compartir. Copia el nuevo y vuelve a conectarlo.');
        }
        if (! $r->successful()) {
            throw new RuntimeException('El calendario no se ha podido descargar. Prueba otra vez dentro de un rato.');
        }
        $cuerpo = $r->body();
        if (strlen($cuerpo) > self::MAX_BYTES) {
            throw new RuntimeException('Ese calendario es demasiado grande para leerlo.');
        }

        return $cuerpo;
    }
}
