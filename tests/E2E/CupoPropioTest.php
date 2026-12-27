<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\ApService;
use App\Services\PoliciaAdminService;
use App\Services\VacacionesService;
use Illuminate\Support\Facades\DB;

/**
 * Cupo de AP, vacaciones y compensación cuando los pone quien edita (cuadrante general o en nombre del agente):
 * si no le quedan, el mensaje dice que primero le aumente el cupo. Quien ya lo superaba (ajustes a mano de antes)
 * pasa a tener un cupo propio igual a lo que ya tiene.
 */
class CupoPropioTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    public function test_sin_cupo_quien_edita_el_cuadrante_sabe_que_primero_debe_aumentarlo(): void
    {
        [$f] = $this->diaTrabajo(self::AGENTE, $this->dia(30));
        $anio = (int) substr($f, 0, 4);
        DB::table('app_cuotas')->updateOrInsert(['policia_id' => self::AGENTE, 'anio' => $anio], ['id' => 9001, 'dias_ap' => 0, 'dias_vacaciones' => 0]);
        DB::table('policias')->where('id', self::AGENTE)->update(['dias_compensacion' => 0, 'dias_ap_defecto' => null]);

        $vac = $this->rechazado(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'vacaciones']);
        $this->assertStringContainsString("auméntale el cupo de vacaciones de {$anio} en su ficha", $vac);
        [$fAp] = $this->diaTrabajo(self::AGENTE, $this->dia(10));
        $anioAp = (int) substr($fAp, 0, 4);
        DB::table('app_cuotas')->updateOrInsert(['policia_id' => self::AGENTE, 'anio' => $anioAp], ['id' => 9002, 'dias_ap' => 0, 'dias_vacaciones' => 0]);
        // Tampoco del anterior, que es el que se gasta primero.
        DB::table('app_cuotas')->updateOrInsert(['policia_id' => self::AGENTE, 'anio' => $anioAp - 1], ['id' => 9003, 'dias_ap' => 0, 'dias_vacaciones' => 0]);
        $ap = $this->rechazado(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $fAp, 'modo' => 'ap', 'motivo' => 'Asunto familiar']);
        $this->assertStringContainsString("auméntale el cupo de AP de {$anioAp}", $ap);
        $comp = $this->rechazado(1, '/compensacion', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $this->diaTrabajo(self::AGENTE, $this->dia(30))[1], 'motivo' => '']);
        $this->assertStringContainsString('primero añádele días en Días de compensación', $comp);

        // El propio agente sigue viendo el mensaje de siempre, sin la pista para quien edita.
        $propio = $this->rechazado(self::AGENTE, '/vacaciones', ['fecha_inicio' => $f, 'fecha_fin' => $f]);
        $this->assertStringContainsString('No te quedan días de vacaciones', $propio);
        $this->assertStringNotContainsString('auméntale', $propio);

        // Con el cupo aumentado, ya entra.
        DB::table('app_cuotas')->where('policia_id', self::AGENTE)->where('anio', $anio)->update(['dias_vacaciones' => 5]);
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'vacaciones']);
    }

    public function test_quien_ya_superaba_el_cupo_pasa_a_tener_uno_propio_igual_a_lo_que_tiene(): void
    {
        $pid = 6;
        $anio = (int) date('Y') + 1;
        DB::table('app_cuotas')->where('policia_id', $pid)->delete();
        DB::table('policias')->where('id', $pid)->update(['dias_ap_defecto' => null, 'dias_compensacion' => 1]);
        $p = Policia::find($pid);
        $cupo = app(VacacionesService::class)->maxDiasAnuales($p, $anio);
        $apTotal = app(ApService::class)->totalDias($p, $anio);
        foreach (range(1, $cupo + 3) as $i) {
            $f = sprintf('%d-%02d-%02d', $anio, intdiv($i - 1, 28) + 1, ($i - 1) % 28 + 1);
            DB::table('app_solicitudes_vacaciones')->insert(['id' => 90000 + $i, 'solicitante_id' => $pid, 'anio' => $anio, 'mes' => (int) substr($f, 5, 2), 'fecha_inicio' => $f, 'fecha_fin' => $f,
                'dias_bloque' => 1, 'estado' => 'aprobada', 'creado_en' => now()]);
        }
        foreach ([1, 2] as $i) {
            DB::table('app_solicitudes_compensacion')->insert(['id' => 90000 + $i, 'solicitante_id' => $pid, 'fecha' => "{$anio}-03-0{$i}", 'turno' => 'dia', 'estado' => 'aprobada', 'creado_en' => now()]);
        }

        (require database_path('migrations/2026_12_21_140337_cupo_propio_a_quien_ya_lo_supera.php'))->up();

        $p->refresh();
        $this->assertSame($cupo + 3, app(VacacionesService::class)->maxDiasAnuales($p, $anio));
        $this->assertSame(0, app(VacacionesService::class)->diasRestantes($p, $anio));
        $this->assertSame($apTotal, app(ApService::class)->totalDias($p, $anio), 'El AP no se toca si no lo superaba');
        $this->assertSame(2, (int) $p->dias_compensacion);

        // Y queda marcado como cupo propio, como si el administrador lo hubiera puesto en la ficha (con su auditoría).
        (require database_path('migrations/2026_12_21_144622_cupo_propio_marcado_como_desde_la_ficha.php'))->up();
        $p->refresh();
        $this->assertTrue(PoliciaAdminService::tieneCuotaPropia($p));
        $this->assertNull($p->dias_ap_defecto, 'El AP no superaba: no se toca');
        $this->assertSame($cupo + 3, (int) $p->bloques_anuales_defecto * (int) $p->dias_por_bloque);
        $this->assertSame($cupo + 3, app(VacacionesService::class)->maxDiasAnuales($p, $anio));
        $this->assertSame(0, app(VacacionesService::class)->diasRestantes($p, $anio));
        $aud = DB::table('app_auditoria')->where('objetivo_id', $pid)->where('accion', 'update')->latest('id')->first();
        $this->assertNotNull($aud);
        $this->assertSame('admin', DB::table('policias')->where('id', $aud->actor_id)->value('username'));
        $this->assertStringContainsString('Cupo propio de Nº', $aud->resumen);
        $this->puedeVer(1, "/policias/{$pid}")->assertSee('Tiene cuota propia', false);

        // Volver a ejecutarla no cambia nada más.
        $n = DB::table('app_auditoria')->where('objetivo_id', $pid)->where('accion', 'update')->count();
        (require database_path('migrations/2026_12_21_144622_cupo_propio_marcado_como_desde_la_ficha.php'))->up();
        $this->assertSame($n, DB::table('app_auditoria')->where('objetivo_id', $pid)->where('accion', 'update')->count());
    }
}
