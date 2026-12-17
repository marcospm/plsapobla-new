<?php

namespace Tests\E2E;

use App\Http\Controllers\NotificacionController;
use App\Support\AppState;
use App\Support\Avisos;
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

    /** Ya no hay horas que «no cuentan»: toda prolongación aprobada suma para la prioridad de horas extra. */
    public function test_toda_prolongacion_aprobada_cuenta_para_horas_extra(): void
    {
        [$fecha, $turno] = $this->diaTrabajo(3, $this->dia(-20));
        $this->ok(3, '/prolongacion', ['fecha' => $fecha, 'turno' => $turno, 'horas' => '2', 'minutos' => '0', 'motivo' => 'Detenido al final del turno']);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame('pendiente_aprobacion', $p->estado);
        $this->puedeVer(2, "/prolongacion/{$p->id}")->assertDontSee('cuenta_para_prioridad', false)->assertDontSee('Cuenta para horas extra');

        // Aunque llegue la casilla antigua desmarcada (no se envía), cuenta igual.
        $this->ok(2, "/prolongacion/{$p->id}/aprobar");
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame('aprobada', $p->estado);
        $this->assertTrue((bool) $p->cuenta_para_prioridad);
        $anio = (int) substr($fecha, 0, 4);
        $this->assertEquals(2, Prioridad::stats($anio)[3]['prol']);
        $this->assertArrayNotHasKey('prolSin', Prioridad::stats($anio)[3]);

        // Una antigua marcada como «no cuenta» pasa a contar con la migración.
        DB::table('app_solicitudes_prolongacion')->where('id', $p->id)->update(['cuenta_para_prioridad' => false]);
        (require database_path('migrations/2026_12_16_103207_todas_las_horas_cuentan_para_prioridad.php'))->up();
        $this->assertTrue((bool) DB::table('app_solicitudes_prolongacion')->where('id', $p->id)->value('cuenta_para_prioridad'));
        $this->puedeVer(1, "/prioridad/3?anio={$anio}")->assertDontSee('No cuenta')->assertDontSee('no cuentan');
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

    public function test_guias_de_uso_en_el_inicio_y_se_apagan_en_configuracion(): void
    {
        $this->como(3)->get('/inicio')->assertOk()->assertSee('Guías de uso');
        $this->puedeVer(3, '/guias')->assertSee('Pasos básicos')->assertSee('Cómo pedir un cambio de turno')->assertSee('Cómo pedir un AP');
        $this->puedeVer(3, '/guias/pasos-basicos')->assertSee('Guia fàcil, pas a pas')->assertSee('La vista directa demana un PIN');
        $this->puedeVer(3, '/guias/cambio-de-turno')->assertSee('Com demanar un canvi de torn')->assertSee('images/guias/c05-recibes.png', false);
        $this->puedeVer(3, '/guias/ap')->assertSee('Com demanar un AP');
        $this->puedeVer(3, '/guias')->assertSee('Cómo apuntarse a un turno extra');
        $this->puedeVer(3, '/guias/turnos-extra')->assertSee('Com apuntar-se a un torn extra')->assertSee('Tu orden de preferencia')
            ->assertSee('images/guias/e06-movido.png', false);
        $this->como(3)->get('/guias/no-existe')->assertNotFound();
        foreach (glob(public_path('images/guias/*')) ?: [] as $img) {
            $this->assertGreaterThan(1000, filesize($img), basename($img));
        }

        $this->guardarReglas(['dashboard' => ['modulos' => ['guias' => false]]]);
        $this->como(3)->get('/inicio')->assertOk()->assertDontSee('Guías de uso');
        $this->noPuedeVer(3, '/guias');
        $this->guardarReglas(['dashboard' => ['modulos' => ['guias' => true]]]);
    }

    public function test_mi_cuenta_en_el_inicio_y_preferencias_de_avisos_todo_activado(): void
    {
        $inicio = $this->como(3)->get('/inicio')->assertOk();
        $inicio->assertSee('Mi cuenta')->assertSee('href="'.route('perfil').'"', false)->assertSee('href="'.route('notificaciones').'"', false);

        // Sin tocar nada, todas las casillas (app y Telegram) vienen marcadas.
        $html = $this->puedeVer(3, '/notificaciones')->getContent();
        foreach (array_keys(NotificacionController::CLAVES) as $clave) {
            $this->assertMatchesRegularExpression('/name="app\['.preg_quote($clave, '/').'\]"[^>]*checked/', $html, "app.{$clave}");
            $this->assertMatchesRegularExpression('/name="tg\['.preg_quote($clave, '/').'\]"[^>]*checked/', $html, "tg.{$clave}");
        }

        // Si quita los AP, ya no le llegan a la campana; el resto sí.
        $todas = array_fill_keys(array_keys(NotificacionController::CLAVES), 1);
        $this->ok(3, '/notificaciones/preferencias', ['app_enabled' => 1, 'app' => array_diff_key($todas, ['ap' => 1]), 'tg' => $todas]);
        $antes = DB::table('app_notificaciones')->where('user_id', 3)->count();
        app(Avisos::class)->campana(3, 'info', 'Aviso de AP', '/ap', 'ap');
        app(Avisos::class)->campana(3, 'info', 'Aviso de bajas', '/bajas', 'bajas');
        $this->assertSame($antes + 1, DB::table('app_notificaciones')->where('user_id', 3)->count());
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 3)->where('message', 'Aviso de bajas')->exists());

        $this->ok(3, '/notificaciones/preferencias', ['app_enabled' => 1, 'app' => $todas, 'tg' => $todas]);
    }

    public function test_mensaje_general_del_admin_sale_hasta_marcarlo_como_leido(): void
    {
        $this->como(1)->get('/inicio')->assertOk()->assertSee('href="'.route('mensajes-generales.index').'"', false);
        $this->como(3)->get('/inicio')->assertOk()->assertDontSee('href="'.route('mensajes-generales.index').'"', false);
        $this->noPuedeVer(3, '/mensajes-generales');
        $this->rechazado(3, '/mensajes-generales', ['titulo' => 'No', 'texto' => 'No']);

        $this->ok(1, '/mensajes-generales', ['titulo' => 'Reunión del lunes', 'texto' => "A las 9 en la sala.\nTraed el chaleco."]);
        $id = (int) DB::table('app_mensajes_generales')->where('titulo', 'Reunión del lunes')->value('id');

        // Le sale en cualquier pantalla hasta que lo marca como leído.
        $this->puedeVer(1, '/inicio')->assertDontSee('Marcar como leído');
        $this->puedeVer(3, '/inicio')->assertSee('Reunión del lunes')->assertSee('Marcar como leído');
        $this->puedeVer(3, '/ap')->assertSee('Reunión del lunes');
        $this->ok(3, "/mensajes-generales/{$id}/leer");
        $this->puedeVer(3, '/inicio')->assertDontSee('Reunión del lunes');
        $this->puedeVer(4, '/inicio')->assertSee('Reunión del lunes');
        $lector = DB::table('policias')->where('id', 3)->first();
        $this->puedeVer(1, '/mensajes-generales')->assertSee('Leído por 1 de')
            ->assertSeeInOrder(['Lo han leído (1)', 'Nº '.$lector->numero_interno, 'Aún no lo han leído']);

        // Retirado, ya no sale a quien no lo había leído; borrado, desaparece.
        $this->ok(1, "/mensajes-generales/{$id}/activar");
        $this->puedeVer(4, '/inicio')->assertDontSee('Reunión del lunes');
        $this->ok(1, "/mensajes-generales/{$id}/borrar");
        $this->assertFalse(DB::table('app_mensajes_generales')->where('id', $id)->exists());
        $this->assertFalse(DB::table('app_mensajes_generales_leidos')->where('mensaje_id', $id)->exists());
    }

    public function test_reportes_esta_siempre_en_administracion_para_el_admin(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => ['reportes' => false]]]);
        $inicio = $this->como(1)->get('/inicio')->assertOk()->getContent();
        $admin = (string) str($inicio)->after('Administración');
        $this->assertStringContainsString(route('reportes.index'), $admin, 'Reportes sale en Administración aunque esté apagado');
        $this->assertSame(1, substr_count($inicio, 'href="'.route('reportes.index').'"'), 'Y no se repite en otro grupo');
        $this->puedeVer(1, '/reportes');
        $this->como(4)->get('/inicio')->assertOk()->assertDontSee('href="'.route('reportes.index').'"', false);

        $this->guardarReglas(['dashboard' => ['modulos' => ['reportes' => true]]]);
        $this->assertSame(1, substr_count($this->como(1)->get('/inicio')->getContent(), 'href="'.route('reportes.index').'"'), 'Encendido, el admin lo sigue viendo una sola vez');
        $this->como(4)->get('/inicio')->assertOk()->assertSee('href="'.route('reportes.index').'"', false);
    }

    public function test_inicio_del_agente_accesos_grandes_grupos_y_modulos_ocultos(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => array_fill_keys(array_keys(AppState::MODULOS), true)]]);

        $inicio = $this->como(4)->get('/inicio')->assertOk()->getContent();
        $grandes = substr($inicio, strpos($inicio, 'inicio-principales'), 1500);
        $grandes = substr($grandes, 0, strpos($grandes, '</nav>'));
        foreach (['Mi cuadrante', 'Ver cuadrante completo', 'Cambios de turno'] as $acceso) {
            $this->assertStringContainsString($acceso, $grandes);
            $this->assertSame(1, substr_count($inicio, ">{$acceso}"), "«{$acceso}» sale una sola vez");
        }
        $this->assertStringNotContainsString('Turnos extra', $grandes);
        $this->assertSame(1, substr_count($inicio, '>Turnos extra'));
        foreach (['Permisos y cambios', 'Refuerzos y horas', 'Documentación e informes', 'Material y buzón', 'Reportes', 'Vacaciones', 'Mi cuenta', 'Mis notificaciones'] as $texto) {
            $this->assertStringContainsString($texto, $inicio);
        }
        // Nunca por ahora (aunque estén encendidos).
        foreach (['Mapa policial', 'Configuración web', 'Gestión del servicio', 'Rol:'] as $texto) {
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
