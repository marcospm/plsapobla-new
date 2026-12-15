<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ErrorNegocio;
use App\Support\RegistroErrores;
use App\Support\Reglas;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Botones de los mensajes de Telegram (webhook):
 *  Cambios de turno: cy|D|id|pid aceptar (compañero) · cy|S|id|pid aprobar (responsable)
 *    cn|…  pide confirmar el rechazo · cr|… rechaza · cb|… vuelve a los botones del principio.
 *  Turnos extra: y|L|vacante|pid apuntarse · n|L|… no apuntarse (M = otro municipio).
 *  Vestuario / armamento (V / A): my|V|id|pid aprobar · mn|… pide confirmar el rechazo · mr|… rechaza · mb|… vuelve.
 *
 * Antes de actuar se relee la solicitud en la base y, si ya no está pendiente de esa persona, no se toca.
 * Después se vuelve a leer y solo se da por hecho lo que de verdad ha quedado guardado.
 */
class TelegramBotService
{
    private const PENDIENTE = ['D' => 'pendiente_destinatario', 'S' => 'pendiente_aprobaciones'];

    /** Letra del botón ↔ tipo de material. */
    private const MATERIAL = ['V' => 'vestuario', 'A' => 'armamento'];

    public function __construct(private CambioTurnoService $cambios, private TurnoExtraService $extras, private TurnoMunicipalService $municipales,
        private MaterialService $material, private Avisos $avisos, private Reglas $reglas) {}

    /**
     * Cualquier fallo inesperado también se cuenta en Telegram (si no, el botón se queda pensando)
     * y no se da nada por hecho: se pide revisarlo en la app.
     *
     * @param  array<string, mixed>  $update
     */
    public function procesar(array $update): void
    {
        $cq = $update['callback_query'] ?? null;
        if (! is_array($cq) || ! isset($cq['id'], $cq['data'])) {
            return;
        }
        try {
            $this->atender($cq);
        } catch (Throwable $e) {
            report($e);
            $ref = RegistroErrores::ref();
            $this->responder($cq, "⚠️ Error: no se ha podido hacer (ref. {$ref}). Revísalo en la app.", true);
            $this->cerrar($cq, "⚠️ Error: no se ha podido hacer (ref. {$ref}). No se da nada por hecho: revísalo en la app.");
        }
    }

