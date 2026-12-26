<?php

namespace App\Console\Commands;

use App\Services\AvisosTurnoService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('avisos:turno')]
#[Description('Envía los avisos automáticos que tocan ahora: órdenes e instrucciones antes del turno, parte diario antes de acabar e informe semanal los domingos a las 19:30.')]
class AvisosTurno extends Command
{
    public function handle(AvisosTurnoService $servicio): int
    {
        try {
            foreach ($servicio->enviarPendientes() as $a) {
                $this->line("{$a['tipo']} {$a['fecha']} {$a['turno']}: {$a['destinatarios']} agentes");
            }
        } catch (Throwable $e) {
            report($e);
            $this->error('No se pudieron enviar los avisos del turno: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
