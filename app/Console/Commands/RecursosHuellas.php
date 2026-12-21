<?php

namespace App\Console\Commands;

use App\Support\Recurso;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('recursos:huellas')]
#[Description('Calcula la huella (?v=) de cada CSS, JS e imagen de public/ y la guarda para no calcularla en cada visita. Se ejecuta al construir en Wasmer.')]
class RecursosHuellas extends Command
{
    public function handle(): int
    {
        $huellas = Recurso::calcularTodas();
        $archivo = Recurso::archivoHuellas();
        file_put_contents($archivo, '<?php return '.var_export($huellas, true).';'.PHP_EOL);
        $this->line(count($huellas).' huellas guardadas en '.$archivo);

        return self::SUCCESS;
    }
}
