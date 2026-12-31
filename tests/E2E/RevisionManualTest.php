<?php

namespace Tests\E2E;

use App\Http\Controllers\NotificacionController;
use App\Models\Policia;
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

    /** Una prolongación (suele ser por fuerza mayor) no cuenta para las horas extra: solo si quien la aprueba marca la casilla. */
    public function test_prolongacion_solo_cuenta_para_horas_extra_si_quien_aprueba_lo_marca(): void
    {
        [$fecha, $turno] = $this->diaTrabajo(3, $this->dia(-20));
        $anio = (int) substr($fecha, 0, 4);
        $this->ok(3, '/prolongacion', ['fecha' => $fecha, 'turno' => $turno, ...$this->trasTurno($turno, 120), 'motivo' => 'Detenido al final del turno']);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame('pendiente_aprobacion', $p->estado);
        $this->puedeVer(1, "/prolongacion/{$p->id}")->assertSee('Cuenta para horas extra')->assertDontSee('name="cuenta_para_prioridad" value="1" id="p-cuenta" checked', false);

        // Sin tocar la casilla: aprobada, pero no suma.
        $this->ok(1, "/prolongacion/{$p->id}/aprobar");
        $this->assertStringContainsString('No cuenta para las horas extra', $this->ultimoAviso);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->assertSame('aprobada', $p->estado);
        $this->assertFalse((bool) $p->cuenta_para_prioridad);
        $this->assertEquals(0, (Prioridad::stats($anio)[3] ?? Prioridad::vacio())['prol']);
        $this->puedeVer(3, "/prolongacion/{$p->id}")->assertSee('No cuenta para las horas extra');

        // Al editarla se puede marcar: ahora sí suma.
        $this->ok(1, "/prolongacion/{$p->id}/editar", ['fecha' => $fecha, 'turno' => $turno, ...$this->trasTurno($turno, 120), 'motivo' => 'Detenido al final del turno', 'cuenta_para_prioridad' => 1]);
        $this->assertTrue((bool) DB::table('app_solicitudes_prolongacion')->where('id', $p->id)->value('cuenta_para_prioridad'));
        $this->assertEquals(2, Prioridad::stats($anio)[3]['prol']);

        // Aprobada sin tocar nada, suma desde el principio.
        [$f2, $t2] = $this->diaTrabajo(3, $this->dia(-20), 1);
        $this->ok(3, '/prolongacion', ['fecha' => $f2, 'turno' => $t2, ...$this->trasTurno($t2, 60), 'motivo' => 'Accidente al relevo']);
        $p2 = $this->ultimo('app_solicitudes_prolongacion');
        $this->ok(1, "/prolongacion/{$p2->id}/aprobar", ['cuenta_para_prioridad' => 1]);
        $this->assertTrue((bool) DB::table('app_solicitudes_prolongacion')->where('id', $p2->id)->value('cuenta_para_prioridad'));
        $this->assertEquals(3, Prioridad::stats($anio)[3]['prol']);

        // En el reporte de horas extra solo salen las que cuentan; las demás, en «Permisos, ausencias y cambios».
        $this->ok(1, "/prolongacion/{$p->id}/editar", ['fecha' => $fecha, 'turno' => $turno, ...$this->trasTurno($turno, 120), 'motivo' => 'Detenido al final del turno', 'cuenta_para_prioridad' => 0]);
        $this->puedeVer(1, '/reportes/turnos-extra')->assertSee('Prolongaciones marcadas como horas extra')->assertSee("value=\"P{$p2->id}\"", false)->assertDontSee("value=\"P{$p->id}\"", false);
        $this->puedeVer(1, "/reportes/turnos-extra?tipos[]=prolongaciones&generar=1&modo=detallado&sel[]=P{$p->id}&sel[]=P{$p2->id}")->assertSee('1 línea(s) · 1 asignación(es)');
        $csv = $this->como(1)->get('/reportes/turnos-extra?tipos[]=prolongaciones&formato=csv')->streamedContent();
        $this->assertStringContainsString('Accidente al relevo', $csv);
        $this->assertStringNotContainsString('Detenido al final del turno', $csv);

        $otro = '/reportes/permisos-ausencias-cambios?tipos[]=prolongaciones';
        $this->puedeVer(1, $otro)->assertSee('Solicitudes (1)')->assertSee("value=\"prolongaciones-{$p->id}\"", false)->assertSee('2 h · ')->assertDontSee('Accidente al relevo');
        $this->puedeVer(1, $otro."&generar=1&sel[]=prolongaciones-{$p->id}")->assertSee('Prolongación que no cuenta para horas extra 1');
        $this->puedeVer(1, $otro.'&agente=4')->assertSee('Solicitudes (0)');
        $this->assertStringContainsString('Detenido al final del turno', $this->como(1)->get($otro.'&formato=csv')->streamedContent());
    }

    public function test_historial_de_cambios_apagado_se_oculta_al_supervisor_pero_no_al_admin(): void
    {
        $this->como(2)->get('/inicio')->assertOk()->assertSee('Historial de cambios de turno');
        $this->puedeVer(2, '/cambios/historial');

        $this->guardarReglas(['dashboard' => ['modulos' => ['historialCambios' => false]]]);

        $this->como(2)->get('/inicio')->assertOk()->assertDontSee('Historial de cambios de turno');
        $this->noPuedeVer(2, '/cambios/historial');
        $this->como(1)->get('/inicio')->assertOk()->assertSee('Historial de cambios de turno');
        $this->puedeVer(1, '/cambios/historial');
    }

    public function test_guias_de_uso_en_el_inicio_y_se_apagan_en_configuracion(): void
    {
        $this->como(3)->get('/inicio')->assertOk()->assertSee('Guías de uso');
        $this->puedeVer(3, '/guias')->assertSee('Pasos básicos')->assertSee('Cómo pedir un cambio de turno')->assertSee('Cómo pedir un AP');
        $this->puedeVer(3, '/guias/pasos-basicos')->assertSee('Guía fácil, paso a paso')->assertSee('La vista directa pide un PIN');
        $this->puedeVer(3, '/guias/cambio-de-turno')->assertSee('Cómo pedir un cambio de turno')->assertSee('images/guias/c05-recibes.png', false);
        $this->puedeVer(3, '/guias/ap')->assertSee('Cómo pedir un AP');
        $this->puedeVer(3, '/guias')->assertSee('Cómo apuntarse a un turno extra');
        $this->puedeVer(3, '/guias/turnos-extra')->assertSee('Cómo apuntarse a un turno extra')->assertSee('Tu orden de preferencia')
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

        // Sin tocar nada, todas las casillas (app y móvil) vienen marcadas.
        $html = $this->puedeVer(3, '/notificaciones')->getContent();
        foreach (array_keys(NotificacionController::tiposDe(Policia::find(3))) as $clave) {
            $this->assertMatchesRegularExpression('/name="app\['.preg_quote($clave, '/').'\]"[^>]*checked/', $html, "app.{$clave}");
            $this->assertMatchesRegularExpression('/name="movil\['.preg_quote($clave, '/').'\]"[^>]*checked/', $html, "movil.{$clave}");
        }

        // Si quita los AP, ya no le llegan a la campana; el resto sí.
        $todas = array_fill_keys(array_keys(NotificacionController::tiposDe(Policia::find(3))), 1);
        $this->ok(3, '/notificaciones/preferencias', ['app_enabled' => 1, 'app' => array_diff_key($todas, ['ap' => 1]), 'movil' => $todas]);
        $antes = DB::table('app_notificaciones')->where('user_id', 3)->count();
        app(Avisos::class)->campana(3, 'info', 'Aviso de AP', '/ap', 'ap');
        app(Avisos::class)->campana(3, 'info', 'Aviso de bajas', '/bajas', 'bajas');
        $this->assertSame($antes + 1, DB::table('app_notificaciones')->where('user_id', 3)->count());
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 3)->where('message', 'Aviso de bajas')->exists());

        $this->ok(3, '/notificaciones/preferencias', ['app_enabled' => 1, 'app' => $todas, 'movil' => $todas]);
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

        // Varios sin leer: salen de uno en uno, el más antiguo primero, con una nota de cuántos quedan.
        $this->ok(1, '/mensajes-generales', ['titulo' => 'Segundo aviso', 'texto' => 'Revisad los chalecos.']);
        $this->puedeVer(4, '/inicio')->assertSee('Reunión del lunes')->assertSee('Tienes 2 mensajes sin leer')->assertDontSee('Revisad los chalecos.');
        $this->ok(4, "/mensajes-generales/{$id}/leer");
        $this->puedeVer(4, '/inicio')->assertSee('Segundo aviso')->assertDontSee('mensajes sin leer');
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

    /** El admin elige a qué agentes les sale un mensaje general; los recuentos solo cuentan a esos. */
    public function test_mensaje_general_solo_sale_a_los_agentes_elegidos(): void
    {
        foreach (DB::table('app_mensajes_generales')->pluck('id') as $anterior) {
            foreach ([3, 4, 5] as $agente) {
                DB::table('app_mensajes_generales_leidos')->insertOrIgnore(['mensaje_id' => $anterior, 'policia_id' => $agente, 'leido_en' => now()]);
            }
        }

        // En la pantalla, todos marcados por defecto, con botones para marcar y desmarcar todos.
        $html = $this->puedeVer(1, '/mensajes-generales')->assertSee('A quién le sale')->assertSee('Marcar todos')->assertSee('Desmarcar todos')->getContent();
        foreach ([2, 3, 4, 5, 6, 7] as $agente) {
            $this->assertMatchesRegularExpression('/value="'.$agente.'" id="mg-dest-nuevo-'.$agente.'" checked/', $html, "Agente {$agente} marcado");
        }
        $this->assertStringNotContainsString('id="mg-dest-nuevo-1"', $html, 'La cuenta admin no sale en la lista');

        // Sin ningún agente marcado, o con uno que no es de la plantilla, no se publica.
        $this->rechazado(1, '/mensajes-generales', ['titulo' => 'A nadie', 'texto' => 'No.', 'elegir_destinatarios' => 1]);
        $this->rechazado(1, '/mensajes-generales', ['titulo' => 'A la cuenta admin', 'texto' => 'No.', 'elegir_destinatarios' => 1, 'destinatarios' => [1]]);
        $this->assertFalse(DB::table('app_mensajes_generales')->whereIn('titulo', ['A nadie', 'A la cuenta admin'])->exists());

        $this->ok(1, '/mensajes-generales', ['titulo' => 'Solo para algunos', 'texto' => 'Revisad la emisora.', 'elegir_destinatarios' => 1, 'destinatarios' => [3, 5]]);
        $this->assertStringContainsString('para 2 agentes', $this->ultimoAviso);
        $id = (int) DB::table('app_mensajes_generales')->where('titulo', 'Solo para algunos')->value('id');
        $this->puedeVer(3, '/inicio')->assertSee('Solo para algunos')->assertSee('mensaje-general-modal', false);
        $this->puedeVer(5, '/inicio')->assertSee('Solo para algunos');
        $this->puedeVer(4, '/inicio')->assertDontSee('Solo para algunos');
        $this->puedeVer(1, '/inicio')->assertDontSee('Solo para algunos');

        // Recuentos: solo los elegidos.
        $this->puedeVer(1, '/mensajes-generales')->assertSee('Para 2 agentes · Leído por 0 de 2 agentes');
        $this->puedeVer(3, '/inicio');
        $this->ok(3, "/mensajes-generales/{$id}/leer");
        $n5 = DB::table('policias')->where('id', 5)->value('numero_interno');
        $n4 = DB::table('policias')->where('id', 4)->value('numero_interno');
        $lista = $this->puedeVer(1, '/mensajes-generales')->assertSee('Leído por 1 de 2 agentes')
            ->assertSeeInOrder(['Solo para algunos', 'Lo han leído (1)', 'Aún no lo han leído (1)', 'Nº '.$n5])->getContent();
        $bloque = substr($lista, (int) strpos($lista, 'class="mb-4" id="mg-'.$id.'"'));
        $bloque = substr($bloque, 0, (int) strpos($bloque, 'class="mb-4" id="mg-', 10) ?: strlen($bloque));
        $this->assertStringNotContainsString('<li>Nº '.$n4, $bloque, 'Quien no es destinatario no sale en «Aún no lo han leído»');
        $this->assertMatchesRegularExpression('/value="5" id="mg-dest-'.$id.'-5" checked/', $bloque);
        $this->assertDoesNotMatchRegularExpression('/value="4" id="mg-dest-'.$id.'-4" checked/', $bloque);

        // Al editar se cambian los destinatarios: ahora solo al 4; al 5 deja de salirle. La lectura del 3 ya no cuenta.
        $this->ok(1, "/mensajes-generales/{$id}/editar", ['titulo' => 'Solo para algunos', 'texto' => 'Revisad la emisora.', 'elegir_destinatarios' => 1, 'destinatarios' => [4]]);
        $this->assertStringContainsString('Destinatarios cambiados', $this->ultimoAviso);
        $this->assertNull(DB::table('app_mensajes_generales')->where('id', $id)->value('editado_en'), 'Cambiar solo los destinatarios no marca el texto como editado');
        $this->puedeVer(4, '/inicio')->assertSee('Solo para algunos');
        $this->puedeVer(5, '/inicio')->assertDontSee('Solo para algunos');
        $this->puedeVer(1, '/mensajes-generales')->assertSee('Para 1 agente · Leído por 0 de 1 agentes');

        // Editar sin las casillas (otro formulario) deja los destinatarios como estaban.
        $this->ok(1, "/mensajes-generales/{$id}/editar", ['titulo' => 'Solo para algunos', 'texto' => 'Revisad la emisora hoy.']);
        $this->assertSame([4], DB::table('app_mensajes_generales_destinatarios')->where('mensaje_id', $id)->pluck('policia_id')->map(fn ($i) => (int) $i)->all());

        // Con todos marcados vuelve a ser para toda la plantilla (sin filas).
        $todos = DB::table('policias')->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'")->pluck('id')->all();
        $this->ok(1, "/mensajes-generales/{$id}/editar", ['titulo' => 'Solo para algunos', 'texto' => 'Revisad la emisora hoy.', 'elegir_destinatarios' => 1, 'destinatarios' => $todos]);
        $this->assertFalse(DB::table('app_mensajes_generales_destinatarios')->where('mensaje_id', $id)->exists());
        $this->puedeVer(5, '/inicio')->assertSee('Solo para algunos');
        $this->puedeVer(1, '/mensajes-generales')->assertSee('Para todos · Leído por 1 de');

        $this->ok(1, "/mensajes-generales/{$id}/borrar");
        $this->assertFalse(DB::table('app_mensajes_generales_destinatarios')->where('mensaje_id', $id)->exists());
    }

    /** En la lista de policías, un aviso con los agentes a los que les falta el email o la fecha de antigüedad. */
    public function test_lista_de_policias_avisa_de_email_o_antiguedad_que_faltan(): void
    {
        $antes = DB::table('policias')->get(['id', 'email', 'fecha_antiguedad', 'activo']);
        DB::table('policias')->update(['email' => 'agente@example.com', 'fecha_antiguedad' => '2010-01-01']);
        $this->como(1)->get('/policias')->assertOk()->assertDontSee('policia-datos-que-faltan', false);

        DB::table('policias')->where('id', 5)->update(['email' => null]);
        DB::table('policias')->where('id', 6)->update(['email' => '', 'fecha_antiguedad' => null]);
        DB::table('policias')->where('id', 7)->update(['fecha_antiguedad' => null, 'activo' => false]);
        DB::table('policias')->where('id', 1)->update(['email' => null, 'fecha_antiguedad' => null]);
        $n = DB::table('policias')->pluck('numero_interno', 'id');

        $html = $this->como(1)->get('/policias')->assertOk()
            ->assertSee('A 2 agentes les faltan datos en la ficha.')
            ->assertSeeInOrder(['href="'.route('policias.edit', 5).'"', 'Nº '.$n[5], 'falta email', 'href="'.route('policias.edit', 6).'"', 'Nº '.$n[6], 'faltan email y fecha de antigüedad'], false)
            ->getContent();
        $aviso = substr($html, (int) strpos($html, 'policia-datos-que-faltan'), 2000);
        $aviso = substr($aviso, 0, (int) strpos($aviso, '</div>'));
        $this->assertStringNotContainsString(route('policias.edit', 7).'"', $aviso, 'Un agente inactivo no sale');
        $this->assertStringNotContainsString(route('policias.edit', 1).'"', $aviso, 'La cuenta admin no sale');

        foreach ($antes as $p) {
            DB::table('policias')->where('id', $p->id)->update(['email' => $p->email, 'fecha_antiguedad' => $p->fecha_antiguedad, 'activo' => $p->activo]);
        }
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

    /** «Borrar leídas» las quita de la lista del agente, pero el administrador sigue viendo que se le enviaron y cuándo las leyó. */
    public function test_las_que_borra_el_agente_se_quedan_en_notificaciones_enviadas(): void
    {
        $avisos = app(Avisos::class);
        $avisos->campana(3, 'info', 'Aviso leído y borrado', '/ap', null);
        $id = DB::table('app_notificaciones')->where('message', 'Aviso leído y borrado')->value('id');
        $this->ok(3, '/notificaciones/leer-todas');
        $avisos->campana(3, 'info', 'Aviso todavía sin leer', '/ap', null);
        $this->ok(3, '/notificaciones/borrar-leidas');

        $this->puedeVer(3, '/notificaciones')->assertDontSee('Aviso leído y borrado')->assertSee('Aviso todavía sin leer');
        $this->como(3)->get("/notificaciones/{$id}/abrir")->assertNotFound();
        $this->como(3)->get("/notificaciones/{$id}/abrir?movil=1")->assertRedirect(route('notificaciones'));
        $html = (string) $this->puedeVer(1, '/notificaciones-enviadas?agente=3')->assertSee('Aviso leído y borrado')->assertSee('Aviso todavía sin leer')->getContent();
        $grupo = (string) str($html)->after('Aviso leído y borrado')->before('</ul>');
        $this->assertStringContainsString('Borrada por el agente ', $grupo);
        $this->assertStringContainsString('Leída ', $grupo);
        $this->assertSame(1, substr_count((string) str($html)->after('ne-grupo'), 'Borrada por el agente ') - DB::table('app_notificaciones')->where('user_id', 3)->whereNotNull('borrada_en')->where('id', '!=', $id)->count());

        // Volver a pulsar no cambia cuándo la borró, y el administrador sí la puede quitar del todo.
        DB::table('app_notificaciones')->where('id', $id)->update(['borrada_en' => '2026-01-02 03:04:05']);
        $this->ok(3, '/notificaciones/borrar-leidas');
        $this->assertSame('2026-01-02 03:04:05', DB::table('app_notificaciones')->where('id', $id)->value('borrada_en'));
        $this->ok(1, '/notificaciones-enviadas/borrar', ['ids' => [$id]]);
        $this->assertFalse(DB::table('app_notificaciones')->where('id', $id)->exists());
    }

    public function test_reportes_esta_siempre_en_administracion_para_el_admin(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => ['reportes' => false]]]);
        $inicio = $this->como(1)->get('/inicio')->assertOk()->getContent();
        $admin = (string) str($inicio)->after('Administración');
        $this->assertStringContainsString(route('reportes.index'), $admin, 'Reportes sale en Administración aunque esté apagado');
        $this->assertSame(['Personal y cuadrante', 'Comunicación', 'Consultas e informes', 'Configuración y sistema'], str($admin)->matchAll('/inicio-grupo-titulo">([^<]+)</')->all());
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
        foreach (['Mi cuadrante', 'Ver cuadrante completo', 'Cambios de turno', 'Turnos extra'] as $acceso) {
            $this->assertStringContainsString($acceso, $grandes);
            $this->assertSame(1, substr_count($inicio, ">{$acceso}"), "«{$acceso}» sale una sola vez");
        }
        $this->assertStringContainsString('inicio-principales-4', $inicio);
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
        $this->assertStringContainsString('inicio-principales-3', $inicio);
        $this->assertStringNotContainsString('Cambios de turno', $inicio);
    }

    public function test_con_cambios_de_turno_apagado_el_supervisor_no_ve_un_enlace_muerto_al_historial(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => array_fill_keys(array_keys(AppState::MODULOS), true)]]);
        $this->guardarReglas(['dashboard' => ['modulos' => ['cambios' => false]]]);

        $this->como(2)->get('/inicio')->assertOk()->assertDontSee('Historial de cambios de turno');
        $this->noPuedeVer(2, '/cambios/historial');
    }
}
