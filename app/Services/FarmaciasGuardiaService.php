<?php

namespace App\Services;

use App\Support\Fechas;
use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Farmacias de guardia de un municipio y un día. No hay API: se leen de la página pública del Colegio Oficial de
 * Farmacéuticos de las Illes Balears (COFIB) y se guardan unas horas para no consultarla en cada visita.
 * Si no responde o cambia de formato, devuelve null y la pantalla ofrece el enlace a su web.
 *
 * @phpstan-type Farmacia array{nombre: string, telefono: string, direccion: string}
 * @phpstan-type Servicio array{titulo: string, horario: string, inicio: string, fin: string, farmacias: list<Farmacia>}
 */
class FarmaciasGuardiaService
{
    public const URL = 'https://www.cofib.es/es/llistat_guardies.aspx';

    /** El que sale al entrar si no se ha elegido otro en Configuraciones. */
    public const MUNICIPIO = 'Sa Pobla';

    /** Los de Mallorca, tal como los escribe el COFIB: el nombre va en la dirección. */
    public const MUNICIPIOS = ['Alaró', 'Algaida', 'Alcúdia', 'Andratx', 'Ariany', 'Artà', 'Banyalbufar', 'Binissalem', 'Búger', 'Bunyola', 'Calvià', 'Campanet', 'Campos', 'Capdepera', 'Consell',
        'Costitx', 'Deià', 'Escorca', 'Esporles', 'Estellencs', 'Felanitx', 'Fornalutx', 'Inca', 'Lloret', 'Lloseta', 'Llubí', 'Llucmajor', 'Manacor', 'Mancor', 'Maria de la Salut', 'Marratxí',
        'Montuïri', 'Muro', 'Palma', 'Petra', 'Platja de Palma', 'Pollença', 'Porreres', 'Puigpunyent', 'Sa Pobla', 'Sant Joan', 'Sant Llorenç', 'Santa Eugènia', 'Santa Margalida', 'Santa Maria',
        'Santanyí', 'Selva', 'Sencelles', 'Ses Salines', 'Sineu', 'Sóller', 'Son Servera', 'Valldemossa', 'Villafranca'];

    private const HORAS_GUARDADO = 6;

    /** Tras un fallo se espera un poco antes de volver a preguntar. */
    private const MINUTOS_FALLO = 2;

    public static function municipioValido(string $municipio): bool
    {
        return in_array($municipio, self::MUNICIPIOS, true);
    }

