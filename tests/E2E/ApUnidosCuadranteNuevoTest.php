<?php

namespace Tests\E2E;

use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Máximo de dos AP unidos (Art. 42 bis.3) cuando el cuadrante es nuevo (p. ej. empieza en enero): los días anteriores,
 * sin cuadrante, no cuentan como descanso, así que el tramo unido empieza como pronto el primer día con cuadrante.
 */
class ApUnidosCuadranteNuevoTest extends E2ETestCase
{
    private const AGENTE = 4;

    private const EMPIEZA = 10;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(self::EMPIEZA), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(self::EMPIEZA), 'hasta' => $this->dia(120), 'fase' => 3]);
        DB::table('policias')->where('id', self::AGENTE)->update(['dias_ap_defecto' => 30]);
    }

    public function test_los_dias_sin_cuadrante_no_alargan_el_tramo_de_ap_unidos(): void
    {
        $empieza = $this->dia(self::EMPIEZA);
        // Un AP de antes del cuadrante nuevo (de cuando se llevaba fuera de la app): no queda unido a los de ahora.
        DB::table('app_solicitudes_ap')->insert(['solicitante_id' => self::AGENTE, 'fecha' => $this->dia(self::EMPIEZA - 5), 'turno' => 'dia', 'estado' => 'aprobada', 'creado_en' => now()]);
        $trabajo = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', self::AGENTE)->where('d.tipo', 'trabajo')->where('d.fecha', '>=', $empieza)
            ->orderBy('d.fecha')->limit(3)->get(['d.fecha', 'd.turno'])->map(fn ($d) => [substr((string) $d->fecha, 0, 10), $d->turno])->all();
        // Sus tres primeros servicios: entre ellos solo hay descansos, y antes del primero no trabaja desde que hay cuadrante.
        [[$f1, $t1], [$f2, $t2], [$f3, $t3]] = $trabajo;

        // Sus dos primeros servicios caben: el AP de antes del cuadrante no cuenta como tercero.
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f1, 'turno' => $t1, 'motivo' => 'Primero']);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Segundo']);

        // El tercer servicio sí sería el tercer AP unido; y el aviso no se va a antes del cuadrante.
        $error = $this->rechazado(self::AGENTE, '/ap', ['fecha' => $f3, 'turno' => $t3, 'motivo' => 'Tercero']);
        $this->assertStringContainsString('No se pueden juntar más de 2 AP sin trabajar ningún día entre ellos', $error);
        $this->assertStringContainsString('Con este serían 3 AP seguidos: '.Fechas::corta($f1).', '.Fechas::corta($f2).' y '.Fechas::corta($f3), $error, 'Dice cuáles son los AP');
        $this->assertStringContainsString('entre el '.Fechas::corta($empieza).' y el ', $error, 'El tramo empieza el primer día con cuadrante');
    }
}
