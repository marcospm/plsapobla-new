<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\Fechas;
use App\Support\Reglas;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Avisos de fenómenos adversos de AEMET que afectan a sa Pobla. Los lee de su canal público (RSS con un fichero CAP por
 * aviso) la tarea «avisos:aemet». Salen en Inicio hasta que caducan, AEMET los retira o cada uno los marca como leídos.
 * Con el botón «Otros» apagado no se consultan, no salen en Inicio y no se notifican.
 * AEMET avisa por zonas: sa Pobla es de «Norte y nordeste de Mallorca». Los de su costa (código acabado en «C») no cuentan.
 *
 * @phpstan-type AvisoAemet array{clave: string, nivel: string, fenomeno: string, descripcion: string, desde: string, hasta: string}
 */
class AvisosAemetService
{
    public const TABLA = 'app_avisos_aemet';

    public const LEIDOS = 'app_avisos_aemet_leidos';

    public const ZONA = '645402';

    /** Los avisos de la zona en la web de AEMET. */
    public const WEB = 'https://www.aemet.es/es/eltiempo/prediccion/avisos?l='.self::ZONA;

    public const CANAL = 'https://www.aemet.es/documentos_d/eltiempo/prediccion/avisos/rss/CAP_AFAZ'.self::ZONA.'_RSS.xml';

    /** Pantalla a la que lleva la notificación. */
    public const HASH = '/avisos-aemet';

    private const FICHEROS = 'https://www.aemet.es/documentos_d/eltiempo/prediccion/avisos/cap/';

    private const NIVELES = ['amarillo', 'naranja', 'rojo'];

    public function __construct(private Reglas $reglas, private Avisos $avisos, private AppState $state) {}

    public function activo(): bool
    {
        return $this->state->moduloVisible('otros');
    }

    /**
     * Pone al día los avisos y notifica los nuevos. Devuelve cuántos hay y cuántos son nuevos, o null si no se ha podido
     * consultar: entonces no se toca nada y se vuelve a intentar en la siguiente revisión.
     *
     * @return array{vigentes: int, nuevos: int}|null
     */
    public function revisar(): ?array
    {
        if (! $this->activo()) {
            // Los que hubiera no deben reaparecer al encenderlo sin volver a mirar si siguen en vigor.
            DB::table(self::TABLA)->where('vigente', true)->update(['vigente' => false]);

            return ['vigentes' => 0, 'nuevos' => 0];
        }
        $avisos = $this->consultar();
        if ($avisos === null) {
            return null;
        }
        $nuevos = DB::transaction(function () use ($avisos): array {
            $claves = array_column($avisos, 'clave');
            DB::table(self::TABLA)->where('vigente', true)->whereNotIn('clave', $claves)->update(['vigente' => false]);
            $nuevos = [];
            foreach ($avisos as $a) {
                if (DB::table(self::TABLA)->insertOrIgnore($a + ['vigente' => true])) {
                    $nuevos[] = $a;
                } else {
                    DB::table(self::TABLA)->where('clave', $a['clave'])->update(['descripcion' => $a['descripcion'], 'desde' => $a['desde'], 'hasta' => $a['hasta'], 'vigente' => true]);
                }
            }
            $viejos = DB::table(self::TABLA)->where('hasta', '<', gmdate('Y-m-d H:i:s', time() - 30 * 86400))->pluck('id')->all();
            if ($viejos) {
                DB::table(self::LEIDOS)->whereIn('aviso_id', $viejos)->delete();
                DB::table(self::TABLA)->whereIn('id', $viejos)->delete();
            }

            return $nuevos;
        });
        $notificar = array_values(array_filter($nuevos, fn (array $a) => self::entra($this->reglas->avisosAemet()['notificar'], $a['nivel'])));
        if ($notificar) {
            $texto = implode(' ', array_map(fn (array $a) => 'Aviso AEMET '.$a['nivel'].' por '.mb_strtolower($a['fenomeno']).', '.self::cuando($a['desde'], $a['hasta']).': '.$a['descripcion'], $notificar));
            $this->avisos->campanaPlantel('info', Str::limit($texto, 450, '…'), self::HASH, 'avisos-aemet');
        }

        return ['vigentes' => count($avisos), 'nuevos' => count($nuevos)];
    }

