<?php

namespace App\Support;

use App\Http\Controllers\NotificacionController;
use App\Models\Policia;
use App\Services\PushMovilService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Avisos de la campana (app_notificaciones), del móvil y de Telegram, con las mismas
 * preferencias por agente y el mismo "modo prueba" que la app original.
 * Un fallo al avisar nunca deshace la acción: solo se registra en el log.
 */
class Avisos
{
    /** En pausa no se guarda ni se envía ningún aviso (p. ej. mientras se comprueban varias solicitudes juntas). */
    public bool $enPausa = false;

    public function __construct(private Reglas $reglas) {}

    /**
     * Prepara y envía avisos sin que un fallo afecte a la app: Telegram es solo un apoyo.
     * Lo que haya hecho la app (ya guardado) sigue igual; el fallo queda en el log.
     */
    public function sinFallar(string $que, callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            Log::warning("No se pudo avisar por Telegram ({$que})", ['error' => $e->getMessage()]);
        }
    }

    /**
     * Texto de un mensaje de Telegram (editable en Configuraciones → Telegram → Textos de los mensajes).
     *
     * @param  array<string, string|int|null>  $valores
     */
    public function texto(string $clave, array $valores): string
    {
        return app(PlantillasTelegram::class)->render($clave, $valores);
    }

    /** ¿Se envía algo por Telegram? (interruptor de Configuraciones y token puesto). */
    public function telegramActivo(): bool
    {
        $tg = $this->reglas->telegram();

        return $tg['enabled'] && $tg['botToken'] !== '';
    }

    /** Aviso en la campana y, si lo ha activado, en el móvil del agente. $clave: ap, bajas, vacaciones, cambios… (NOTIF_MENU_KEYS). */
    public function campana(int $policiaId, string $tipo, string $mensaje, ?string $hash, ?string $clave): void
    {
        if ($this->enPausa) {
            return;
        }
        $prefs = $this->reglas->prefsAvisos($policiaId);
        $id = null;
        if ($prefs['appEnabled'] && ($clave === null || ($prefs['appByKey'][$clave] ?? true) !== false)) {
            $id = $this->guardarEnCampana($policiaId, $tipo, $mensaje, $hash);
        }
        $this->movil($policiaId, $mensaje, $hash, $clave ?? NotificacionController::tipo($hash), $prefs['movilByKey'], $id);
    }

    /**
     * El mismo aviso, al móvil, si el agente no ha desmarcado ese tipo. Al tocarlo se abre (y queda leído el de la campana).
     *
     * @param  array<string, bool>  $marcados
     */
    private function movil(int $policiaId, string $mensaje, ?string $hash, string $clave, array $marcados, ?string $id): void
    {
        // Los que no son de ningún tipo de la lista llegan mientras quede alguno marcado.
        if (($marcados[$clave] ?? in_array(true, $marcados, true)) !== true) {
            return;
        }
        try {
            $url = $id !== null ? route('notificaciones.abrir', ['id' => $id, 'movil' => 1], false)
                : '/'.ltrim(Str::after(NotificacionController::url($hash), url('/')), '/');
            app(PushMovilService::class)->encolar($policiaId, NotificacionController::CLAVES[$clave] ?? 'Aviso', $mensaje, $url);
        } catch (Throwable $e) {
            Log::warning('No se pudo preparar el aviso al móvil', ['error' => $e->getMessage()]);
        }
    }

    /** Devuelve el id del aviso guardado, o null si no se pudo. */
    private function guardarEnCampana(int $policiaId, string $tipo, string $mensaje, ?string $hash): ?string
    {
        $id = 'n_'.base_convert((string) (int) (microtime(true) * 1000), 10, 36).'_'.substr(bin2hex(random_bytes(4)), 0, 6);
        try {
            // Dentro de otra transacción va en un savepoint: si falla, no aborta lo demás.
            DB::transaction(fn () => DB::table('app_notificaciones')->insert([
                'id' => $id,
                'user_id' => $policiaId,
                'type' => $tipo,
                'message' => $mensaje,
                'hash' => $hash,
                'created_at' => now(),
                'read' => false,
            ]));

            return $id;
        } catch (Throwable $e) {
            Log::warning('No se pudo guardar el aviso', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** Mensaje de Telegram a un agente ("👤 Para: …" + texto). */
    public function telegram(?Policia $p, string $texto, string $clave, ?array $teclado = null, bool $forzar = false): bool
    {
        try {
            $m = $p ? $this->mensajePersonal($p, $texto, $clave, $forzar) : null;

            return $m ? $this->enviar($m[0], $m[1], $teclado) : false;
        } catch (Throwable $e) {
            Log::warning('No se pudo preparar el aviso de Telegram', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /** [chat, texto] de un aviso personal, o null si el agente no lo recibe. */
    private function mensajePersonal(Policia $p, string $texto, string $clave, bool $forzar): ?array
    {
        if (trim($texto) === '') {
            return null; // mensaje desactivado en Configuraciones
        }
        $prefs = $this->reglas->prefsAvisos((int) $p->id);
        if (! $forzar && ($prefs['telegramByKey'][$clave] ?? true) === false) {
            return null;
        }
        $chat = Reglas::chatId($p->telegram_chat_id) ?? $this->reglas->chatIdRespaldo((int) $p->id);
        if (! $chat) {
            return null;
        }
        $num = $p->numero_interno ?: ($p->username ?: '#'.$p->id);
        $dest = trim((string) $p->nombre) !== '' ? "Nº {$num} · ".trim($p->nombre) : "Nº {$num}";

        return [$chat, "👤 Para: {$dest}\n\n".trim($texto)];
    }

    /** Mensaje al grupo de Telegram de la plantilla. */
    public function grupo(string $texto): bool
    {
        if ($this->enPausa) {
            return false;
        }
        $chat = $this->reglas->telegram()['chatGrupo'];

        return $chat ? $this->enviar($chat, $texto) : false;
    }

    /**
     * Avisos personales a muchos agentes a la vez (convocatorias): se envían en paralelo
     * para no dejar la página esperando. $lista = [[Policia, texto, teclado|null], ...]
     */
    public function telegramMasivo(array $lista, string $clave, bool $forzar = false): int
    {
        try {
            return $this->enviarMasivo($lista, $clave, $forzar);
        } catch (Throwable $e) {
            Log::warning('Fallo al preparar el envío masivo a Telegram', ['error' => $e->getMessage()]);

            return 0;
        }
    }

    private function enviarMasivo(array $lista, string $clave, bool $forzar): int
    {
        if ($this->enPausa) {
            return 0;
        }
        $tg = $this->reglas->telegram();
        $token = $this->reglas->telegram()['botToken'];
        if (! $tg['enabled'] || ! $token || ($tg['redirectAll'] && ! $tg['redirectChatId'])) {
            return 0;
        }
        $envios = [];
        foreach ($lista as [$p, $texto, $teclado]) {
            if ($m = $this->mensajePersonal($p, $texto, $clave, $forzar)) {
                [$chat, $txt] = $m;
                if ($tg['redirectAll'] && $tg['redirectChatId'] !== $chat) {
                    $txt = "🧪 Modo prueba · destino real: {$chat}\n\n".$txt;
                    $chat = $tg['redirectChatId'];
                }
                $datos = ['chat_id' => $chat, 'text' => mb_substr($txt, 0, 4000)];
                if ($teclado) {
                    $datos['reply_markup'] = json_encode($teclado);
                }
                $envios[] = $datos;
            }
        }
        $ok = 0;
        foreach (array_chunk($envios, 20) as $lote) {
            try {
                $res = Http::pool(fn ($pool) => array_map(fn ($d) => $pool->asForm()->timeout(8)
                    ->post("https://api.telegram.org/bot{$token}/sendMessage", $d), $lote));
                foreach ($res as $r) {
                    if ($r instanceof Response && $r->successful()) {
                        $ok++;
                    }
                }
            } catch (Throwable $e) {
                Log::warning('Fallo en el envío masivo a Telegram', ['error' => $e->getMessage()]);
            }
        }
        if ($envios && $ok < count($envios)) {
            Log::warning('Telegram: algunos avisos no se entregaron', ['enviados' => $ok, 'total' => count($envios)]);
        }

        return $ok;
    }

    /**
     * Plantel activo, sin la cuenta «admin» y sin $excluir.
     *
     * @return Collection<int, Policia>
     */
    public function plantel(?int $excluir = null): Collection
    {
        return Policia::query()
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->whereRaw("lower(coalesce(username, '')) <> 'admin' and lower(coalesce(nombre, '')) <> 'admin'")
            ->when($excluir !== null, fn ($q) => $q->whereKeyNot($excluir))
            ->get();
    }

    /** Aviso en la campana a todo el plantel activo (notifyPlantel). */
    public function campanaPlantel(string $tipo, string $mensaje, ?string $hash, ?string $clave, ?int $excluir = null): void
    {
        foreach ($this->plantel($excluir) as $p) {
            $this->campana((int) $p->id, $tipo, $mensaje, $hash, $clave);
        }
    }

    /** @param iterable<Policia> $policias */
    public function telegramVarios(iterable $policias, string $texto, string $clave): void
    {
        foreach ($policias as $p) {
            $this->telegram($p, $texto, $clave);
        }
    }

    /** Envía un archivo (p. ej. el PDF de un informe). Respeta el interruptor y el modo prueba igual que enviar(). */
    public function enviarDocumento(string $chat, string $ruta, string $nombre, string $pie = ''): bool
    {
        $tg = $this->reglas->telegram();
        $token = $this->reglas->telegram()['botToken'];
        if (! $tg['enabled'] || ! $token) {
            return false;
        }
        if ($tg['redirectAll']) {
            if (! $tg['redirectChatId']) {
                return false;
            }
            if ($tg['redirectChatId'] !== $chat) {
                $pie = "🧪 Modo prueba · destino real: {$chat}\n".$pie;
                $chat = $tg['redirectChatId'];
            }
        }
        try {
            $res = Http::timeout(20)->attach('document', file_get_contents($ruta), $nombre)
                ->post("https://api.telegram.org/bot{$token}/sendDocument", ['chat_id' => $chat, 'caption' => mb_substr($pie, 0, 1000)]);
            if (! $res->successful()) {
                Log::warning('Telegram rechazó el documento', ['chat' => $chat, 'respuesta' => $res->json('description')]);
            }

            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar el documento a Telegram', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Llamada directa al bot (answerCallbackQuery, editMessageText…) sobre un mensaje que ya existe:
     * no pasa por el modo prueba porque el chat es el del propio mensaje. Respeta el interruptor.
     *
     * @param  array<string, mixed>  $datos
     */
    public function api(string $metodo, array $datos): bool
    {
        $token = $this->reglas->telegram()['botToken'];
        if (! $this->reglas->telegram()['enabled'] || ! $token) {
            return false;
        }
        if (isset($datos['reply_markup']) && is_array($datos['reply_markup'])) {
            $datos['reply_markup'] = json_encode($datos['reply_markup']);
        }
        try {
            $res = Http::asForm()->timeout(8)->post("https://api.telegram.org/bot{$token}/{$metodo}", $datos);
            if (! $res->successful()) {
                Log::warning("Telegram rechazó {$metodo}", ['respuesta' => $res->json('description')]);
            }

            return $res->successful();
        } catch (Throwable $e) {
            Log::warning("No se pudo llamar a Telegram ({$metodo})", ['error' => $e->getMessage()]);

            return false;
        }
    }

    public function enviar(string $chat, string $texto, ?array $teclado = null): bool
    {
        if ($this->enPausa) {
            return false;
        }
        $tg = $this->reglas->telegram();
        $token = $this->reglas->telegram()['botToken'];
        // Interruptor general primero; un texto vacío es un mensaje desactivado en Configuraciones.
        if (! $tg['enabled'] || ! $token || trim($texto) === '') {
            return false;
        }
        if ($tg['redirectAll']) {
            if (! $tg['redirectChatId']) {
                return false; // Modo prueba sin chat válido: no se envía a nadie.
            }
            if ($tg['redirectChatId'] !== $chat) {
                $texto = "🧪 Modo prueba · destino real: {$chat}\n\n".$texto;
                $chat = $tg['redirectChatId'];
            }
        }
        $texto = mb_strlen($texto) > 4000 ? mb_substr($texto, 0, 3990).'…' : $texto;
        $datos = ['chat_id' => $chat, 'text' => $texto];
        if ($teclado) {
            $datos['reply_markup'] = json_encode($teclado);
        }
        try {
            $res = Http::asForm()->timeout(8)->post("https://api.telegram.org/bot{$token}/sendMessage", $datos);
            if (! $res->successful()) {
                Log::warning('Telegram rechazó el envío', ['chat' => $chat, 'respuesta' => $res->json('description')]);
            }

            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('No se pudo contactar con Telegram', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Avisa en la campana al responsable del agente («Depende de») de lo que ha pedido, solo para leer. Si gestiona el
     * cuadrante no: ya recibe el aviso para aprobar.
     */
    public function responsable(Policia $solicitante, string $mensaje, string $hash, string $clave): ?Policia
    {
        $p = $solicitante->depende_de_id ? Policia::find($solicitante->depende_de_id) : null;
        if (! $p || $p->eliminado || ! $p->activo || ! $p->soloLeeLasDe((int) $solicitante->id)) {
            return null;
        }
        $this->campana((int) $p->id, 'info', $mensaje.' Pendiente de aprobación.', $hash, $clave);

        return $p;
    }

    /**
     * A quién avisar de algo "pendiente de aprobación": administradores y responsables del cuadrante.
     *
     * @return Policia[]
     */
    public function aprobadores(int $solicitanteId): array
    {
        return Policia::query()->get()
            ->filter(fn (Policia $p) => ! $p->eliminado && (bool) $p->activo && (int) $p->id !== $solicitanteId && $p->gestionaCuadrante())
            ->values()
            ->all();
    }
}
