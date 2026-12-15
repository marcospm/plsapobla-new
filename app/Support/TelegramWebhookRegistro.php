<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Da de alta o de baja en Telegram la dirección a la que el bot manda las pulsaciones de botones.
 * Usa el token y la clave de Configuraciones → Telegram (o las variables de entorno si están vacías).
 */
class TelegramWebhookRegistro
{
    public function __construct(private Reglas $reglas) {}

    /** @return array{0: bool, 1: string} */
    public function registrar(): array
    {
        $tg = $this->reglas->telegram();
        if ($tg['botToken'] === '') {
            return [false, 'Falta el token del bot.'];
        }
        if (! preg_match('/^[A-Za-z0-9_-]{16,256}$/', $tg['webhookSecret'])) {
            return [false, 'Falta la clave del webhook (16 a 256 caracteres: letras, números, _ o -).'];
        }
        $url = route('telegram.webhook');
        if (! str_starts_with($url, 'https://')) {
            return [false, "Telegram solo acepta direcciones https y la de la app es {$url}. Revisa APP_URL."];
        }

        return $this->llamar('setWebhook', ['url' => $url, 'secret_token' => $tg['webhookSecret'],
            'allowed_updates' => json_encode(['callback_query']), 'drop_pending_updates' => 'true'], "Webhook registrado en {$url}. Los botones de Telegram ya funcionan.");
    }

    /** @return array{0: bool, 1: string} */
    public function quitar(): array
    {
        return $this->llamar('deleteWebhook', [], 'Webhook dado de baja: los botones de Telegram dejan de funcionar.');
    }

    /** @return array{0: bool, 1: string} */
    public function estado(): array
    {
        $token = $this->reglas->telegram()['botToken'];
        if ($token === '') {
            return [false, 'Falta el token del bot.'];
        }
        try {
            $r = (array) Http::timeout(10)->get("https://api.telegram.org/bot{$token}/getWebhookInfo")->json('result');
        } catch (Throwable $e) {
            return [false, 'No se pudo contactar con Telegram.'];
        }
        if (($r['url'] ?? '') === '') {
            return [true, 'No hay webhook registrado.'];
        }

        return [true, 'Webhook: '.$r['url'].(! empty($r['last_error_message']) ? ' · último error: '.$r['last_error_message'] : ' · sin errores')];
    }

    /** @return array{0: bool, 1: string} */
    private function llamar(string $metodo, array $datos, string $ok): array
    {
        $token = $this->reglas->telegram()['botToken'];
        if ($token === '') {
            return [false, 'Falta el token del bot.'];
        }
        try {
            $res = Http::asForm()->timeout(10)->post("https://api.telegram.org/bot{$token}/{$metodo}", $datos);
        } catch (Throwable $e) {
            return [false, 'No se pudo contactar con Telegram.'];
        }

        return $res->successful() ? [true, $ok] : [false, 'Telegram respondió: '.($res->json('description') ?: 'error '.$res->status())];
    }
}
