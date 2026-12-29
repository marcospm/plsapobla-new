<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\ApService;
use App\Services\MaterialService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Revisión de la gestión de solicitudes: el responsable del cuadrante igualado con el admin, lo propio en la
 * bandeja, prolongaciones que por defecto no cuentan, bajas con fechas pasadas, material en nombre de otro,
 * quién hizo qué en cada ficha, avisos al agente, retirar sin motivo, editar lo pendiente y el Inicio del agente.
 * Y lo que no debe cambiar: el agente no se aprueba lo suyo y el supervisor no aprueba nada.
 */
class GestionSolicitudesTest extends E2ETestCase
{
    private const ADMIN = 1;

    private const SUPERVISOR = 2;

    private const AGENTE = 3;

    /** De él depende AGENTE (no le da ningún permiso) y es responsable de vestuario. */
    private const JEFE = 4;

    /** Grupo 2, depende del supervisor. */
    private const OTRO = 5;

    private const RESPONSABLE_CUADRANTE = 6;

    protected function preparar(): void
    {
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::JEFE]);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE_CUADRANTE]], 'vestuario' => ['destinatariosIds' => [self::JEFE]],
            // Prolongaciones de hace días: sin el plazo corto de comunicarlas.
            'prolongacion' => ['maxHorasPlazoSolicitud' => 2000]]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-30), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-30), 'hasta' => $this->dia(200), 'fase' => 3]);
    }

    /**
     * Día de trabajo para un AP (ni viernes ni sábado, sin otro AP ese día). Un AP se pide como mucho con 30 días y
     * entre dos bloques de trabajo pueden pasar 14: con $desdeDias hasta 12 siempre cabe; con más, depende de la fecha.
     *
     * @return array{0: string, 1: string}
     */
    private function diaAp(int $pid, int $desdeDias): array
    {
        for ($i = 0; $i < 40; $i++) {
            [$f, $t] = $this->diaTrabajo($pid, $this->dia($desdeDias), $i);
            if (! in_array((int) date('N', strtotime($f)), [5, 6], true) && ! DB::table('app_solicitudes_ap')->where('fecha', $f)->whereIn('estado', ['pendiente_aprobacion', 'aprobada'])->exists()) {
                return [$f, $t];
            }
        }
        $this->fail("Sin día para el AP de {$pid}");
    }

    /** Cancela los AP activos del agente (el cuadrante vuelve a como estaba): cada prueba empieza sin AP que se unan. */
    private function sinAp(int $pid): void
    {
        foreach (DB::table('app_solicitudes_ap')->where('solicitante_id', $pid)->whereIn('estado', ['pendiente_aprobacion', 'aprobada'])->pluck('id') as $id) {
            app(ApService::class)->cancelar(Policia::find(self::ADMIN), (int) $id, 'Limpieza de la prueba');
        }
    }

    private function avisos(int $pid, string $texto): int
    {
        return DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', "%{$texto}%")->count();
    }

    // ------------------------------------------------------------ 1 y 2: bandeja

    public function test_01_prolongacion_aprobada_desde_la_bandeja_no_cuenta_para_horas_extra(): void
    {
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(-20));
        $this->ok(self::AGENTE, '/prolongacion', ['fecha' => $f, 'turno' => $t, ...$this->trasTurno($t, 60), 'motivo' => 'Detenido al final del turno']);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame('pendiente_aprobacion', $p->estado);

        $this->puedeVer(self::ADMIN, '/pendientes')->assertSee('Si la apruebas aquí, no cuenta para las horas extra.');
        $this->ok(self::ADMIN, "/pendientes/prolongacion/{$p->id}/aprobar");
        $p = DB::table('app_solicitudes_prolongacion')->where('id', $p->id)->first();
        $this->assertSame('aprobada', $p->estado);
        $this->assertFalse((bool) $p->cuenta_para_prioridad, 'Desde la bandeja no debe contar para las horas extra');
        $this->assertStringContainsString('No cuenta para', $this->ultimoAviso);
    }

    public function test_02_lo_propio_sale_en_la_bandeja_de_quien_se_lo_puede_aprobar(): void
    {
        [$f, $t] = $this->diaAp(self::RESPONSABLE_CUADRANTE, 8);
        $this->ok(self::RESPONSABLE_CUADRANTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto propio']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame('pendiente_aprobacion', $ap->estado);
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, '/pendientes')->assertSee('(tuya)')->assertSee("/ap/{$ap->id}", false);

        // Un agente que depende de alguien no se lo aprueba: no le sale en su bandeja.
        [$f3, $t3] = $this->diaAp(self::AGENTE, 8);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f3, 'turno' => $t3, 'motivo' => 'Asunto propio']);
        $ap3 = $this->ultimo('app_solicitudes_ap');
        $this->puedeVer(self::AGENTE, '/pendientes')->assertDontSee("/ap/{$ap3->id}\"", false);
        $this->rechazado(self::AGENTE, "/ap/{$ap3->id}/aprobar");
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_ap')->where('id', $ap3->id)->value('estado'));
    }

    // ------------------------------------------------------------ 6 y 8: igual que el admin

    public function test_03_el_responsable_del_cuadrante_deshace_lo_aprobado_y_ve_el_historial(): void
    {
        [$f, $t] = $this->diaAp(self::OTRO, 10);
        $this->ok(self::ADMIN, '/ap', ['policia_id' => self::OTRO, 'fecha' => $f, 'turno' => $t, 'motivo' => 'Asuntos propios']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame('aprobada', $ap->estado);

        // Deshacer pide motivo; con él, queda cancelada y el día vuelve a trabajo.
        $this->assertStringContainsString('motivo', $this->rechazado(self::RESPONSABLE_CUADRANTE, "/ap/{$ap->id}/cancelar", ['motivo' => '']));
        $this->ok(self::RESPONSABLE_CUADRANTE, "/ap/{$ap->id}/cancelar", ['motivo' => 'Error al registrarlo']);
        $ap = DB::table('app_solicitudes_ap')->where('id', $ap->id)->first();
        $this->assertSame(['cancelada', self::RESPONSABLE_CUADRANTE], [$ap->estado, (int) $ap->cancelada_por_id]);
        $this->assertNotNull($ap->cancelada_en);
        $this->assertContains('trabajo', array_map(fn ($x) => explode(':', $x)[0], $this->tiposDia(self::OTRO, $f)));
        $this->puedeVer(self::OTRO, "/ap/{$ap->id}")->assertSee('Deshecha por Nº');

        // El agente no deshace lo suyo aprobado: se le dice a quién pedírselo.
        [$f2, $t2] = $this->diaAp(self::OTRO, 12);
        $this->ok(self::ADMIN, '/ap', ['policia_id' => self::OTRO, 'fecha' => $f2, 'turno' => $t2, 'motivo' => 'Asuntos propios']);
        $ap2 = $this->ultimo('app_solicitudes_ap');
        $this->rechazado(self::OTRO, "/ap/{$ap2->id}/cancelar", ['motivo' => 'Ya no']);
        $this->puedeVer(self::OTRO, "/ap/{$ap2->id}")->assertSee('pídeselo al administrador o a un responsable del cuadrante');

        // Historial de cambios: admin, responsable del cuadrante y supervisor; un agente, no.
        foreach ([self::ADMIN, self::RESPONSABLE_CUADRANTE, self::SUPERVISOR] as $quien) {
            $this->puedeVer($quien, '/cambios/historial');
        }
        $this->noPuedeVer(self::AGENTE, '/cambios/historial');
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, '/inicio')->assertSee('Responsable del cuadrante')->assertSee('Resp. cuadrante');
        $this->puedeVer(self::AGENTE, '/inicio')->assertDontSee('Resp. cuadrante');
    }

    public function test_04_el_responsable_del_cuadrante_edita_bajas_y_vacaciones_como_el_admin(): void
    {
        [$fb] = $this->diaTrabajo(self::RESPONSABLE_CUADRANTE, $this->dia(70));
        $this->ok(self::RESPONSABLE_CUADRANTE, '/bajas', ['fecha_inicio' => $fb, 'fecha_fin' => $fb, 'motivo' => 'Baja médica']);
        $b = $this->ultimo('app_solicitudes_baja');
        $this->ok(self::RESPONSABLE_CUADRANTE, "/bajas/{$b->id}/aprobar");
        // Su propia baja ya aprobada: antes solo el admin podía editarla.
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, "/bajas/{$b->id}/editar");
        $this->ok(self::RESPONSABLE_CUADRANTE, "/bajas/{$b->id}/editar", ['fecha_inicio' => $fb, 'fecha_fin' => $fb, 'motivo' => 'Baja médica corregida']);
        $this->assertSame('Baja médica corregida', DB::table('app_solicitudes_baja')->where('id', $b->id)->value('motivo'));

        // Unas vacaciones pendientes de otro: las edita y las puede eliminar.
        [$ini] = $this->diaTrabajo(self::AGENTE, $this->dia(130));
        $this->ok(self::AGENTE, '/vacaciones', ['fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +2 days"))]);
        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->assertSame('pendiente_aprobacion', $v->estado);
        $this->ok(self::RESPONSABLE_CUADRANTE, "/vacaciones/{$v->id}/editar", ['fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +1 day"))]);
        $v = DB::table('app_solicitudes_vacaciones')->where('id', $v->id)->first();
        $this->assertSame(['pendiente_aprobacion', date('Y-m-d', strtotime("{$ini} +1 day"))], [$v->estado, substr($v->fecha_fin, 0, 10)]);
        $this->rechazado(self::AGENTE, "/vacaciones/{$v->id}/eliminar");
        $this->ok(self::RESPONSABLE_CUADRANTE, "/vacaciones/{$v->id}/eliminar");
        $this->assertNull(DB::table('app_solicitudes_vacaciones')->where('id', $v->id)->first());
    }

    // ------------------------------------------------------------ 9: bajas pasadas

    public function test_05_bajas_con_fechas_pasadas_las_registra_el_agente_y_quien_gestiona(): void
    {
        $hoy = Fechas::hoy();
        [$f] = $this->diaTrabajo(self::AGENTE, $this->dia(-6));
        $this->assertLessThan($hoy, $f, 'Hacía falta un día de trabajo ya pasado');
        // El formulario deja elegir días pasados.
        $this->assertStringNotContainsString('min="'.$hoy.'"', $this->puedeVer(self::AGENTE, '/bajas/nueva')->getContent());
        $this->ok(self::AGENTE, '/bajas', ['fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe, lo registro al día siguiente']);
        $b = $this->ultimo('app_solicitudes_baja');
        $this->assertSame([self::AGENTE, 'pendiente_aprobacion'], [(int) $b->solicitante_id, $b->estado]);
        $this->rechazado(self::JEFE, "/bajas/{$b->id}/aprobar");
        $this->ok(self::RESPONSABLE_CUADRANTE, "/bajas/{$b->id}/aprobar");
        $this->assertContains('baja', array_map(fn ($x) => explode(':', $x)[0], $this->tiposDia(self::AGENTE, $f)));

        [$f5] = $this->diaTrabajo(self::OTRO, $this->dia(-6));
        $this->assertLessThan($hoy, $f5);
        $this->ok(self::RESPONSABLE_CUADRANTE, '/bajas', ['policia_id' => self::OTRO, 'fecha_inicio' => $f5, 'fecha_fin' => $f5, 'motivo' => 'Baja del lunes']);
        $b5 = $this->ultimo('app_solicitudes_baja');
        $this->assertSame(['aprobada', self::RESPONSABLE_CUADRANTE], [$b5->estado, (int) $b5->registrado_por_id]);
        $this->assertContains('baja', array_map(fn ($x) => explode(':', $x)[0], $this->tiposDia(self::OTRO, $f5)));
        // Un día ya pasado no deja turnos por cubrir.
        $this->assertFalse(DB::table('app_vacantes')->where('solicitud_baja_id', $b5->id)->exists());
    }

    // ------------------------------------------------------------ 10: material

    public function test_06_el_responsable_de_vestuario_pide_en_nombre_de_otro(): void
    {
        $articulo = array_key_first(app(MaterialService::class)->catalogo('vestuario'));
        $this->assertNotNull($articulo, 'Hace falta un artículo de vestuario en el catálogo');
        $datos = ['policia_id' => self::OTRO, 'fecha' => Fechas::hoy(), 'lineas' => [['articulo' => $articulo, 'cantidad' => 1, 'talla' => 'M', 'detalle' => 'Polo']]];

        $this->puedeVer(self::JEFE, '/vestuario/nueva')->assertSee('name="policia_id"', false);
        $this->puedeVer(self::AGENTE, '/vestuario/nueva')->assertDontSee('name="policia_id"', false);
        $this->rechazado(self::AGENTE, '/vestuario', $datos);

        $this->ok(self::JEFE, '/vestuario', $datos);
        $s = $this->ultimo('app_solicitudes_vestuario');
        $this->assertSame([self::OTRO, 'aprobada', self::JEFE, self::JEFE], [(int) $s->solicitante_id, $s->estado, (int) $s->aprobada_por_id, (int) $s->registrado_por_id]);
        $this->assertFalse((bool) $s->firmado_agente);
        $this->assertSame(1, $this->avisos(self::OTRO, 'Se te ha registrado una petición de vestuario'));
        $this->puedeVer(self::OTRO, "/vestuario/{$s->id}")->assertSee('Registrada en nombre del agente por Nº')->assertDontSee('Firmada por el agente');

        // Deshacerla: el responsable del cuadrante, como el admin; el agente, no.
        $this->rechazado(self::OTRO, "/vestuario/{$s->id}/cancelar");
        $this->ok(self::RESPONSABLE_CUADRANTE, "/vestuario/{$s->id}/cancelar");
        $this->assertSame([
            'cancelada', self::RESPONSABLE_CUADRANTE,
        ], [DB::table('app_solicitudes_vestuario')->where('id', $s->id)->value('estado'), (int) DB::table('app_solicitudes_vestuario')->where('id', $s->id)->value('cancelada_por_id')]);

        // La suya, el agente la sigue firmando y la retira mientras está pendiente.
        $this->ok(self::AGENTE, '/vestuario', ['fecha' => Fechas::hoy(), 'firma' => 1, 'lineas' => [['articulo' => $articulo, 'cantidad' => 2, 'talla' => 'L', 'detalle' => 'Polo']]]);
        $mia = $this->ultimo('app_solicitudes_vestuario');
        $this->assertSame('pendiente_aprobacion', $mia->estado);
        $this->puedeVer(self::AGENTE, "/vestuario/{$mia->id}")->assertSee('Retirar solicitud');
        $this->ok(self::AGENTE, "/vestuario/{$mia->id}/cancelar");
        $this->assertSame('cancelada', DB::table('app_solicitudes_vestuario')->where('id', $mia->id)->value('estado'));
    }

    // ------------------------------------------------------------ 12, 20 y 21: avisos y trazabilidad

    public function test_07_el_aviso_y_la_ficha_dicen_quien_lo_registro_y_aprobo(): void
    {
        $this->sinAp(self::AGENTE);
        [$f, $t] = $this->diaAp(self::AGENTE, 10);
        $this->ok(self::RESPONSABLE_CUADRANTE, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, 'motivo' => 'Asuntos propios']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame(self::RESPONSABLE_CUADRANTE, (int) $ap->registrado_por_id);
        $this->assertSame(1, $this->avisos(self::AGENTE, 'Se te ha registrado un AP'));
        $this->assertSame(0, $this->avisos(self::AGENTE, 'Tu AP del '.Fechas::corta($f).'%aprobada'));
        $this->puedeVer(self::AGENTE, "/ap/{$ap->id}")->assertSee('Registrada en nombre del agente por Nº')->assertSee('aprobada y aplicada');

        $ini = $this->dia(140);
        $this->ok(self::ADMIN, '/vacaciones', ['policia_id' => self::OTRO, 'fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +2 days"))]);
        $this->assertSame(1, $this->avisos(self::OTRO, 'Se te han registrado vacaciones'));
        $this->assertSame(self::ADMIN, (int) $this->ultimo('app_solicitudes_vacaciones')->registrado_por_id);

        // Pedida por el propio agente: la ficha dice quién la aprobó; el aviso, el de siempre.
        $this->sinAp(self::AGENTE);
        [$f2, $t2] = $this->diaAp(self::AGENTE, 10);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Médico']);
        $ap2 = $this->ultimo('app_solicitudes_ap');
        $this->ok(self::RESPONSABLE_CUADRANTE, "/ap/{$ap2->id}/aprobar");
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('hash', "/ap/{$ap2->id}")->where('message', 'like', 'Tu AP del%aprobada%')->exists());
        $this->puedeVer(self::AGENTE, "/ap/{$ap2->id}")->assertSee('Solicitud enviada')->assertSee('aprobada por Nº');

        // Rechazada: quién la rechazó.
        [$f3, $t3] = $this->diaAp(self::AGENTE, 12);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f3, 'turno' => $t3, 'motivo' => 'Médico']);
        $ap3 = $this->ultimo('app_solicitudes_ap');
        $this->ok(self::RESPONSABLE_CUADRANTE, "/ap/{$ap3->id}/rechazar", ['motivo' => 'Falta gente']);
        $this->puedeVer(self::AGENTE, "/ap/{$ap3->id}")->assertSee('Rechazada por Nº');
    }

    // ------------------------------------------------------------ 18 y 19: retirar y editar

    public function test_08_el_agente_retira_lo_suyo_sin_motivo_y_cancelar_lo_de_otro_lo_pide(): void
    {
        $this->sinAp(self::AGENTE);
        [$f, $t] = $this->diaAp(self::AGENTE, 10);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->puedeVer(self::AGENTE, "/ap/{$ap->id}")->assertSee('Retirar solicitud')->assertSee('Editar');
        $this->ok(self::AGENTE, "/ap/{$ap->id}/cancelar");
        $ap = DB::table('app_solicitudes_ap')->where('id', $ap->id)->first();
        $this->assertSame(['cancelada', self::AGENTE], [$ap->estado, (int) $ap->cancelada_por_id]);
        $this->puedeVer(self::AGENTE, "/ap/{$ap->id}")->assertSee('Retirada por el agente');

        // Lo de otro, pendiente: hace falta motivo.
        [$f2, $t2] = $this->diaAp(self::AGENTE, 12);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Médico']);
        $ap2 = $this->ultimo('app_solicitudes_ap');
        $this->assertStringContainsString('motivo', $this->rechazado(self::RESPONSABLE_CUADRANTE, "/ap/{$ap2->id}/cancelar"));
        $this->ok(self::RESPONSABLE_CUADRANTE, "/ap/{$ap2->id}/cancelar", ['motivo' => 'Ese día hay curso']);

        // Prolongación propia pendiente: también sin motivo.
        [$fp, $tp] = $this->diaTrabajo(self::AGENTE, $this->dia(-20), 3);
        $this->ok(self::AGENTE, '/prolongacion', ['fecha' => $fp, 'turno' => $tp, ...$this->trasTurno($tp, 45), 'motivo' => 'Relevo tardío']);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->puedeVer(self::AGENTE, "/prolongacion/{$p->id}")->assertSee('Retirar solicitud');
        $this->ok(self::AGENTE, "/prolongacion/{$p->id}/cancelar");
        $this->assertSame([
            'cancelada', self::AGENTE,
        ], [DB::table('app_solicitudes_prolongacion')->where('id', $p->id)->value('estado'), (int) DB::table('app_solicitudes_prolongacion')->where('id', $p->id)->value('cancelada_por_id')]);
    }

    public function test_09_se_edita_todo_lo_pendiente_con_las_mismas_reglas(): void
    {
        $this->sinAp(self::AGENTE);
        // AP propia pendiente: el agente cambia el día; sigue pendiente y no choca consigo misma.
        [$f, $t] = $this->diaAp(self::AGENTE, 10);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->puedeVer(self::AGENTE, "/ap/{$ap->id}/editar")->assertSee('Editar solicitud de AP');
        [$f2, $t2] = $this->diaAp(self::AGENTE, 12);
        $this->ok(self::AGENTE, "/ap/{$ap->id}/editar", ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Médico especialista']);
        $ap = DB::table('app_solicitudes_ap')->where('id', $ap->id)->first();
        $this->assertSame(['pendiente_aprobacion', $f2, 'Médico especialista'], [$ap->estado, substr($ap->fecha, 0, 10), $ap->motivo]);
        // El mismo día otra vez (solo cambia el motivo) también vale.
        $this->ok(self::AGENTE, "/ap/{$ap->id}/editar", ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Médico, a primera hora']);

        // Las reglas valen: un día sin turno, no; y no cambia nada.
        $libre = $this->diaLibre(self::AGENTE, $this->dia(30));
        $this->rechazado(self::AGENTE, "/ap/{$ap->id}/editar", ['fecha' => $libre, 'turno' => 'dia', 'motivo' => 'Médico']);
        $this->assertSame([$f2, 'pendiente_aprobacion'], [substr(DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('fecha'), 0, 10), DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado')]);

        // Otro agente no la edita; el responsable del cuadrante sí.
        $this->noPuedeVer(self::OTRO, "/ap/{$ap->id}/editar");
        $this->rechazado(self::OTRO, "/ap/{$ap->id}/editar", ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Cambiado']);
        $this->ok(self::RESPONSABLE_CUADRANTE, "/ap/{$ap->id}/editar", ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Corregido por gestión']);

        // Ya aprobada no se edita.
        $this->ok(self::RESPONSABLE_CUADRANTE, "/ap/{$ap->id}/aprobar");
        $this->rechazado(self::AGENTE, "/ap/{$ap->id}/editar", ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Otra vez']);

        // Compensación propia pendiente.
        [$fc, $tc] = $this->diaCompensable(self::AGENTE, $this->dia(45));
        $this->ok(self::AGENTE, '/compensacion', ['fecha' => $fc, 'turno' => $tc, 'motivo' => 'Horas acumuladas']);
        $c = $this->ultimo('app_solicitudes_compensacion');
        $this->assertSame('pendiente_aprobacion', $c->estado);
        $this->ok(self::AGENTE, "/compensacion/{$c->id}/editar", ['fecha' => $fc, 'turno' => $tc, 'motivo' => 'Horas del puente']);
        $this->assertSame('Horas del puente', DB::table('app_solicitudes_compensacion')->where('id', $c->id)->value('motivo'));

        // Vacaciones propias pendientes: el agente las edita (antes solo el admin).
        [$ini] = $this->diaTrabajo(self::AGENTE, $this->dia(150));
        $this->ok(self::AGENTE, '/vacaciones', ['fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +2 days"))]);
        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->ok(self::AGENTE, "/vacaciones/{$v->id}/editar", ['fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +3 days"))]);
        $this->assertSame(date('Y-m-d', strtotime("{$ini} +3 days")), substr(DB::table('app_solicitudes_vacaciones')->where('id', $v->id)->value('fecha_fin'), 0, 10));

        // Prolongación propia pendiente: el agente la corrige; sigue pendiente.
        // El 6.º turno desde el principio, o el último que ya ha pasado (según el día, el 6.º aún no ha empezado).
        for ($n = 5; ([$fp, $tp] = $this->diaTrabajo(self::AGENTE, $this->dia(-20), $n)) && $fp >= $this->dia(0); $n--) {
            $this->assertGreaterThan(0, $n);
        }
        $this->ok(self::AGENTE, '/prolongacion', ['fecha' => $fp, 'turno' => $tp, ...$this->trasTurno($tp, 60), 'motivo' => 'Atestado']);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->puedeVer(self::AGENTE, "/prolongacion/{$p->id}/editar")->assertDontSee('Cuenta para horas extra');
        $this->ok(self::AGENTE, "/prolongacion/{$p->id}/editar", ['fecha' => $fp, 'turno' => $tp, ...$this->trasTurno($tp, 90), 'motivo' => 'Atestado largo']);
        $p = DB::table('app_solicitudes_prolongacion')->where('id', $p->id)->first();
        $this->assertSame(['pendiente_aprobacion', 90], [$p->estado, (int) $p->minutos]);
    }

    // ------------------------------------------------------------ 23: Inicio del agente

    public function test_10_el_inicio_del_agente_le_recuerda_lo_suyo(): void
    {
        DB::table('app_solicitudes_ap')->where('solicitante_id', self::OTRO)->delete();
        [$f, $t] = $this->diaAp(self::OTRO, 3);
        $this->ok(self::OTRO, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico']);
        $this->puedeVer(self::OTRO, '/inicio')->assertSee('AP tuyo pendiente de aprobar', false);

        $ap = $this->ultimo('app_solicitudes_ap');
        $this->ok(self::ADMIN, "/ap/{$ap->id}/rechazar", ['motivo' => 'Falta gente']);
        $this->puedeVer(self::OTRO, '/inicio')->assertSee('AP rechazado estos días')->assertDontSee('AP tuyo pendiente de aprobar');

        // Un turno extra ya hecho sin la hoja enviada.
        $id = DB::table('app_vacantes')->insertGetId(['fecha' => $this->dia(-2), 'turno' => 'extra@08:00-14:00', 'motivo' => 'Fiestas', 'policia_asignado_id' => self::OTRO]);
        $this->puedeVer(self::OTRO, '/inicio')->assertSee('Hoja de horas extra por rellenar y enviar')->assertSee("/hojas-horas-extra/local/{$id}", false);
    }

    public function test_11_el_supervisor_sigue_sin_aprobar_ausencias(): void
    {
        $this->sinAp(self::AGENTE);
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::JEFE]);
        [$f, $t] = $this->diaAp(self::AGENTE, 4);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->rechazado(self::SUPERVISOR, "/ap/{$ap->id}/aprobar");
        $this->rechazado(self::SUPERVISOR, "/ap/{$ap->id}/editar", ['fecha' => $f, 'turno' => $t, 'motivo' => 'Cambio']);
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'));
    }

    /**
     * Lo que ya podían hacer el admin y el responsable del cuadrante antes de esta revisión sigue funcionando
     * (solo se les ha añadido, no quitado): ajustar días, registrar y aprobar lo de otros, editar bajas en
     * cualquier estado y vacaciones no aprobadas (también rechazadas), ver material de otros.
     */
    public function test_12_el_responsable_del_cuadrante_no_pierde_ningun_permiso(): void
    {
        $this->sinAp(self::AGENTE);
        // Aprobar y rechazar lo que piden los demás.
        [$f, $t] = $this->diaAp(self::AGENTE, 6);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, "/ap/{$ap->id}")->assertSee('Aprobar y aplicar')->assertSee('Cancelar solicitud');
        $this->ok(self::RESPONSABLE_CUADRANTE, "/ap/{$ap->id}/rechazar", ['motivo' => 'Falta gente']);
        $this->assertSame('rechazada', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'));

        // Bajas: registrar de otro, editarla aprobada y editar una ya rechazada (el admin y el responsable).
        [$fb] = $this->diaTrabajo(self::OTRO, $this->dia(80));
        $this->ok(self::RESPONSABLE_CUADRANTE, '/bajas', ['policia_id' => self::OTRO, 'fecha_inicio' => $fb, 'fecha_fin' => $fb, 'motivo' => 'Baja médica']);
        $b = $this->ultimo('app_solicitudes_baja');
        $this->ok(self::RESPONSABLE_CUADRANTE, "/bajas/{$b->id}/editar", ['fecha_inicio' => $fb, 'fecha_fin' => $fb, 'motivo' => 'Baja médica (parte nuevo)']);
        [$fr] = $this->diaTrabajo(self::AGENTE, $this->dia(90));
        $this->ok(self::AGENTE, '/bajas', ['fecha_inicio' => $fr, 'fecha_fin' => $fr, 'motivo' => 'Gripe fuerte']);
        $br = $this->ultimo('app_solicitudes_baja');
        $this->ok(self::RESPONSABLE_CUADRANTE, "/bajas/{$br->id}/rechazar", ['motivo' => 'Sin parte']);
        foreach ([self::ADMIN, self::RESPONSABLE_CUADRANTE] as $quien) {
            $this->ok($quien, "/bajas/{$br->id}/editar", ['fecha_inicio' => $fr, 'fecha_fin' => $fr, 'motivo' => "Corregida por {$quien}"]);
        }
        $this->assertSame('rechazada', DB::table('app_solicitudes_baja')->where('id', $br->id)->value('estado'));

        // Vacaciones rechazadas: el admin y el responsable las siguen pudiendo editar (no cambia el estado).
        [$iv] = $this->diaTrabajo(self::AGENTE, $this->dia(160));
        $this->ok(self::AGENTE, '/vacaciones', ['fecha_inicio' => $iv, 'fecha_fin' => date('Y-m-d', strtotime("{$iv} +2 days"))]);
        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->ok(self::RESPONSABLE_CUADRANTE, "/vacaciones/{$v->id}/rechazar", ['motivo' => 'Cupo lleno']);
        foreach ([self::ADMIN, self::RESPONSABLE_CUADRANTE] as $quien) {
            $this->ok($quien, "/vacaciones/{$v->id}/editar", ['fecha_inicio' => $iv, 'fecha_fin' => date('Y-m-d', strtotime("{$iv} +1 day"))]);
        }
        $this->assertSame('rechazada', DB::table('app_solicitudes_vacaciones')->where('id', $v->id)->value('estado'));
        // El agente no edita la suya ya rechazada.
        $this->rechazado(self::AGENTE, "/vacaciones/{$v->id}/editar", ['fecha_inicio' => $iv, 'fecha_fin' => $iv]);

        // Material de otro, pendiente: lo ve y lo puede cancelar.
        $articulo = array_key_first(app(MaterialService::class)->catalogo('vestuario'));
        $this->ok(self::AGENTE, '/vestuario', ['fecha' => Fechas::hoy(), 'firma' => 1, 'lineas' => [['articulo' => $articulo, 'cantidad' => 1, 'talla' => 'S', 'detalle' => 'Gorra']]]);
        $m = $this->ultimo('app_solicitudes_vestuario');
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, "/vestuario/{$m->id}")->assertSee('Cancelar solicitud');
        // Las pendientes las ven también el administrador y los responsables del cuadrante, pero solo las aprueba su responsable.
        foreach ([1, self::RESPONSABLE_CUADRANTE] as $consulta) {
            $this->puedeVer($consulta, '/vestuario')->assertSee('vista=pendientes', false);
            $this->puedeVer($consulta, '/vestuario?vista=pendientes')->assertSee("/vestuario/{$m->id}\"", false)->assertDontSee('Revisar');
            $this->puedeVer($consulta, "/vestuario/{$m->id}")->assertDontSee("/vestuario/{$m->id}/aprobar", false);
            $this->rechazado($consulta, "/vestuario/{$m->id}/aprobar");
        }
        $this->puedeVer(self::JEFE, '/vestuario?vista=pendientes')->assertSee("/vestuario/{$m->id}\"", false)->assertSee('Revisar');
        $this->puedeVer(self::AGENTE, '/vestuario')->assertDontSee('vista=pendientes', false);
        $this->como(self::AGENTE)->get('/vestuario?vista=pendientes')->assertRedirect();

        // Sigue sin ser administrador: Configuraciones y generar cuadrantes, no.
        $this->noPuedeVer(self::RESPONSABLE_CUADRANTE, '/cuadrantes');
        $this->rechazado(self::RESPONSABLE_CUADRANTE, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(300), 'hasta' => $this->dia(310), 'fase' => 0]);
    }

    /** Pedir en nombre de otro: el formulario habla del agente elegido y el botón dice que queda aprobada. */
    public function test_13_el_formulario_en_nombre_de_otro_habla_del_agente(): void
    {
        $this->sinAp(self::AGENTE);
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, '/ap/nueva')
            ->assertSee('id="aviso-otro"', false)->assertSee('Registrar y aprobar')->assertSee('id="aviso-propia"', false);
        $this->como(self::AGENTE)->get('/ap/nueva')->assertDontSee('id="aviso-otro"', false);

        // Ya tiene un AP ese día: el conflicto se dice del agente, no de quien rellena el formulario.
        [$f, $t] = $this->diaAp(self::AGENTE, 6);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico']);
        $etiqueta = Policia::find(self::AGENTE)->etiqueta();
        $otro = $this->como(self::RESPONSABLE_CUADRANTE)->getJson("/ap/turnos?fecha={$f}&policia_id=".self::AGENTE)->assertOk()->json('conflictos');
        $this->assertNotEmpty($otro);
        $this->assertStringStartsWith("Nº {$etiqueta}: ya tiene", $otro[0]);
        $propio = $this->como(self::AGENTE)->getJson("/ap/turnos?fecha={$f}")->json('conflictos');
        $this->assertStringStartsWith('Ya tienes', $propio[0]);
    }

    public function test_ningun_error_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