    /**
     * Los que le salen en Inicio, primero los más graves.
     *
     * @return list<array{id: int, nivel: string, fenomeno: string, descripcion: string, cuando: string}>
     */
    public function paraInicio(Policia $u): array
    {
        $cuales = $this->reglas->avisosAemet()['inicio'];
        if ($cuales === 'no' || ! $this->activo()) {
            return [];
        }

        return DB::table(self::TABLA.' as a')->where('a.vigente', true)->where('a.hasta', '>', gmdate('Y-m-d H:i:s'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from(self::LEIDOS.' as l')->whereColumn('l.aviso_id', 'a.id')->where('l.policia_id', $u->id))
            ->orderBy('a.desde')->get()
            ->filter(fn ($a) => self::entra($cuales, $a->nivel))
            ->sortByDesc(fn ($a) => array_search($a->nivel, self::NIVELES, true))
            ->map(fn ($a) => ['id' => (int) $a->id, 'nivel' => $a->nivel, 'fenomeno' => $a->fenomeno, 'descripcion' => $a->descripcion, 'cuando' => self::cuando($a->desde, $a->hasta)])
            ->values()->all();
    }

    /** Deja de salirle en Inicio. Con el último, también queda leída su notificación de la campana. */
    public function marcarLeido(Policia $u, int $id): void
    {
        ComoUsuario::run($u, function () use ($u, $id): void {
            DB::table(self::LEIDOS)->insertOrIgnore(['aviso_id' => $id, 'policia_id' => $u->id]);
            if ($this->paraInicio($u) === []) {
                DB::table('app_notificaciones')->where('user_id', $u->id)->where('hash', self::HASH)->where('read', false)->update(['read' => true, 'read_at' => now()]);
            }
        });
    }

    /** «todos», «graves» (naranja y rojo) o «no». */
    private static function entra(string $cuales, string $nivel): bool
    {
        return $cuales === 'todos' || ($cuales === 'graves' && $nivel !== 'amarillo');
    }

    /** «el lunes 28/12/2026 de 00:00 a 13:59»; las fechas guardadas van en UTC. */
    private static function cuando(string $desde, string $hasta): string
    {
        $d = (new DateTimeImmutable($desde, new DateTimeZone('UTC')))->setTimezone(Fechas::tz());
        $h = (new DateTimeImmutable($hasta, new DateTimeZone('UTC')))->setTimezone(Fechas::tz());
        if ($d->format('Y-m-d') === $h->format('Y-m-d')) {
            return 'el '.Fechas::conDia($d->format('Y-m-d')).' de '.$d->format('H:i').' a '.$h->format('H:i');
        }

        return 'del '.Fechas::conDia($d->format('Y-m-d')).' a las '.$d->format('H:i').' al '.Fechas::conDia($h->format('Y-m-d')).' a las '.$h->format('H:i');
    }

    /** @return list<AvisoAemet>|null */
    private function consultar(): ?array
    {
        try {
            $canal = self::xml($this->bajar(self::CANAL));
            // Siempre lleva una entrada con el estado completo de la zona, haya avisos o no: sin ella no es lo que se espera.
            if (! $canal || ! isset($canal->channel->item) || ! str_contains((string) $canal->channel->link, self::ZONA)) {
                Log::warning('Avisos de AEMET: el canal no tiene el formato de siempre.');

                return null;
            }
            $avisos = [];
            foreach ($canal->channel->item as $item) {
                $url = trim((string) $item->link);
                if (! str_starts_with($url, self::FICHEROS) || ! str_ends_with($url, '.xml')) {
                    continue;
                }
                $a = self::leer($this->bajar($url));
                if ($a !== null) {
                    $avisos[] = $a;
                }
            }
            // Dos del mismo fenómeno y nivel el mismo día (mañana y noche) son avisos distintos.
            usort($avisos, fn (array $x, array $y) => $x['desde'] <=> $y['desde']);
            $veces = [];
            foreach ($avisos as &$a) {
                $veces[$a['clave']] = ($veces[$a['clave']] ?? 0) + 1;
                $a['clave'] .= $veces[$a['clave']] > 1 ? '|'.$veces[$a['clave']] : '';
            }
            unset($a);

            return $avisos;
        } catch (Throwable $e) {
            Log::warning('Avisos de AEMET: no se han podido consultar', ['error' => $e->getMessage()]);

            return null;
        }
    }

    private function bajar(string $url): string
    {
        return Http::connectTimeout(5)->timeout(15)->withoutRedirecting()->get($url)->throw()->body();
    }

    private static function xml(string $texto): ?\SimpleXMLElement
    {
        $antes = libxml_use_internal_errors(true);
        $x = simplexml_load_string($texto, options: LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($antes);

        return $x ?: null;
    }

    /**
     * Un aviso (fichero CAP), o null si no es de la zona de sa Pobla, es de su costa, ya ha caducado o es de nivel verde.
     *
     * @return AvisoAemet|null
     */
    public static function leer(string $cap): ?array
    {
        $x = self::xml($cap);
        if (! $x) {
            throw new \RuntimeException('un aviso no se entiende');
        }
        foreach ($x->children('urn:oasis:names:tc:emergency:cap:1.2')->info as $i) {
            if (! str_starts_with((string) $i->language, 'es')) {
                continue;
            }
            $valor = function (iterable $lista, string $nombre): string {
                foreach ($lista as $p) {
                    if (str_contains((string) $p->valueName, $nombre)) {
                        return trim((string) $p->value);
                    }
                }

                return '';
            };
            $zonas = [];
            foreach ($i->area as $area) {
                foreach ($area->geocode as $g) {
                    $zonas[] = trim((string) $g->value);
                }
            }
            $nivel = mb_strtolower($valor($i->parameter, 'nivel'));
            $hasta = new DateTimeImmutable((string) $i->expires);
            if (! in_array(self::ZONA, $zonas, true) || ! in_array($nivel, self::NIVELES, true) || $hasta->getTimestamp() <= time() || (string) $x->children('urn:oasis:names:tc:emergency:cap:1.2')->msgType === 'Cancel') {
                return null;
            }
            $desde = new DateTimeImmutable((string) $i->onset);
            [$codigo, $fenomeno] = array_pad(explode(';', $valor($i->eventCode, 'fenomeno')), 2, '');
            $utc = new DateTimeZone('UTC');

            // Si cambia el nivel es otro aviso (vuelve a salir); si solo cambian las horas o el texto, es el mismo.
            return [
                'clave' => implode('|', [self::ZONA, $codigo, $desde->setTimezone(Fechas::tz())->format('Y-m-d'), $nivel]),
                'nivel' => $nivel,
                'fenomeno' => Str::limit($fenomeno !== '' ? $fenomeno : 'Fenómeno adverso', 75, ''),
                'descripcion' => Str::limit(Str::squish((string) $i->description), 1000),
                'desde' => $desde->setTimezone($utc)->format('Y-m-d H:i:s'),
                'hasta' => $hasta->setTimezone($utc)->format('Y-m-d H:i:s'),
            ];
        }

        return null;
    }
}
