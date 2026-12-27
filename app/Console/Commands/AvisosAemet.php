<?php

namespace App\Console\Commands;

use App\Services\AvisosAemetService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('avisos:aemet')]
#[Description('Mira si AEMET tiene avisos que afecten a sa Pobla: notifica los nuevos y retira los que ya no están en vigor. La lanza el job «avisos-aemet» de app.yaml.')]
class AvisosAemet extends Command
{
    public function handle(AvisosAemetService $servicio): int
    {
        try {
            $r = $servicio->revisar();
        } catch (Throwable $e) {
            report($e);
            $this->error('No se pudieron guardar los avisos de AEMET: '.$e->getMessage());

            return self::FAILURE;
        }
        if ($r === null) {
            $this->error('AEMET no responde ahora: se volverá a intentar en la siguiente revisión.');

            return self::FAILURE;
        }
        $this->info("Avisos de AEMET para sa Pobla: {$r['vigentes']} ({$r['nuevos']} nuevos).");

        return self::SUCCESS;
    }
}
