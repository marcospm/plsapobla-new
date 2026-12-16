<?php

namespace Tests\E2E;

use App\Mail\NuevaSugerencia;
use App\Services\MaterialService;
use App\Services\TurnoExtraService;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\PlantillasTelegram;
use App\Support\Reglas;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

/**
 * Avisos fuera de la app: correo del buzón de sugerencias, Telegram de órdenes de servicio
 * y botones de Telegram de los cambios de turno (webhook), que comprueban la base antes y después.
 * Telegram es opcional: quien no lo tiene usa la app y el flujo no cambia.
 */
class TelegramYCorreoTest extends E2ETestCase
{
    private const CLAVE = 'clave-de-prueba-del-webhook-123';

    private const SOL = 4;

    private const DEST = 6;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        DB::table('policias')->where('id', self::SOL)->update(['telegram_chat_id' => '4004']);
        DB::table('policias')->where('id', self::DEST)->update(['telegram_chat_id' => '6006']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => null, 'services.telegram.webhook_secret' => null]);
        $this->guardarReglas(['telegram' => ['enabled' => true, 'redirectAll' => false, 'botToken' => '123456:'.str_repeat('A', 35), 'webhookSecret' => self::CLAVE]]);
    }

    /** @return list<array{metodo: string, datos: array<string, mixed>}> */
    private function llamadasTelegram(): array
    {
        return collect(Http::recorded())->map(fn ($r) => $r[0])->filter(fn (PeticionHttp $r) => str_contains($r->url(), 'api.telegram.org'))
            ->map(fn (PeticionHttp $r) => ['metodo' => basename(parse_url($r->url(), PHP_URL_PATH)), 'datos' => $r->data()])->values()->all();
    }

    private function nuevoFake(): void
    {
        Http::swap(new Factory);
        Http::fake();
    }

    /** @return array{0: object, 1: string, 2: string} cambio, fecha y turno que cede quien lo pide */
    private function pedirCambio(int $desdeDias): array
    {
        for ($j = 0; $j < 15; $j++) {
            [$fSol, $tSol] = $this->diaTrabajo(self::SOL, $this->dia($desdeDias), $j);
            if ($this->tiposDia(self::DEST, $fSol) !== ['libre'] || DB::table('app_solicitudes_cambio')->where('fecha_solicitante', $fSol)->exists()) {
                continue;
            }
            for ($i = 0; $i < 20; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo(self::DEST, $this->dia($desdeDias), $i);
                if ($this->tiposDia(self::SOL, $fDest) === ['libre'] && $fDest !== $fSol && substr($fDest, 0, 4) === substr($fSol, 0, 4)) {
                    $this->ok(self::SOL, '/cambios', ['destinatario_id' => self::DEST, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                        'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest]);

                    return [$this->ultimo('app_solicitudes_cambio'), $fSol, $tSol];
                }
            }
        }
        $this->fail('Sin días para el cambio');
    }

    private function pulsar(string $datos, string $desde = '6006', ?string $clave = self::CLAVE): TestResponse
    {
        $cabeceras = $clave === null ? [] : ['X-Telegram-Bot-Api-Secret-Token' => $clave];

        return $this->postJson('/telegram/webhook', ['update_id' => 1, 'callback_query' => [
            'id' => 'cq1', 'from' => ['id' => (int) $desde], 'data' => $datos,
            'message' => ['message_id' => 77, 'chat' => ['id' => (int) $desde], 'text' => '📨 Te han solicitado un cambio de turno'],
        ]], $cabeceras);
    }

    public function test_los_datos_del_bot_se_configuran_en_configuraciones_sin_mostrar_el_token(): void
    {
        $this->guardarReglas(['telegram' => ['botToken' => '', 'webhookSecret' => '']]);
        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        $datos = $this->formulario($html, '/configuraciones');
        $token = '987654:'.str_repeat('b', 35);
        $this->como(1)->post('/configuraciones', ['tg_bot_token' => $token, 'tg_bot_username' => '@mi_bot_pruebas', 'tg_chat_grupo' => '-100123'] + $datos);
        $this->assertSame([], self::errores());

        $this->app->forgetScopedInstances();
        $tg = app(Reglas::class)->telegram();
        $this->assertSame($token, $tg['botToken']);
        $this->assertSame('mi_bot_pruebas', $tg['botUsername']);
        $this->assertSame('-100123', $tg['chatGrupo']);
        $this->assertGreaterThanOrEqual(16, strlen($tg['webhookSecret']), 'Se crea una clave del webhook al guardar');

        // El token no sale en la página, y guardar sin tocarlo lo conserva.
        $html = $this->como(1)->get('/configuraciones')->getContent();
        $this->assertStringNotContainsString($token, $html);
        $this->assertStringNotContainsString($tg['webhookSecret'], $html);
        $this->como(1)->post('/configuraciones', $this->formulario($html, '/configuraciones'));
        $this->app->forgetScopedInstances();
        $this->assertSame($token, app(Reglas::class)->telegram()['botToken']);

        $this->rechazado(1, '/configuraciones', ['tg_bot_token' => 'no-es-un-token'] + $this->formulario($html, '/configuraciones'));
    }

    /** Día en que SOL trabaja de día y DEST libra con el día anterior y el siguiente también libres. */
    private function diaParaExtra(): string
    {
        for ($i = 10; $i < 100; $i++) {
            $f = $this->dia($i);
            if (! DB::table('app_vacantes')->where('fecha', $f)->exists()
                && $this->tiposDia(self::SOL, $f) === ['trabajo:dia'] && $this->tiposDia(self::DEST, $f) === ['libre']
                && $this->tiposDia(self::DEST, $this->dia($i - 1)) === ['libre'] && $this->tiposDia(self::DEST, $this->dia($i + 1)) === ['libre']) {
                return $f;
            }
        }
        $this->fail('Sin día para el turno extra');
    }

    /** @return array<string, mixed>|null el sendMessage enviado a ese chat */
    private function mensajeA(string $chat): ?array
    {
        return collect($this->llamadasTelegram())->where('metodo', 'sendMessage')->firstWhere('datos.chat_id', $chat)['datos'] ?? null;
    }

    public function test_el_turno_extra_llega_a_todos_y_a_quien_no_puede_se_le_explica_por_que(): void
    {
        $f = $this->diaParaExtra();
        $this->nuevoFake();
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Feria']);
        $v = $this->ultimo('app_vacantes');

        $puede = $this->mensajeA('6006');
        $this->assertNotNull($puede);
        $this->assertStringContainsString('Nuevo turno extra · Sa Pobla', $puede['text']);
        $this->assertStringContainsString('📝 Feria', $puede['text']);
        $this->assertStringContainsString("y|L|{$v->id}|".self::DEST, $puede['reply_markup']);

        $noPuede = $this->mensajeA('4004');
        $this->assertNotNull($noPuede, 'También le llega a quien no puede apuntarse');
        $this->assertStringContainsString('⛔ No puedes apuntarte: ', $noPuede['text']);
        $this->assertStringContainsString('ya tiene', $noPuede['text'], 'Con la razón (ese día ya trabaja)');
        $this->assertArrayNotHasKey('reply_markup', $noPuede, 'Sin botones');

        // Apuntarse desde Telegram: se guarda y se comprueba.
        $this->nuevoFake();
        $this->pulsar("y|L|{$v->id}|".self::DEST)->assertOk();
        $svc = app(TurnoExtraService::class);
        $this->assertTrue($svc->estaInscrito($svc->grupo($v->id), self::DEST));
        $this->assertStringContainsString('Te has apuntado desde Telegram · comprobado', collect($this->llamadasTelegram())->firstWhere('metodo', 'editMessageText')['datos']['text']);

        // Otra vez: ya estaba apuntado, no se duplica.
        $this->nuevoFake();
        $this->pulsar("y|L|{$v->id}|".self::DEST)->assertOk();
        $this->assertStringContainsString('Ya estabas apuntado', collect($this->llamadasTelegram())->firstWhere('metodo', 'editMessageText')['datos']['text']);
        $this->assertCount(1, collect(TurnoExtraService::inscripciones(DB::table('app_vacantes')->find($v->id)))->where('policiaId', self::DEST));

        // Quien no puede, aunque pulse un botón antiguo, no queda apuntado.
        $this->pulsar("y|L|{$v->id}|".self::SOL, '4004')->assertOk();
        $this->assertFalse($svc->estaInscrito($svc->grupo($v->id), self::SOL));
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
        $avisosAntes = DB::table('app_notificaciones')->where('message', 'like', '%Plaza libre%')->count();

        // El agente no puede renunciar por su cuenta: ni botón ni petición directa.
        $this->como(self::DEST)->get("/turnos-extra/{$ref}")->assertOk()->assertDontSee('Renunciar')->assertSee('Póngase en contacto con el responsable del cuadrante para cambios en su turno extra asignado.');
        $this->rechazado(self::DEST, "/turnos-extra/{$ref}/desasignar", ['vacante_id' => $v->id]);
        $this->assertSame(self::DEST, (int) DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'));

        $this->nuevoFake();
        $this->ok(1, "/turnos-extra/{$ref}/desasignar", ['vacante_id' => $v->id]);
        $enviados = collect($this->llamadasTelegram())->where('metodo', 'sendMessage');
        $this->assertSame(['6006'], $enviados->pluck('datos.chat_id')->values()->all(), 'Telegram solo al desasignado');
        $this->assertStringContainsString('Te han desasignado', $enviados->first()['datos']['text']);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::DEST)->where('message', 'like', '%Te han desasignado%')->exists());
        $this->assertSame($avisosAntes, DB::table('app_notificaciones')->where('message', 'like', '%Plaza libre%')->count(), 'La plantilla no recibe otra vez el aviso');
        $this->assertNull(DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'), 'La plaza queda libre');

        // El responsable ve el botón y decide reanunciar.
        $this->como(1)->get("/turnos-extra/{$ref}")->assertOk()->assertSee('Avisar de nuevo a la plantilla');
        $this->como(self::SOL)->get("/turnos-extra/{$ref}")->assertOk()->assertDontSee('Avisar de nuevo a la plantilla');
        $this->rechazado(self::SOL, "/turnos-extra/{$ref}/reanunciar");
        $this->nuevoFake();
        // El plazo ya terminó: para volver a publicarla hace falta uno nuevo.
        $this->rechazado(1, "/turnos-extra/{$ref}/reanunciar");
        $this->ok(1, "/turnos-extra/{$ref}/reanunciar", ['inscripcion_hasta' => $this->plazo()]);
        $this->assertGreaterThan($avisosAntes, DB::table('app_notificaciones')->where('message', 'like', '%Plaza libre%')->count());
        $this->assertStringContainsString("y|L|{$v->id}|".self::DEST, $this->mensajeA('6006')['reply_markup'], 'Vuelve a llegar con el botón Apuntarse');

        // Con la plaza ocupada ya no se puede reanunciar.
        $this->terminarPlazo($ref);
        $this->ok(1, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::DEST]);
        $this->como(1)->get("/turnos-extra/{$ref}")->assertDontSee('Avisar de nuevo a la plantilla');
        $this->rechazado(1, "/turnos-extra/{$ref}/reanunciar");

        // Otros municipios: tampoco por «desapuntarse».
        $fm = $this->diaLibreHolgado(self::DEST, $this->dia(40));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $fm, 'fecha_fin' => $fm, 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira']);
        $m = $this->ultimo('turnos_municipales');
        $this->ok(self::DEST, "/turnos-extra/mun-{$m->id}/apuntarse");
        $ins = DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $m->id)->where('policia_id', self::DEST)->value('id');
        $this->ok(1, "/turnos-extra/mun-{$m->id}/asignar", ['inscripcion_id' => $ins]);
        $this->como(self::DEST)->get("/turnos-extra/mun-{$m->id}")->assertOk()->assertDontSee('Renunciar');
        $this->rechazado(self::DEST, "/turnos-extra/mun-{$m->id}/desapuntarse");
        $this->rechazado(self::DEST, "/turnos-extra/mun-{$m->id}/desasignar", ['inscripcion_id' => $ins]);
        $this->assertSame('asignado', DB::table('turnos_municipales_inscripciones')->where('id', $ins)->value('estado'));
    }

    public function test_peticion_de_vestuario_por_telegram_aprobar_y_cancelar_avisando_al_responsable(): void
    {
        $this->guardarReglas(['vestuario' => ['destinatariosIds' => [self::DEST]]]);
        $cat = array_key_first(app(MaterialService::class)->catalogo('vestuario'));
        $pedir = function (int $dia) use ($cat) {
            $this->ok(self::SOL, '/vestuario', ['fecha' => $this->dia($dia), 'lineas' => [['articulo' => $cat, 'cantidad' => 2, 'talla' => 'L', 'detalle' => 'Polo']], 'observaciones' => 'Para verano', 'firma' => 1]);

            return $this->ultimo('app_solicitudes_vestuario');
        };

        // Nueva petición: el responsable la recibe con botones.
        $this->nuevoFake();
        $v = $pedir(20);
        $m = $this->mensajeA('6006');
        $this->assertStringContainsString('📦 Nueva petición de vestuario', $m['text']);
        $this->assertStringContainsString('• 2 × ', $m['text']);
        $this->assertStringContainsString('📝 Observaciones: Para verano', $m['text']);
        $this->assertStringContainsString("my|V|{$v->id}|".self::DEST, $m['reply_markup']);

        // Rechazar pide confirmación y no toca nada; Aprobar se guarda y se comprueba.
        $this->nuevoFake();
        $this->pulsar("mn|V|{$v->id}|".self::DEST)->assertOk();
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_vestuario')->where('id', $v->id)->value('estado'));
        $this->nuevoFake();
        $this->pulsar("my|V|{$v->id}|".self::DEST)->assertOk();
        $this->assertSame('aprobada', DB::table('app_solicitudes_vestuario')->where('id', $v->id)->value('estado'));
        $this->assertStringContainsString('Aprobada desde Telegram · comprobado', collect($this->llamadasTelegram())->firstWhere('metodo', 'editMessageText')['datos']['text']);
        $this->assertStringContainsString('✅ Tu petición de vestuario ha sido aprobada', $this->mensajeA('4004')['text']);

        // Quien la pide la cancela: el responsable lo recibe en la app y en Telegram.
        $v2 = $pedir(21);
        $this->como(self::SOL)->get("/vestuario/{$v2->id}")->assertSee('Cancelar petición');
        $this->nuevoFake();
        $this->ok(self::SOL, "/vestuario/{$v2->id}/cancelar");
        $this->assertSame('cancelada', DB::table('app_solicitudes_vestuario')->where('id', $v2->id)->value('estado'));
        $this->assertStringContainsString('🚫 Petición de vestuario anulada', $this->mensajeA('6006')['text']);
        $this->assertStringContainsString('la ha cancelado', $this->mensajeA('6006')['text']);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::DEST)->where('message', 'like', '%ha cancelado la petición de vestuario%')->exists());

        // El botón de la petición ya cancelada no hace nada.
        $this->nuevoFake();
        $this->pulsar("my|V|{$v2->id}|".self::DEST)->assertOk();
        $this->assertSame('cancelada', DB::table('app_solicitudes_vestuario')->where('id', $v2->id)->value('estado'));
        $this->assertStringContainsString('Ya no estaba pendiente de ti: cancelada', collect($this->llamadasTelegram())->firstWhere('metodo', 'editMessageText')['datos']['text']);
    }

    public function test_quien_hace_el_informe_semanal_lo_notifica_en_la_app_y_por_telegram(): void
    {
        $this->guardarReglas(['informeFinDeSemana' => ['destinatariosTelegramIds' => [self::DEST]]]);
        $this->ok(self::SOL, '/informes-fin-de-semana', ['fecha_ref' => $this->dia(-21), 'idioma' => 'es']);
        $i = $this->ultimo('app_informes_fin_de_semana');
        $url = "/informes-fin-de-semana/{$i->id}";
        $this->como(self::SOL)->get($url)->assertOk()->assertSee('¿Has terminado el informe?')->assertSee('id="fds-notificar"', false);
        $this->como(3)->get($url)->assertOk()->assertDontSee('id="fds-notificar"', false);
        $this->rechazado(3, "{$url}/notificar");

        $this->nuevoFake();
        $this->ok(self::SOL, "{$url}/notificar");
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::DEST)->where('message', 'like', '%ha terminado el informe semanal%')->exists(), 'Aviso en la app');
        $m = $this->mensajeA('6006');
        $this->assertStringContainsString('📑 Informe semanal listo', $m['text']);
        $this->assertStringContainsString('Abrir el informe', $m['reply_markup']);
        $this->assertNotNull(DB::table('app_informes_fin_de_semana')->where('id', $i->id)->value('notificado_en'));
        $this->como(self::SOL)->get($url)->assertSee('Ya notificado el')->assertSee('Notificar otra vez');

        // Con Telegram apagado el aviso en la app sigue llegando.
        $this->guardarReglas(['telegram' => ['enabled' => false]]);
        DB::table('app_notificaciones')->where('user_id', self::DEST)->delete();
        $this->nuevoFake();
        $this->ok(self::SOL, "{$url}/notificar");
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::DEST)->where('message', 'like', '%ha terminado el informe semanal%')->exists());
        $this->assertSame([], collect($this->llamadasTelegram())->where('metodo', 'sendMessage')->all());
        $this->ok(1, "{$url}/eliminar");
    }

    public function test_cada_mensaje_se_activa_o_desactiva_y_el_interruptor_general_manda(): void
    {
        Mail::fake();
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [2]]]);
        DB::table('policias')->where('id', 2)->update(['telegram_chat_id' => '2002']);
        $sugerir = function (string $texto): ?array {
            $this->app->forgetScopedInstances();
            $this->nuevoFake();
            $this->ok(3, '/sugerencias', ['mensaje' => $texto, 'firma' => 'anonima']);

            return $this->mensajeA('2002');
        };
        // Sin tocar nada, todos los mensajes están apagados: no sale ninguno.
        $this->mensajesTelegram([]);
        $this->assertNull($sugerir('Sugerencia con todo por defecto'), 'Por defecto no se envía');
        $this->assertFalse(app(PlantillasTelegram::class)->activo('orden.nueva'));
        $this->assertStringNotContainsString('name="tpl_on[sugerencia.nueva]" value="1" class="tpl-on" checked', $this->como(1)->get('/configuraciones')->getContent(), 'Apagado por defecto');

        $this->mensajesTelegram();
        $this->assertNotNull($sugerir('Sugerencia antes de tocar nada'), 'Llega con todo encendido');
        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        $this->assertStringContainsString('name="tpl_on[sugerencia.nueva]" value="1" class="tpl-on" checked', $html, 'Encendido tras activarlo');
        $datos = $this->formulario($html, '/configuraciones');

        // Apagado: no sale por Telegram, pero el aviso en la app sí.
        unset($datos['tpl_on']['sugerencia.nueva']);
        $this->como(1)->post('/configuraciones', $datos);
        $this->assertSame([], self::errores());
        $this->app->forgetScopedInstances();
        $this->assertFalse(app(PlantillasTelegram::class)->activo('sugerencia.nueva'));
        $this->assertNull($sugerir('Sugerencia con el mensaje apagado'));
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 2)->where('message', 'like', '%sugerencia%')->exists());
        $this->assertStringContainsString('<span class="badge badge-secondary">desactivado</span>', $this->como(1)->get('/configuraciones')->getContent());

        // Los demás mensajes siguen encendidos.
        $this->app->forgetScopedInstances();
        $this->assertTrue(app(PlantillasTelegram::class)->activo('orden.nueva'));

        // Encendido otra vez: vuelve a salir.
        $todos = $datos + ['tpl_on' => []];
        $todos['tpl_on']['sugerencia.nueva'] = '1';
        $this->como(1)->post('/configuraciones', $todos);
        $this->assertSame([], self::errores());
        $this->assertNotNull($sugerir('Sugerencia con el mensaje encendido'));

        // El general apagado manda aunque el mensaje esté encendido.
        $this->guardarReglas(['telegram' => ['enabled' => false]]);
        $this->assertNull($sugerir('Con Telegram apagado'));
        $this->guardarReglas(['telegram' => ['enabled' => true]]);
        $this->assertNotNull($sugerir('Con Telegram encendido otra vez'));

        // Al apagar y volver a encender el general, cada mensaje sigue como estaba (este, apagado).
        $this->como(1)->post('/configuraciones', $datos);
        $this->guardarReglas(['telegram' => ['enabled' => false]]);
        $this->assertNull($sugerir('Apagado general, mensaje apagado'));
        $this->guardarReglas(['telegram' => ['enabled' => true]]);
        $this->assertNull($sugerir('Encendido general, mensaje sigue apagado'));

        $this->como(1)->post('/configuraciones', $todos); // todo encendido para las demás pruebas
        $this->app->forgetScopedInstances();
        $this->assertCount(count(PlantillasTelegram::CATALOGO), app(AppState::class)->rules()['telegram']['activados']);
    }

    public function test_todos_los_textos_de_telegram_se_pueden_editar_y_usan_marcadores_conocidos(): void
    {
        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        foreach (PlantillasTelegram::CATALOGO as $clave => $tpl) {
            $this->assertStringContainsString('name="tpl['.$clave.']"', $html, "Falta el texto {$clave} en Configuraciones");
            $this->assertSame([], PlantillasTelegram::marcadoresDesconocidos($clave, $tpl['texto']), "Marcador sin describir en {$clave}");
        }
        $codigo = collect(glob(app_path('{Services,Support,Http/Controllers}/*.php'), GLOB_BRACE))->map(fn ($f) => file_get_contents($f))->implode("\n");
        preg_match_all("/(?:texto|render)\('([a-z_.]+)'/", $codigo, $m);
        foreach (array_unique($m[1]) as $clave) {
            $this->assertArrayHasKey($clave, PlantillasTelegram::CATALOGO, "El código usa el texto {$clave}, que no está en el catálogo");
        }
    }

    public function test_con_telegram_caido_la_app_funciona_igual(): void
    {
        Mail::fake();
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('Telegram caído'));
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [2]]]);

        $f = $this->diaLibreHolgado(self::DEST, $this->dia(80));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Con Telegram caído']);
        $this->assertSame('Con Telegram caído', $this->ultimo('app_vacantes')->motivo);
        [$c] = $this->pedirCambio(90);
        $this->assertSame('pendiente_destinatario', $c->estado);
        $this->ok(self::DEST, "/cambios/{$c->id}/aceptar");
        $this->ok(3, '/sugerencias', ['mensaje' => 'Sugerencia con Telegram caído', 'firma' => 'anonima']);
        $this->ok(1, '/ordenes-servicio', ['titulo' => 'Orden con Telegram caído', 'fecha' => $this->dia(9),
            'pdf' => UploadedFile::fake()->createWithContent('orden.pdf', "%PDF-1.4\n%prueba\n")]);
    }

    public function test_si_algo_falla_al_apuntarse_telegram_lo_dice_y_no_da_nada_por_hecho(): void
    {
        $f = $this->diaLibreHolgado(self::DEST, $this->dia(100));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Prueba de fallo']);
        $v = $this->ultimo('app_vacantes');
        $roto = \Mockery::mock(TurnoExtraService::class, [app(Reglas::class), app(Ausencias::class), app(Avisos::class), app(PlantillasTelegram::class)])->makePartial();
        $roto->shouldReceive('inscribirse')->andThrow(new \RuntimeException('Fallo de prueba'));
        $this->app->instance(TurnoExtraService::class, $roto);
        $this->nuevoFake();

        $this->pulsar("y|L|{$v->id}|".self::DEST)->assertOk();

        $this->assertFalse(app(TurnoExtraService::class)->estaInscrito(app(TurnoExtraService::class)->grupo($v->id), self::DEST));
        $respuesta = collect($this->llamadasTelegram())->firstWhere('metodo', 'answerCallbackQuery');
        $this->assertNotNull($respuesta, 'Telegram recibe respuesta: el botón no se queda pensando');
        $this->assertStringContainsString('Error: no se ha podido hacer', $respuesta['datos']['text']);
        $this->assertStringContainsString('No se da nada por hecho', collect($this->llamadasTelegram())->firstWhere('metodo', 'editMessageText')['datos']['text']);
    }

    public function test_los_textos_de_telegram_se_editan_en_configuraciones_con_sus_marcadores(): void
    {
        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        $this->assertStringContainsString('name="tpl[sugerencia.nueva]"', $html);
        $this->assertStringContainsString('data-marcador="{mensaje}"', $html);
        $datos = $this->formulario($html, '/configuraciones');

        $datos['tpl']['sugerencia.nueva'] = "Buzón: {mensaje}\nEnviada por {de}\nMotivo: {motivo}";
        $this->rechazado(1, '/configuraciones', $datos);

        $datos['tpl']['sugerencia.nueva'] = "📮 Buzón\n{mensaje}\n— {de}";
        $this->como(1)->post('/configuraciones', $datos);
        $this->assertSame([], self::errores());

        Mail::fake();
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [2]]]);
        DB::table('policias')->where('id', 2)->update(['telegram_chat_id' => '2002']);
        $this->nuevoFake();
        $this->ok(3, '/sugerencias', ['mensaje' => 'Texto de la sugerencia de prueba', 'firma' => 'anonima']);
        $this->assertStringEndsWith("📮 Buzón\nTexto de la sugerencia de prueba\n— Anónimo", $this->mensajeA('2002')['text']);

        // Volver al original: el texto igual al original no se guarda.
        $datos['tpl']['sugerencia.nueva'] = PlantillasTelegram::CATALOGO['sugerencia.nueva']['texto'];
        $this->como(1)->post('/configuraciones', $datos);
        $this->assertSame([], (array) (app(AppState::class)->rules()['telegram']['plantillas'] ?? []));
    }

    public function test_una_linea_con_un_dato_vacio_no_se_envia(): void
    {
        $this->assertSame("A\nC", PlantillasTelegram::rellenar("A\n📝 {motivo}\nC", ['motivo' => '']));
        $this->assertSame("A\n📝 Feria\nC", PlantillasTelegram::rellenar("A\n📝 {motivo}\nC", ['motivo' => 'Feria']));
    }

    public function test_la_sugerencia_llega_por_correo_y_telegram_a_quien_recibe_el_buzon(): void
    {
        Mail::fake();
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [2]]]);
        DB::table('policias')->where('id', 2)->update(['email' => 'buzon@example.test', 'telegram_chat_id' => '2002']);
        $this->nuevoFake();

        $this->ok(3, '/sugerencias', ['mensaje' => 'Haría falta otra linterna en el coche', 'firma' => 'anonima']);

        Mail::assertSent(NuevaSugerencia::class, fn (NuevaSugerencia $m) => $m->hasTo('buzon@example.test') && $m->de === 'Anónimo'
            && str_contains($m->mensaje, 'otra linterna'));
        $tg = collect($this->llamadasTelegram())->firstWhere('datos.chat_id', '2002');
        $this->assertNotNull($tg, 'También le llega por Telegram');
        $this->assertStringContainsString('Nueva sugerencia', $tg['datos']['text']);
    }

    public function test_con_telegram_desactivado_no_sale_nada_pero_el_correo_si(): void
    {
        Mail::fake();
        $this->guardarReglas(['telegram' => ['enabled' => false], 'sugerencias' => ['destinatariosIds' => [2]]]);
        DB::table('policias')->where('id', 2)->update(['email' => 'buzon@example.test', 'telegram_chat_id' => '2002']);
        $this->nuevoFake();

        $this->ok(3, '/sugerencias', ['mensaje' => 'Otra sugerencia con Telegram apagado', 'firma' => 'nombre']);
        $this->ok(1, '/ordenes-servicio', ['titulo' => 'Orden sin Telegram', 'fecha' => $this->dia(10),
            'pdf' => UploadedFile::fake()->createWithContent('orden.pdf', "%PDF-1.4\n%prueba\n")]);

        Mail::assertSent(NuevaSugerencia::class);
        $this->assertSame([], $this->llamadasTelegram());
    }

    public function test_una_orden_de_servicio_nueva_avisa_por_telegram_a_cada_agente(): void
    {
        DB::table('policias')->whereNotIn('id', [self::SOL, self::DEST])->update(['telegram_chat_id' => null]);
        $this->nuevoFake();

        $this->ok(1, '/ordenes-servicio', ['titulo' => 'Control preventivo', 'fecha' => $this->dia(12),
            'pdf' => UploadedFile::fake()->createWithContent('orden.pdf', "%PDF-1.4\n%prueba\n")]);

        $chats = collect($this->llamadasTelegram())->where('metodo', 'sendMessage')->pluck('datos.chat_id')->sort()->values()->all();
        $this->assertSame(['4004', '6006'], $chats, 'A cada agente que tiene Telegram; quien no lo tiene, solo la campana');
        $texto = collect($this->llamadasTelegram())->first()['datos']['text'];
        $this->assertStringContainsString('Nueva orden de servicio', $texto);
        $this->assertStringContainsString('Control preventivo', $texto);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 3)->where('message', 'like', '%Control preventivo%')->exists());
    }

    public function test_el_webhook_solo_atiende_con_su_clave_y_desde_el_chat_del_agente(): void
    {
        [$c] = $this->pedirCambio(15);
        $this->pulsar("cy|D|{$c->id}|".self::DEST, '6006', null)->assertForbidden();
        $this->pulsar("cy|D|{$c->id}|".self::DEST, '6006', 'otra')->assertForbidden();

        // Desde otro chat (no es el del compañero): no se toca nada.
        $this->pulsar("cy|D|{$c->id}|".self::DEST, '4004')->assertOk();
        $this->assertSame('pendiente_destinatario', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'));

        $this->ok(self::SOL, "/cambios/{$c->id}/cancelar");
    }

    public function test_el_webhook_no_pide_el_token_de_formulario_aunque_la_proteccion_este_activa(): void
    {
        // En las pruebas Laravel se salta la protección CSRF; aquí se fuerza como en producción (allí daba 419).
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->postJson('/telegram/webhook', ['update_id' => 2], ['X-Telegram-Bot-Api-Secret-Token' => self::CLAVE])->assertOk();
        $this->assertSame(419, $this->como(self::SOL)->post('/cambios', [])->getStatusCode(), 'El resto de formularios sí la exige');
    }

    public function test_el_companero_acepta_desde_telegram_y_se_comprueba_en_la_base(): void
    {
        // Con la aprobación del responsable apagada, aceptar ya lo aplica.
        $this->guardarReglas(['cambiosTurno' => ['requiereAprobacionResponsable' => false]]);
        $this->beforeApplicationDestroyed(fn () => $this->guardarReglas(['cambiosTurno' => ['requiereAprobacionResponsable' => null]]));
        [$c, $fSol, $tSol] = $this->pedirCambio(30);
        $this->nuevoFake();

        $this->pulsar("cy|D|{$c->id}|".self::DEST)->assertOk();

        $this->assertSame('aprobada', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'));
        $this->assertContains('trabajo:'.$tSol, $this->tiposDia(self::DEST, $fSol), 'Aplicado en el cuadrante');
        $edit = collect($this->llamadasTelegram())->firstWhere('metodo', 'editMessageText');
        $this->assertNotNull($edit);
        $this->assertStringContainsString('Aceptado desde Telegram · comprobado: aprobado y aplicado', $edit['datos']['text']);
        $this->assertArrayNotHasKey('reply_markup', $edit['datos'], 'Se quitan los botones');

        // Pulsar otra vez: ya no está pendiente, no se hace nada.
        $this->nuevoFake();
        $this->pulsar("cy|D|{$c->id}|".self::DEST)->assertOk();
        $edit = collect($this->llamadasTelegram())->firstWhere('metodo', 'editMessageText');
        $this->assertStringContainsString('Ya no estaba pendiente de ti: aprobado y aplicado', $edit['datos']['text']);
    }

    public function test_rechazar_desde_telegram_pide_confirmacion(): void
    {
        [$c] = $this->pedirCambio(50);

        $this->pulsar("cn|D|{$c->id}|".self::DEST)->assertOk();
        $this->assertSame('pendiente_destinatario', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'), 'Aún no se rechaza');
        $this->pulsar("cb|D|{$c->id}|".self::DEST)->assertOk();
        $this->assertSame('pendiente_destinatario', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'));

        $this->pulsar("cr|D|{$c->id}|".self::DEST)->assertOk();
        $fila = DB::table('app_solicitudes_cambio')->find($c->id);
        $this->assertSame('rechazada', $fila->estado);
        $this->assertSame(self::DEST, (int) $fila->rechazada_por_id);
    }

    public function test_si_se_cancelo_en_la_app_el_boton_de_telegram_no_hace_nada(): void
    {
        [$c] = $this->pedirCambio(70);
        $this->ok(self::SOL, "/cambios/{$c->id}/cancelar");
        $this->nuevoFake();

        $this->pulsar("cy|D|{$c->id}|".self::DEST)->assertOk();

        $this->assertSame('cancelada', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'));
        $this->assertNull(DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('aceptada_destinatario_en'));
        $aviso = collect($this->llamadasTelegram())->firstWhere('metodo', 'answerCallbackQuery');
        $this->assertStringContainsString('ya no está pendiente de ti (cancelado)', $aviso['datos']['text']);
    }
}
