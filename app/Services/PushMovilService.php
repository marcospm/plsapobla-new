<?php

namespace App\Services;

use App\Support\CifradoPush;
use App\Support\ErrorNegocio;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Notificaciones al móvil (Web Push): salen como las de cualquier app, aunque la web esté cerrada. Cada agente activa
 * sus móviles y elige qué avisos quiere (columna «Móvil» de Mis notificaciones); de entrada no recibe ninguno.
 *
 * Los avisos se juntan durante la petición y se envían al terminarla, varios a la vez. Un fallo solo queda en el log.
 */
class PushMovilService
{
    public const MOVILES = 'app_push_moviles';

    public const CLAVES = 'app_push_claves';

    /** Servidores de avisos de los navegadores (Chrome y Edge, Firefox, Safari). A otra dirección no se envía nada. */
    private const SERVIDORES = ['fcm.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

    private const MAX_MOVILES = 10;

    /** @var list<array{pid: int, titulo: string, texto: string, url: string}> */
    private array $cola = [];

    private bool $programado = false;

    /**
     * Claves de la app para firmar los envíos. Si no hay se crean; si se cambió APP_KEY ya no se pueden leer: se hacen
     * otras y cada agente tiene que volver a activar su móvil.
     *
     * @return array{publica: string, privada: string}
     */
    public function claves(): array
    {
        $fila = DB::table(self::CLAVES)->where('id', 1)->first();
        if ($fila) {
            try {
                return ['publica' => $fila->publica, 'privada' => Crypt::decryptString($fila->privada)];
            } catch (DecryptException) {
                Log::warning('Notificaciones al móvil: APP_KEY ha cambiado. Se hacen claves nuevas y hay que volver a activar los móviles.');
                DB::transaction(function () use ($fila) {
                    if (DB::table(self::CLAVES)->where('id', 1)->where('publica', $fila->publica)->delete()) {
                        DB::table(self::MOVILES)->delete();
                    }
                });
            }
        }
        $nuevas = CifradoPush::claves();
        DB::table(self::CLAVES)->insertOrIgnore(['id' => 1, 'publica' => $nuevas['publica'], 'privada' => Crypt::encryptString($nuevas['privada']), 'creado_en' => now()]);
        $fila = DB::table(self::CLAVES)->where('id', 1)->first();

        return ['publica' => $fila->publica, 'privada' => Crypt::decryptString($fila->privada)];
    }

    /**
     * Lo que necesita la pantalla del agente; null si en este servidor no se pueden usar (no debe tirar la página).
     *
     * @return array{publica: string, moviles: Collection<int, \stdClass>}|null
     */
    public function paraPantalla(int $policiaId): ?array
    {
        try {
            return ['publica' => $this->claves()['publica'], 'moviles' => DB::table(self::MOVILES)->where('policia_id', $policiaId)->orderBy('id')->get(['id', 'huella', 'nombre', 'creado_en'])];
        } catch (Throwable $e) {
            Log::warning('Notificaciones al móvil no disponibles', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** Guarda el móvil desde el que se activa. Si ya era de otro agente, pasa a ser de este. */
    public function activar(int $policiaId, string $endpoint, string $p256dh, string $auth, string $navegador): void
    {
        $url = parse_url($endpoint);
        $host = strtolower((string) ($url['host'] ?? ''));
        $conocido = collect(self::SERVIDORES)->contains(fn ($s) => $host === $s || str_ends_with($host, '.'.$s));
        if (($url['scheme'] ?? '') !== 'https' || isset($url['port']) || isset($url['user']) || ! $conocido) {
            throw new ErrorNegocio('Este navegador no permite recibir avisos. Prueba con Chrome o, en el iPhone, con Safari.');
        }
        if (strlen(CifradoPush::deB64($p256dh)) !== 65 || strlen(CifradoPush::deB64($auth)) !== 16) {
            throw new ErrorNegocio('El móvil no ha dado bien sus datos. Vuelve a intentarlo.');
        }
        DB::transaction(function () use ($policiaId, $endpoint, $p256dh, $auth, $navegador) {
            DB::table(self::MOVILES)->updateOrInsert(['huella' => hash('sha256', $endpoint)], [
                'policia_id' => $policiaId, 'endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth, 'nombre' => self::nombre($navegador), 'creado_en' => now(),
            ]);
            $sobran = DB::table(self::MOVILES)->where('policia_id', $policiaId)->orderByDesc('id')->pluck('id')->slice(self::MAX_MOVILES);
            DB::table(self::MOVILES)->whereIn('id', $sobran)->delete();
        });
    }

    public function quitar(int $policiaId, int $id): bool
    {
        return DB::table(self::MOVILES)->where('id', $id)->where('policia_id', $policiaId)->delete() > 0;
    }

    /** Deja un aviso listo para enviarlo al terminar la petición. Si lo que se estaba guardando se deshace, no sale. */
    public function encolar(int $policiaId, string $titulo, string $texto, string $url): void
    {
        DB::afterCommit(function () use ($policiaId, $titulo, $texto, $url) {
            $this->cola[] = ['pid' => $policiaId, 'titulo' => $titulo, 'texto' => $texto, 'url' => $url];
            if (! $this->programado) {
                $this->programado = true;
                app()->terminating(fn () => $this->enviarCola());
            }
        });
    }

    public function enviarCola(): void
    {
        $cola = $this->cola;
        $this->cola = [];
        if (! $cola) {
            return;
        }
        try {
            $this->enviar($cola);
        } catch (Throwable $e) {
            Log::warning('No se pudieron enviar los avisos al móvil', ['error' => $e->getMessage()]);
        }
    }

    public function tieneMovil(int $policiaId): bool
    {
        return DB::table(self::MOVILES)->where('policia_id', $policiaId)->exists();
    }

    /**
     * Aviso de prueba a los móviles del agente, al momento.
     *
     * @return array{enviados: int, caducados: int, fallos: list<string>}
     */
    public function probar(int $policiaId): array
    {
        return $this->enviar([['pid' => $policiaId, 'titulo' => 'Aviso de prueba', 'texto' => 'Si lees esto, este móvil ya puede recibir los avisos que elijas.', 'url' => route('notificaciones', [], false).'#movil']]);
    }

    /**
     * @param  list<array{pid: int, titulo: string, texto: string, url: string}>  $avisos
     * @return array{enviados: int, caducados: int, fallos: list<string>}
     */
    private function enviar(array $avisos): array
    {
        $r = ['enviados' => 0, 'caducados' => 0, 'fallos' => []];
        // Quien ya no está de alta no recibe nada, aunque su móvil siga guardado.
        $moviles = DB::table(self::MOVILES.' as m')->join('policias as p', 'p.id', '=', 'm.policia_id')
            ->whereIn('m.policia_id', array_unique(array_column($avisos, 'pid')))
            ->where(fn ($q) => $q->whereNull('p.activo')->orWhere('p.activo', true))
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->get(['m.id', 'm.policia_id', 'm.endpoint', 'm.p256dh', 'm.auth', 'm.creado_en'])->groupBy('policia_id');
        if ($moviles->isEmpty()) {
            return $r;
        }
        $claves = $this->claves();
        $firmas = [];
        $envios = [];
        foreach ($avisos as $a) {
            $datos = json_encode(['titulo' => $a['titulo'], 'texto' => Str::limit($a['texto'], 400), 'url' => $a['url']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            foreach ($moviles[$a['pid']] ?? [] as $m) {
                try {
                    $servidor = (string) parse_url($m->endpoint, PHP_URL_HOST);
                    $firmas[$servidor] ??= CifradoPush::autorizacion("https://{$servidor}", $claves, 'mailto:'.config('mail.from.address'));
                    $envios[] = ['id' => $m->id, 'creado' => $m->creado_en, 'endpoint' => $m->endpoint, 'servidor' => $servidor, 'cuerpo' => CifradoPush::cifrar($datos, $m->p256dh, $m->auth)];
                } catch (Throwable $e) {
                    $r['fallos'][] = 'No se pudo cifrar: '.$e->getMessage();
                }
            }
        }
        $caducados = [];
        foreach (array_chunk($envios, 20) as $lote) {
            // Si el móvil está apagado, el aviso le espera un día (TTL).
            $respuestas = Http::pool(fn ($pool) => array_map(fn ($e) => $pool
                ->withHeaders(['Authorization' => $firmas[$e['servidor']], 'Content-Encoding' => 'aes128gcm', 'TTL' => '86400', 'Urgency' => 'high'])
                ->withBody($e['cuerpo'], 'application/octet-stream')->withoutRedirecting()->connectTimeout(4)->timeout(8)->post($e['endpoint']), $lote));
            foreach ($lote as $i => $e) {
                $res = $respuestas[$i] ?? null;
                if ($res instanceof Response && $res->successful()) {
                    $r['enviados']++;
                } elseif ($res instanceof Response && in_array($res->status(), [404, 410], true) && now()->subMinutes(10)->gte($e['creado'])) {
                    $caducados[] = $e['id']; // El agente quitó el permiso o borró la app: ese móvil ya no existe. Recién activado no se quita: Google a veces tarda en reconocerlo.
                } else {
                    // Solo el servidor: la dirección completa sirve para enviar avisos a ese móvil.
                    $r['fallos'][] = $e['servidor'].': '.($res instanceof Response ? $res->status().' '.Str::limit(trim(strip_tags($res->body())), 150) : ($res instanceof Throwable ? class_basename($res) : 'sin respuesta'));
                }
            }
        }
        if ($caducados) {
            $r['caducados'] = DB::table(self::MOVILES)->whereIn('id', $caducados)->delete();
        }
        if ($r['fallos']) {
            Log::warning('Algunos avisos al móvil no se entregaron', ['enviados' => $r['enviados'], 'fallos' => array_slice(array_values(array_unique($r['fallos'])), 0, 5)]);
        }

        return $r;
    }

    /** «Chrome en Android», para reconocerlo en la lista. */
    private static function nombre(string $navegador): string
    {
        $es = fn (string $patron) => preg_match("~{$patron}~i", $navegador) === 1;
        $app = match (true) {
            $es('SamsungBrowser') => 'Samsung Internet', $es('Edg') => 'Edge', $es('Firefox|FxiOS') => 'Firefox',
            $es('Chrome|CriOS') => 'Chrome', $es('Safari|iPhone|iPad') => 'Safari', default => 'Navegador',
        };
        $equipo = match (true) {
            $es('iPhone') => 'iPhone', $es('iPad') => 'iPad', $es('Android') => 'Android',
            $es('Windows') => 'ordenador Windows', $es('Macintosh') => 'Mac o iPad', default => 'otro equipo',
        };

        return "{$app} en {$equipo}";
    }
}
