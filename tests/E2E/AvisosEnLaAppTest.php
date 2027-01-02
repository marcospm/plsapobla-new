<?php

namespace Tests\E2E;

use App\Services\AvisosTurnosExtraService;
use App\Services\MaterialService;
use App\Services\TurnoMunicipalService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;

/** Todos los avisos llegan como notificaciones de la app (campana y móvil): ni Telegram ni correo. */
class AvisosEnLaAppTest extends E2ETestCase
{
    private const SOL = 4;

    private const DEST = 6;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        DB::table('policias')->update(['dias_compensacion' => 5]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_notificaciones')->delete();
    }

    /** @return list<int> */
    private function avisados(string $texto): array
    {
        return DB::table('app_notificaciones')->where('message', 'like', "%{$texto}%")->orderBy('user_id')->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Día en que DEST libra con el día anterior y el siguiente también libres, sin turnos extra. */
    private function diaParaExtra(): string
    {
        return $this->diaLibreHolgado(self::DEST, $this->dia(10));
    }

    /** @return array<string, array{string, int, string}> */
    public static function ausencias(): array
    {
        return ['AP' => ['ap', 6, 'su AP'], 'baja' => ['bajas', 14, 'su baja'], 'compensación' => ['compensacion', 22, 'su día de compensación'],
            'vacaciones' => ['vacaciones', 30, 'sus vacaciones'], 'permiso' => ['permisos', 40, 'su permiso']];
    }

    #[DataProvider('ausencias')]
    public function test_si_el_agente_retira_lo_suyo_se_entera_quien_lo_aprueba(string $ruta, int $desde, string $que): void
    {
        [$f, $turno] = $this->diaCompensable(self::SOL, $this->dia($desde));
        $datos = match ($ruta) {
            'ap', 'compensacion' => ['fecha' => $f, 'turno' => $turno, 'motivo' => 'Asunto'],
            'vacaciones' => ['periodos' => [['inicio' => $f, 'fin' => $f]]],
            'permisos' => ['tipo_permiso_id' => DB::table('app_tipos_permiso')->orderBy('id')->value('id'), 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Mudanza'],
            default => ['fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe'],
        };
        $this->ok(self::SOL, "/{$ruta}", $datos);
        $id = DB::table('app_solicitudes_'.['ap' => 'ap', 'bajas' => 'baja', 'compensacion' => 'compensacion', 'vacaciones' => 'vacaciones', 'permisos' => 'permiso'][$ruta])->max('id');
        $this->ok(self::SOL, "/{$ruta}/{$id}/cancelar");
        $this->assertSame([1], $this->avisados("ha cancelado {$que} del"));
        $this->assertSame("/{$ruta}/{$id}", DB::table('app_notificaciones')->where('message', 'like', '%ha cancelado%')->value('hash'));
    }

    public function test_al_desasignar_solo_se_avisa_al_desasignado_y_el_responsable_decide_si_reanunciar(): void
    {
        $f = $this->diaParaExtra();
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Feria de plaza libre']);
        $v = $this->ultimo('app_vacantes');
        $ref = "local-{$v->id}";
        $this->ok(self::DEST, "/turnos-extra/{$ref}/apuntarse");
        $this->terminarPlazo($ref);
        $this->ok(1, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::DEST]);

        // El agente no puede renunciar por su cuenta: ni botón ni petición directa.
        $this->puedeVer(self::DEST, "/turnos-extra/{$ref}")->assertDontSee('Renunciar')->assertSee('Si necesitas cambiar tu turno extra asignado, habla con el responsable del cuadrante.');
        $this->rechazado(self::DEST, "/turnos-extra/{$ref}/desasignar", ['vacante_id' => $v->id]);
        $this->assertSame(self::DEST, (int) DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'));

        DB::table('app_notificaciones')->delete();
        $this->ok(1, "/turnos-extra/{$ref}/desasignar", ['vacante_id' => $v->id]);
        $this->assertSame([self::DEST], $this->avisados('Te han desasignado'));
        $this->assertSame([], $this->avisados('Plaza libre'), 'La plantilla no recibe otra vez el aviso');
        $this->assertNull(DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'), 'La plaza queda libre');

        // El responsable ve el botón y decide reanunciar; el plazo ya terminó, hace falta uno nuevo.
        $this->puedeVer(1, "/turnos-extra/{$ref}")->assertSee('Avisar de nuevo a la plantilla');
        $this->puedeVer(self::SOL, "/turnos-extra/{$ref}")->assertDontSee('Avisar de nuevo a la plantilla');
        $this->rechazado(self::SOL, "/turnos-extra/{$ref}/reanunciar");
        $this->rechazado(1, "/turnos-extra/{$ref}/reanunciar");
        $this->ok(1, "/turnos-extra/{$ref}/reanunciar", ['inscripcion_hasta' => $this->plazo()]);
        $this->assertContains(self::DEST, $this->avisados('Plaza libre'));

        // Con la plaza ocupada ya no se puede reanunciar.
        $this->terminarPlazo($ref);
        $this->ok(1, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::DEST]);
        $this->puedeVer(1, "/turnos-extra/{$ref}")->assertDontSee('Avisar de nuevo a la plantilla');
        $this->rechazado(1, "/turnos-extra/{$ref}/reanunciar");

        // Otros municipios: tampoco por «desapuntarse».
        $fm = $this->diaLibreHolgado(self::DEST, $this->dia(40));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $fm, 'fecha_fin' => $fm, 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira', 'inscripcion_hasta' => $this->plazo()]);
        $m = $this->ultimo('turnos_municipales');
        $this->ok(self::DEST, "/turnos-extra/mun-{$m->id}/apuntarse");
        $ins = DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $m->id)->where('policia_id', self::DEST)->value('id');
        $this->terminarPlazo("mun-{$m->id}");
        $this->ok(1, "/turnos-extra/mun-{$m->id}/asignar", ['policia_id' => self::DEST]);
        $this->puedeVer(self::DEST, "/turnos-extra/mun-{$m->id}")->assertDontSee('Renunciar');
        $this->rechazado(self::DEST, "/turnos-extra/mun-{$m->id}/desapuntarse");
        $this->rechazado(self::DEST, "/turnos-extra/mun-{$m->id}/desasignar", ['inscripcion_id' => $ins]);
        $this->assertSame('asignado', DB::table('turnos_municipales_inscripciones')->where('id', $ins)->value('estado'));
    }

    public function test_en_otros_municipios_se_avisa_a_los_apuntados_si_se_cubre_o_se_cierra(): void
    {
        DB::table(TurnoMunicipalService::I)->delete();
        DB::table(TurnoMunicipalService::T)->delete();
        $crear = function (int $dia, array $inscritos): int {
            $id = (int) DB::table(TurnoMunicipalService::T)->insertGetId(['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => $this->dia($dia), 'fecha_fin' => $this->dia($dia),
                'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'activo' => true]);
            foreach ($inscritos as $pid => $estado) {
                DB::table(TurnoMunicipalService::I)->insert(['turno_municipal_id' => $id, 'policia_id' => $pid, 'estado' => $estado, 'inscrito_en' => now(),
                    'asignado_en' => $estado === 'asignado' ? now()->subHour() : null]);
            }

            return $id;
        };

        // Cubierto: a la mañana siguiente lo sabe quien no ha entrado, una sola vez.
        $cubierto = $crear(50, [self::SOL => 'asignado', self::DEST => 'inscrito', 3 => 'rechazado']);
        app(AvisosTurnosExtraService::class)->enviar();
        app(AvisosTurnosExtraService::class)->enviar();
        $this->assertSame([self::DEST], $this->avisados('No te ha tocado el turno extra del%en Muro. Es para el Nº 103.'));
        $this->ok(1, "/turnos-extra/mun-{$cubierto}/cerrar");
        $this->assertSame([], $this->avisados('Se ha cerrado el turno extra'), 'Ya estaba cubierto: no se avisa dos veces');

        // Cerrado sin cubrir: al momento, a los apuntados.
        $cerrado = $crear(52, [self::DEST => 'inscrito', 3 => 'rechazado']);
        $this->ok(1, "/turnos-extra/mun-{$cerrado}/cerrar");
        $this->assertSame([self::DEST], $this->avisados('Se ha cerrado el turno extra en Muro'));
        app(AvisosTurnosExtraService::class)->enviar();
        $this->assertCount(1, $this->avisados('No te ha tocado'));
    }

    public function test_la_peticion_de_vestuario_avisa_al_responsable_al_pedirla_y_al_cancelarla(): void
    {
        $this->guardarReglas(['vestuario' => ['destinatariosIds' => [self::DEST]]]);
        $cat = array_key_first(app(MaterialService::class)->catalogo('vestuario'));
        $pedir = function (int $dia) use ($cat): object {
            $this->ok(self::SOL, '/vestuario', ['fecha' => $this->dia($dia), 'lineas' => [['articulo' => $cat, 'cantidad' => 2, 'talla' => 'L', 'detalle' => 'Polo']], 'observaciones' => 'Para verano', 'firma' => 1]);

            return $this->ultimo('app_solicitudes_vestuario');
        };
        $v = $pedir(20);
        $this->assertSame([self::DEST], DB::table('app_notificaciones')->where('hash', "/vestuario/{$v->id}")->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->ok(self::DEST, "/vestuario/{$v->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_vestuario')->where('id', $v->id)->value('estado'));
        $this->assertSame([self::SOL], $this->avisados('ha sido aprobada'));

        $v2 = $pedir(21);
        $this->puedeVer(self::SOL, "/vestuario/{$v2->id}")->assertSee('Retirar solicitud');
        $this->ok(self::SOL, "/vestuario/{$v2->id}/cancelar");
        $this->assertSame('cancelada', DB::table('app_solicitudes_vestuario')->where('id', $v2->id)->value('estado'));
        $this->assertSame([self::DEST], $this->avisados('ha cancelado la petición de vestuario'));
    }

    public function test_quien_hace_el_informe_semanal_lo_notifica(): void
    {
        $this->guardarReglas(['informeFinDeSemana' => ['destinatariosIds' => [self::DEST]]]);
        $this->ok(self::SOL, '/informes-fin-de-semana', ['fecha_ref' => $this->domingoTarde(self::SOL, $this->dia(1)), 'idioma' => 'es']);
        $url = '/informes-fin-de-semana/'.$this->ultimo('app_informes_fin_de_semana')->id;
        $this->puedeVer(self::SOL, $url)->assertSee('Cuando lo termines')->assertSee('id="fds-notificar"', false);
        $this->puedeVer(3, $url)->assertDontSee('id="fds-notificar"', false);
        $this->rechazado(3, "{$url}/notificar");
        $this->assertSame([], $this->avisados('ha terminado el informe de fin de semana'));

        $this->ok(self::SOL, "{$url}/notificar");
        $this->assertSame([self::DEST], $this->avisados('ha terminado el informe de fin de semana'));
        // A quien lo recibe se le abre solo para leerlo y descargarlo.
        $this->assertSame("{$url}/leer", DB::table('app_notificaciones')->where('user_id', self::DEST)->where('message', 'like', '%ha terminado el informe de fin de semana%')->value('hash'));
        $this->puedeVer(self::DEST, "{$url}/leer")->assertSee('Descargar PDF')->assertSee("{$url}/word", false)->assertDontSee('id="form-fds"', false);
        $this->puedeVer(self::DEST, '/informes-fin-de-semana')->assertSee("{$url}/leer", false);
        $this->puedeVer(self::SOL, $url)->assertSee('Ya notificado el')->assertSee('Notificar otra vez');
    }

    public function test_la_sugerencia_avisa_en_la_app_y_no_envia_correo(): void
    {
        Mail::fake();
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [2]]]);
        DB::table('policias')->where('id', 2)->update(['email' => 'buzon@example.test']);
        $this->ok(3, '/sugerencias', ['mensaje' => 'Haría falta otra linterna en el coche', 'firma' => 'anonima']);
        $this->assertSame([2], $this->avisados('sugerencia'));
        Mail::assertNothingSent();
    }

    public function test_una_orden_de_servicio_nueva_avisa_a_la_plantilla(): void
    {
        $this->ok(1, '/ordenes-servicio', ['titulo' => 'Control preventivo', 'fecha' => $this->dia(12),
            'pdf' => UploadedFile::fake()->createWithContent('orden.pdf', "%PDF-1.4\n%prueba\n")]);
        $this->assertSame([], array_diff([3, self::SOL, self::DEST], $this->avisados('Control preventivo')));
    }

    public function test_en_mis_notificaciones_solo_hay_app_y_movil_y_todo_viene_marcado(): void
    {
        $html = $this->puedeVer(3, '/notificaciones')->getContent();
        $this->assertStringNotContainsStringIgnoringCase('telegram', $html);
        foreach (['ap', 'turnos-extra', 'hojas-servicio', 'informes-fds'] as $clave) {
            foreach (['app', 'movil'] as $canal) {
                $this->assertMatchesRegularExpression('/name="'.$canal.'\['.$clave.'\]"[^>]*checked/', $html, "{$canal}.{$clave}");
            }
        }
        foreach (['/perfil', '/configuraciones', '/policias', '/guias/pasos-basicos', '/guias/notificaciones'] as $url) {
            $this->assertStringNotContainsStringIgnoringCase('telegram', $this->puedeVer(1, $url)->getContent(), $url);
        }
    }

    public function test_la_migracion_borra_lo_de_telegram_y_conserva_lo_demas(): void
    {
        $leer = fn (): array => json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true);
        $original = DB::table('cuadrante_app_state')->where('id', 1)->value('payload');
        $antes = $leer();
        $pl = $antes;
        unset($pl['meta']['rules']['informeFinDeSemana']);
        $limpio = $pl;
        $pl['meta']['policiasTelegramChatIds'] = ['4' => '4004'];
        $pl['meta']['rules']['telegram'] = ['botToken' => 'secreto', 'enabled' => true];
        $pl['meta']['rules']['informeFinDeSemana'] = ['destinatariosTelegramIds' => [self::DEST]];
        $pl['meta']['rules']['destinatariosAvisos'] = ['ap' => ['app' => [1], 'telegram' => [2]]];
        $pl['meta']['notifPrefsByUser'] = ['4' => ['appEnabled' => true, 'appByKey' => ['ap' => false], 'telegramByKey' => ['ap' => true]]];
        DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($pl)]);

        $migracion = require database_path('migrations/2026_12_26_205614_quitar_telegram.php');
        $migracion->down();
        $this->assertTrue(DB::getSchemaBuilder()->hasColumn('policias', 'telegram_chat_id'));
        $migracion->up();
        $migracion->up();

        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('policias', 'telegram_chat_id'));
        $queda = $leer();
        $this->assertStringNotContainsStringIgnoringCase('telegram', json_encode($queda));
        $limpio['meta']['rules']['informeFinDeSemana'] = ['destinatariosIds' => [self::DEST]];
        $limpio['meta']['rules']['destinatariosAvisos'] = ['ap' => ['app' => [1]]];
        $limpio['meta']['notifPrefsByUser'] = ['4' => ['appEnabled' => true, 'appByKey' => ['ap' => false]]];
        $this->assertEquals($limpio, $queda);
        DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => $original]);
    }
}
