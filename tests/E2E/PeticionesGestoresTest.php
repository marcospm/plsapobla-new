<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Lo que pueden hacer el administrador y los responsables del cuadrante (y lo que ya no hace el supervisor):
 * pedir en nombre de otro agente (queda aprobado al guardarlo, con las mismas reglas), aprobar lo suyo,
 * y hacer un cambio de turno a mano entre dos agentes (pantalla de confirmación y queda aplicado).
 * El supervisor no aprueba nada (ver SupervisorSoloLecturaTest).
 */
class PeticionesGestoresTest extends E2ETestCase
{
    private const ADMIN = 1;

    private const SUPERVISOR = 2;

    private const AGENTE = 3;

    private const COMPANERO = 4;

    private const RESPONSABLE_CUADRANTE = 6;

    protected function preparar(): void
    {
        DB::table('policias')->where('id', self::RESPONSABLE_CUADRANTE)->update(['depende_de_id' => self::COMPANERO]);
        // El agente no depende del supervisor: así se ve lo que da el rol de supervisor por sí solo.
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::COMPANERO]);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE_CUADRANTE]], 'cambiosTurno' => ['requiereAprobacionResponsable' => true]]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(200), 'fase' => 3]);
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} día y turno que cede cada uno: [fSol, tSol, fDest, tDest] */
    private function parCambio(int $sol, int $dest, int $desdeDias): array
    {
        for ($j = 0; $j < 15; $j++) {
            [$fSol, $tSol] = $this->diaTrabajo($sol, $this->dia($desdeDias), $j);
            if ($this->tiposDia($dest, $fSol) !== ['libre']) {
                continue;
            }
            for ($i = 0; $i < 20; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo($dest, $this->dia($desdeDias), $i);
                if ($this->tiposDia($sol, $fDest) === ['libre'] && substr($fDest, 0, 4) === substr($fSol, 0, 4)) {
                    return [$fSol, $tSol, $fDest, $tDest];
                }
            }
        }
        $this->fail('Sin días para el cambio');
    }

    /** @return array{0: string, 1: string} día de trabajo para un AP (ni viernes ni sábado, por el Art. 21) */
    private function diaAp(int $pid, int $desdeDias): array
    {
        for ($i = 0; $i < 30; $i++) {
            [$f, $t] = $this->diaTrabajo($pid, $this->dia($desdeDias), $i);
            if (! in_array((int) date('N', strtotime($f)), [5, 6], true) && ! DB::table('app_solicitudes_ap')->where('fecha', $f)->exists()) {
                return [$f, $t];
            }
        }
        $this->fail("Sin día para el AP de {$pid}");
    }

    public function test_cambio_manual_con_confirmacion_queda_aprobado_y_aplicado(): void
    {
        [$fSol, $tSol, $fDest, $tDest] = $this->parCambio(self::AGENTE, 5, 10);
        $datos = ['solicitante_id' => self::AGENTE, 'destinatario_id' => 5, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
            'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest, 'motivo' => 'Ajuste de plantilla'];

        // Solo el admin y el responsable del cuadrante: ni un agente ni el supervisor.
        $this->assertStringContainsString('Cambio manual entre dos agentes', $this->puedeVer(self::RESPONSABLE_CUADRANTE, '/cambios')->getContent());
        $this->assertStringNotContainsString('Cambio manual entre dos agentes', $this->puedeVer(self::SUPERVISOR, '/cambios')->getContent());
        foreach ([self::AGENTE, self::SUPERVISOR] as $quien) {
            $this->noPuedeVer($quien, '/cambios/manual');
            $this->rechazado($quien, '/cambios/manual', $datos);
        }
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, '/cambios/manual')->assertSee('Revisar el cambio');

        // Revisar enseña la confirmación y no guarda nada.
        $antes = DB::table('app_solicitudes_cambio')->count();
        $r = $this->como(self::RESPONSABLE_CUADRANTE)->post('/cambios/manual/revisar', $datos);
        $r->assertOk()->assertSee('¿Confirmas este cambio de turno?')->assertSee('Confirmar el cambio')->assertSee('Volver y corregir');
        $this->assertSame($antes, DB::table('app_solicitudes_cambio')->count());

        // Las reglas se cumplen igual que si lo pidieran ellos: un turno que no tiene se rechaza.
        $this->assertStringContainsString('no tiene', $this->rechazado(self::RESPONSABLE_CUADRANTE, '/cambios/manual/revisar', ['turno_solicitante' => 'otro'] + $datos));
        $this->assertStringContainsString('dos agentes distintos', $this->rechazado(self::RESPONSABLE_CUADRANTE, '/cambios/manual/revisar', ['destinatario_id' => self::AGENTE] + $datos));

        // Confirmar: aprobado, aplicado en el cuadrante y avisados los dos.
        $this->ok(self::RESPONSABLE_CUADRANTE, '/cambios/manual', $datos);
        $s = $this->ultimo('app_solicitudes_cambio');
        $this->assertSame('aprobada', $s->estado);
        $this->assertSame(self::RESPONSABLE_CUADRANTE, (int) $s->registrado_por_id);
        $this->assertNotNull($s->aplicada_en);
        $this->assertSame(['libre'], $this->tiposDia(self::AGENTE, $fSol));
        $this->assertNotSame(['libre'], $this->tiposDia(self::AGENTE, $fDest));
        $this->assertNotSame(['libre'], $this->tiposDia(5, $fSol));
        foreach ([self::AGENTE, 5] as $agente) {
            $this->assertTrue(DB::table('app_notificaciones')->where('user_id', $agente)->where('hash', "/cambios/{$s->id}")->where('message', 'like', '%ha hecho un cambio de turno%')->exists());
        }
        $this->puedeVer(self::AGENTE, "/cambios/{$s->id}")->assertSee('Cambio hecho a mano por Nº');

        // El mismo día ya no se puede volver a cambiar.
        $this->rechazado(self::ADMIN, '/cambios/manual', $datos);
    }

    public function test_pedir_en_nombre_de_otro_queda_aprobado_y_un_agente_no_puede(): void
    {
        [$f, $t] = $this->diaAp(self::AGENTE, 8);
        $this->rechazado(self::COMPANERO, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, 'motivo' => 'Por él']);
        $this->rechazado(self::SUPERVISOR, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, 'motivo' => 'Por él']);

        $this->ok(self::RESPONSABLE_CUADRANTE, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, 'motivo' => 'Asuntos propios']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame(self::AGENTE, (int) $ap->solicitante_id);
        $this->assertSame('aprobada', $ap->estado);

        [$fc, $tc] = $this->diaCompensable(self::COMPANERO, $this->dia(40));
        $this->ok(self::ADMIN, '/compensacion', ['policia_id' => self::COMPANERO, 'fecha' => $fc, 'turno' => $tc, 'motivo' => 'Horas']);
        $c = $this->ultimo('app_solicitudes_compensacion');
        $this->assertSame([self::COMPANERO, 'aprobada'], [(int) $c->solicitante_id, $c->estado]);

        $ini = $this->dia(120);
        $this->ok(self::RESPONSABLE_CUADRANTE, '/vacaciones', ['policia_id' => self::AGENTE, 'fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +2 days"))]);
        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->assertSame([self::AGENTE, 'aprobada'], [(int) $v->solicitante_id, $v->estado]);

        // Prolongación en nombre de otro agente (botón «Asignar»): el responsable del cuadrante, a cualquiera; un agente, no.
        [$fp, $tp] = $this->diaTrabajo(self::AGENTE, $this->dia(-10));
        $pro = ['policia_id' => self::AGENTE, 'fecha' => $fp, 'turno' => $tp, ...$this->trasTurno($tp, 90), 'motivo' => 'Detenido al final del turno'];
        $this->rechazado(5, '/prolongacion/asignar', $pro);
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, '/prolongacion')->assertSee('Asignar');
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, '/prolongacion/asignar')->assertSee('Se registra en nombre del agente');
        $this->ok(self::RESPONSABLE_CUADRANTE, '/prolongacion/asignar', $pro);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame([self::AGENTE, 'aprobada'], [(int) $p->solicitante_id, $p->estado]);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', 'like', '%asignado una prolongación%')->exists());

        // Horas de especialidad en nombre de otro agente (botón «Asignar»): igual.
        $this->ok(self::ADMIN, '/especialidades', ['codigo' => 'MOTO', 'nombre' => 'Motorista']);
        $esp = $this->ultimo('app_especialidades')->id;
        $this->ok(self::ADMIN, "/especialidades/{$esp}/asignar", ['policia_id' => self::AGENTE]);
        $hes = ['policia_id' => self::AGENTE, 'fecha' => $fp, 'especialidad_id' => $esp, ...$this->horasLibres(self::AGENTE, $fp, 120, 90), 'motivo' => 'Escolta'];
        $this->rechazado(5, '/turnos-especificos/asignar', $hes);
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, '/turnos-especificos')->assertSee('Asignar');
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, '/turnos-especificos/asignar')->assertSee('Se registra en nombre del agente');
        $this->ok(self::RESPONSABLE_CUADRANTE, '/turnos-especificos/asignar', $hes);
        $x = $this->ultimo('app_solicitudes_turno_especifico');
        $this->assertSame([self::AGENTE, 'aprobada'], [(int) $x->solicitante_id, $x->estado]);

        // Las reglas valen igual: el mismo día otra vez no.
        $this->assertNotSame('', $this->rechazado(self::RESPONSABLE_CUADRANTE, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, 'motivo' => 'Otra']));
    }

    public function test_el_responsable_del_cuadrante_y_el_admin_aprueban_lo_suyo(): void
    {
        [$ini] = $this->diaTrabajo(self::RESPONSABLE_CUADRANTE, $this->dia(150));
        $this->ok(self::RESPONSABLE_CUADRANTE, '/vacaciones', ['fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +2 days"))]);
        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->assertSame('pendiente_aprobacion', $v->estado);
        $this->ok(self::RESPONSABLE_CUADRANTE, "/vacaciones/{$v->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_vacaciones')->where('id', $v->id)->value('estado'));

        [$f, $t] = $this->diaAp(self::RESPONSABLE_CUADRANTE, 8);
        $this->ok(self::RESPONSABLE_CUADRANTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Propio']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame('pendiente_aprobacion', $ap->estado);
        $this->ok(self::RESPONSABLE_CUADRANTE, "/ap/{$ap->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'));
    }

    public function test_el_supervisor_no_aprueba_nada_y_el_responsable_del_cuadrante_si(): void
    {
        [$f, $t] = $this->diaAp(self::AGENTE, 8);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Propio']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->rechazado(self::SUPERVISOR, "/ap/{$ap->id}/aprobar");
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'));

        [$fSol, $tSol, $fDest, $tDest] = $this->parCambio(self::AGENTE, 5, 60);
        $this->ok(self::AGENTE, '/cambios', ['destinatario_id' => 5, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol, 'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest]);
        $id = $this->ultimo('app_solicitudes_cambio')->id;
        $this->ok(5, "/cambios/{$id}/aceptar");
        $this->rechazado(self::SUPERVISOR, "/cambios/{$id}/aprobar");
        $this->ok(self::RESPONSABLE_CUADRANTE, "/cambios/{$id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_cambio')->where('id', $id)->value('estado'));
    }

    public function test_ningun_error_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
