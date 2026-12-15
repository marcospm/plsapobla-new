<?php

namespace App\Http\Controllers;

use App\Services\TelegramBotService;
use App\Support\Reglas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Entrada de Telegram cuando alguien pulsa un botón del bot. Solo se atiende si llega
 * la clave del webhook (Configuraciones → Telegram); sin clave configurada está cerrado.
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramBotService $bot, Reglas $reglas): JsonResponse
    {
        $clave = $reglas->telegram()['webhookSecret'];
        if ($clave === '' || ! hash_equals($clave, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))) {
            abort(403);
        }
        try {
            $bot->procesar($request->json()->all());
        } catch (Throwable $e) {
            // Siempre 200: si no, Telegram repite la misma pulsación una y otra vez.
            report($e);
        }

        return response()->json(['ok' => true]);
    }
}
