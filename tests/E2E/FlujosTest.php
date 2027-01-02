<?php

namespace Tests\E2E;

use App\Http\Controllers\Auth\ContrasenaOlvidadaController;
use App\Http\Controllers\TurnoExtraController;
use App\Mail\EnlaceCambiarContrasena;
use App\Models\Policia;
use App\Services\CuadranteAdminService;
use App\Services\HojaServicioService;
use App\Services\MapaService;
use App\Services\MaterialService;
use App\Support\AppState;
use App\Support\Reglas;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Recorrido de todos los flujos: cuadrante, AP, compensación, vacaciones, bajas, cambios, turnos
 * extra, turnos específicos, prolongación, sugerencias, material, documentación, mapa, policías,
 * perfil y configuración. Ver E2ETestCase para cómo lanzarlas.
 *
 * Aquí 101 (id 2) es supervisor y además responsable de vestuario y armamento, y todos dependen de él.
 */
class FlujosTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ponerRoles(2, ['ROLE_SUPERVISOR', 'ROLE_RESPONSABLE_VESTUARIO', 'ROLE_RESPONSABLE_ARMAMENTO']);
    }
    // ------------------------------------------------------------------ pruebas

    public function test_01_generar_cuadrante_y_ajuste_manual(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(379), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(379), 'fase' => 3]);
        $this->assertSame(6, DB::table('app_cuadrantes')->count());
        $this->assertSame(['trabajo:dia'], $this->tiposDia(3, $this->dia(-20)));
        $this->assertSame(['libre'], $this->tiposDia(5, $this->dia(-20)));

        $this->rechazado(3, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(30), 'hasta' => $this->dia(60), 'fase' => 0]);

        $libre = $this->diaLibre(4, $this->dia(80));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 4, 'fecha' => $libre, 'modo' => 'dia', 'motivo' => 'Refuerzo fiestas']);
        $this->assertSame(['trabajo:dia'], $this->tiposDia(4, $libre));
        // En un día libre es un turno extra: se quita como tal.
        $this->ok(1, '/cuadrantes/ajuste/horas/'.$this->ultimo('app_vacantes')->id.'/quitar');
        $this->assertSame(['libre'], $this->tiposDia(4, $libre));

        // «Policía tutor» desde el ajuste de un día: crea un periodo de ese día y el turno se conserva.
        [$trabajo, $turno] = $this->diaTrabajo(4, $this->dia(90));
        $tutor = ['policia_id' => 4, 'fecha' => $trabajo, 'modo' => 'tutor', 'hora_inicio' => '08:00', 'hora_fin' => '15:00'];
        // Solo a quien tiene el rol de policía tutor le aparece la opción (y solo a él se le acepta).
        $this->rolTutor(4, false);
        $this->como(1)->get("/cuadrantes/ajuste?policia=4&fecha={$trabajo}")->assertOk()->assertDontSee('name="modo" value="tutor"', false);
        $this->como(1)->post('/cuadrantes/ajuste', $tutor)->assertSessionHasErrors('ajuste');
        $this->assertFalse(DB::table('app_policia_tutor')->where('policia_id', 4)->exists());
        $this->assertNotContains('ROLE_POLICIA_TUTOR', Policia::find(4)->roles(), 'No se le pone el rol por su cuenta');
        $this->rolTutor(4);
        $this->como(1)->get("/cuadrantes/ajuste?policia=4&fecha={$trabajo}")->assertSee('name="modo" value="tutor"', false);
        $this->ok(1, '/cuadrantes/ajuste', $tutor);
        $this->assertTrue(DB::table('app_policia_tutor')->where('policia_id', 4)->where('fecha_inicio', $trabajo)->where('fecha_fin', $trabajo)->exists());
        $this->assertSame(["trabajo:{$turno}"], $this->tiposDia(4, $trabajo));
        $this->como(1)->get("/cuadrantes/ajuste?policia=4&fecha={$trabajo}")->assertSee('Policía tutor 08:00–15:00');
        $pt = $this->ultimo('app_policia_tutor');

        // Un agente sin permiso no ajusta; marcado como «Responsable del cuadrante» en Configuraciones, sí.
        $this->noPuedeVer(3, "/cuadrantes/ajuste?policia=4&fecha={$trabajo}");
        $this->rechazado(3, "/cuadrantes/ajuste/tutor/{$pt->id}/quitar", ['fecha' => $trabajo]);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [3]]]);
        $this->puedeVer(3, '/cuadrante?mes='.substr($trabajo, 0, 7))->assertSee(route('cuadrantes.ajuste', ['policia' => 4, 'fecha' => $trabajo]));
        $this->noPuedeVer(3, '/cuadrantes');

        // Quitar el policía tutor desde el ajuste: el periodo de tres días se parte y el día queda libre de PT.
        DB::table('app_policia_tutor')->where('id', $pt->id)->update(['fecha_inicio' => $this->dia(89), 'fecha_fin' => $this->dia(91)]);
        $medio = $this->dia(90);
        $this->ok(3, "/cuadrantes/ajuste/tutor/{$pt->id}/quitar", ['fecha' => $medio]);
        $periodos = DB::table('app_policia_tutor')->where('policia_id', 4)->orderBy('fecha_inicio')->get(['fecha_inicio', 'fecha_fin'])
            ->map(fn ($r) => substr($r->fecha_inicio, 0, 10).'/'.substr($r->fecha_fin, 0, 10))->all();
        $this->assertSame([$this->dia(89).'/'.$this->dia(89), $this->dia(91).'/'.$this->dia(91)], $periodos);
        $this->ok(3, '/cuadrantes/ajuste', ['policia_id' => 4, 'fecha' => $trabajo, 'modo' => 'libre', 'motivo' => 'Responsable del cuadrante']);
        $this->assertSame(['libre'], $this->tiposDia(4, $trabajo));
        // El controlador de «quitar» ya se usó arriba y guarda el estado de entonces: se deshace con un servicio nuevo.
        $this->app->forgetScopedInstances();
        app(CuadranteAdminService::class)->quitarAjuste(Policia::findOrFail(3), 4, $trabajo);
        $this->assertSame(["trabajo:{$turno}"], $this->tiposDia(4, $trabajo));
        DB::table('app_policia_tutor')->where('policia_id', 4)->delete();
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => null]]);

        $this->como(1)->get('/cuadrantes')->assertOk();
        foreach (['/cuadrante?mes='.$this->mes(30), '/cuadrante?mes='.$this->mes(30).'&mine=1', '/vista?mes='.$this->mes(30)] as $url) {
            $this->como(3)->get($url)->assertOk();
        }
        $this->get('/vista?mes='.$this->mes(30))->assertOk();

        // Mi cuadrante: cada día se puede tocar y los accesos directos llevan la fecha puesta.
        $this->puedeVer(3, '/cuadrante?mine=1&mes='.$this->mes(30))->assertSee('data-fecha="'.$this->mes(30).'-01"', false)->assertSee('Pedir cambio de turno')->assertSee('Quién trabaja ese día')
            ->assertSee('Pedir AP')->assertSee('/ap/nueva?fecha=FECHA"', false)->assertSee('Pedir permiso')->assertSee('/permisos/nueva?fecha=FECHA"', false)->assertSee('data-hasta="'.now(config('cuadrante.timezone'))->addHours(app(Reglas::class)->ap()['maxHorasAntelacion'])->toDateString().'"', false);
        // También un día libre se puede tocar, y el detalle dice quién trabaja, también uno mismo si le toca.
        $libre3 = $this->diaLibre(3, $this->dia(30));
        [$trabajo3, $turno3] = $this->diaTrabajo(3, $libre3);
        if (substr($libre3, 0, 7) !== substr($trabajo3, 0, 7)) {
            // A fin de mes el siguiente turno cae en el mes que viene: se miran los dos allí.
            $libre3 = $this->diaLibre(3, substr($trabajo3, 0, 7).'-01');
            [$trabajo3, $turno3] = $this->diaTrabajo(3, $libre3);
        }
        $this->assertSame(substr($libre3, 0, 7), substr($trabajo3, 0, 7), 'El día libre y el de trabajo tienen que caer en el mismo mes');
        $this->puedeVer(3, '/cuadrante?mine=1&mes='.substr($libre3, 0, 7))
            ->assertSee('role="button" data-turno="0" data-fecha="'.$libre3.'"', false)
            ->assertSee('<h3 class="mi-dia-trabajan-titulo">Quién trabaja ese día</h3>', false)->assertDontSee('href="#">Quién trabaja ese día</a>', false)
            ->assertViewHas('trabajanPorDia', function (array $trabajan) use ($libre3, $trabajo3, $turno3): bool {
                $todos = fn (string $f) => array_merge(...array_values($trabajan[(int) substr($f, 8, 2)] ?? ['dia' => [], 'noche' => [], 'extra' => []]));

                return ! in_array('102', $todos($libre3), true)
                    && in_array('101', $trabajan[(int) substr($trabajo3, 8, 2)][$turno3] ?? [], true)
                    && in_array('103', $trabajan[(int) substr($trabajo3, 8, 2)][$turno3] ?? [], true)
                    && in_array('102', $trabajan[(int) substr($trabajo3, 8, 2)][$turno3] ?? [], true);
            });
        $this->puedeVer(3, '/ap/nueva?fecha='.$this->dia(30))->assertSee('value="'.$this->dia(30).'"', false);
        $this->puedeVer(3, '/cambios/nueva?fecha='.$this->dia(30))->assertSee('value="'.$this->dia(30).'"', false);
    }

    public function test_02_ap_crear_aprobar_rechazar_cancelar(): void
    {
        [$f, $t] = $this->diaTrabajo(3, $this->dia(8));
        $this->ok(3, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto personal']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame('pendiente_aprobacion', $ap->estado);

        $this->rechazado(4, "/ap/{$ap->id}/aprobar");
        $this->rechazado(2, "/ap/{$ap->id}/aprobar"); // el supervisor tampoco
        $this->ok(1, "/ap/{$ap->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'));
        $this->assertSame(['ap:'.$t], $this->tiposDia(3, $f));

        // Cobertura: se publica un turno extra para cubrir el AP.
        $this->ok(1, '/turnos-extra/cobertura', ['tipo' => 'ap', 'fecha' => $f, 'turno' => $t, 'policia_id' => 3, 'inscripcion_hasta' => $this->plazo()]);
        $this->assertTrue(DB::table('app_vacantes')->where('fecha', $f)->where('turno', $t)->exists(), 'No se creó la plaza de cobertura del AP');

        // El agente no puede cancelar un AP aprobado; el admin sí, y el día vuelve a trabajo.
        $this->rechazado(3, "/ap/{$ap->id}/cancelar", ['motivo' => 'Ya no lo necesito']);
        $this->ok(1, "/ap/{$ap->id}/cancelar", ['motivo' => 'Ya no lo necesita']);
        $this->assertSame(['trabajo:'.$t], $this->tiposDia(3, $f));
        $this->assertFalse(DB::table('app_vacantes')->where('fecha', $f)->where('turno', $t)->whereNull('policia_asignado_id')->exists(), 'La cobertura sin asignar debía retirarse');

        [$f2, $t2] = $this->diaTrabajo(4, $this->dia(8));
        $this->ok(4, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Médico']);
        $ap2 = $this->ultimo('app_solicitudes_ap');
        $this->rechazado(1, "/ap/{$ap2->id}/rechazar", ['motivo' => '']);
        $this->ok(1, "/ap/{$ap2->id}/rechazar", ['motivo' => 'Falta personal ese día']);
        $this->assertSame('rechazada', DB::table('app_solicitudes_ap')->where('id', $ap2->id)->value('estado'));
        $this->assertSame(['trabajo:'.$t2], $this->tiposDia(4, $f2));

        // Un AP en un día libre no se puede pedir.
        $this->rechazado(3, '/ap', ['fecha' => $this->diaLibre(3, $this->dia(8)), 'turno' => 'dia', 'motivo' => 'x']);

        foreach (['/ap', "/ap/{$ap->id}", '/ap/nueva'] as $url) {
            $this->como(3)->get($url)->assertOk();
        }
    }

    public function test_02b_bandeja_de_pendientes(): void
    {
        [$f, $t] = $this->diaTrabajo(3, $this->dia(14));
        $this->ok(3, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Bandeja']);
        $ap = $this->ultimo('app_solicitudes_ap');
        [$f2, $t2] = $this->diaTrabajo(4, $this->dia(20));
        $this->ok(4, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Bandeja 2']);
        $ap2 = $this->ultimo('app_solicitudes_ap');

        // Quien aprueba las ve en la bandeja con sus botones; un compañero no.
        $this->puedeVer(1, '/pendientes')->assertSee('AP por aprobar')->assertSee(route('pendientes.resolver', ['ap', $ap->id, 'aprobar']), false);
        $this->puedeVer(4, '/pendientes')->assertDontSee(route('pendientes.resolver', ['ap', $ap->id, 'aprobar']), false);
        $this->rechazado(4, "/pendientes/ap/{$ap->id}/aprobar");

        $this->ok(1, "/pendientes/ap/{$ap->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'));
        $this->assertSame(['ap:'.$t], $this->tiposDia(3, $f));

        $this->rechazado(1, "/pendientes/ap/{$ap2->id}/rechazar", ['motivo' => '']);
        $this->ok(1, "/pendientes/ap/{$ap2->id}/rechazar", ['motivo' => 'Falta personal']);
        $this->assertSame('rechazada', DB::table('app_solicitudes_ap')->where('id', $ap2->id)->value('estado'));
        $this->puedeVer(1, '/pendientes')->assertDontSee(route('pendientes.resolver', ['ap', $ap->id, 'aprobar']), false);

        // Se deja como estaba para el resto de pruebas.
        $this->ok(1, "/ap/{$ap->id}/cancelar", ['motivo' => 'Prueba de la bandeja']);
    }

    public function test_03_compensacion(): void
    {
        [$f, $t] = $this->diaCompensable(5, $this->dia(8));
        $this->ok(5, '/compensacion', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Horas acumuladas']);
        $s = $this->ultimo('app_solicitudes_compensacion');
        $this->ok(1, "/compensacion/{$s->id}/aprobar");
        $this->assertSame(['compensacion:'.$t], $this->tiposDia(5, $f));
        $this->ok(1, "/compensacion/{$s->id}/cancelar", ['motivo' => 'Error']);
        $this->assertSame(['trabajo:'.$t], $this->tiposDia(5, $f));
        $this->como(5)->get('/compensacion')->assertOk();
    }

    public function test_04_vacaciones_y_cobertura(): void
    {
        [$ini, $tIni] = $this->diaTrabajo(6, $this->dia(170));
        $fin = date('Y-m-d', strtotime($ini.' +11 days'));
        $this->ok(6, '/vacaciones', ['fecha_inicio' => $ini, 'fecha_fin' => $fin]);
        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->assertContains($v->estado, ['pendiente_aprobacion', 'aprobada']);
        if ($v->estado !== 'aprobada') {
            $this->rechazado(7, "/vacaciones/{$v->id}/aprobar");
            $this->ok(1, "/vacaciones/{$v->id}/aprobar");
        }
        [$fT, $tT] = [$ini, $tIni];
        $this->assertSame(['vacaciones:'.$tT], $this->tiposDia(6, $fT), 'Los días de trabajo de las vacaciones aprobadas deben marcarse');
        $this->como(1)->get('/turnos-extra/vacaciones?desde='.$this->dia(160).'&hasta='.$this->dia(200))->assertOk();
        $this->ok(1, '/turnos-extra/vacaciones', ['fecha' => $fT, 'turno' => $tT, 'policia_id' => 6, 'inscripcion_hasta' => $this->plazo(), 'desde' => $this->dia(160), 'hasta' => $this->dia(200)]);
        $this->assertTrue(DB::table('app_vacantes')->where('fecha', $fT)->where('turno', $tT)->exists());
        // En Gestión, por agente: el turno que han generado sus vacaciones sale en su lista y en el recuento.
        $porAgente = $this->como(1)->get('/turnos-extra?agente=6')->assertOk()->assertSee('Cubre su ausencia');
        $resumen = TurnoExtraController::resumenAgente(collect($porAgente->viewData('items')), (object) ['id' => 6, 'numero' => (string) DB::table('policias')->where('id', 6)->value('numero_interno')], []);
        $this->assertGreaterThanOrEqual(1, $porAgente->viewData('resumenAgente')['generados']);
        $this->assertSame(1, $resumen['generados']);
        $this->como(1)->get('/turnos-extra?agente=7')->assertOk()->assertDontSee('Cubre su ausencia');

        $this->ok(1, "/vacaciones/{$v->id}/cancelar", ['motivo' => 'Cambio de fechas']);
        $this->assertSame(['trabajo:'.$tT], $this->tiposDia(6, $fT));

        $this->ok(7, '/vacaciones', ['fecha_inicio' => $this->dia(200), 'fecha_fin' => $this->dia(211)]);
        $v2 = $this->ultimo('app_solicitudes_vacaciones');
        if ($v2->estado === 'pendiente_aprobacion') {
            // Pendiente: la edita el propio agente (y el admin); otro agente, no.
            $this->rechazado(5, "/vacaciones/{$v2->id}/editar", ['fecha_inicio' => $this->dia(202), 'fecha_fin' => $this->dia(213)]);
            $this->ok(7, "/vacaciones/{$v2->id}/editar", ['fecha_inicio' => $this->dia(201), 'fecha_fin' => $this->dia(212)]);
            $this->ok(1, "/vacaciones/{$v2->id}/editar", ['fecha_inicio' => $this->dia(202), 'fecha_fin' => $this->dia(213)]);
            $this->ok(1, "/vacaciones/{$v2->id}/rechazar", ['motivo' => 'Coincide con otro compañero']);
        }
        foreach (['/vacaciones', "/vacaciones/{$v->id}", '/vacaciones/nueva'] as $url) {
            $this->como(6)->get($url)->assertOk();
        }
    }

    public function test_05_bajas(): void
    {
        $this->ok(7, '/bajas', ['fecha_inicio' => $this->dia(80), 'fecha_fin' => $this->dia(84), 'motivo' => 'Gripe']);
        $b = $this->ultimo('app_solicitudes_baja');
        $this->ok(7, "/bajas/{$b->id}/editar", ['fecha_inicio' => $this->dia(80), 'fecha_fin' => $this->dia(86), 'motivo' => 'Gripe fuerte']);
        if (DB::table('app_solicitudes_baja')->where('id', $b->id)->value('estado') !== 'aprobada') {
            $this->ok(1, "/bajas/{$b->id}/aprobar");
        }
        $this->assertSame('aprobada', DB::table('app_solicitudes_baja')->where('id', $b->id)->value('estado'));
        $this->como(1)->get('/cuadrante?mes='.$this->mes(82))->assertOk()->assertSee('B');
        $this->ok(1, "/bajas/{$b->id}/cancelar", ['motivo' => 'Alta anticipada']);
        $this->como(7)->get('/bajas')->assertOk();
    }

    public function test_06_cambio_de_turno(): void
    {
        // 102 (grupo 1) da un turno suyo y recibe uno de 104 (grupo 2) en un día en que 102 libra.
        [$fSol, $tSol] = $this->diaTrabajo(3, $this->dia(110));
        $fDest = null;
        $tDest = null;
        for ($i = 0; $i < 20 && ! $fDest; $i++) {
            [$f, $t] = $this->diaTrabajo(5, $this->dia(110), $i);
            if ($this->tiposDia(3, $f) === ['libre'] && $this->tiposDia(5, $fSol) === ['libre']) {
                [$fDest, $tDest] = [$f, $t];
            }
        }
        $this->assertNotNull($fDest, 'No se encontró un par de días válidos para el cambio');
        $this->ok(3, '/cambios', ['destinatario_id' => 5, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
            'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest, 'motivo' => 'Boda de un familiar']);
        $c = $this->ultimo('app_solicitudes_cambio');
        $this->rechazado(4, "/cambios/{$c->id}/aceptar");
        // El compañero ve primero lo suyo y debajo, aparte, lo que le piden otros, al que lleva el botón de arriba.
        $this->puedeVer(5, '/cambios')->assertSeeInOrder(['Ver pendientes de otros agentes (1)', 'data-autofiltro-zona="lista"', 'Mis cambios', 'id="cambios-por-responder"', 'De otros agentes: esperan tu respuesta (1)', 'Te lo pide Nº 102', 'Espera tu respuesta', "/cambios/{$c->id}\""], false);
        $this->puedeVer(3, '/cambios')->assertSeeInOrder(['Mis cambios', 'Lo pediste tú', 'Falta que responda Nº 104'])->assertDontSee('Ver pendientes de otros agentes (')->assertDontSee('De otros agentes:');
        // Por defecto, después de aceptar el compañero falta que lo apruebe un responsable (ninguno de los dos agentes).
        $this->ok(5, "/cambios/{$c->id}/aceptar");
        $this->assertSame('pendiente_aprobaciones', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'));
        $this->rechazado(3, "/cambios/{$c->id}/aprobar");
        $this->rechazado(5, "/cambios/{$c->id}/aprobar");
        $this->ok(1, "/cambios/{$c->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'));
        $this->assertContains('trabajo:'.$tSol, $this->tiposDia(5, $fSol), '104 debe trabajar el día que cede 102');
        $this->assertContains('trabajo:'.$tDest, $this->tiposDia(3, $fDest), '102 debe trabajar el día que cede 104');
        $this->assertNotContains('trabajo:'.$tSol, $this->tiposDia(3, $fSol));
        foreach (['/cambios', "/cambios/{$c->id}", '/cambios/nueva', '/cambios/historial'] as $url) {
            $this->como(1)->get($url)->assertOk();
        }
    }

    public function test_07_turnos_extra_sa_pobla_y_municipio(): void
    {
        $f = $this->diaLibreHolgado(3, $this->dia(140));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Fiestas patronales']);
        $v = $this->ultimo('app_vacantes');
        $ref = 'local-'.$v->id;
        $this->como(3)->get("/turnos-extra/{$ref}")->assertOk();
        $this->ok(3, "/turnos-extra/{$ref}/apuntarse");
        $this->terminarPlazo($ref);
        $this->ok(1, "/turnos-extra/{$ref}/asignar", ['policia_id' => 3]);
        $this->assertSame(3, (int) DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'));
        $this->assertContains('trabajo:dia', $this->tiposDia(3, $f), 'El extra asignado en Sa Pobla debe entrar en el cuadrante');

        // Hoja de horas extra del turno asignado, ya hecho.
        $fecha = $this->darPorHecho('local', $v->id);
        $this->como(3)->get("/hojas-horas-extra/local/{$v->id}")->assertOk();
        $this->ok(3, "/hojas-horas-extra/local/{$v->id}", ['accion' => 'enviar', 'd' => ['observaciones' => 'Sin incidencias']]);
        $h = $this->ultimo('app_hojas_horas_extra');
        $this->ok(1, "/hojas-horas-extra/{$h->id}/procesar");
        DB::table('app_vacantes')->where('id', $v->id)->update(['fecha' => $fecha]);

        $this->ok(1, "/turnos-extra/{$ref}/desasignar", ['vacante_id' => $v->id]);

        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $fm = $this->diaLibreHolgado(4, $this->dia(145)), 'fecha_fin' => $fm, 'hora_inicio' => '20:00', 'hora_fin' => '02:00', 'plazas' => 2, 'motivo' => 'Concierto', 'inscripcion_hasta' => $this->plazo()]);
        $m = $this->ultimo('turnos_municipales');
        $this->ok(4, "/turnos-extra/mun-{$m->id}/apuntarse");
        $this->terminarPlazo("mun-{$m->id}");
        $this->ok(1, "/turnos-extra/mun-{$m->id}/asignar", ['policia_id' => 4, 'motivo' => 'Conoce el concierto']);
        $this->assertTrue(DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $m->id)->where('policia_id', 4)->where('estado', 'asignado')->exists());
        $this->ok(1, "/turnos-extra/mun-{$m->id}/editar", ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $fm, 'fecha_fin' => $fm, 'hora_inicio' => '21:00', 'hora_fin' => '02:00', 'plazas' => 2, 'motivo' => 'Concierto (cambio de hora)', 'inscripcion_hasta' => $this->plazo()]);
        foreach (['/turnos-extra', '/prioridad', '/hojas-horas-extra', '/hojas-horas-extra/enviadas', '/prioridad/3'] as $url) {
            $this->como(1)->get($url)->assertOk();
        }
    }

    public function test_08_especialidades_y_turnos_especificos(): void
    {
        $this->ok(1, '/especialidades', ['codigo' => 'DRON', 'nombre' => 'Piloto de dron', 'descripcion' => 'Vuelos de vigilancia']);
        $e = $this->ultimo('app_especialidades');
        $this->ok(1, "/especialidades/{$e->id}", ['codigo' => 'DRON', 'nombre' => 'Piloto de dron', 'descripcion' => 'Vigilancia aérea', 'activo' => 1]);
        $this->ok(1, "/especialidades/{$e->id}/asignar", ['policia_id' => 3]);

        $fecha = $this->diaTrabajo(3, $this->dia(-20))[0];
        $this->ok(1, '/turnos-especificos/asignar', ['policia_id' => 3, 'fecha' => $fecha, 'especialidad_id' => $e->id, ...$this->horasLibres(3, $fecha, 210), 'motivo' => 'Vuelo en la feria', 'cuenta_para_prioridad' => 1]);
        $s = $this->ultimo('app_solicitudes_turno_especifico');
        if ($s->estado !== 'aprobada') {
            $this->rechazado(4, "/turnos-especificos/{$s->id}/aprobar");
            $this->ok(1, "/turnos-especificos/{$s->id}/aprobar", ['cuenta_para_prioridad' => 1]);
        }
        $this->assertSame('aprobada', DB::table('app_solicitudes_turno_especifico')->where('id', $s->id)->value('estado'));
        $this->ok(1, "/turnos-especificos/{$s->id}/editar", ['fecha' => $fecha, 'especialidad_id' => $e->id, ...$this->horasLibres(3, $fecha, 240), 'motivo' => 'Vuelo en la feria (corregido)', 'cuenta_para_prioridad' => 1]);
        $this->ok(1, '/turnos-especificos/asignar', ['policia_id' => 3, 'fecha' => $this->diaTrabajo(3, $this->dia(-20), 1)[0], 'especialidad_id' => $e->id, ...$this->horasLibres(3, $this->diaTrabajo(3, $this->dia(-20), 1)[0], 120), 'motivo' => 'Apoyo', 'cuenta_para_prioridad' => 0, 'motivo_no_prioridad' => 'Formación']);
        $s2 = $this->ultimo('app_solicitudes_turno_especifico');
        $this->ok(1, "/turnos-especificos/{$s2->id}/cancelar", ['motivo' => 'Se suspende']);
        foreach (['/turnos-especificos', "/turnos-especificos/{$s->id}", '/turnos-especificos/asignar', '/especialidades'] as $url) {
            $this->como(1)->get($url)->assertOk();
        }
        $this->como(3)->get('/turnos-especificos/nuevo')->assertOk();
        $this->ok(1, "/especialidades/{$e->id}/quitar/3");

        // «Todos los agentes activos» asigna la especialidad de una vez, sin la cuenta admin.
        $this->ok(1, '/especialidades', ['codigo' => 'TODOS', 'nombre' => 'Para todos']);
        $t = $this->ultimo('app_especialidades');
        $this->ok(1, "/especialidades/{$t->id}/asignar", ['policia_id' => 3]);
        $this->ok(1, "/especialidades/{$t->id}/asignar", ['policia_id' => 'todos']);
        $activos = Policia::query()->where('activo', true)->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->where('username', '<>', 'admin')->pluck('id')->sort()->values()->all();
        $this->assertSame($activos, DB::table('app_especialidades_asignacion')->where('especialidad_id', $t->id)->pluck('policia_id')->map(fn ($id) => (int) $id)->sort()->values()->all());
    }

    public function test_08b_formulario_turno_extra_vacio_salvo_desde_el_boton(): void
    {
        $vacio = 'id="te-fecha" name="fecha" required value=""';
        $this->puedeVer(1, '/turnos-extra')->assertSee($vacio, false);

        // Un error del botón «Crear turno extra» de una ausencia no deja su fecha en el formulario.
        $this->como(1)->from('/turnos-extra')->post('/turnos-extra/cobertura', ['tipo' => 'x', 'fecha' => $this->dia(20), 'turno' => 'dia']);
        $this->como(1)->get('/turnos-extra')->assertSee($vacio, false);

        $this->puedeVer(1, '/turnos-extra?crearFecha='.$this->dia(20).'&crearTurno=noche')->assertSee('value="'.$this->dia(20).'"', false);
    }

    public function test_09_prolongacion(): void
    {
        [$f, $t] = $this->diaTrabajo(4, $this->dia(-20));
        $this->assertStringContainsString('Fuera de plazo', $this->rechazado(4, '/prolongacion', ['fecha' => $f, 'turno' => $t, ...$this->trasTurno($t, 90), 'motivo' => 'Accidente al final del turno']));
        $this->ok(1, '/prolongacion/asignar', ['policia_id' => 4, 'fecha' => $f, 'turno' => $t, ...$this->trasTurno($t, 90), 'motivo' => 'Accidente al final del turno', 'cuenta_para_prioridad' => 1]);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        if ($p->estado !== 'aprobada') {
            $this->ok(1, "/prolongacion/{$p->id}/aprobar", ['cuenta_para_prioridad' => 1]);
        }
        $this->ok(1, "/prolongacion/{$p->id}/editar", ['fecha' => $f, 'turno' => $t, ...$this->trasTurno($t, 120), 'motivo' => 'Accidente (corregido)', 'cuenta_para_prioridad' => 1]);
        $this->ok(1, '/prolongacion/asignar', ['policia_id' => 5, 'fecha' => $this->diaTrabajo(5, $this->dia(-20))[0], 'turno' => $this->diaTrabajo(5, $this->dia(-20))[1], ...$this->trasTurno($this->diaTrabajo(5, $this->dia(-20))[1], 120), 'motivo' => 'Detenido', 'cuenta_para_prioridad' => 1]);
        $p2 = $this->ultimo('app_solicitudes_prolongacion');
        $this->ok(1, "/prolongacion/{$p2->id}/cancelar", ['motivo' => 'Duplicada']);
        $this->como(4)->get('/prolongacion')->assertOk();
    }

    public function test_10_sugerencias(): void
    {
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [1]]]);
        $this->ok(3, '/sugerencias', ['mensaje' => 'Estaría bien tener chalecos nuevos', 'firma' => 'anonima']);
        $s = $this->ultimo('app_sugerencias');
        $this->como(1)->get("/sugerencias/{$s->id}")->assertOk()->assertSee('chalecos');
        $this->ok(3, "/sugerencias/{$s->id}", ['mensaje' => 'Estaría bien tener chalecos y linternas nuevos']);
        $this->ok(3, '/sugerencias', ['mensaje' => 'Firmada con mi nombre', 'firma' => 'nombre']);
        $this->como(1)->get('/sugerencias')->assertOk();
        $this->rechazado(1, "/sugerencias/{$s->id}/eliminar");
        $this->ok(3, "/sugerencias/{$s->id}/eliminar");
        $this->assertFalse(DB::table('app_sugerencias')->where('id', $s->id)->exists());
    }

    public function test_11_vestuario_y_armamento(): void
    {
        $cat = array_key_first(app(MaterialService::class)->catalogo('vestuario'));
        $this->assertNotNull($cat, 'El catálogo de vestuario está vacío');
        $this->ok(4, '/vestuario', ['fecha' => $this->dia(20), 'lineas' => [['articulo' => $cat, 'cantidad' => 2, 'talla' => 'L', 'detalle' => 'Polo de verano']], 'observaciones' => 'Urgente', 'firma' => 1]);
        $v = $this->ultimo('app_solicitudes_vestuario');
        $this->ok(2, "/vestuario/{$v->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_vestuario')->where('id', $v->id)->value('estado'));
        $this->ok(4, '/vestuario', ['fecha' => $this->dia(21), 'lineas' => [['articulo' => $cat, 'cantidad' => 1, 'talla' => 'M', 'detalle' => 'x']], 'firma' => 1]);
        $v2 = $this->ultimo('app_solicitudes_vestuario');
        $this->ok(4, "/vestuario/{$v2->id}/cancelar");
        $this->rechazado(4, '/vestuario', ['fecha' => '2020-01-01', 'lineas' => [['articulo' => $cat, 'cantidad' => 1, 'talla' => 'M']], 'firma' => 1]);
        foreach (['/vestuario', '/armamento'] as $url) {
            $this->como(2)->get($url)->assertOk();
        }

        // Lo que no está en la lista se pide describiéndolo: «Altre uniformitat» en vestuario y «Otro» en armamento.
        $this->puedeVer(4, '/vestuario/nueva')->assertSee('Altre uniformitat')->assertDontSee('value="_otro"', false);
        $this->puedeVer(4, '/armamento/nueva')->assertSeeInOrder(['Chaleco', 'Funda de arma', 'Defensa', 'Grilletes', 'Cinturón', 'Otro'])->assertSee('value="_otro"', false)->assertSee('Describe el artículo');
        $otro = ['articulo' => '_otro', 'cantidad' => 1];
        $this->assertStringContainsString('Describe el artículo', $this->rechazado(4, '/armamento', ['fecha' => $this->dia(20), 'lineas' => [$otro], 'firma' => 1]));
        $this->ok(4, '/armamento', ['fecha' => $this->dia(20), 'lineas' => [$otro + ['detalle' => 'Linterna táctica']], 'firma' => 1]);
        $a = $this->ultimo('app_solicitudes_armamento');
        $this->puedeVer(2, '/armamento?vista=pendientes')->assertSee('1 × Otro – Linterna táctica');
        $this->puedeVer(2, "/armamento/{$a->id}")->assertSee('Linterna táctica')->assertSee('Aprobar');
        $this->ok(2, "/armamento/{$a->id}/aprobar");
        // Si ya hay un artículo que pide descripción, no se repite.
        $this->guardarReglas(['armamento' => ['articulos' => [['value' => 'altres', 'label' => 'Altres', 'requiereDetalle' => true]]]]);
        $this->app->forgetScopedInstances();
        $this->assertArrayNotHasKey('_otro', app(MaterialService::class)->catalogo('armamento'));
    }

    public function test_12_hojas_de_servicio_e_informe_fds(): void
    {
        $this->ok(2, '/hojas-servicio', ['fecha' => $this->dia(-7), 'turno' => 'dia']);
        $h = $this->ultimo('app_hojas_servicio');
        $this->ok(2, "/hojas-servicio/{$h->id}/agentes", ['accion' => 'anadir', 'policia_id' => 7]);
        // Quitar agentes: solo el admin o un responsable del cuadrante (aquí el 2 es supervisor, no responsable).
        $this->como(2)->get("/hojas-servicio/{$h->id}/editar")->assertOk()->assertDontSee("value='quitar'", false);
        $this->assertStringContainsString('responsable del cuadrante', $this->rechazado(2, "/hojas-servicio/{$h->id}/agentes", ['accion' => 'quitar', 'policia_id' => 7]));
        $this->como(1)->get("/hojas-servicio/{$h->id}/editar")->assertSee("value='quitar'", false);
        $this->ok(1, "/hojas-servicio/{$h->id}/agentes", ['accion' => 'quitar', 'policia_id' => 7]);
        $this->ok(2, "/hojas-servicio/{$h->id}", ['notas' => 'Turno tranquilo', 'servicios' => [], 'ordenes' => []]);
        $this->como(2)->get("/hojas-servicio/{$h->id}")->assertOk();

        $this->ok(1, '/informes-fin-de-semana', ['fecha_ref' => $this->dia(-7), 'idioma' => 'es']);
        $i = $this->ultimo('app_informes_fin_de_semana');
        $this->como(1)->get("/informes-fin-de-semana/{$i->id}")->assertOk();
        $this->ok(1, "/informes-fin-de-semana/{$i->id}/eliminar");
        $this->ok(2, "/hojas-servicio/{$h->id}/eliminar");
    }

    public function test_13_ordenes_de_servicio(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('orden.pdf', "%PDF-1.4\n%prueba\n");
        $this->ok(1, '/ordenes-servicio', ['titulo' => 'Orden de prueba', 'fecha' => $this->dia(20), 'pdf' => $pdf]);
        $o = $this->ultimo('ordenes_servicio');
        $this->como(3)->get("/ordenes-servicio/{$o->id}/pdf")->assertOk();
        $this->ok(1, "/ordenes-servicio/{$o->id}/eliminar");
    }

    public function test_13b_prever_ordenes_e_instrucciones_en_turnos(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('orden.pdf', "%PDF-1.4\n%prueba\n");
        $this->ok(1, '/ordenes-servicio', ['titulo' => 'Control de alcoholemia', 'fecha' => $this->dia(25), 'pdf' => $pdf]);
        $o = $this->ultimo('ordenes_servicio');
        [$f1, $f2] = [$this->dia(30), $this->dia(31)];

        // Solo el admin y los responsables del cuadrante planifican.
        $this->noPuedeVer(5, '/hojas-servicio/planificar');
        $this->rechazado(5, '/hojas-servicio/planificar', ['turnos' => ["{$f1}|dia"], 'instrucciones' => ['No vale']]);
        $this->puedeVer(1, "/hojas-servicio/planificar?desde={$f1}&hasta={$f2}")->assertSee('Asignar');

        // Orden en tres turnos; repetirla no la duplica.
        $turnos = ["{$f1}|dia", "{$f1}|noche", "{$f2}|dia"];
        $this->ok(1, '/hojas-servicio/planificar', ['turnos' => $turnos, 'orden_ids' => [$o->id], 'desde' => $f1, 'hasta' => $f2]);
        $this->ok(1, '/hojas-servicio/planificar', ['turnos' => $turnos, 'orden_ids' => [$o->id], 'desde' => $f1, 'hasta' => $f2]);
        $this->assertSame(3, DB::table('app_hojas_servicio_previstas')->where('orden_id', $o->id)->count());
        $this->ok(1, '/hojas-servicio/planificar', ['turnos' => ["{$f1}|dia"], 'orden_ids' => [$o->id], 'instrucciones' => ['Vigilancia en la salida del colegio a las 14:00', 'Revisar el radar de la Ma-3440', '']]);
        $this->assertSame(5, DB::table('app_hojas_servicio_previstas')->count(), 'Tres de la orden y dos instrucciones nuevas; la orden ya estaba en ese turno');
        $this->assertStringContainsString('no se ha repetido', $this->ultimoAviso);
        $this->rechazado(1, '/hojas-servicio/planificar', ['turnos' => ["{$f1}|dia"], 'instrucciones' => ['  ']]);
        $this->rechazado(1, '/hojas-servicio/planificar', ['turnos' => ["{$f1}|tarde"], 'instrucciones' => ['Turno inventado']]);
        $this->puedeVer(1, "/hojas-servicio/planificar?desde={$f1}&hasta={$f2}")->assertSee('Control de alcoholemia')->assertSee('Vigilancia en la salida del colegio');

        // Al crear la hoja de ese turno: la orden se precarga en «Órdenes ejecutadas» y todo sale en la hoja.
        $this->ok(3, '/hojas-servicio', ['fecha' => $f1, 'turno' => 'dia']);
        $h = $this->ultimo('app_hojas_servicio');
        $this->assertSame([(int) $o->id], array_column(HojaServicioService::json($h->ordenes_ejecutadas), 'ordenId'));
        $this->puedeVer(3, "/hojas-servicio/{$h->id}")->assertSee('Previst per al torn')->assertSee('Control de alcoholemia')->assertSee('Vigilancia en la salida del colegio a las 14:00');

        // Quitar lo previsto de un turno.
        $instr = DB::table('app_hojas_servicio_previstas')->whereNotNull('instruccion')->first();
        $this->rechazado(5, "/hojas-servicio/planificar/{$instr->id}/quitar");
        $this->ok(1, "/hojas-servicio/planificar/{$instr->id}/quitar", ['desde' => $f1, 'hasta' => $f2]);
        $this->puedeVer(3, "/hojas-servicio/{$h->id}")->assertDontSee('Vigilancia en la salida del colegio');

        $this->ok(1, "/hojas-servicio/{$h->id}/eliminar");
        DB::table('app_hojas_servicio_previstas')->delete();
        $this->ok(1, "/ordenes-servicio/{$o->id}/eliminar");
    }

    public function test_14_mapa(): void
    {
        $this->como(1)->get('/mapa')->assertOk();
        $tipo = array_key_first(app(MapaService::class)->tipos());
        $this->ok(3, '/mapa', ['nombre' => 'Farola rota', 'categoria' => $tipo, 'geometria' => 'punto', 'latitud' => '39.77', 'longitud' => '3.02', 'descripcion' => 'Calle Mayor']);
        $p = $this->ultimo('app_puntos');
        $this->ok(3, "/mapa/{$p->id}/estado", ['estado' => 'cerrado']);
        $this->ok(1, "/mapa/{$p->id}/eliminar");
    }

    public function test_15_policias_tutor_acceso_e_impersonar(): void
    {
        $this->ok(1, '/policias', ['nombre' => 'Agente Nuevo', 'username' => '107', 'numero_interno' => '107', 'categoria' => 'Policía', 'grupo' => 2, 'roles' => ['ROLE_POLICIA'], 'depende_de_id' => 2, 'activo' => 1]);
        $p = Policia::where('username', '107')->firstOrFail();
        $this->ok(1, "/policias/{$p->id}/acceso", ['password' => 'nueva-clave-1', 'password_confirmation' => 'nueva-clave-1']);
        $this->post('/logout');
        $this->app->forgetScopedInstances();
        auth()->forgetGuards();

        // Con la verificación apagada en Configuraciones (por defecto) se entra solo con usuario y contraseña.
        $this->guardarReglas(['login' => ['segundoPaso' => false]]);
        $this->app->forgetInstance(AppState::class);
        // Sin ningún cuadrante (p. ej. la jefatura) entra al cuadrante completo, no al suyo.
        $this->post('/login', ['username' => '107', 'password' => 'nueva-clave-1'])->assertRedirect(route('cuadrante'));
        $this->assertAuthenticatedAs($p->fresh());
        $this->post('/logout');
        auth()->forgetGuards();

        // Encendida, el código por correo: CodigoEntrarTest.
        $this->ok(1, "/policias/{$p->id}", ['nombre' => 'Agente Nuevo Editado', 'username' => '107', 'numero_interno' => '107', 'categoria' => 'Policía', 'grupo' => 2, 'roles' => ['ROLE_POLICIA'], 'depende_de_id' => 2, 'activo' => 1]);
        $this->assertSame('Agente Nuevo Editado', $p->fresh()->nombre);

        // Email de la ficha: opcional, se guarda en minúsculas y se valida.
        $ficha = ['nombre' => 'Agente Nuevo Editado', 'username' => '107', 'numero_interno' => '107', 'categoria' => 'Policía', 'grupo' => 2, 'roles' => ['ROLE_POLICIA'], 'depende_de_id' => 2, 'activo' => 1];
        $this->puedeVer(1, "/policias/{$p->id}")->assertSee('id="f-email"', false);
        $this->ok(1, "/policias/{$p->id}", $ficha + ['email' => 'Agente107@Ejemplo.com']);
        $this->assertSame('agente107@ejemplo.com', $p->fresh()->email);
        $this->assertStringContainsString('email no es válido', $this->rechazado(1, "/policias/{$p->id}", $ficha + ['email' => 'no-es-un-correo']));
        $this->assertSame('agente107@ejemplo.com', $p->fresh()->email);

        $this->rolTutor(3);
        $this->ok(1, '/policias/3/tutor', ['fecha_inicio' => $this->dia(60), 'fecha_fin' => $this->dia(62), 'hora_inicio' => '08:00', 'hora_fin' => '15:00']);
        $t = $this->ultimo('app_policia_tutor');
        $this->ok(1, "/policias/3/tutor/{$t->id}/quitar");

        $r = $this->como(1)->post('/policias/3/impersonar');
        $this->assertTrue($r->isRedirect());
        $this->ok(1, "/policias/{$p->id}/eliminar");
        $this->assertTrue((bool) $p->fresh()->eliminado);
        foreach (['/policias', '/policias/3', '/auditoria', '/reportes'] as $url) {
            $this->como(1)->get($url)->assertOk();
        }
    }

    public function test_15b_contrasena_olvidada_por_email(): void
    {
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class); // aquí se piden más enlaces por minuto de los que deja la ruta
        DB::table('password_reset_tokens')->delete();
        $aviso = ContrasenaOlvidadaController::AVISO_ENVIADO;

        $this->get('/login')->assertSee('¿Has olvidado tu contraseña?');
        $this->get('/contrasena/olvidada')->assertOk();

        // Sin email en la ficha, o usuario inexistente: mismo aviso y no se envía nada.
        DB::table('policias')->where('id', 4)->update(['email' => null]);
        $this->post('/contrasena/olvidada', ['usuario' => '103'])->assertRedirect(route('password.request'))->assertSessionHas('status', $aviso);
        $this->post('/contrasena/olvidada', ['usuario' => 'no-existe'])->assertSessionHas('status', $aviso);
        Mail::assertNothingSent();

        // El admin pone el email; no puede repetirse en otro policía.
        $ficha = ['nombre' => 'Agente 103', 'username' => '103', 'numero_interno' => '103', 'categoria' => 'Policía', 'grupo' => 2, 'roles' => ['ROLE_POLICIA'], 'depende_de_id' => 2, 'activo' => 1];
        $this->ok(1, '/policias/4', $ficha + ['email' => 'agente103@ejemplo.com']);
        $this->assertStringContainsString('ya lo tiene otro', $this->rechazado(1, '/policias/5', ['username' => '104', 'numero_interno' => '104'] + $ficha + ['email' => 'Agente103@ejemplo.com']));
        $this->ok(1, '/policias/4/probar-email');
        $this->post('/logout');
        auth()->forgetGuards();

        // Por nº de usuario (o «103@dominio») llega el enlace al email de la ficha.
        $this->post('/contrasena/olvidada', ['usuario' => '103@'.config('cuadrante.auth_email_domain')])->assertSessionHas('status', $aviso);
        $url = null;
        Mail::assertSent(EnlaceCambiarContrasena::class, function (EnlaceCambiarContrasena $m) use (&$url) {
            $url = $m->url;

            return $m->hasTo('agente103@ejemplo.com') && $m->policia->id === 4;
        });
        $this->assertNotNull($url);
        preg_match('#/contrasena/restablecer/([^?]+)\?#', $url, $t);
        $this->get($url)->assertOk()->assertSee('Contraseña nueva');

        // Contraseñas distintas o enlace falso: no cambia nada.
        $this->post('/contrasena/restablecer', ['token' => $t[1], 'email' => 'agente103@ejemplo.com', 'password' => 'clave-nueva-9', 'password_confirmation' => 'otra'])->assertSessionHasErrors('password');
        $this->post('/contrasena/restablecer', ['token' => 'falso', 'email' => 'agente103@ejemplo.com', 'password' => 'clave-nueva-9', 'password_confirmation' => 'clave-nueva-9'])->assertSessionHasErrors('password');
        $this->assertTrue(password_verify('desarrollo123', (string) Policia::find(4)->getAuthPassword()));

        $this->post('/contrasena/restablecer', ['token' => $t[1], 'email' => 'agente103@ejemplo.com', 'password' => 'clave-nueva-9', 'password_confirmation' => 'clave-nueva-9'])
            ->assertRedirect(route('login'))->assertSessionHas('status');
        $this->assertTrue(password_verify('clave-nueva-9', (string) Policia::find(4)->getAuthPassword()));
        // El enlace solo sirve una vez.
        $this->post('/contrasena/restablecer', ['token' => $t[1], 'email' => 'agente103@ejemplo.com', 'password' => 'clave-nueva-0', 'password_confirmation' => 'clave-nueva-0'])->assertSessionHasErrors('password');

        // Por email también funciona.
        $this->post('/contrasena/olvidada', ['usuario' => 'AGENTE103@ejemplo.com'])->assertSessionHas('status', $aviso);
        Mail::assertSent(EnlaceCambiarContrasena::class, 2);

        DB::table('policias')->where('id', 4)->update(['email' => null, 'password' => password_hash('desarrollo123', PASSWORD_BCRYPT)]);
        DB::table('password_reset_tokens')->delete();
    }

    public function test_16_perfil_y_notificaciones(): void
    {
        $this->ok(3, '/perfil/antiguedad', ['fecha_antiguedad' => '2015-03-01']);
        $this->ok(3, '/perfil/password', ['actual' => 'desarrollo123', 'nueva' => 'otra-clave-22', 'nueva2' => 'otra-clave-22', 'nueva_confirmation' => 'otra-clave-22']);
        $this->assertTrue(password_verify('otra-clave-22', (string) Policia::find(3)->getAuthPassword()));
        // El propio agente pone su email (en minúsculas, válido y sin repetir el de otro).
        $this->puedeVer(3, '/perfil')->assertSee('id="perfil-email"', false);
        $this->ok(3, '/perfil/email', ['email' => 'Agente102@Ejemplo.com']);
        $this->assertSame('agente102@ejemplo.com', Policia::find(3)->email);
        DB::table('policias')->where('id', 5)->update(['email' => 'otro@ejemplo.com']);
        $this->assertStringContainsString('ya lo tiene otro', $this->rechazado(3, '/perfil/email', ['email' => 'otro@ejemplo.com']));
        $this->assertStringContainsString('no es válido', $this->rechazado(3, '/perfil/email', ['email' => 'nada']));
        $this->ok(3, '/perfil/email', ['email' => '']);
        $this->assertNull(Policia::find(3)->email);
        DB::table('policias')->where('id', 5)->update(['email' => null]);

        $this->ok(3, '/notificaciones/preferencias', ['app_enabled' => 1, 'app' => ['ap' => 1]]);
        $this->ok(3, '/notificaciones/leer-todas');
        $this->ok(3, '/notificaciones/borrar-leidas');
        foreach (['/perfil', '/notificaciones', '/inicio'] as $url) {
            $this->como(3)->get($url)->assertOk();
        }
    }

    public function test_16b_configuraciones_web_y_mas_acciones(): void
    {
        $antes = json_decode(DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true)['meta']['rules'];
        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        $datos = $this->formulario($html, '/configuraciones');
        $this->como(1)->post('/configuraciones', $datos);
        $this->assertSame([], self::errores(), 'Guardar Configuraciones sin cambios dio error');
        $despues = json_decode(DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true)['meta']['rules'];
        $cambiados = array_diff(array_keys(array_diff_assoc(array_map('json_encode', $antes['dashboard']['modulos']), array_map('json_encode', $despues['dashboard']['modulos'] ?? []))), ['configuraciones']);
        $this->assertSame([], $cambiados, 'Guardar sin cambios alteró los módulos: '.json_encode($cambiados));

        $html = $this->como(1)->get('/configuracion-web')->assertOk()->getContent();
        $datos = $this->formulario($html, '/configuracion-web');
        $this->como(1)->post('/configuracion-web', $datos);
        $this->assertSame([], self::errores(), 'Guardar la configuración web sin cambios dio error');
        $this->get('/web')->assertOk()->assertSee(route('web.privacidad'));
        auth()->logout();
        $this->get('/privacidad')->assertOk()->assertSee('Copias plsapobla');

        // Tipos del mapa.
        $this->ok(1, '/mapa/tipos', ['label' => 'Bache', 'color' => '#ff8800', 'abrev' => 'BAC', 'grupo' => 'operativo']);

        // Turno extra de Sa Pobla: editar, cubrir y eliminar.
        $f = $this->diaLibreHolgado(5, $this->dia(230));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'noche', 'motivo' => 'Refuerzo']);
        $ref = 'local-'.$this->ultimo('app_vacantes')->id;
        $this->ok(1, "/turnos-extra/{$ref}/editar", ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'noche', 'motivo' => 'Refuerzo nocturno']);
        $ref = 'local-'.$this->ultimo('app_vacantes')->id;
        $this->ok(1, "/turnos-extra/{$ref}/cubrir");
        $this->ok(1, "/turnos-extra/{$ref}/eliminar");

        // Cambio rechazado por el compañero y baja rechazada.
        [$fSol, $tSol] = $this->diaTrabajo(4, $this->dia(260));
        $fDest = null;
        for ($i = 0; $i < 20 && ! $fDest; $i++) {
            [$fx, $tx] = $this->diaTrabajo(6, $this->dia(260), $i);
            if ($this->tiposDia(4, $fx) === ['libre'] && $this->tiposDia(6, $fSol) === ['libre']) {
                [$fDest, $tDest] = [$fx, $tx];
            }
        }
        $this->ok(4, '/cambios', ['destinatario_id' => 6, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol, 'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest]);
        $c = $this->ultimo('app_solicitudes_cambio');
        $this->ok(6, "/cambios/{$c->id}/rechazar", ['motivo' => 'No me va bien']);
        $this->assertSame('rechazada', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'));
        [$fb] = $this->diaTrabajo(4, $this->dia(300));
        $this->ok(4, '/bajas', ['fecha_inicio' => $fb, 'fecha_fin' => $fb, 'motivo' => 'Prueba']);
        $b = $this->ultimo('app_solicitudes_baja');
        if ($b->estado !== 'aprobada') {
            $this->ok(1, "/bajas/{$b->id}/rechazar", ['motivo' => 'Falta justificante']);
        }

        // Policía tutor que tapa turnos y publica extras para cubrirlos.
        [$ft] = $this->diaTrabajo(3, $this->dia(290));
        $this->rolTutor(3);
        $this->ok(1, '/policias/3/tutor', ['fecha_inicio' => $ft, 'fecha_fin' => $ft, 'hora_inicio' => '08:00', 'hora_fin' => '15:00', 'publicar_extras' => 1]);
        $this->como(1)->get('/cuadrante?mes='.substr($ft, 0, 7))->assertOk()->assertSee('PT');

        // Especialidad: borrar.
        $this->ok(1, '/especialidades', ['codigo' => 'TMP', 'nombre' => 'Temporal']);
        $this->ok(1, '/especialidades/'.$this->ultimo('app_especialidades')->id.'/eliminar');

        // Borrar el cuadrante de un agente.
        $this->ok(1, '/cuadrantes/eliminar', ['alcance' => 'agente', 'policia_id' => 7, 'confirmacion' => 'BORRAR']);
        $this->assertFalse(DB::table('app_cuadrantes')->where('policia_id', 7)->exists());
    }

    public function test_15b_login_abre_mi_cuadrante_o_el_completo_si_no_tiene(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(60), 'fase' => 0]);
        $this->post('/logout');
        auth()->forgetGuards();

        $this->assertTrue(DB::table('app_cuadrantes')->where('policia_id', 3)->exists());
        // test_16 le cambia la contraseña al 3: se deja la de desarrollo para no depender del orden.
        DB::table('policias')->where('id', 3)->update(['password' => password_hash('desarrollo123', PASSWORD_BCRYPT)]);
        $this->post('/login', ['username' => Policia::find(3)->username, 'password' => 'desarrollo123'])->assertRedirect(route('cuadrante', ['mine' => 1]));
        $this->assertAuthenticatedAs(Policia::find(3));
        $this->post('/logout');
        auth()->forgetGuards();

        // Sin ningún cuadrante (p. ej. el 23, jefe de policía) se abre el cuadrante completo.
        $sinCuadrante = Policia::whereNotIn('id', DB::table('app_cuadrantes')->pluck('policia_id'))->where('id', '!=', 1)->firstOrFail();
        $this->post('/login', ['username' => $sinCuadrante->username, 'password' => 'desarrollo123'])->assertRedirect(route('cuadrante'));
        $this->assertAuthenticatedAs($sinCuadrante);
    }

    public function test_16e_la_vista_sin_sesion_pide_el_pin_de_pin_vista(): void
    {
        auth()->forgetGuards();
        config(['cuadrante.pin_vista' => '']);
        $this->get('/vista')->assertOk()->assertViewIs('cuadrante.mensual');

        config(['cuadrante.pin_vista' => '4321']);
        // El PIN puede llevar letras: el campo no fuerza el teclado numérico.
        $this->get('/vista')->assertOk()->assertViewIs('vista-pin')->assertDontSee('cuadrante-mensual-grid')->assertDontSee('inputmode="numeric"', false);
        $this->post('/vista/pin', ['pin' => '1111', 'mes' => '2027-01'])->assertRedirect('/vista?mes=2027-01')->assertSessionHasErrors('pin')
            ->assertCookieMissing('vista_pin');
        $cookie = $this->post('/vista/pin', ['pin' => '4321'])->assertRedirect('/vista')->getCookie('vista_pin');
        $this->assertNotNull($cookie, 'Con el PIN bueno, el dispositivo lo recuerda');
        $this->withCookie('vista_pin', $cookie->getValue())->get('/vista')->assertOk()->assertViewIs('cuadrante.mensual');

        // Vale 12 horas desde que se pone; una cookie de antes de que caducara (solo la huella) ya no vale.
        $this->travel(11)->hours();
        $this->withCookie('vista_pin', $cookie->getValue())->get('/vista')->assertViewIs('cuadrante.mensual');
        $this->travel(61)->minutes();
        $this->withCookie('vista_pin', $cookie->getValue())->get('/vista')->assertViewIs('vista-pin')->assertSee('no se volverá a pedir en 12 horas');
        $this->travelBack();
        $this->withCookie('vista_pin', explode('|', $cookie->getValue())[1])->get('/vista')->assertViewIs('vista-pin');

        // Si se cambia el PIN, se vuelve a pedir.
        config(['cuadrante.pin_vista' => '9999']);
        $this->withCookie('vista_pin', $cookie->getValue())->get('/vista')->assertViewIs('vista-pin');
        $this->flushHeaders();
        $this->defaultCookies = [];

        // Con sesión iniciada no se pide.
        $this->como(3)->get('/vista')->assertOk()->assertViewIs('cuadrante.mensual');
        config(['cuadrante.pin_vista' => '']);
    }

    public function test_16f_la_vista_es_la_misma_pagina_que_ve_un_agente(): void
    {
        $tabla = function (string $html): string {
            $this->assertSame(1, preg_match('~<div class="cuadrante-mensual-wrapper">.*?</table>~s', $html, $m));

            // Lo único propio del agente: su fila resaltada, la marca de ajuste a mano, que lleva el motivo, y poder tocar cada casilla.
            $sin = str_replace([' class="fila-mia"', ' class=""', ' celda-ajuste-manual'], '', $m[0]);

            return (string) preg_replace(['~<a [^>]*js-celda[^>]*>([^<]*)</a>~', '~ title="[^"]*"~', '~\s+~'], ['$1', '', ' '], $sin);
        };
        $mes = $this->mes(30);
        $agente = (string) $this->puedeVer(3, "/cuadrante?mes={$mes}")->getContent();
        auth()->forgetGuards();
        $this->flushSession();
        $r = $this->get("/vista?mes={$mes}")->assertOk()->assertSee('Entrar en la app')->assertSee('Descargar PDF')->assertSee('de servicio')
            ->assertDontSee('Ver solo tus turnos')->assertDontSee('panel-celda-titulo"', false)->assertDontSee('manifest.json');
        $this->assertSame($tabla($agente), $tabla((string) $r->getContent()));
        // Ni el administrador ve ahí nada de gestión.
        $this->puedeVer(1, "/vista?mes={$mes}")->assertDontSee('js-celda"', false)->assertDontSee('dia-dotacion-link');
    }

    public function test_16c_migracion_da_permiso_de_cuadrante_al_62(): void
    {
        $migracion = require database_path('migrations/2026_12_13_182137_dar_permiso_ajustar_cuadrante_al_62.php');
        $migracion->up(); // sin agente 62 no hace nada
        $this->assertSame([], app(Reglas::class)->ajustadoresCuadrante());

        DB::table('policias')->insert(['id' => 62, 'username' => '62', 'numero_interno' => '62', 'nombre' => 'David Uribe'] + array_diff_key((array) DB::table('policias')->find(7), ['id' => 0, 'username' => 0, 'numero_interno' => 0, 'nombre' => 0]));
        $migracion->up();
        $migracion->up(); // dos veces no lo duplica
        $this->app->forgetScopedInstances();
        $this->assertSame([62], app(Reglas::class)->ajustadoresCuadrante());
        $this->puedeVer(62, '/cuadrantes/ajuste');

        $migracion->down();
        $this->app->forgetScopedInstances();
        $this->assertSame([], app(Reglas::class)->ajustadoresCuadrante());
        DB::table('policias')->where('id', 62)->delete();
    }

    public function test_16d_migracion_festivos_2027(): void
    {
        $migracion = require database_path('migrations/2026_12_13_191233_anadir_festivos_2027_baleares.php');
        $this->guardarReglas(['diasEspeciales' => null]);
        $this->guardarReglas(['diasEspeciales' => [['fecha' => '2027-03-01', 'tipo' => 'festivo', 'etiqueta' => 'Mío'], ['fecha' => '2027-01-17', 'tipo' => 'evento', 'etiqueta' => 'Sant Antoni']]]);

        $migracion->up();
        $migracion->up(); // dos veces no lo duplica
        $this->app->forgetScopedInstances();
        $dias = (array) app(AppState::class)->rules()['diasEspeciales'];
        $this->assertCount(13, $dias);
        $this->assertSame('Mío', collect($dias)->firstWhere('fecha', '2027-03-01')['etiqueta']); // no pisa lo que ya había
        $this->assertSame(collect($dias)->pluck('fecha')->sort()->values()->all(), collect($dias)->pluck('fecha')->all());
        $this->assertTrue(app(Reglas::class)->esDiaEspecial('2027-03-25'));
        $this->puedeVer(1, '/configuraciones')->assertSee('Lunes de Pascua');

        $migracion->down();
        $this->app->forgetScopedInstances();
        $this->assertSame(['2027-01-17', '2027-03-01'], collect(app(AppState::class)->rules()['diasEspeciales'])->pluck('fecha')->all());
        $this->guardarReglas(['diasEspeciales' => null]);
    }

    public function test_17_ningun_error_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
