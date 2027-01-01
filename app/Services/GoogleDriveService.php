<?php

namespace App\Services;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Carpeta de copias en el Google Drive del administrador. El permiso es «drive.file»: solo ve lo que crea la propia app,
 * por eso la carpeta la crea ella (y se reconoce por una marca, aunque se le cambie el nombre o se mueva).
 * Dentro, los archivos de cada día van juntos en su carpeta: 2027 / 01 / 31.
 */
class GoogleDriveService
{
    public const CARPETA = 'Copias plsapobla';

    /** Lo que se guarda en la carpeta: cada clase lleva su marca y se limpia por separado. */
    public const BASE = 'copia';

    public const CUADRANTE = 'cuadrante';

    private const API = 'https://www.googleapis.com/drive/v3/files';

    private const SUBIDA = 'https://www.googleapis.com/upload/drive/v3/files';

    private ?string $token = null;

    private ?string $raiz = null;

    /** @var array<string, string>|null ruta («2027», «2027/01», «2027/01/31») => id */
    private ?array $subcarpetas = null;

    /** Sube el archivo a la carpeta de copias y comprueba que Google ha recibido exactamente lo mismo. */
    public function subir(string $ruta, string $nombre, string $fecha, string $clase = self::BASE, string $tipo = 'application/octet-stream'): string
    {
        $bytes = (int) filesize($ruta);
        $sesion = $this->http()->withHeaders(['X-Upload-Content-Type' => $tipo, 'X-Upload-Content-Length' => (string) $bytes])
            ->post(self::SUBIDA.'?uploadType=resumable&fields=id,size,md5Checksum', [
                'name' => $nombre,
                'parents' => [$this->carpetaDelDia($fecha)],
                'appProperties' => ['plsapobla' => $clase, 'fecha' => $fecha],
            ])->throw()->header('Location');
        if ($sesion === '') {
            throw new RuntimeException('Google Drive no ha aceptado la subida.');
        }
        $archivo = $this->http()->timeout(300)->withBody(Utils::streamFor(Utils::tryFopen($ruta, 'rb')), $tipo)
            ->put($sesion)->throw()->json();
        if (($archivo['md5Checksum'] ?? '') !== md5_file($ruta)) {
            if (! empty($archivo['id'])) {
                rescue(fn () => $this->borrar($archivo['id']));
            }
            throw new RuntimeException('El archivo que ha guardado Google Drive no coincide con la copia.');
        }

        return (string) $archivo['id'];
    }

    /**
     * Las copias que hay en Drive (solo las que ha subido la app).
     *
     * @return list<array{id: string, nombre: string, fecha: string, carpeta: string}>
     */
    public function copias(string $clase = self::BASE): array
    {
        return array_map(fn (array $a) => ['id' => (string) $a['id'], 'nombre' => (string) $a['name'], 'fecha' => (string) ($a['appProperties']['fecha'] ?? ''), 'carpeta' => (string) ($a['parents'][0] ?? '')],
            $this->buscar("appProperties has { key='plsapobla' and value='{$clase}' } and trashed = false"));
    }

    public function borrar(string $id): void
    {
        $this->http()->delete(self::API.'/'.rawurlencode($id))->throw();
    }

    /**
     * Lleva a la carpeta de su día las copias que están sueltas en la principal (las de antes de haber carpetas por día).
     * Las que el administrador haya puesto en otro sitio no se tocan.
     *
     * @param  list<array{id: string, nombre: string, fecha: string, carpeta: string}>  $copias
     */
    public function ordenar(array $copias): void
    {
        foreach ($copias as $c) {
            if ($c['carpeta'] === $this->carpeta() && preg_match('/^\d{4}-\d{2}-\d{2}$/', $c['fecha'])) {
                $this->http()->patch(self::API.'/'.rawurlencode($c['id']).'?'.http_build_query(
                    ['addParents' => $this->carpetaDelDia($c['fecha']), 'removeParents' => $c['carpeta'], 'fields' => 'id']), (object) [])->throw();
            }
        }
    }

