<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Festivos de ámbito general de las Illes Balears para 2027 (estatales y autonómicos), según la resolución
 * publicada en el BOIB de 29 de septiembre de 2026. Se añaden a Configuraciones → Festivos y eventos
 * (meta.rules.diasEspeciales) sin tocar los que ya hubiera. Los locales de Sa Pobla no se incluyen.
 */
return new class extends Migration
{
    /** @var array<string, string> fecha => etiqueta */
    public const FESTIVOS = [
        '2027-01-01' => 'Año Nuevo',
        '2027-01-06' => 'Epifanía del Señor',
        '2027-03-01' => 'Día de las Illes Balears',
        '2027-03-25' => 'Jueves Santo',
        '2027-03-26' => 'Viernes Santo',
        '2027-03-29' => 'Lunes de Pascua',
        '2027-05-01' => 'Fiesta del Trabajo',
        '2027-10-12' => 'Fiesta Nacional de España',
        '2027-11-01' => 'Todos los Santos',
        '2027-12-06' => 'Día de la Constitución',
        '2027-12-08' => 'Inmaculada Concepción',
        '2027-12-25' => 'Navidad',
    ];

    public function up(): void
    {
        $this->cambiar(function (array $dias): array {
            foreach (self::FESTIVOS as $fecha => $etiqueta) {
                $dias["{$fecha}|festivo"] ??= ['fecha' => $fecha, 'tipo' => 'festivo', 'etiqueta' => $etiqueta];
            }

            return $dias;
        });
    }

    public function down(): void
    {
        $this->cambiar(function (array $dias): array {
            foreach (self::FESTIVOS as $fecha => $etiqueta) {
                if (($dias["{$fecha}|festivo"]['etiqueta'] ?? null) === $etiqueta) {
                    unset($dias["{$fecha}|festivo"]);
                }
            }

            return $dias;
        });
    }

    /**
     * @param  callable(array<string, array{fecha: string, tipo: string, etiqueta: string}>): array<string, array{fecha: string, tipo: string, etiqueta: string}>  $fn
     */
    private function cambiar(callable $fn): void
    {
        if (! DB::table('cuadrante_app_state')->where('id', 1)->exists()) {
            return;
        }

        DB::transaction(function () use ($fn) {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            $payload = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;

            // Mismo formato que guarda Configuraciones: clave «fecha|tipo», ordenado por fecha.
            $dias = [];
            foreach ((array) ($payload['meta']['rules']['diasEspeciales'] ?? []) as $d) {
                $f = substr((string) ($d['fecha'] ?? ''), 0, 10);
                $tipo = ($d['tipo'] ?? '') === 'evento' ? 'evento' : 'festivo';
                $dias["{$f}|{$tipo}"] = ['fecha' => $f, 'tipo' => $tipo, 'etiqueta' => (string) ($d['etiqueta'] ?? '')];
            }
            $dias = $fn($dias);
            ksort($dias);

            $payload['meta']['rules']['diasEspeciales'] = array_values($dias);
            DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
        });
    }
};
