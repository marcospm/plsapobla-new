<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\CuadranteAdminService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** Los servicios especiales (horas de especialidad) aprobados llevan la misma hoja de horas extra que los turnos extra. */
class HojaTurnoEspecialTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const OTRO = 4;

    protected function preparar(): void
    {
        $this->ok(1, '/especialidades', ['codigo' => 'VIOGEN', 'nombre' => 'VioGén']);
        $this->ok(1, '/especialidades/'.$this->ultimo('app_especialidades')->id.'/asignar', ['policia_id' => self::AGENTE]);
    }

    private function reportado(string $estado = 'pendiente_aprobacion'): int
    {
        return (int) DB::table('app_solicitudes_turno_especifico')->insertGetId(['especialidad_id' => $this->ultimo('app_especialidades')->id, 'solicitante_id' => self::AGENTE,
            'creado_por_id' => self::AGENTE, 'fecha' => $this->dia(0), 'minutos' => 150, 'motivo' => 'Seguimiento', 'origen' => 'solicitud', 'estado' => $estado, 'creado_en' => now()]);
    }

    public function test_al_aprobarse_el_agente_rellena_la_hoja_y_llega_a_quien_las_procesa(): void
    {
        $id = $this->reportado();
        $url = "/hojas-horas-extra/especifico/{$id}";

        // Pendiente: todavía no hay hoja.
        $this->noPuedeVer(self::AGENTE, $url);
        $this->rechazado(self::AGENTE, $url, ['accion' => 'enviar', 'd' => ['motivoTareas' => 'x']]);
        $this->puedeVer(self::AGENTE, "/turnos-especificos/{$id}")->assertDontSee($url, false);
        $this->puedeVer(self::AGENTE, '/inicio')->assertDontSee('Hoja de horas extra por rellenar');

        $this->ok(1, "/turnos-especificos/{$id}/aprobar");
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', 'like', '%ha sido aprobado. Rellena y envía su hoja de horas extra.')->exists());
        $this->puedeVer(self::AGENTE, '/inicio')->assertSee('Hoja de horas extra por rellenar')->assertSee($url, false);
        $this->puedeVer(self::AGENTE, "/turnos-especificos/{$id}")->assertSee('Rellenar hoja de horas extra')->assertSee($url, false);
        $this->puedeVer(self::AGENTE, '/hojas-horas-extra')->assertSee('VioGén')->assertSee($url, false);

        $this->puedeVer(self::AGENTE, '/turnos-especificos')->assertSee('id="hojas-por-rellenar"', false)->assertSee($url, false);
        $this->puedeVer(self::AGENTE, '/turnos-extra')->assertSee('id="hojas-por-rellenar"', false);

        // La de otro no se puede rellenar.
        $this->puedeVer(1, "/turnos-especificos/{$id}")->assertDontSee($url, false);
        $this->noPuedeVer(self::OTRO, $url);
        $this->rechazado(self::OTRO, $url, ['accion' => 'enviar', 'd' => ['motivoTareas' => 'x']]);

        // El mismo formulario, con lo que ya se sabe puesto (sin lo tecleado en el intento rechazado).
        session()->flush();
        $datos = $this->formulario($this->puedeVer(self::AGENTE, $url)->getContent(), $url);
        $this->assertSame(['2.5', 'VioGén: Seguimiento'], [$datos['d']['totalHores'], $datos['d']['motivoTareas']]);
        $this->ok(self::AGENTE, $url, ['accion' => 'enviar'] + $datos);
        $h = $this->ultimo('app_hojas_horas_extra');
        $this->assertSame(['especifico', $id, 'enviada'], [$h->origen, (int) $h->referencia_id, $h->estado]);
        $this->puedeVer(self::AGENTE, '/inicio')->assertDontSee('Hoja de horas extra por rellenar');
        $this->puedeVer(self::AGENTE, "/turnos-especificos/{$id}")->assertSee('Ver hoja de horas extra');

        $this->puedeVer(1, '/hojas-horas-extra/enviadas')->assertSee('VioGén')->assertSee("/hojas-horas-extra/{$h->id}/procesar", false);
        $this->ok(1, "/hojas-horas-extra/{$h->id}/procesar");
        $this->assertSame('procesada', $this->ultimo('app_hojas_horas_extra')->estado);
    }

    public function test_rechazado_o_cancelado_no_lleva_hoja(): void
    {
        foreach (['rechazada', 'cancelada'] as $estado) {
            $this->noPuedeVer(self::AGENTE, '/hojas-horas-extra/especifico/'.$this->reportado($estado));
        }
        $this->puedeVer(self::AGENTE, '/inicio')->assertDontSee('Hoja de horas extra por rellenar');
    }

    public function test_lo_asignado_para_otro_dia_espera_a_la_hora_en_que_empieza(): void
    {
        $f = $this->dia(3);
        $this->ok(1, '/turnos-especificos/asignar', ['policia_id' => self::AGENTE, 'fecha' => $f, 'especialidad_id' => $this->ultimo('app_especialidades')->id, 'hora_inicio' => '10:00', 'hora_fin' => '12:00', 'motivo' => '']);
        $url = '/hojas-horas-extra/especifico/'.$this->ultimo('app_solicitudes_turno_especifico')->id;
        $this->noPuedeVer(self::AGENTE, $url);
        $this->puedeVer(self::AGENTE, '/hojas-horas-extra')->assertSee('Desde que empiece el turno');
        $this->travelTo(new \DateTimeImmutable("{$f} 09:59", Fechas::tz()));
        $this->noPuedeVer(self::AGENTE, $url);
        $this->travelTo(new \DateTimeImmutable("{$f} 10:00", Fechas::tz()));
        $this->puedeVer(self::AGENTE, $url);
        $this->travelBack();
    }

    public function test_al_restablecer_las_hojas_van_con_su_tipo_de_turno(): void
    {
        foreach ([['turnos_especificos', 'especifico'], ['turnos_extra', 'local'], ['prolongaciones', 'prolongacion']] as [$conservar, $queda]) {
            DB::table('app_hojas_horas_extra')->delete();
            foreach (['local', 'especifico', 'prolongacion'] as $i => $origen) {
                DB::table('app_hojas_horas_extra')->insert(['origen' => $origen, 'referencia_id' => 900 + $i, 'policia_id' => self::AGENTE, 'fecha' => $this->dia(-1), 'estado' => 'enviada', 'creado_en' => now()]);
            }
            app(CuadranteAdminService::class)->restablecerParaPruebas(Policia::find(1), [$conservar]);
            $this->assertSame([$queda], DB::table('app_hojas_horas_extra')->pluck('origen')->all());
        }
    }
}