    /** @param  array<string, mixed>  $cq */
    private function atender(array $cq): void
    {
        $partes = explode('|', (string) $cq['data']);
        $esCambio = count($partes) === 4 && in_array($partes[0], ['cy', 'cn', 'cr', 'cb'], true) && isset(self::PENDIENTE[$partes[1]]);
        $esExtra = count($partes) === 4 && in_array($partes[0], ['y', 'n'], true) && in_array($partes[1], ['L', 'M'], true);
        $esMaterial = count($partes) === 4 && in_array($partes[0], ['my', 'mn', 'mr', 'mb'], true) && isset(self::MATERIAL[$partes[1]]);
        if (! $esCambio && ! $esExtra && ! $esMaterial) {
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
        if ($esExtra) {
            $this->turnoExtra($cq, $accion === 'y', $papel, $id, $p);

            return;
        }
        if ($esMaterial) {
            $this->material($cq, $accion, $papel, $id, $p);

            return;
        }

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

    /** Botones de una petición de vestuario o armamento para el responsable. */
    public static function tecladoMaterial(string $tipo, int $id, int $pid): array
    {
        $l = array_search($tipo, self::MATERIAL, true);

        return ['inline_keyboard' => [[
            ['text' => '✅ Aprobar', 'callback_data' => "my|{$l}|{$id}|{$pid}"],
            ['text' => '❌ Rechazar', 'callback_data' => "mn|{$l}|{$id}|{$pid}"],
        ]]];
    }

    /**
     * Aprobar o rechazar una petición de material. Antes se mira en la base si sigue pendiente de esta persona
     * (puede haberla cancelado quien la pidió); después se relee y solo se confirma lo guardado.
     */
    private function material(array $cq, string $accion, string $letra, int $id, Policia $p): void
    {
        $tipo = self::MATERIAL[$letra];
        $s = $this->material->find($tipo, $id);
        if (! $s || ! $this->material->puedeResolver($tipo, $s, $p)) {
            $estado = $s ? mb_strtolower(Ausencias::ESTADOS[$s->estado][0] ?? $s->estado) : 'ya no existe';
            $this->responder($cq, "Esta petición ya no está pendiente de ti ({$estado}). No se ha hecho nada.", true);
            $this->cerrar($cq, "ℹ️ Ya no estaba pendiente de ti: {$estado}. No se ha hecho nada.");

            return;
        }
        if ($accion === 'mn') {
            $this->responder($cq, '¿Seguro que quieres rechazarla?');
            $this->botones($cq, ['inline_keyboard' => [[
                ['text' => '❌ Sí, rechazar', 'callback_data' => "mr|{$letra}|{$id}|{$p->id}"],
                ['text' => '↩️ No, volver', 'callback_data' => "mb|{$letra}|{$id}|{$p->id}"],
            ]]]);

            return;
        }
        if ($accion === 'mb') {
            $this->botones($cq, self::tecladoMaterial($tipo, $id, (int) $p->id));

            return;
        }
        $aprobar = $accion === 'my';
        try {
            $this->material->resolver($tipo, $p, $id, $aprobar, $aprobar ? null : 'Rechazada desde Telegram.');
        } catch (ErrorNegocio $e) {
            $this->responder($cq, 'No se ha podido: '.$e->getMessage(), true);
            $this->cerrar($cq, '⛔ No se ha podido: '.$e->getMessage());

            return;
        }
        $s = $this->material->find($tipo, $id);
        $hecho = $s && ($aprobar ? $s->estado === 'aprobada' && (int) $s->aprobada_por_id === (int) $p->id
            : $s->estado === 'rechazada' && (int) $s->rechazada_por_id === (int) $p->id);
        if (! $hecho) {
            Log::warning('Telegram: resolver una petición de material no quedó guardado', ['tipo' => $tipo, 'id' => $id, 'agente' => $p->id, 'estado' => $s?->estado]);
            $this->responder($cq, 'No se ha podido confirmar. Revísalo en la app.', true);
            $this->cerrar($cq, '⚠️ No se ha podido confirmar. Revísalo en la app.');

            return;
        }
        $this->responder($cq, $aprobar ? 'Aprobada.' : 'Rechazada.');
        $this->cerrar($cq, ($aprobar ? '✅ Aprobada' : '❌ Rechazada').' desde Telegram · comprobado.');
    }

    /** Botones del anuncio de un turno extra. $origen: L (Sa Pobla) o M (otro municipio). */
    public static function tecladoExtra(string $origen, int $id, int $pid): array
    {
        return ['inline_keyboard' => [[
            ['text' => '✅ Apuntarse', 'callback_data' => "y|{$origen}|{$id}|{$pid}"],
            ['text' => '❌ No apuntarse', 'callback_data' => "n|{$origen}|{$id}|{$pid}"],
        ]]];
    }

    /**
     * Apuntarse o declinar un turno extra. Antes se mira en la base si sigue abierto y si ya estaba apuntado;
     * después se vuelve a leer y solo se confirma si la inscripción ha quedado guardada.
     */
    private function turnoExtra(array $cq, bool $apuntarse, string $origen, int $id, Policia $p): void
    {
        $estado = $this->estadoExtra($origen, $id, $p);
        if ($estado === null) {
            $this->responder($cq, 'Este turno extra ya no existe.', true);
            $this->cerrar($cq, 'ℹ️ Este turno extra ya no existe. No se ha hecho nada.');

            return;
        }
        if ($estado['apuntado']) {
            $this->responder($cq, 'Ya estás apuntado. Para borrarte, entra en la app.', true);
            $this->cerrar($cq, '✅ Ya estabas apuntado (comprobado). Para borrarte, entra en la app.');

            return;
        }
        if (! $apuntarse) {
            $this->responder($cq, 'De acuerdo, no te apuntas.');
            $this->cerrar($cq, '❌ No te has apuntado. Si cambias de idea, entra en la app.');

            return;
        }
        if ($estado['cerrado']) {
            $this->responder($cq, "No te puedes apuntar: {$estado['cerrado']}.", true);
            $this->cerrar($cq, "ℹ️ No te has apuntado: {$estado['cerrado']}.");

            return;
        }
        try {
            $origen === 'L' ? $this->extras->inscribirse($p, $id) : $this->municipales->inscribirse($p, $id);
        } catch (ErrorNegocio $e) {
            $this->responder($cq, $e->getMessage(), true);
            $this->cerrar($cq, '⛔ '.$e->getMessage());

            return;
        }

        if (! ($this->estadoExtra($origen, $id, $p)['apuntado'] ?? false)) {
            Log::warning('Telegram: la inscripción a un turno extra no quedó guardada', ['origen' => $origen, 'id' => $id, 'agente' => $p->id]);
            $this->responder($cq, 'No se ha podido confirmar la inscripción. Revísalo en la app.', true);
            $this->cerrar($cq, '⚠️ No se ha podido confirmar la inscripción. Revísalo en la app.');

            return;
        }
        $this->responder($cq, 'Apuntado.');
        $this->cerrar($cq, '✅ Te has apuntado desde Telegram · comprobado. La asignación se hace por prioridad; te avisaremos.');
    }

    /**
     * Lo que hay ahora en la base: ¿está apuntado? ¿está cerrado y por qué? null si no existe.
     *
     * @return array{apuntado: bool, cerrado: ?string}|null
     */
    private function estadoExtra(string $origen, int $id, Policia $p): ?array
    {
        if ($origen === 'L') {
            $g = $this->extras->grupo($id);
            if (! $g) {
                return null;
            }
            $asignado = $g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === (int) $p->id);

            return ['apuntado' => $asignado || $this->extras->estaInscrito($g, (int) $p->id),
                'cerrado' => $g['estado'] === 'cubierto' ? 'ya está cubierto' : (! TurnoExtraService::plazoAbierto($g['limite']) ? 'el plazo ha terminado' : null)];
        }
        $t = $this->municipales->find($id);
        if (! $t) {
            return null;
        }
        $insc = $this->municipales->inscripciones($id);
        $mia = $insc->firstWhere('policia_id', $p->id);
        $estado = TurnoMunicipalService::estado($t, $insc);

        return ['apuntado' => $mia && in_array($mia->estado, ['inscrito', 'asignado'], true),
            'cerrado' => $estado === 'cerrado' ? 'ya no está disponible' : ($estado === 'cubierto' ? 'ya está cubierto' : (! TurnoExtraService::plazoAbierto($t->inscripcion_hasta) ? 'el plazo ha terminado' : null))];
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
