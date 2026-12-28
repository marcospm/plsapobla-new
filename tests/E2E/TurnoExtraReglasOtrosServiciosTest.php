<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\TurnoExtraService;
use App\Services\TurnoMunicipalService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Los turnos extra respetan las reglas de jornada también con lo que no sale como turno en el cuadrante: un turno de otro
 * municipio ya asignado, una ausencia y, al cambiar la fecha de un turno ya asignado, las del agente en el día nuevo.
 */
class TurnoExtraReglasOtrosServiciosTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    private function municipal(string $fecha, string $desde, string $hasta): int
    {
        return app(TurnoMunicipalService::class)->crear(Policia::find(1), ['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => $fecha, 'fecha_fin' => $fecha,
            'hora_inicio' => $desde, 'hora_fin' => $hasta, 'detalle' => 'Feria', 'inscripcion_hasta' => $this->plazo()]);
    }

    /** @return array<string, mixed> */
    private function datos(string $fecha): array
    {
        return ['fecha' => $fecha, 'modalidad' => 'turno12', 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()];
    }

    public function test_01_un_turno_de_otro_municipio_asignado_cuenta_como_jornada(): void
    {
        $f = $this->diaLibreHolgado(5, $this->dia(20));
        $agente = Policia::find(5);
        $svc = app(TurnoMunicipalService::class);
        $svc->asignarManual(Policia::find(1), $this->municipal($f, '10:00', '14:00'), 5);
        $motivo = fn (string $turno) => app(TurnoExtraService::class)->validar($f, $turno, $agente)['motivo'] ?? null;
        $muro = 'Tiene un turno extra en Muro el '.Fechas::corta($f).' de 10:00 a 14:00: ';
        $this->assertSame("{$muro}se pisan", $motivo('dia'));
        $this->assertSame("{$muro}solo quedarían 4 h de descanso (mínimo 11 h)", $motivo('noche'));
        $this->assertNull($motivo('extra@14:00-20:00'), 'Uno detrás de otro, 10 h');

        $otro = $svc->find($this->municipal($f, '12:00', '16:00'));
        $this->assertStringContainsString('se pisan', (string) $svc->motivoNoPuedeApuntarse($otro, $agente));
        $this->assertNull($svc->motivoNoPuedeApuntarse($otro, Policia::find(6)));
    }

    public function test_02_no_puede_apuntarse_a_otro_municipio_estando_de_vacaciones(): void
    {
        [$f] = $this->diaTrabajo(6, $this->dia(40));
        $svc = app(TurnoMunicipalService::class);
        $turno = $svc->find($this->municipal($f, '10:00', '14:00'));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 6, 'fecha' => $f, 'modo' => 'vacaciones']);
        $this->assertSame('No puedes apuntarte a este turno extra: vacaciones el '.Fechas::corta($f).'.', $svc->motivoNoPuedeApuntarse($turno, Policia::find(6)));
    }

    public function test_03_al_cambiar_la_fecha_de_un_turno_asignado_se_miran_sus_ausencias_y_sus_horas_de_tutor(): void
    {
        $svc = app(TurnoExtraService::class);
        $admin = Policia::find(1);
        $antes = $this->diaLibreHolgado(7, $this->dia(60));
        [$vacaciones] = $this->diaTrabajo(7, $this->dia(75));
        $tutor = $this->diaLibreHolgado(7, $this->dia(90));
        $bien = $this->diaLibreHolgado(7, $this->dia(100));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 7, 'fecha' => $vacaciones, 'modo' => 'vacaciones']);
        DB::table('app_policia_tutor')->insert(['policia_id' => 7, 'fecha_inicio' => $tutor, 'fecha_fin' => $tutor, 'hora_inicio' => '08:00', 'hora_fin' => '15:00']);
        $id = $svc->crear($admin, $this->datos($antes));
        $svc->asignar($admin, $id, 7, true);

        foreach ([$vacaciones => 'está de vacaciones', $tutor => 'es policía tutor'] as $fecha => $motivo) {
            try {
                $svc->actualizar($admin, $id, $this->datos($fecha));
                $this->fail("Se ha movido al {$fecha}, que {$motivo}");
            } catch (ErrorNegocio $e) {
                $this->assertStringContainsString($motivo, $e->getMessage());
            }
            $this->assertSame($antes, substr((string) DB::table('app_vacantes')->where('id', $id)->value('fecha'), 0, 10));
        }
        $svc->actualizar($admin, $id, $this->datos($bien));
        $this->assertSame(['trabajo:dia'], $this->tiposDia(7, $bien));
        $this->assertSame(['libre'], $this->tiposDia(7, $antes));
    }

    public function test_04_quien_ya_tiene_el_turno_no_sigue_apuntado_a_la_plaza_que_se_anade_despues(): void
    {
        $svc = app(TurnoExtraService::class);
        $admin = Policia::find(1);
        $f = $this->diaLibreHolgado(5, $this->dia(30));
        $id = $svc->crear($admin, ['plazas' => 2] + $this->datos($f));
        foreach ([5, 6, 7] as $pid) {
            $svc->inscribirse(Policia::find($pid), $id);
        }
        $svc->asignar($admin, $id, 5, true);
        $svc->asignar($admin, $id, 6, true);
        $svc->actualizar($admin, $id, ['plazas' => 3] + $this->datos($f));
        $this->assertSame([7], array_keys(TurnoExtraService::apuntados($svc->grupo($id))));
    }
}
