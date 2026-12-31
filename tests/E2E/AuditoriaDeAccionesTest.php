<?php

namespace Tests\E2E;

use App\Http\Controllers\AuditoriaController;
use App\Support\AccionesAuditoria;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Todo lo que hace un agente queda en Auditoría, y nunca lo secreto. */
class AuditoriaDeAccionesTest extends E2ETestCase
{
    private const ADMIN = 1;

    private const SUPERVISOR = 2;

    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
    }

    private function ultima(string $accion): object
    {
        $fila = DB::table('app_auditoria')->where('accion', $accion)->orderByDesc('id')->first();
        $this->assertNotNull($fila, "No se ha guardado «{$accion}»");

        return $fila;
    }

    /** Si falla: pon la ruta nueva en AccionesAuditoria::ETIQUETAS (o en SIN_REGISTRO si no guarda nada). */
    public function test_cada_ruta_que_guarda_algo_tiene_su_nombre_en_auditoria(): void
    {
        $etiquetas = AccionesAuditoria::ETIQUETAS;
        $faltan = [];
        foreach (Route::getRoutes() as $ruta) {
            $nombre = (string) $ruta->getName() ?: ($ruta->uri() === 'login' ? 'login' : '');
            if (! array_diff($ruta->methods(), ['GET', 'HEAD']) || in_array($nombre, AccionesAuditoria::SIN_REGISTRO, true) || in_array($nombre, ['turnos-extra.accion', 'material.accion', 'pendientes.resolver'], true)) {
                continue;
            }
            $claves = str_starts_with($nombre, 'material.') ? ['vestuario'.substr($nombre, 8), 'armamento'.substr($nombre, 8)] : [$nombre];
            foreach ($claves as $clave) {
                if (! isset($etiquetas[mb_strtolower($clave)])) {
                    $faltan[] = $clave ?: $ruta->uri();
                }
            }
        }
        $this->assertSame([], $faltan);

        foreach (['TurnoExtraController' => 'turnos-extra.', 'PendientesController' => ''] as $controlador => $delante) {
            $codigo = (string) file_get_contents(app_path("Http/Controllers/{$controlador}.php"));
            preg_match_all($delante ? "/^\s+'([a-z]+)' => \[fn \(\)/m" : "/^\s+'([a-z-]+\.[a-z]+)' => \[fn \(\)/m", $codigo, $m);
            $this->assertNotEmpty($m[1]);
            foreach ($m[1] as $accion) {
                $this->assertArrayHasKey($delante.$accion, $etiquetas);
            }
        }
        $this->assertSame('AP · Aprobar', AuditoriaController::etiqueta('ap.aprobar'));
    }

    public function test_pedir_y_aprobar_un_ap_guarda_quien_a_quien_y_que_cambio(): void
    {
        $dia = $this->diaCompensable(self::AGENTE, $this->dia(20));
        $this->ok(self::AGENTE, '/ap', ['fecha' => $dia['fecha'] ?? $dia[0], 'turno' => $dia['turno'] ?? $dia[1], 'motivo' => 'Asunto de prueba']);
        $pedido = $this->ultima('ap.store');
        $this->assertSame([self::AGENTE, 'hecho', 'accion'], [(int) $pedido->actor_id, $pedido->resultado, $pedido->canal]);
        $this->assertStringContainsString('Asunto de prueba', $pedido->detalle);
        $this->assertNotNull($pedido->ip);

        $id = (int) $this->ultimo('app_solicitudes_ap')->id;
        $this->ok(self::ADMIN, "/pendientes/ap/{$id}/aprobar");
        $aprobado = $this->ultima('ap.aprobar');
        $this->assertSame([self::ADMIN, self::AGENTE], [(int) $aprobado->actor_id, (int) $aprobado->objetivo_id]);
        $this->assertStringContainsString("#{$id}", $aprobado->resumen);
        $this->assertStringContainsString('→ Aprobad', $aprobado->detalle);
    }

    public function test_lo_que_la_aplicacion_rechaza_tambien_se_guarda_con_su_motivo(): void
    {
        $this->rechazado(self::AGENTE, '/ap', ['fecha' => $this->dia(-3), 'turno' => 'dia']);
        $fila = $this->ultima('ap.store');
        $this->assertSame('rechazado', $fila->resultado);
        $this->assertNotEmpty($fila->resumen);

        $this->como(self::AGENTE)->post('/policias/4/eliminar');
        $fila = $this->ultima('policias.destroy');
        $this->assertSame(['rechazado', self::AGENTE, 4], [$fila->resultado, (int) $fila->actor_id, (int) $fila->objetivo_id], 'Intentar algo sin permiso queda guardado');
    }

    public function test_entrar_fallar_y_salir_quedan_guardados_sin_la_contrasena(): void
    {
        $this->post('/login', ['username' => '102', 'password' => 'miClaveMalPuesta77']);
        $mal = $this->ultima('login');
        $this->assertSame(['rechazado', null, self::AGENTE], [$mal->resultado, $mal->actor_id, (int) $mal->objetivo_id]);

        $this->post('/login', ['username' => 'miClaveEnElUsuario88', 'password' => 'x']);
        $this->assertNull($this->ultima('login')->objetivo_id);

        $this->post('/login', ['username' => '102', 'password' => 'desarrollo123']);
        $bien = $this->ultima('login');
        $this->assertSame(['hecho', self::AGENTE, 'Ha entrado.'], [$bien->resultado, (int) $bien->actor_id, $bien->resumen]);

        $this->post('/logout');
        $this->assertSame(self::AGENTE, (int) $this->ultima('logout')->actor_id);
        $this->assertNada('miClave');
        $this->assertNada('desarrollo123');
    }

    public function test_ni_contrasenas_ni_pin_ni_textos_privados(): void
    {
        Mail::fake();
        $this->como(self::AGENTE)->post('/perfil/password', ['actual' => 'desarrollo123', 'nueva' => 'Secreto-9999', 'nueva2' => 'Secreto-9999']);
        $this->assertSame('hecho', $this->ultima('perfil.password')->resultado);
        $this->ok(self::ADMIN, '/policias/4/acceso', ['password' => 'Secreto-8888', 'password_confirmation' => 'Secreto-8888']);
        $this->assertSame(4, (int) $this->ultima('policias.acceso')->objetivo_id);
        $this->como(self::AGENTE)->post('/cuadrante/enlace', ['pin_enlace' => '735194']);
        $this->ultima('cuadrante.enlace.guardar');
        $this->como(self::AGENTE)->post('/cuadrante/notas', ['fecha' => $this->dia(2), 'texto' => 'Nota Secreto-7777']);
        $this->ultima('notas-dia.store');
        $this->como(self::AGENTE)->post('/bajas', ['fecha_inicio' => $this->dia(3), 'fecha_fin' => $this->dia(3), 'motivo' => 'Motivo Secreto-6666']);
        $this->assertStringContainsString('texto privado', $this->ultima('bajas.store')->detalle);
        $this->como(self::AGENTE)->post('/sugerencias', ['firma' => 'nombre', 'mensaje' => 'Sugerencia Secreto-5555']);
        $this->ultima('sugerencias.store');

        $this->assertNada('Secreto-');
        $this->assertNada('735194');
        $this->assertNada((string) DB::table('policias')->where('id', self::AGENTE)->value('password'));
    }

    public function test_una_sugerencia_anonima_no_deja_rastro_de_quien_la_escribe(): void
    {
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [self::SUPERVISOR]]]);
        $antes = DB::table('app_auditoria')->count();
        $this->ok(self::AGENTE, '/sugerencias', ['firma' => 'anonimo', 'mensaje' => 'Propuesta anónima para el servicio']);
        $id = (int) $this->ultimo('app_sugerencias')->id;
        $this->ok(self::AGENTE, "/sugerencias/{$id}", ['mensaje' => 'Propuesta anónima corregida']);
        $this->ok(self::AGENTE, "/sugerencias/{$id}/eliminar");
        $this->assertSame($antes, DB::table('app_auditoria')->count());
    }

    public function test_actuando_como_otro_se_guarda_que_administrador_lo_hizo(): void
    {
        $this->como(self::ADMIN)->post('/policias/'.self::AGENTE.'/impersonar');
        $this->assertSame(1, DB::table('app_auditoria')->whereIn('accion', ['impersonar', 'policias.impersonar'])->count(), 'Una sola línea por entrar como otro');
        $this->post('/notificaciones/leer-todas');
        $fila = $this->ultima('notificaciones.leertodas');
        $this->assertSame([self::AGENTE, self::ADMIN], [(int) $fila->actor_id, (int) $fila->impersonador_id]);
        $this->post('/impersonacion/salir');

        $this->como(self::ADMIN)->get('/auditoria?accion=notificaciones.leertodas')->assertOk()->assertSee('actuando como este agente');
    }

    public function test_editar_borrar_y_cambiar_ajustes_dice_que_ha_cambiado(): void
    {
        $this->ok(self::ADMIN, '/especialidades', ['codigo' => 'K9', 'nombre' => 'Unidad canina']);
        $id = (int) $this->ultimo('app_especialidades')->id;
        $this->ok(self::ADMIN, "/especialidades/{$id}", ['codigo' => 'K9', 'nombre' => 'Unidad de drones']);
        $this->assertStringContainsString('Unidad canina → Unidad de drones', $this->ultima('especialidades.update')->detalle);
        $this->ok(self::ADMIN, "/especialidades/{$id}/eliminar");
        $this->assertStringContainsString('Unidad de drones', $this->ultima('especialidades.destroy')->detalle);

        $this->ok(self::ADMIN, '/turnos-extra/dias-aviso', ['dias_aviso' => 9]);
        $this->assertMatchesRegularExpression('/dias aviso sin asignar: .* → 9/i', $this->ultima('turnos-extra.diasaviso')->detalle);
    }

    public function test_apuntarse_a_un_turno_extra_dice_que_turno_es(): void
    {
        $fecha = $this->diaLibreHolgado(self::AGENTE, $this->dia(25));
        $this->ok(self::ADMIN, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => $fecha, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $this->ultima('turnos-extra.store');
        $id = (int) DB::table('app_vacantes')->max('id');
        $this->ok(self::AGENTE, '/turnos-extra/apuntarme', ['turnos' => [$id]]);
        $fila = $this->ultima('turnos-extra.apuntarme');
        $this->assertStringContainsString(substr($fecha, 8, 2).'/'.substr($fecha, 5, 2).'/'.substr($fecha, 0, 4).' Día', $fila->detalle);
        $this->ok(self::AGENTE, "/turnos-extra/local-{$id}/desapuntarse");
        $this->assertSame('hecho', $this->ultima('turnos-extra.desapuntarse')->resultado);
    }

    public function test_descargas_si_y_paginas_que_solo_se_miran_no(): void
    {
        $antes = DB::table('app_auditoria')->count();
        $this->como(self::ADMIN)->get('/inicio')->assertOk();
        $this->get('/auditoria')->assertOk();
        $this->assertSame($antes, DB::table('app_auditoria')->count());

        $this->get('/auditoria?formato=csv')->assertOk();
        $this->assertSame(self::ADMIN, (int) $this->ultima('descargar.csv')->actor_id);
    }

    public function test_la_pantalla_filtra_por_resultado_y_por_agente(): void
    {
        $this->como(self::ADMIN)->get('/auditoria?resultado=rechazado&agente='.self::AGENTE)->assertOk()
            ->assertSee('Rechazado')->assertSee('Policías · Eliminar')->assertDontSee('Ha entrado.');
    }

    public function test_la_sesion_que_se_cierra_sola_queda_guardada(): void
    {
        $this->como(self::AGENTE)->withSession(['ultimo_uso' => time() - 90 * 3600])->get('/inicio')->assertRedirect();
        $this->assertStringContainsString('inactividad', $this->ultima('sesion.cerrada')->resumen);
    }

    /** Va la última: deja la tabla sin una columna. */
    public function test_si_auditoria_falla_el_agente_puede_seguir_trabajando(): void
    {
        Schema::table('app_auditoria', fn ($t) => $t->dropColumn('resultado'));
        $this->ok(self::SUPERVISOR, '/notificaciones/leer-todas');
        $this->ok(self::ADMIN, '/especialidades', ['codigo' => 'SR', 'nombre' => 'Sin registro']);
        $this->assertTrue(DB::table('app_especialidades')->where('nombre', 'Sin registro')->exists());
    }

    private function assertNada(string $texto): void
    {
        $this->assertSame([], DB::table('app_auditoria')->where(fn ($q) => $q->where('resumen', 'like', "%{$texto}%")->orWhere('detalle', 'like', "%{$texto}%")
            ->orWhere('actor_label', 'like', "%{$texto}%")->orWhere('objetivo_label', 'like', "%{$texto}%"))->pluck('accion')->all());
    }
}
