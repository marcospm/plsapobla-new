<?php

namespace Tests\E2E;

use App\Support\Fechas;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * La prolongación aprobada lleva su hoja de horas extra; enviada, el agente la corrige o cancela el envío, y procesada solo la
 * corrige el administrador o un responsable del cuadrante. Lo que falta por hacer sale en «Mi cuadrante» y se avisa una vez.
 */
class HojaProlongacionYPendientesTest extends E2ETestCase
{
    private const AGENTE = 4;

    private const RESPONSABLE = 3;

    /** Procesa hojas (crea turnos extra), pero no es responsable del cuadrante. */
    private const CREADOR = 5;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(90), 'fase' => 0]);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE]], 'turnosExtra' => ['creadoresIds' => [self::CREADOR]], 'prolongacion' => ['maxHorasPlazoSolicitud' => 720]]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['app_hojas_horas_extra', 'app_solicitudes_prolongacion', 'app_vacantes', 'app_notificaciones'] as $tabla) {
            DB::table($tabla)->delete();
        }
        Cache::flush();
    }

    /** Un turno de ese tipo ya hecho por el agente. */
    private function hecho(string $turno): string
    {
        for ($i = 0; $i < 12; $i++) {
            [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(-15), $i);
            if ($t === $turno && $f < $this->dia(-1)) {
                return $f;
            }
        }
        $this->fail("Sin turno de {$turno} hecho");
    }

    private function prolongacion(string $turno, int $minutos): int
    {
        $this->ok(self::AGENTE, '/prolongacion', ['fecha' => $this->hecho($turno), 'turno' => $turno, ...$this->trasTurno($turno, $minutos), 'motivo' => 'Detenido al final del turno']);

        return (int) $this->ultimo('app_solicitudes_prolongacion')->id;
    }

    private function vacante(string $fecha, string $turno): int
    {
        return (int) DB::table('app_vacantes')->insertGetId(['fecha' => $fecha, 'turno' => $turno, 'motivo' => 'Fiestas', 'policia_asignado_id' => self::AGENTE]);
    }

    public function test_la_prolongacion_lleva_hoja_desde_que_se_aprueba(): void
    {
        $id = $this->prolongacion('noche', 90);
        $url = "/hojas-horas-extra/prolongacion/{$id}";
        $this->noPuedeVer(self::AGENTE, $url);
        $this->rechazado(self::AGENTE, $url, ['accion' => 'enviar', 'd' => ['motivoTareas' => 'x']]);
        $this->puedeVer(self::AGENTE, "/prolongacion/{$id}")->assertDontSee($url, false);

        $this->ok(1, "/prolongacion/{$id}/aprobar");
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', 'like', '%ha sido aprobada. Rellena y envía su hoja de horas extra.')->exists());
        foreach (['/inicio', '/prolongacion', "/prolongacion/{$id}", '/hojas-horas-extra', '/pendientes'] as $pantalla) {
            $this->puedeVer(self::AGENTE, $pantalla)->assertSee($url, false);
        }
        $this->noPuedeVer(self::RESPONSABLE, $url);

        // Lo que ya se sabe sale puesto: la fecha es la del día en que se hizo (tras una noche, el siguiente).
        session()->flush();
        $d = $this->formulario($this->puedeVer(self::AGENTE, $url)->getContent(), $url)['d'];
        $dia = date('Y-m-d', strtotime($this->hecho('noche').' +1 day'));
        $this->assertSame([$dia, '1.5', 'prolongacio', 'pro_3', 'Detenido al final del turno'], ["{$d['any']}-{$d['mes']}-{$d['dia']}", $d['totalHores'], $d['tipusHores'], $d['opcio'], $d['motivoTareas']]);

        $this->ok(self::AGENTE, $url, ['accion' => 'enviar', 'd' => $d]);
        $this->puedeVer(self::AGENTE, "/prolongacion/{$id}")->assertSee('Ver hoja de horas extra');
        $this->puedeVer(1, '/hojas-horas-extra/enviadas')->assertSee('Prolongación · 06:00–07:30');
    }

    public function test_mas_de_tres_horas_marca_su_opcion(): void
    {
        $id = $this->prolongacion('dia', 200);
        $this->ok(1, "/prolongacion/{$id}/aprobar");
        session()->flush();
        $url = "/hojas-horas-extra/prolongacion/{$id}";
        $this->assertSame('pro_mas3', $this->formulario($this->puedeVer(self::AGENTE, $url)->getContent(), $url)['d']['opcio']);
    }

    public function test_enviada_la_corrige_o_cancela_el_agente_y_procesada_solo_quien_lleva_el_cuadrante(): void
    {
        $ref = $this->vacante($this->dia(-2), 'dia');
        $url = "/hojas-horas-extra/local/{$ref}";
        $enviar = fn (string $motivo) => $this->ok(self::AGENTE, $url, ['accion' => 'enviar', 'd' => ['motivoTareas' => $motivo]]);
        $hoja = fn () => $this->ultimo('app_hojas_horas_extra');
        $enviar('Uno');
        $h = $hoja()->id;
        $propia = "/hojas-horas-extra/{$h}";

        // Enviada: la corrige y la cancela él, y nadie más.
        $enviar('Dos');
        $this->puedeVer(self::AGENTE, '/hojas-horas-extra')->assertSee('Editar')->assertSee("{$propia}/cancelar", false);
        foreach ([1, self::RESPONSABLE, self::CREADOR, 6] as $otro) {
            $this->rechazado($otro, "{$propia}/cancelar");
            $this->rechazado($otro, "{$propia}/editar", ['d' => ['motivoTareas' => 'Otro']]);
        }
        $this->rechazado(self::AGENTE, "{$propia}/editar", ['d' => ['motivoTareas' => 'Otro']]);
        $this->ok(self::AGENTE, "{$propia}/cancelar");
        $this->assertSame(['borrador', null, 'Dos'], [$hoja()->estado, $hoja()->enviada_en, json_decode($hoja()->datos, true)['motivoTareas']]);
        $this->rechazado(1, "{$propia}/procesar");
        $this->rechazado(self::AGENTE, "{$propia}/cancelar");
        $this->puedeVer(self::AGENTE, '/inicio')->assertSee('Hoja de horas extra por rellenar');

        // Procesada: el agente solo la ve.
        $enviar('Tres');
        $this->ok(self::CREADOR, "{$propia}/procesar");
        $this->rechazado(self::AGENTE, $url, ['accion' => 'enviar', 'd' => ['motivoTareas' => 'Cuatro']]);
        $this->rechazado(self::AGENTE, "{$propia}/cancelar");
        $this->noPuedeVer(self::AGENTE, "{$propia}/editar");
        $this->como(self::AGENTE)->get($url)->assertRedirect($propia);
        session()->flush();
        $this->puedeVer(self::AGENTE, $propia)->assertSee('Ya está procesada')->assertDontSee('Corregir')->assertDontSee('Cancelar envío');
        $this->puedeVer(self::AGENTE, '/hojas-horas-extra')->assertDontSee($url, false)->assertDontSee('Cancelar envío');

        // Quien solo procesa tampoco la corrige; el responsable y el administrador, sí, y sigue procesada.
        $this->noPuedeVer(self::CREADOR, "{$propia}/editar");
        $this->rechazado(self::CREADOR, "{$propia}/editar", ['d' => ['motivoTareas' => 'Otro']]);
        $this->puedeVer(self::CREADOR, '/hojas-horas-extra/enviadas?estado=procesada')->assertDontSee("{$propia}/editar", false);
        $avisos = DB::table('app_notificaciones')->count();
        foreach ([self::RESPONSABLE => 'Del responsable', 1 => 'Del administrador'] as $quien => $motivo) {
            session()->flush();
            $this->puedeVer($quien, '/hojas-horas-extra/enviadas?estado=procesada')->assertSee("{$propia}/editar", false);
            $datos = $this->formulario($this->puedeVer($quien, "{$propia}/editar")->assertSee('Guardar corrección')->getContent(), "{$propia}/editar");
            $datos['d']['motivoTareas'] = $motivo;
            $this->ok($quien, "{$propia}/editar", $datos);
            $this->assertSame(['procesada', $motivo], [$hoja()->estado, json_decode($hoja()->datos, true)['motivoTareas']]);
        }
        $this->assertSame(2, DB::table('app_auditoria')->where('accion', 'hoja_extra_corregir')->where('objetivo_id', self::AGENTE)->count());
        $this->assertSame($avisos, DB::table('app_notificaciones')->count());
    }

    public function test_mi_cuadrante_dice_al_agente_lo_que_le_falta(): void
    {
        $this->puedeVer(self::AGENTE, '/cuadrante?mine=1')->assertDontSee('id="mi-pendientes"', false);
        $ref = $this->vacante($this->dia(-2), 'dia');
        $this->puedeVer(self::AGENTE, '/cuadrante?mine=1')->assertSee('Tienes 1 cosa pendiente: 1 hoja de horas extra por enviar.')->assertSee('Ver pendientes');
        $this->puedeVer(self::AGENTE, '/pendientes')->assertSee('Tus hojas de horas extra')->assertSee("/hojas-horas-extra/local/{$ref}", false);

        // Dos turnos extra apuntados: sin ordenar y sin decir con cuántos se conforma.
        $desde = $this->dia(30);
        foreach ([1, 2] as $_) {
            $f = $this->diaLibreHolgado(self::AGENTE, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
            $this->ok(self::AGENTE, '/turnos-extra/apuntarme', ['turnos' => [$this->ultimo('app_vacantes')->id]]);
        }
        $this->puedeVer(self::AGENTE, '/cuadrante?mine=1')->assertSee('Tienes 4 cosas pendientes: 1 hoja de horas extra por enviar, 2 turnos extra por ordenar y 1 respuesta sobre con cuántos turnos extra te conformas.');
        $this->puedeVer(self::AGENTE, '/pendientes')->assertSee('2 turnos sin ordenar')->assertSee('#mi-orden', false);

        // Con «Turnos extra» apagado no sale nada de eso.
        $this->guardarReglas(['dashboard' => ['modulos' => ['turnosExtra' => false]]]);
        $this->puedeVer(self::AGENTE, '/cuadrante?mine=1')->assertDontSee('id="mi-pendientes"', false);
        $this->guardarReglas(['dashboard' => ['modulos' => ['turnosExtra' => true]]]);
    }

    public function test_avisa_una_sola_vez_de_la_hoja_que_falta(): void
    {
        $avisos = fn () => DB::table('app_notificaciones')->where('message', 'like', 'Tienes pendiente la hoja de horas extra%')->orderBy('created_at')->get(['user_id', 'message', 'hash']);
        $f = $this->dia(2);
        $ref = $this->vacante($f, 'dia');
        $this->vacante($this->dia(-20), 'dia'); // demasiado antiguo: no se avisa de lo de antes
        $enviada = $this->vacante($this->dia(1), 'dia');
        $this->travelTo(now(Fechas::tz())->parse($this->dia(1).' 07:00', Fechas::tz()));
        $this->ok(self::AGENTE, "/hojas-horas-extra/local/{$enviada}", ['accion' => 'enviar', 'd' => ['motivoTareas' => 'Hecho']]);

        // Hasta que no acaba el turno, nada.
        $this->travelTo(now(Fechas::tz())->parse("{$f} 17:59", Fechas::tz()));
        $this->assertSame(0, Artisan::call('avisos:turno'));
        $this->assertCount(0, $avisos());

        $this->travelTo(now(Fechas::tz())->parse("{$f} 18:00", Fechas::tz()));
        Artisan::call('avisos:turno');
        Artisan::call('avisos:turno');
        $this->assertCount(1, $avisos());
        $this->assertSame([self::AGENTE, "/hojas-horas-extra/local/{$ref}"], [(int) $avisos()[0]->user_id, $avisos()[0]->hash]);
        $this->assertStringContainsString(Fechas::corta($f), $avisos()[0]->message);
        $this->travelBack();
    }

    public function test_lo_aprobado_cuando_ya_estaba_hecho_no_se_avisa_dos_veces(): void
    {
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(3));
        $fin = $t === 'dia' ? "{$f} 19:00" : date('Y-m-d', strtotime("{$f} +1 day")).' 07:00';
        $this->ok(1, '/prolongacion/asignar', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, ...$this->trasTurno($t, 60), 'motivo' => 'Relevo tarde']);
        $id = $this->ultimo('app_solicitudes_prolongacion')->id;
        $avisos = fn () => DB::table('app_notificaciones')->where('message', 'like', 'Tienes pendiente la hoja%')->count();
        $this->travelTo(now(Fechas::tz())->parse($fin, Fechas::tz()));
        // Aprobada después de hacerla: el aviso de la aprobación ya pide la hoja.
        DB::table('app_solicitudes_prolongacion')->where('id', $id)->update(['aprobada_en' => now()->addMinute()]);
        Artisan::call('avisos:turno');
        $this->assertSame(0, $avisos());
        // Aprobada antes: al acabar se le recuerda.
        DB::table('app_solicitudes_prolongacion')->where('id', $id)->update(['aprobada_en' => now()->subDay()]);
        Artisan::call('avisos:turno');
        $this->assertSame(1, $avisos());
        $this->travelBack();
    }
}
