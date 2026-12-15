<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Avisos;
use App\Support\ErrorNegocio;
use App\Support\Reglas;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Botones de los mensajes de Telegram (webhook). De momento atiende los cambios de turno:
 *  cy|D|id|pid aceptar (compañero) · cy|S|id|pid aprobar (responsable)
 *  cn|…  pide confirmar el rechazo · cr|… rechaza · cb|… vuelve a los botones del principio.
 *
 * Antes de actuar se relee la solicitud en la base y, si ya no está pendiente de esa persona, no se toca.
 * Después se vuelve a leer y solo se da por hecho lo que de verdad ha quedado guardado.
 */
class TelegramBotService
{
    private const PENDIENTE = ['D' => 'pendiente_destinatario', 'S' => 'pendiente_aprobaciones'];

    public function __construct(private CambioTurnoService $cambios, private Avisos $avisos, private Reglas $reglas) {}

    /** @param  array<string, mixed>  $update */
    public function procesar(array $update): void
    {
        $cq = $update['callback_query'] ?? null;
        if (! is_array($cq) || ! isset($cq['id'], $cq['data'])) {
            return;
        }
        $partes = explode('|', (string) $cq['data']);
        if (count($partes) !== 4 || ! in_array($partes[0], ['cy', 'cn', 'cr', 'cb'], true) || ! isset(self::PENDIENTE[$partes[1]])) {
            $this->responder($cq, 'Este botón todavía no funciona desde Telegram. Hazlo desde la app.', true);

            return;
        }
        [$accion, $papel, $id, $pid] = [$partes[0], $partes[1], (int) $partes[2], (int) $partes[3]];

        $p = Policia::find($pid);
        if (! $p || $p->eliminado || ! $p->activo || ! $this->esSuChat($p, $cq)) {
            Log::warning('Botón de Telegram pulsado desde un chat que no es el del agente', ['agente' => $pid, 'from' => $cq['from']['id'] ?? null]);
            $this->responder($cq, 'Este botón no es para ti.', true);

            return;
        }
        Auth::setUser($p);

        // Comprobación previa en la base: ¿sigue pendiente de esta persona?
        $s = $this->cambios->find($id);
        if (! $s || ! $this->sigueSiendoSuyo($s, $papel, $p)) {
            $estado = $s ? $this->etiqueta($s) : 'ya no existe';
            $this->responder($cq, "Este cambio ya no está pendiente de ti ({$estado}). No se ha hecho nada.", true);
            $this->cerrar($cq, "ℹ️ Ya no estaba pendiente de ti: {$estado}. No se ha hecho nada.");

            return;
        }

        match ($accion) {
            'cn' => $this->pedirConfirmacion($cq, $papel, $id, $pid),
            'cb' => $this->botones($cq, $this->tecladoInicial($papel, $id, $pid)),
            'cy' => $this->aceptar($cq, $papel, $p, $id),
            'cr' => $this->rechazar($cq, $papel, $p, $id),
        };
    }

    private function aceptar(array $cq, string $papel, Policia $p, int $id): void
    {
        try {
            $papel === 'D' ? $this->cambios->aceptar($p, $id) : $this->cambios->aprobar($p, $id);
        } catch (ErrorNegocio $e) {
            $this->responder($cq, 'No se ha podido: '.$e->getMessage(), true);

            return;
        }

        // Comprobación posterior: solo se confirma lo que ha quedado guardado.
        $s = $this->cambios->find($id);
        $hecho = $s && ($papel === 'D'
            ? $s->aceptada_destinatario_en && in_array($s->estado, ['pendiente_aprobaciones', 'aprobada'], true)
            : $s->estado === 'aprobada' && (int) $s->aprobacion_supervisor_solicitante_por_id === (int) $p->id);
        if (! $hecho) {
            Log::warning('Telegram: aceptar un cambio no quedó guardado', ['cambio' => $id, 'agente' => $p->id, 'estado' => $s?->estado]);
            $this->responder($cq, 'No se ha podido confirmar en el cuadrante. Revísalo en la app.', true);
            $this->cerrar($cq, '⚠️ No se ha podido confirmar. Revísalo en la app.');

            return;
        }
        $verbo = $papel === 'D' ? 'Aceptado' : 'Aprobado';
        $this->responder($cq, "{$verbo}. Estado: ".$this->etiqueta($s).'.');
        $this->cerrar($cq, "✅ {$verbo} desde Telegram · comprobado: ".$this->etiqueta($s).'.');
    }

