<?php

namespace App\Console\Commands;

use App\Services\AvisosTurnosExtraService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('turnos-extra:avisos')]
#[Description('Avisos de cada mañana de los turnos extra: recordatorio de la víspera del plazo, turnos que no han tocado (si el reparto quedó a medias) y plazos terminados. La lanza el job «avisos-turnos-extra» de app.yaml.')]
class AvisosTurnosExtra extends Command
{
    public function handle(AvisosTurnosExtraService $servicio): int
    {
        try {
            $n = $servicio->enviar();
            $this->info("Avisados: {$n['recordatorios']} por el plazo, {$n['noAsignados']} sin turno y {$n['finDePlazo']} de los que reparten.");
        } catch (Throwable $e) {
            report($e);
            $this->error('No se pudieron enviar los avisos: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
