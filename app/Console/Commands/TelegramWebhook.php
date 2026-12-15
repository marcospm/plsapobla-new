<?php

namespace App\Console\Commands;

use App\Support\TelegramWebhookRegistro;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('telegram:webhook {--quitar : Da de baja el webhook} {--ver : Muestra cómo está}')]
#[Description('Registra en Telegram la dirección del webhook del bot (lo mismo que el botón de Configuraciones → Telegram)')]
class TelegramWebhook extends Command
{
    public function handle(TelegramWebhookRegistro $registro): int
    {
        [$ok, $mensaje] = match (true) {
            (bool) $this->option('ver') => $registro->estado(),
            (bool) $this->option('quitar') => $registro->quitar(),
            default => $registro->registrar(),
        };
        $ok ? $this->line($mensaje) : $this->error($mensaje);

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
