<?php

namespace Tests\E2E;

use App\Services\ApService;
use Illuminate\Support\Facades\DB;

/**
 * AP (Art. 42 bis.3 del Reglamento).
 * - No hay límite de AP seguidos: se pueden pedir y aprobar aunque haya más de dos juntos.
 * - La antelación mínima no se exige en urgencias que registra el administrador o un responsable del cuadrante en
 *   nombre del agente; al agente se le dice que se ponga en contacto con ellos.
 */
class ApUnidosYUrgenciaTest extends E2ETestCase
{
    private const AGENTE = 4;

    private const ADMIN = 1;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(0), 'hasta' => $this->dia(90), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(0), 'hasta' => $this->dia(90), 'fase' => 3]);
        DB::table('policias')->where('id', self::AGENTE)->update(['dias_ap_defecto' => 30]);
    }

    private function apAprobado(string $fecha): void
    {
        DB::table('app_solicitudes_ap')->insert(['solicitante_id' => self::AGENTE, 'fecha' => $fecha, 'turno' => 'dia', 'estado' => 'aprobada', 'creado_en' => now()]);
    }

    private function sinAp(): void
    {
        DB::table('app_solicitudes_ap')->where('solicitante_id', self::AGENTE)->delete();
    }

    public function test_se_pueden_pedir_mas_de_dos_ap_seguidos(): void
    {
        $this->sinAp();
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(5));
        // Como el 64: AP con descansos en medio y dos más justo antes. No hay límite de AP seguidos.
        foreach ([6, 2, 1] as $n) {
            $this->apAprobado(date('Y-m-d', strtotime("{$f} -{$n} days")));
        }
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Cuarto AP seguido']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->ok(self::ADMIN, "/ap/{$ap->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'), 'También se aprueba');
    }

    public function test_sin_antelacion_minima_solo_en_nombre_del_agente(): void
    {
        $this->sinAp();
        $this->guardarReglas(['ap' => ['minHorasAntelacion' => 24 * 6]]);
        $this->puedeVer(self::AGENTE, '/ap/nueva')->assertSee(ApService::URGENTE);
        $this->puedeVer(self::ADMIN, '/ap/nueva')->assertSee('En nombre de otro agente no hace falta la antelación mínima');

        $registrado = false;
        foreach ([4, 3, 5, 6, 7] as $pid) {
            DB::table('policias')->where('id', $pid)->update(['dias_ap_defecto' => 30]);
            for ($saltar = 0; $saltar < 4 && ! $registrado; $saltar++) {
                [$f, $t] = $this->diaTrabajo($pid, $this->dia(1), $saltar);
                if ($f > $this->dia(4)) {
                    break;
                }
                $datos = ['fecha' => $f, 'turno' => $t, 'motivo' => 'Urgencia familiar'];
                $error = $this->rechazado($pid, '/ap', $datos);
                $this->assertStringContainsString('horas de antelación', $error);
                $this->assertStringContainsString(ApService::URGENTE, $error, 'Al agente se le dice a quién acudir');

                $this->como(self::ADMIN)->post('/ap', $datos + ['policia_id' => $pid]);
                if (session('errors') === null) {
                    $ap = $this->ultimo('app_solicitudes_ap');
                    $this->assertSame([$pid, $f, 'aprobada'], [(int) $ap->solicitante_id, substr((string) $ap->fecha, 0, 10), $ap->estado]);
                    $registrado = true;
                }
            }
            if ($registrado) {
                break;
            }
        }
        $this->assertTrue($registrado, 'El administrador registra en nombre del agente un AP sin la antelación mínima');
    }
}
