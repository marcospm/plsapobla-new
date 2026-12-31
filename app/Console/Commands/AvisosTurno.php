<?php

namespace App\Console\Commands;

use App\Services\AvisosTurnoService;
use App\Services\HojaHorasExtraService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('avisos:turno')]
#[Description('Envía los avisos automáticos que tocan ahora: órdenes e instrucciones antes del turno, parte diario antes de acabar, informe de fin de semana el día y a la hora elegidos y hojas de horas extra pendientes de enviar.')]
class AvisosTurno extends Command
{
    public function handle(AvisosTurnoService $servicio, HojaHorasExtraService $hojas): int
    {
        try {
            foreach ($servicio->enviarPendientes() as $a) {
                $this->line("{$a['tipo']} {$a['fecha']} {$a['turno']}: {$a['destinatarios']} agentes");
            }
            $this->line('hojas de horas extra pendientes: '.$hojas->avisarQueFaltan().' avisos');
        } catch (Throwable $e) {
            report($e);
            $this->error('No se pudieron enviar los avisos del turno: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