    /**
     * Quita las carpetas de las que ya no queda ninguna copia. Van a la papelera, no se borran del todo: la app no ve si el
     * administrador ha guardado dentro algo suyo.
     *
     * @param  list<string>  $fechas  días que tienen alguna copia
     */
    public function quitarVacias(array $fechas): void
    {
        $usadas = [];
        foreach ($fechas as $fecha) {
            [$anio, $mes] = explode('-', $fecha) + [1 => ''];
            $usadas += [$anio => true, "{$anio}/{$mes}" => true, str_replace('-', '/', $fecha) => true];
        }
        $subcarpetas = $this->subcarpetas();
        ksort($subcarpetas, SORT_STRING);
        $quitadas = [];
        foreach ($subcarpetas as $ruta => $id) {
            $ruta = (string) $ruta;
            if (isset($usadas[$ruta])) {
                continue;
            }
            // Con la carpeta de arriba ya en la papelera, esta se ha ido con ella.
            if (! isset($quitadas[dirname($ruta)])) {
                $this->http()->patch(self::API.'/'.rawurlencode($id).'?fields=id', ['trashed' => true])->throw();
            }
            $quitadas[$ruta] = true;
            unset($this->subcarpetas[$ruta]);
        }
    }

    /** La carpeta de ese día (AAAA-MM-DD), dentro de la de su mes y la de su año; se crean las que falten. */
    private function carpetaDelDia(string $fecha): string
    {
        $madre = $this->carpeta();
        $ruta = '';
        foreach (explode('-', $fecha) as $nombre) {
            $ruta = ltrim("{$ruta}/{$nombre}", '/');
            $madre = $this->subcarpetas()[$ruta] ?? $this->subcarpetas[$ruta] = (string) $this->http()->post(self::API.'?fields=id', [
                'name' => $nombre,
                'mimeType' => 'application/vnd.google-apps.folder',
                'parents' => [$madre],
                'appProperties' => ['plsapobla' => 'subcarpeta', 'ruta' => $ruta],
            ])->throw()->json('id');
        }

        return $madre;
    }

    /** @return array<string, string> */
    private function subcarpetas(): array
    {
        if ($this->subcarpetas === null) {
            $this->subcarpetas = [];
            foreach ($this->buscar("appProperties has { key='plsapobla' and value='subcarpeta' } and trashed = false") as $c) {
                $this->subcarpetas[(string) ($c['appProperties']['ruta'] ?? '')] ??= (string) $c['id'];
            }
            unset($this->subcarpetas['']);
        }

        return $this->subcarpetas;
    }

    private function carpeta(): string
    {
        if ($this->raiz !== null) {
            return $this->raiz;
        }
        $carpeta = $this->buscar("appProperties has { key='plsapobla' and value='carpeta' } and trashed = false")[0] ?? null;

        return $this->raiz = (string) ($carpeta['id'] ?? $this->http()->post(self::API.'?fields=id', [
            'name' => self::CARPETA,
            'mimeType' => 'application/vnd.google-apps.folder',
            'appProperties' => ['plsapobla' => 'carpeta'],
        ])->throw()->json('id'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buscar(string $consulta): array
    {
        $archivos = [];
        $pagina = null;
        do {
            $r = $this->http()->get(self::API, array_filter(['q' => $consulta, 'fields' => 'nextPageToken,files(id,name,appProperties,parents)', 'orderBy' => 'createdTime', 'pageSize' => 1000, 'pageToken' => $pagina]))->throw();
            array_push($archivos, ...($r->json('files') ?? []));
            $pagina = $r->json('nextPageToken');
        } while ($pagina);

        return $archivos;
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->token ??= $this->pedirToken())->acceptJson()->connectTimeout(15)->timeout(60);
    }

    private function pedirToken(): string
    {
        $r = Http::asForm()->acceptJson()->connectTimeout(15)->timeout(30)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'refresh_token',
            'client_id' => trim((string) config('services.google_drive.client_id')),
            'client_secret' => trim((string) config('services.google_drive.client_secret')),
            'refresh_token' => trim((string) config('services.google_drive.refresh_token')),
        ]);
        $token = (string) $r->json('access_token');
        if (! $r->successful() || $token === '') {
            throw new RuntimeException(match ($r->json('error')) {
                'invalid_grant' => 'Google ha retirado o caducado el permiso: hay que volver a autorizar la cuenta y cambiar GOOGLE_DRIVE_REFRESH_TOKEN.',
                'invalid_client', 'unauthorized_client' => 'Google no reconoce la app: revisa GOOGLE_DRIVE_CLIENT_ID y GOOGLE_DRIVE_CLIENT_SECRET.',
                default => "Google no ha dado acceso a Drive (HTTP {$r->status()}).",
            });
        }

        return $token;
    }
}
