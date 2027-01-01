<?php

namespace App\Services;

use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Carpeta de copias en el Google Drive del administrador. El permiso es «drive.file»: solo ve lo que crea la propia app,
 * por eso la carpeta la crea ella (y se reconoce por una marca, aunque se le cambie el nombre o se mueva).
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

    /** Sube el archivo a la carpeta de copias y comprueba que Google ha recibido exactamente lo mismo. */
    public function subir(string $ruta, string $nombre, string $fecha, string $clase = self::BASE, string $tipo = 'application/octet-stream'): string
    {
        $bytes = (int) filesize($ruta);
        $sesion = $this->http()->withHeaders(['X-Upload-Content-Type' => $tipo, 'X-Upload-Content-Length' => (string) $bytes])
            ->post(self::SUBIDA.'?uploadType=resumable&fields=id,size,md5Checksum', [
                'name' => $nombre,
                'parents' => [$this->carpeta()],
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
     * @return list<array{id: string, nombre: string, fecha: string}>
     */
    public function copias(string $clase = self::BASE): array
    {
        return array_map(fn (array $a) => ['id' => (string) $a['id'], 'nombre' => (string) $a['name'], 'fecha' => (string) ($a['appProperties']['fecha'] ?? '')],
            $this->buscar("appProperties has { key='plsapobla' and value='{$clase}' } and trashed = false"));
    }

    public function borrar(string $id): void
    {
        $this->http()->delete(self::API.'/'.rawurlencode($id))->throw();
    }

    private function carpeta(): string
    {
        $carpeta = $this->buscar("appProperties has { key='plsapobla' and value='carpeta' } and trashed = false")[0] ?? null;

        return (string) ($carpeta['id'] ?? $this->http()->post(self::API.'?fields=id', [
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
            $r = $this->http()->get(self::API, array_filter(['q' => $consulta, 'fields' => 'nextPageToken,files(id,name,appProperties)', 'orderBy' => 'createdTime', 'pageSize' => 1000, 'pageToken' => $pagina]))->throw();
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
