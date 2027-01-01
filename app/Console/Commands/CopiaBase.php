<?php

namespace App\Console\Commands;

use App\Services\CopiaBaseService;
use App\Support\Avisos;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('copia:base')]
#[Description('Copia de la base de datos (.sql.gz) y cuadrante en PDF, en Google Drive. La lanza cada madrugada el job «copia-base» de app.yaml.')]
class CopiaBase extends Command
{
    public function handle(CopiaBaseService $copias): int
    {
        try {
            $c = $copias->hacer();
        } catch (Throwable $e) {
            report($e);
            $this->error('No se pudo hacer la copia: '.CopiaBaseService::motivo($e));

            return self::FAILURE;
        }
        $this->info("Copia {$c['archivo']} en Google Drive: {$c['tablas']} tablas, {$c['filas']} filas.");
        if ($c['detalle'] !== null) {
            $this->warn('El cuadrante en PDF no se ha podido guardar: '.$c['detalle']);
        }
        // Con la copia ya hecha: si alguna vez hiciera falta uno de estos avisos, está en las copias.
        $this->info('Avisos antiguos borrados: '.Avisos::borrarAntiguos().'.');

        return self::SUCCESS;
    }
}
