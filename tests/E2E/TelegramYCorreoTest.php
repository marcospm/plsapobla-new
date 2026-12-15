<?php

namespace Tests\E2E;

use App\Mail\NuevaSugerencia;
use App\Support\Reglas;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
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
