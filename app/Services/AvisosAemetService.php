<?php

namespace App\Services;

use App\Support\AppState;
use App\Support\Avisos;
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
 * aviso) la tarea «avisos:aemet» y los envía como una notificación más (campana, Inicio y móvil). Al caducar o si AEMET los
 * retira, quedan como leídas. Con el botón «Otros» apagado no se consultan ni se notifican.
 * AEMET avisa por zonas: sa Pobla es de «Norte y nordeste de Mallorca». Los de su costa (código acabado en «C») no cuentan.
 *
 * @phpstan-type AvisoAemet array{clave: string, nivel: string, fenomeno: string, descripcion: string, desde: string, hasta: string}
 */
class AvisosAemetService
{
    public const TABLA = 'app_avisos_aemet';

    public const ZONA = '645402';

    /** Los avisos de la zona en la web de AEMET. */
    public const WEB = 'https://www.aemet.es/es/eltiempo/prediccion/avisos?l='.self::ZONA;

    public const CANAL = 'https://www.aemet.es/documentos_d/eltiempo/prediccion/avisos/rss/CAP_AFAZ'.self::ZONA.'_RSS.xml';

    /** Pantalla a la que lleva la notificación, con el número del aviso detrás. */
    public const HASH = '/avisos-aemet';

    private const FICHEROS = 'https://www.aemet.es/documentos_d/eltiempo/prediccion/avisos/cap/';

    private const NIVELES = ['amarillo', 'naranja', 'rojo'];

    public function __construct(private Reglas $reglas, private Avisos $avisos, private AppState $state) {}

    public function activo(): bool
    {
        return $this->state->moduloVisible('otros');
    }

    /**
     * Notifica los avisos nuevos y retira los que ya no están en vigor. Devuelve cuántos hay y cuántos son nuevos, o null si
     * no se ha podido consultar: se vuelve a intentar en la siguiente revisión.
     *
     * @return array{vigentes: int, nuevos: int}|null
     */
    public function revisar(): ?array
    {
        if (! $this->activo()) {
            $this->retirar(DB::table(self::TABLA)->where('vigente', true)->pluck('id')->all());

            return ['vigentes' => 0, 'nuevos' => 0];
        }
        $this->retirar(DB::table(self::TABLA)->where('vigente', true)->where('hasta', '<=', gmdate('Y-m-d H:i:s'))->pluck('id')->all());
        $avisos = $this->consultar();
        if ($avisos === null) {
            return null;
        }
        $this->retirar(DB::table(self::TABLA)->where('vigente', true)->whereNotIn('clave', array_column($avisos, 'clave'))->pluck('id')->all());
        DB::table(self::TABLA)->where('hasta', '<', gmdate('Y-m-d H:i:s', time() - 30 * 86400))->delete();
        $nuevos = 0;
        foreach ($avisos as $a) {
            // Si dos tareas coinciden, solo una lo guarda y lo notifica.
            $esNuevo = DB::table(self::TABLA)->insertOrIgnore($a + ['vigente' => true]) > 0;
            $id = (int) DB::table(self::TABLA)->where('clave', $a['clave'])->value('id');
            if ($esNuevo) {
                $nuevos++;
                if (self::entra($this->reglas->nivelesAemet(), $a['nivel'])) {
                    $this->avisos->campanaPlantel('info', self::mensaje($a), self::HASH.'/'.$id, 'avisos-aemet');
                }
            } else {
                // Han cambiado las horas o el texto: se corrige la notificación de quien aún no la ha leído, sin repetirla.
                DB::table(self::TABLA)->where('id', $id)->update(['descripcion' => $a['descripcion'], 'desde' => $a['desde'], 'hasta' => $a['hasta'], 'vigente' => true]);
                DB::table('app_notificaciones')->where('hash', self::HASH.'/'.$id)->where('read', false)->update(['message' => self::mensaje($a)]);
            }
        }

        return ['vigentes' => count($avisos), 'nuevos' => $nuevos];
    }

    /**
     * Ya no están en vigor: sus notificaciones dejan de salir como pendientes de leer.
     *
     * @param  list<int>  $ids
     */
    private function retirar(array $ids): void
    {
        if (! $ids) {
            return;
        }
        DB::transaction(function () use ($ids): void {
            DB::table(self::TABLA)->whereIn('id', $ids)->update(['vigente' => false]);
            DB::table('app_notificaciones')->whereIn('hash', array_map(fn ($id) => self::HASH.'/'.$id, $ids))->where('read', false)->update(['read' => true, 'read_at' => now()]);
        });
    }

    /** @param  AvisoAemet  $a */
    private static function mensaje(array $a): string
    {
        return Str::limit('Aviso AEMET '.$a['nivel'].' por '.mb_strtolower($a['fenomeno']).', '.self::cuando($a['desde'], $a['hasta']).'. '.$a['descripcion'], 450, '…');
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
