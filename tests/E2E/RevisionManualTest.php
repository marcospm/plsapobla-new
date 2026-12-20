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

    /** Una prolongación por defecto no cuenta para las horas extra: lo decide quien la aprueba con la casilla. */
    public function test_prolongacion_solo_cuenta_para_horas_extra_si_quien_aprueba_lo_marca(): void
    {
        [$fecha, $turno] = $this->diaTrabajo(3, $this->dia(-20));
        $anio = (int) substr($fecha, 0, 4);
        $this->ok(3, '/prolongacion', ['fecha' => $fecha, 'turno' => $turno, 'horas' => '2', 'minutos' => '0', 'motivo' => 'Detenido al final del turno']);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame('pendiente_aprobacion', $p->estado);
        $this->assertFalse((bool) $p->cuenta_para_prioridad);
        $this->puedeVer(1, "/prolongacion/{$p->id}")->assertSee('Cuenta para horas extra')->assertDontSee('name="cuenta_para_prioridad" value="1" id="p-cuenta" checked', false);

        // Sin marcar la casilla: aprobada, pero no suma.
        $this->ok(1, "/prolongacion/{$p->id}/aprobar");
        $this->assertStringContainsString('No cuenta para las horas extra', $this->ultimoAviso);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame('aprobada', $p->estado);
        $this->assertFalse((bool) $p->cuenta_para_prioridad);
        $this->assertEquals(0, (Prioridad::stats($anio)[3] ?? Prioridad::vacio())['prol']);
        $this->puedeVer(3, "/prolongacion/{$p->id}")->assertSee('No cuenta para las horas extra');

        // Al editarla se puede marcar: ahora sí suma.
        $this->ok(1, "/prolongacion/{$p->id}/editar", ['fecha' => $fecha, 'turno' => $turno, 'horas' => '2', 'minutos' => '0', 'motivo' => 'Detenido al final del turno', 'cuenta_para_prioridad' => 1]);
        $this->assertTrue((bool) DB::table('app_solicitudes_prolongacion')->where('id', $p->id)->value('cuenta_para_prioridad'));
        $this->assertEquals(2, Prioridad::stats($anio)[3]['prol']);

        // Aprobada marcando la casilla, suma desde el principio.
        [$f2, $t2] = $this->diaTrabajo(3, $this->dia(-20), 1);
        $this->ok(3, '/prolongacion', ['fecha' => $f2, 'turno' => $t2, 'horas' => '1', 'minutos' => '0', 'motivo' => 'Accidente al relevo']);
        $p2 = $this->ultimo('app_solicitudes_prolongacion');
        $this->ok(1, "/prolongacion/{$p2->id}/aprobar", ['cuenta_para_prioridad' => 1]);
        $this->assertTrue((bool) DB::table('app_solicitudes_prolongacion')->where('id', $p2->id)->value('cuenta_para_prioridad'));
        $this->assertEquals(3, Prioridad::stats($anio)[3]['prol']);

        // El reporte de prolongaciones dice si cada una cuenta para las horas extra (pantalla, reporte generado y CSV).
        $this->ok(1, "/prolongacion/{$p->id}/editar", ['fecha' => $fecha, 'turno' => $turno, 'horas' => '2', 'minutos' => '0', 'motivo' => 'Detenido al final del turno', 'cuenta_para_prioridad' => 0]);
        $html = $this->puedeVer(1, "/reportes/prolongacion?generar=1&sel[]=P{$p->id}&sel[]=P{$p2->id}")->getContent();
        $this->assertStringContainsString('Cuenta para horas extra', $html);
        $this->assertStringContainsString('<td data-label="Cuenta para horas extra">No</td>', $html);
        $this->assertStringContainsString('<td data-label="Cuenta para horas extra">Sí</td>', $html);
        $this->assertStringContainsString('1 h cuentan para horas extra', $html);
        $csv = $this->como(1)->get('/reportes/prolongacion?formato=csv')->streamedContent();
        $this->assertStringContainsString('Cuenta para horas extra', $csv);
        $this->assertStringContainsString('Accidente al relevo', $csv);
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

        // Le sale en una ventana que tapa cualquier pantalla hasta que pulsa «Marcar como leído» (también a quien lo escribió).
        $this->puedeVer(3, '/inicio')->assertSee('Reunión del lunes')->assertSee('mensaje-general-modal', false)->assertSee('>Marcar como leído</button>', false);
        $this->puedeVer(3, '/ap')->assertSee('Reunión del lunes');
        $this->puedeVer(1, '/inicio')->assertSee('Reunión del lunes')->assertSee('mensaje-general-modal', false);
        $this->ok(1, "/mensajes-generales/{$id}/leer");
        $this->puedeVer(1, '/inicio')->assertDontSee('mensaje-general-modal', false);
        $this->ok(3, "/mensajes-generales/{$id}/leer");
        $this->puedeVer(3, '/inicio')->assertDontSee('Reunión del lunes');
        $this->puedeVer(4, '/inicio')->assertSee('Reunión del lunes');
        $lector = DB::table('policias')->where('id', 3)->first();
        $this->puedeVer(1, '/mensajes-generales')
            ->assertSeeInOrder(['Lo han leído (2)', 'Nº '.$lector->numero_interno, 'Quitar leído', 'Aún no lo han leído']);

        // El admin le quita el «Leído» a un agente: le vuelve a salir hasta que lo marque otra vez. Un agente no puede.
        $this->rechazado(4, "/mensajes-generales/{$id}/no-leido/3");
        $this->ok(1, "/mensajes-generales/{$id}/no-leido/3");
        $this->assertStringContainsString('le volverá a salir', $this->ultimoAviso);
        $this->puedeVer(1, '/mensajes-generales')->assertSee('Lo han leído (1)');
        $this->puedeVer(3, '/inicio')->assertSee('Reunión del lunes')->assertSee('mensaje-general-modal', false);
        $this->ok(3, "/mensajes-generales/{$id}/leer");
        $this->puedeVer(3, '/inicio')->assertDontSee('Reunión del lunes');

        // Varios sin leer: salen de uno en uno, el más antiguo primero, con «1 de 2».
        $this->ok(1, '/mensajes-generales', ['titulo' => 'Segundo aviso', 'texto' => 'Revisad los chalecos.']);
        $this->puedeVer(4, '/inicio')->assertSee('Reunión del lunes')->assertSee('1 de 2')->assertDontSee('Revisad los chalecos.');
        $this->ok(4, "/mensajes-generales/{$id}/leer");
        $this->puedeVer(4, '/inicio')->assertSee('Segundo aviso')->assertDontSee('1 de 2');
        $segundo = (int) DB::table('app_mensajes_generales')->where('titulo', 'Segundo aviso')->value('id');
        $this->ok(4, "/mensajes-generales/{$segundo}/leer");
        $this->puedeVer(4, '/inicio')->assertDontSee('mensaje-general-modal', false);
        $this->ok(1, "/mensajes-generales/{$segundo}/borrar");

        // Retirado, ya no sale a quien no lo había leído; borrado, desaparece.
        $this->ok(1, "/mensajes-generales/{$id}/activar");
        $this->puedeVer(4, '/inicio')->assertDontSee('Reunión del lunes');
        $this->ok(1, "/mensajes-generales/{$id}/borrar");
        $this->assertFalse(DB::table('app_mensajes_generales')->where('id', $id)->exists());
        $this->assertFalse(DB::table('app_mensajes_generales_leidos')->where('mensaje_id', $id)->exists());
    }

    /** El admin ve las notificaciones de la campana enviadas a los agentes y las borra para que ya no les salgan. */
    public function test_notificaciones_enviadas_el_admin_las_ve_y_las_borra(): void
    {
        $this->como(1)->get('/inicio')->assertOk()->assertSee('href="'.route('notificaciones-enviadas.index').'"', false);
        $this->como(3)->get('/inicio')->assertOk()->assertDontSee('href="'.route('notificaciones-enviadas.index').'"', false);
        $this->noPuedeVer(3, '/notificaciones-enviadas');

        // El mismo aviso a dos agentes va en un solo grupo; otro aviso, aparte.
        $avisos = app(Avisos::class);
        $avisos->campana(3, 'info', 'Aviso que no debía salir', '/ap', null);
        $avisos->campana(4, 'info', 'Aviso que no debía salir', '/ap', null);
        $avisos->campana(4, 'info', 'Aviso que sí vale', '/bajas', null);
        [$a3, $a4] = [DB::table('app_notificaciones')->where('user_id', 3)->where('message', 'Aviso que no debía salir')->value('id'),
            DB::table('app_notificaciones')->where('user_id', 4)->where('message', 'Aviso que no debía salir')->value('id')];
        $this->puedeVer(1, '/notificaciones-enviadas')->assertSee('Aviso que no debía salir')->assertSee('a 2 agentes')->assertSee('Borrar a todos')->assertSee('Aviso que sí vale');
        $this->puedeVer(1, '/notificaciones-enviadas?agente=3')->assertSee('Aviso que no debía salir')->assertDontSee('Aviso que sí vale');

        // Un agente no puede borrar. El admin borra la de uno y luego la del otro: ya no les sale.
        $this->rechazado(4, '/notificaciones-enviadas/borrar', ['ids' => [$a3]]);
        $this->ok(1, '/notificaciones-enviadas/borrar', ['ids' => [$a3]]);
        $this->assertStringContainsString('ya no le sale', $this->ultimoAviso);
        $this->puedeVer(3, '/notificaciones')->assertDontSee('Aviso que no debía salir');
        $this->ok(1, '/notificaciones-enviadas/borrar', ['ids' => [$a4]]);
        $this->assertFalse(DB::table('app_notificaciones')->where('message', 'Aviso que no debía salir')->exists());
        $this->assertTrue(DB::table('app_notificaciones')->where('message', 'Aviso que sí vale')->exists());
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'borrar_notificaciones')->exists());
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
