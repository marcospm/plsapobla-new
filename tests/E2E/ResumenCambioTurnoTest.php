<?php

namespace Tests\E2E;

use App\Services\CambioTurnoService;
use Illuminate\Support\Facades\DB;

/**
 * El resumen de un cambio de turno antes de aprobarlo: qué cede y recibe cada agente, cómo queda su cuadrante alrededor de
 * esos días, la dotación y si se puede aprobar. Lo que anuncia tiene que ser lo que queda en el cuadrante al aprobar.
 */
class ResumenCambioTurnoTest extends E2ETestCase
{
    private const SOL = 4;

    private const DEST = 5;

    protected function preparar(): void
    {
        $this->guardarReglas(['cambiosTurno' => ['requiereAprobacionResponsable' => true]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(150), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(150), 'fase' => 3]);
    }

    /** @return object cambio pendiente de aprobación, con las dos fechas a $min–$max días una de otra */
    private function pendiente(int $desde, int $min, int $max): object
    {
        for ($j = 0; $j < 20; $j++) {
            [$fSol, $tSol] = $this->diaTrabajo(self::SOL, $this->dia($desde), $j);
            for ($i = 0; $i < 25 && $this->tiposDia(self::DEST, $fSol) === ['libre']; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo(self::DEST, $this->dia($desde), $i);
                $lejos = abs(strtotime($fDest) - strtotime($fSol)) / 86400;
                if ($lejos < $min || $lejos > $max || $this->tiposDia(self::SOL, $fDest) !== ['libre'] || substr($fDest, 0, 4) !== substr($fSol, 0, 4)) {
                    continue;
                }
                $r = $this->como(self::SOL)->post('/cambios', ['destinatario_id' => self::DEST, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                    'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest]);
                if (session('errors') || ! str_contains((string) $r->headers->get('Location'), '/cambios/')) {
                    continue;
                }
                $id = (int) $this->ultimo('app_solicitudes_cambio')->id;
                $this->ok(self::DEST, "/cambios/{$id}/aceptar");

                return DB::table('app_solicitudes_cambio')->find($id);
            }
        }
        $this->fail('Sin días para el cambio');
    }

    /** @return array<string, mixed> */
    private function queda(object $s): array
    {
        $this->app->forgetScopedInstances();

        return app(CambioTurnoService::class)->comoQueda($s);
    }

    public function test_01_lo_que_anuncia_es_lo_que_queda_al_aprobar(): void
    {
        foreach ([[15, 7, 40, 2], [60, 1, 4, 1]] as [$desde, $min, $max, $tramos]) {
            $s = $this->pendiente($desde, $min, $max);
            $queda = $this->queda($s);
            $this->assertNull($queda['impedimento']);
            $this->assertCount(2, $queda['agentes']);
            $this->assertCount(2, $queda['dotacion']);
            $fechas = [substr($s->fecha_solicitante, 0, 10), substr($s->fecha_destinatario, 0, 10)];
            $this->assertSame([$fechas[0], $fechas[1]], [$queda['agentes'][0]['cede']['fecha'], $queda['agentes'][0]['recibe']['fecha']]);
            $this->assertSame([$fechas[1], $fechas[0]], [$queda['agentes'][1]['cede']['fecha'], $queda['agentes'][1]['recibe']['fecha']]);
            foreach ($queda['agentes'] as $a) {
                $this->assertCount($tramos, $a['tramos'], 'Dos fechas cercanas van en un solo tramo');
                $this->assertEqualsCanonicalizing($fechas, collect($a['tramos'])->flatten(1)->where('cambia', true)->pluck('fecha')->all());
            }

            $this->ok(1, "/cambios/{$s->id}/aprobar");
            // Con el cambio ya aplicado, el «ahora» de esos mismos días es lo que se había anunciado.
            $real = $this->queda($s);
            foreach ($queda['agentes'] as $k => $a) {
                foreach ($a['tramos'] as $n => $tramo) {
                    $this->assertSame(array_map(fn ($c) => $c['despues']['codigo'], $tramo), array_map(fn ($c) => $c['antes']['codigo'], $real['agentes'][$k]['tramos'][$n]));
                }
            }
            $this->assertSame(array_column($queda['dotacion'], 'despues'), array_column($real['dotacion'], 'antes'));
        }
    }

    public function test_02_la_pantalla_la_bandeja_y_la_confirmacion_lo_explican(): void
    {
        $s = $this->pendiente(90, 1, 40);
        $nums = DB::table('policias')->whereIn('id', [self::SOL, self::DEST])->pluck('numero_interno', 'id');
        $frases = CambioTurnoService::frases($s, (string) $nums[self::SOL], (string) $nums[self::DEST]);

        $html = $this->puedeVer(1, "/cambios/{$s->id}")->assertSee('Cumple las reglas de descanso y jornada')->assertSee('Quedará')->getContent();
        $this->assertMatchesRegularExpression('/data-confirmar="¿Aprobar el cambio\?[^"]*'.preg_quote($frases[0], '/').'[^"]*'.preg_quote($frases[1], '/').'/u', $html, 'La confirmación repite el cambio');
        $bandeja = $this->puedeVer(1, '/pendientes')->getContent();
        foreach ($frases as $frase) {
            $this->assertStringContainsString($frase, $bandeja, 'En su confirmación');
        }
        $this->assertGreaterThanOrEqual(2, substr_count($bandeja, 'cambio-corto-agente'), 'En la bandeja, un bloque por agente');
        // Los dos agentes ven cómo les queda, pero no la dotación.
        foreach ([self::SOL, self::DEST] as $quien) {
            $this->puedeVer($quien, "/cambios/{$s->id}")->assertSee('Quedará')->assertDontSee('id="dotacion-cambio"', false)->assertDontSee('id="cambio-veredicto"', false);
        }
    }

    public function test_03_si_ya_no_se_puede_aprobar_lo_dice_antes_de_pulsar(): void
    {
        $s = $this->pendiente(120, 1, 25);
        $f = substr($s->fecha_destinatario, 0, 10);
        DB::table('app_cuadrante_dias')->where('fecha', $f)->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', self::DEST)->select('id'))
            ->update(['tipo' => 'libre', 'turno' => null]);

        $this->assertStringContainsString('El cuadrante ha cambiado', (string) $this->queda($s)['impedimento']);
        $this->puedeVer(1, "/cambios/{$s->id}")->assertSee('Ahora mismo no se puede aprobar')->assertSee('El cuadrante ha cambiado desde que se pidió el cambio');
        $this->assertStringContainsString('El cuadrante ha cambiado', $this->rechazado(1, "/cambios/{$s->id}/aprobar"));
    }
}
