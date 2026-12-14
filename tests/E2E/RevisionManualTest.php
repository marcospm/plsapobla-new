<?php

namespace Tests\E2E;

use App\Support\AppState;
use App\Support\Prioridad;
use Illuminate\Support\Facades\DB;

/**
 * Fallos encontrados probando la app a mano en el navegador.
 */
class RevisionManualTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(60), 'fase' => 0]);
        $this->guardarReglas(['prolongacion' => ['maxHorasPlazoSolicitud' => 720]]);
    }

    public function test_aprobar_prolongacion_con_la_casilla_desmarcada_no_cuenta_para_horas_extra(): void
    {
        [$fecha, $turno] = $this->diaTrabajo(3, $this->dia(-20));
        $this->ok(3, '/prolongacion', ['fecha' => $fecha, 'turno' => $turno, 'horas' => '2', 'minutos' => '0', 'motivo' => 'Detenido al final del turno']);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame('pendiente_aprobacion', $p->estado);

        // El navegador no envía una casilla desmarcada.
        $this->ok(2, "/prolongacion/{$p->id}/aprobar");

        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame('aprobada', $p->estado);
        $this->assertFalse((bool) $p->cuenta_para_prioridad);
        $stats = Prioridad::stats((int) substr($fecha, 0, 4))[3];
        $this->assertEquals(0, $stats['prol']);
        $this->assertEquals(2, $stats['prolSin']);
    }

    public function test_aprobar_prolongacion_con_la_casilla_marcada_cuenta_para_horas_extra(): void
    {
        [$fecha, $turno] = $this->diaTrabajo(3, $this->dia(-20), 1);
        $this->ok(3, '/prolongacion', ['fecha' => $fecha, 'turno' => $turno, 'horas' => '1', 'minutos' => '0', 'motivo' => 'Accidente al final del turno']);
        $p = $this->ultimo('app_solicitudes_prolongacion');

        $this->ok(2, "/prolongacion/{$p->id}/aprobar", ['cuenta_para_prioridad' => 1]);

        $this->assertTrue((bool) DB::table('app_solicitudes_prolongacion')->where('id', $p->id)->value('cuenta_para_prioridad'));
    }

    public function test_historial_de_cambios_apagado_se_oculta_al_supervisor_pero_no_al_admin(): void
    {
        $this->como(2)->get('/inicio')->assertOk()->assertSee('Historial cambios');
        $this->puedeVer(2, '/cambios/historial');

        $this->guardarReglas(['dashboard' => ['modulos' => ['historialCambios' => false]]]);

        $this->como(2)->get('/inicio')->assertOk()->assertDontSee('Historial cambios');
        $this->noPuedeVer(2, '/cambios/historial');
        $this->como(1)->get('/inicio')->assertOk()->assertSee('Historial cambios');
        $this->puedeVer(1, '/cambios/historial');
    }

    public function test_inicio_del_agente_accesos_grandes_grupos_y_modulos_ocultos(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => array_fill_keys(array_keys(AppState::MODULOS), true)]]);

        $inicio = $this->como(4)->get('/inicio')->assertOk()->getContent();
        $grandes = substr($inicio, strpos($inicio, 'inicio-principales'), 1500);
        $grandes = substr($grandes, 0, strpos($grandes, '</nav>'));
        foreach (['Mi cuadrante', 'Ver plantel', 'Cambios de turno'] as $acceso) {
            $this->assertStringContainsString($acceso, $grandes);
            $this->assertSame(1, substr_count($inicio, ">{$acceso}"), "«{$acceso}» sale una sola vez");
        }
        $this->assertStringNotContainsString('Turnos extra', $grandes);
        $this->assertSame(1, substr_count($inicio, '>Turnos extra'));
        foreach (['Permisos y cambios', 'Refuerzos y horas', 'Documentación e informes', 'Material y buzón', 'Reportes', 'Vacaciones'] as $texto) {
            $this->assertStringContainsString($texto, $inicio);
        }
        // Nunca por ahora (aunque estén encendidos), y lo que ya está en la barra de arriba tampoco.
        foreach (['Mapa policial', 'Configuración web', 'Mis notificaciones', 'Gestión del servicio', 'Rol:'] as $texto) {
            $this->assertStringNotContainsString($texto, $inicio);
        }
        $this->assertStringNotContainsString('Configuración web', $this->como(1)->get('/inicio')->getContent());
        $this->assertStringNotContainsString('Mapa policial', $this->como(1)->get('/configuraciones')->getContent());

        // Un acceso grande apagado no deja hueco ni sale abajo.
        $this->guardarReglas(['dashboard' => ['modulos' => ['cambios' => false]]]);
        $inicio = $this->como(4)->get('/inicio')->getContent();
        $this->assertStringContainsString('inicio-principales-2', $inicio);
        $this->assertStringNotContainsString('Cambios de turno', $inicio);
    }

    public function test_con_cambios_de_turno_apagado_el_supervisor_no_ve_un_enlace_muerto_al_historial(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => array_fill_keys(array_keys(AppState::MODULOS), true)]]);
        $this->guardarReglas(['dashboard' => ['modulos' => ['cambios' => false]]]);

        $this->como(2)->get('/inicio')->assertOk()->assertDontSee('Historial cambios');
        $this->noPuedeVer(2, '/cambios/historial');
    }
}