    private function rechazar(array $cq, string $papel, Policia $p, int $id): void
    {
        try {
            $this->cambios->rechazar($p, $id, 'Rechazado desde Telegram.');
        } catch (ErrorNegocio $e) {
            $this->responder($cq, 'No se ha podido: '.$e->getMessage(), true);

            return;
        }

        $s = $this->cambios->find($id);
        if (! $s || $s->estado !== 'rechazada' || (int) $s->rechazada_por_id !== (int) $p->id) {
            Log::warning('Telegram: rechazar un cambio no quedó guardado', ['cambio' => $id, 'agente' => $p->id, 'estado' => $s?->estado]);
            $this->responder($cq, 'No se ha podido confirmar el rechazo. Revísalo en la app.', true);
            $this->cerrar($cq, '⚠️ No se ha podido confirmar el rechazo. Revísalo en la app.');

            return;
        }
        $this->responder($cq, 'Rechazado.');
        $this->cerrar($cq, '❌ Rechazado desde Telegram · comprobado: '.$this->etiqueta($s).'.');
    }

    private function pedirConfirmacion(array $cq, string $papel, int $id, int $pid): void
    {
        $this->responder($cq, '¿Seguro que quieres rechazarlo?');
        $this->botones($cq, ['inline_keyboard' => [[
            ['text' => '❌ Sí, rechazar', 'callback_data' => "cr|{$papel}|{$id}|{$pid}"],
            ['text' => '↩️ No, volver', 'callback_data' => "cb|{$papel}|{$id}|{$pid}"],
        ]]]);
    }

    /** Botones con los que sale el mensaje (los mismos que pone CambioTurnoService). */
    public static function tecladoInicial(string $papel, int $id, int $pid): array
    {
        return ['inline_keyboard' => [[
            ['text' => $papel === 'D' ? '✅ Aceptar' : '✅ Aprobar', 'callback_data' => "cy|{$papel}|{$id}|{$pid}"],
            ['text' => '❌ Rechazar', 'callback_data' => "cn|{$papel}|{$id}|{$pid}"],
        ]]];
    }

    private function sigueSiendoSuyo(object $s, string $papel, Policia $p): bool
    {
        if ($s->estado !== self::PENDIENTE[$papel]) {
            return false;
        }

        return $papel === 'D' ? $this->cambios->puedeAceptar($s, $p) : $this->cambios->puedeAprobar($s, $p);
    }

    /**
     * Quien pulsa tiene que ser el agente: su chat de Telegram (el del perfil o el de respaldo).
     * En modo prueba todos los mensajes van al chat de pruebas, así que también vale ese chat.
     */
    private function esSuChat(Policia $p, array $cq): bool
    {
        $from = (string) ($cq['from']['id'] ?? '');
        $chat = (string) ($cq['message']['chat']['id'] ?? '');
        if ($from === '') {
            return false;
        }
        $suyos = array_filter([Reglas::chatId($p->telegram_chat_id), $this->reglas->chatIdRespaldo((int) $p->id)]);
        if (in_array($from, $suyos, true)) {
            return true;
        }
        $tg = $this->reglas->telegram();

        return $tg['redirectAll'] && $tg['redirectChatId'] !== null && $chat === $tg['redirectChatId'];
    }

    private function etiqueta(object $s): string
    {
        return mb_strtolower(CambioTurnoService::ESTADOS[$s->estado][0] ?? $s->estado);
    }

    private function responder(array $cq, string $texto, bool $alerta = false): void
    {
        $this->avisos->api('answerCallbackQuery', ['callback_query_id' => $cq['id'], 'text' => mb_substr($texto, 0, 190), 'show_alert' => $alerta ? 'true' : 'false']);
    }

    private function botones(array $cq, array $teclado): void
    {
        if ($m = $this->mensaje($cq)) {
            $this->avisos->api('editMessageReplyMarkup', $m + ['reply_markup' => $teclado]);
        }
    }

    /** Añade el resultado al mensaje y le quita los botones. */
    private function cerrar(array $cq, string $resultado): void
    {
        if ($m = $this->mensaje($cq)) {
            $texto = trim((string) ($cq['message']['text'] ?? ''));
            $this->avisos->api('editMessageText', $m + ['text' => mb_substr($texto, 0, 3800)."\n\n".$resultado]);
        }
    }

    /** @return array{chat_id: string, message_id: int}|null */
    private function mensaje(array $cq): ?array
    {
        $chat = $cq['message']['chat']['id'] ?? null;
        $msg = $cq['message']['message_id'] ?? null;

        return $chat !== null && $msg !== null ? ['chat_id' => (string) $chat, 'message_id' => (int) $msg] : null;
    }
}