    /** La misma consulta en la web del COFIB. */
    public static function enlace(string $municipio, string $fecha): string
    {
        return self::URL.'?'.http_build_query(self::parametros($municipio, $fecha), '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Guardias que empiezan ese día. Lista vacía: el COFIB aún no las ha publicado. Null: no se han podido consultar.
     *
     * @return list<Servicio>|null
     */
    public function delDia(string $municipio, string $fecha): ?array
    {
        $clave = 'farmacias-guardia:'.md5("{$municipio}|{$fecha}");
        $guardado = Cache::get($clave);
        if (is_array($guardado)) {
            return $guardado['servicios'];
        }
        $servicios = $this->consultar($municipio, $fecha);
        Cache::put($clave, ['servicios' => $servicios], $servicios ? now()->addHours(self::HORAS_GUARDADO) : now()->addMinutes(self::MINUTOS_FALLO));

        return $servicios;
    }

    /**
     * Las que están de guardia en este momento. De madrugada son las de la noche del día anterior.
     *
     * @return list<Servicio>
     */
    public function ahora(string $municipio, ?DateTimeImmutable $ahora = null): array
    {
        $ahora ??= new DateTimeImmutable('now', Fechas::tz());
        $hoy = $ahora->format('Y-m-d');
        $activas = $this->activas($this->delDia($municipio, $hoy) ?? [], $hoy, $ahora);
        if ($activas) {
            return $activas;
        }
        $ayer = $ahora->modify('-1 day')->format('Y-m-d');

        return $this->activas($this->delDia($municipio, $ayer) ?? [], $ayer, $ahora);
    }

    /**
     * @param  list<Servicio>  $servicios
     * @return list<Servicio>
     */
    private function activas(array $servicios, string $fecha, DateTimeImmutable $ahora): array
    {
        return array_values(array_filter($servicios, function (array $s) use ($fecha, $ahora): bool {
            if ($s['inicio'] === '') {
                return false;
            }
            $ini = new DateTimeImmutable("{$fecha} {$s['inicio']}", Fechas::tz());
            $fin = new DateTimeImmutable("{$fecha} {$s['fin']}", Fechas::tz());

            return $ini <= $ahora && $ahora < ($fin <= $ini ? $fin->modify('+1 day') : $fin);
        }));
    }

    /** @return array{z: string, data: string} */
    private static function parametros(string $municipio, string $fecha): array
    {
        return ['z' => $municipio, 'data' => date('d/m/Y', strtotime($fecha))];
    }

    /** @return list<Servicio>|null */
    private function consultar(string $municipio, string $fecha): ?array
    {
        try {
            $r = Http::connectTimeout(4)->timeout(8)->accept('text/html')->get(self::URL, self::parametros($municipio, $fecha));
            $servicios = $r->successful() ? self::leer($r->body(), $fecha) : null;
        } catch (Throwable $e) {
            Log::info('Farmacias de guardia: el COFIB no responde', ['error' => $e->getMessage()]);

            return null;
        }
        if ($servicios === null) {
            Log::info('Farmacias de guardia: respuesta del COFIB que no se entiende', ['estado' => $r->status(), 'municipio' => $municipio, 'fecha' => $fecha]);
        }

        return $servicios;
    }

    /**
     * Lee la tabla de guardias. Null si la página no es la de esa fecha o no tiene el formato de siempre: antes nada que
     * enseñar una farmacia equivocada.
     *
     * @return list<Servicio>|null
     */
    public static function leer(string $html, string $fecha): ?array
    {
        $doc = new DOMDocument;
        if ($html === '' || ! @$doc->loadHTML('<?xml encoding="utf-8"?>'.$html)) {
            return null;
        }
        $xp = new DOMXPath($doc);
        $texto = fn (string $t): string => trim((string) preg_replace('/[\s\x{A0}]+/u', ' ', $t));
        $titulo = $xp->query('//h2[contains(@id, "titGuardies")]')->item(0);
        $tabla = $xp->query('//table[@id="tblLlistatGuardies"]')->item(0);
        if (! $titulo || ! $tabla || ! str_contains($titulo->textContent, '('.date('d/m/Y', strtotime($fecha)).')')) {
            return null;
        }
        $servicios = [];
        foreach ($xp->query('.//*[contains(concat(" ", @class, " "), " lstgtitol ") or contains(concat(" ", @class, " "), " lstgnom ") or contains(concat(" ", @class, " "), " lstgdir ")]', $tabla) as $n) {
            $t = $texto($n->textContent);
            $clase = $n->getAttribute('class');
            if (str_contains($clase, 'lstgtitol')) {
                $servicios[] = self::servicio($t);
            } elseif (! $servicios) {
                return null;
            } elseif (str_contains($clase, 'lstgnom')) {
                preg_match('/^(.*?)\s*(\d[\d ]{7,}\d)?$/u', $t, $m);
                $servicios[count($servicios) - 1]['farmacias'][] = ['nombre' => $m[1] ?? $t, 'telefono' => str_replace(' ', '', $m[2] ?? ''), 'direccion' => ''];
            } elseif ($i = count($servicios[count($servicios) - 1]['farmacias'])) {
                $servicios[count($servicios) - 1]['farmacias'][$i - 1]['direccion'] = $t;
            }
        }

        return array_values(array_filter($servicios, fn (array $s) => $s['farmacias'] !== []));
    }

    /**
     * «SERVEI D'URGÈNCIA DIURN de 09:00 a 22:00» o «SERVEI D'URGÈNCIA (09:00 - 09:00)».
     *
     * @return Servicio
     */
    private static function servicio(string $t): array
    {
        [$inicio, $fin] = preg_match('/(\d{1,2}:\d{2})\D+(\d{1,2}:\d{2})/', $t, $m) ? [$m[1], $m[2]] : ['', ''];
        $titulo = match (true) {
            str_contains($t, 'NOCTURN') => 'De noche',
            str_contains($t, 'DIURN') => 'De día',
            $inicio !== '' && $inicio === $fin => 'Las 24 horas',
            default => 'De guardia',
        };

        return ['titulo' => $titulo, 'horario' => $inicio !== '' ? "de {$inicio} a {$fin}" : $t, 'inicio' => $inicio, 'fin' => $fin, 'farmacias' => []];
    }
}
