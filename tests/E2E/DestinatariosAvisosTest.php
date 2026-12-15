<?php

namespace Tests\E2E;

use App\Support\AppState;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * El administrador elige, en la pantalla de cada apartado, quién recibe el aviso «pendiente de tu aprobación»
 * en la app y por Telegram. Por defecto lo reciben todos los que pueden aprobar. Si en una solicitud no queda
 * nadie de los marcados, se avisa a todos los que pueden aprobarla.
 */
class DestinatariosAvisosTest extends E2ETestCase
{
    private const SOL = 4;

    private const DEST = 6;

    /** Administrador extra (además del 1). */
    private const ADMIN2 = 8;

    protected function preparar(): void
    {
        $base = (array) DB::table('policias')->find(7);
        DB::table('policias')->insert(['id' => self::ADMIN2, 'username' => '107', 'numero_interno' => '107', 'nombre' => 'Admin dos', 'grupo' => null, 'depende_de_id' => null] + $base);
        $this->ponerRoles(self::ADMIN2, ['ROLE_ADMIN']);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        foreach ([1, 2, self::SOL, self::DEST, self::ADMIN2] as $id) {
            DB::table('policias')->where('id', $id)->update(['telegram_chat_id' => (string) (9000 + $id)]);
        }
        $this->guardarReglas(['cambiosTurno' => ['requiereAprobacionResponsable' => true]]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => null]);
        $this->guardarReglas(['telegram' => ['enabled' => true, 'redirectAll' => false, 'botToken' => '123456:'.str_repeat('A', 35)]]);
        $this->app->forgetScopedInstances();
        Http::swap(new Factory);
        Http::fake();
    }

    /** @return list<string> chats a los que se ha enviado algo por Telegram */
    private function chats(): array
    {
        return collect(Http::recorded())->map(fn ($r) => $r[0])->filter(fn (PeticionHttp $r) => str_contains($r->url(), 'sendMessage'))
            ->map(fn (PeticionHttp $r) => (string) ($r->data()['chat_id'] ?? ''))->values()->all();
    }

    /** Pide un cambio de SOL a DEST, el compañero lo acepta y devuelve quién recibe el aviso para aprobar [app, telegram]. */
    private function cambioAceptado(int $desdeDias): array
    {
        for ($j = 0; $j < 15; $j++) {
            [$fSol, $tSol] = $this->diaTrabajo(self::SOL, $this->dia($desdeDias), $j);
            if ($this->tiposDia(self::DEST, $fSol) !== ['libre'] || DB::table('app_solicitudes_cambio')->where('fecha_solicitante', $fSol)->exists()) {
                continue;
            }
            for ($i = 0; $i < 20; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo(self::DEST, $this->dia($desdeDias), $i);
                if ($this->tiposDia(self::SOL, $fDest) === ['libre'] && substr($fDest, 0, 4) === substr($fSol, 0, 4)) {
                    $this->ok(self::SOL, '/cambios', ['destinatario_id' => self::DEST, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                        'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest]);
                    $id = $this->ultimo('app_solicitudes_cambio')->id;
                    Http::swap(new Factory);
                    Http::fake();
                    $this->ok(self::DEST, "/cambios/{$id}/aceptar");
                    $app = DB::table('app_notificaciones')->where('message', 'like', 'Cambio de turno pendiente de tu aprobación%')->where('hash', "/cambios/{$id}")
                        ->pluck('user_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
                    $tg = collect($this->chats())->map(fn ($c) => (int) $c - 9000)->reject(fn ($p) => $p === self::SOL)->sort()->values()->all();
                    $this->ok(1, "/cambios/{$id}/cancelar", ['motivo' => 'Fin de la prueba']);

                    return [$app, $tg];
                }
            }
        }
        $this->fail('Sin días para el cambio');
    }

    public function test_01_por_defecto_todos_y_el_administrador_elige_en_la_pantalla(): void
    {
        // Por defecto: los dos administradores y el supervisor (responsable de los dos agentes).
        $this->assertSame([[1, 2, self::ADMIN2], [1, 2, self::ADMIN2]], $this->cambioAceptado(10));

        // La tarjeta solo la ve el administrador, con todo marcado.
        $html = $this->como(1)->get('/cambios')->assertOk()->assertSee('Quién recibe el aviso para aprobar')->getContent();
        $this->assertStringContainsString('name="telegram[]" value="'.self::ADMIN2.'" aria-label="Por Telegram: Nº 107" checked', $html);
        $this->como(self::SOL)->get('/cambios')->assertOk()->assertDontSee('Quién recibe el aviso para aprobar');
        $this->assertStringContainsString('No tienes permiso', $this->rechazado(2, '/destinatarios-avisos/cambios', ['app' => [2]]));
        $this->app->forgetScopedInstances();
        $this->assertArrayNotHasKey('destinatariosAvisos', app(AppState::class)->rules());

        // Solo un administrador en la app y solo el supervisor por Telegram.
        $this->ok(1, '/destinatarios-avisos/cambios', ['app' => [1], 'telegram' => [2]]);
        $this->assertSame([[1], [2]], $this->cambioAceptado(25));
        $html = $this->como(1)->get('/cambios')->getContent();
        $this->assertStringNotContainsString('name="telegram[]" value="'.self::ADMIN2.'" aria-label="Por Telegram: Nº 107" checked', $html);

        // Nadie marcado por Telegram: por Telegram no se avisa a nadie; en la app, a todos.
        $this->ok(1, '/destinatarios-avisos/cambios', ['app' => [1, 2, self::ADMIN2]]);
        $this->assertSame([[1, 2, self::ADMIN2], []], $this->cambioAceptado(55));

        // Todos marcados otra vez = «todos» (así entra también quien llegue después).
        $this->ok(1, '/destinatarios-avisos/cambios', ['app' => [1, 2, self::ADMIN2], 'telegram' => [1, 2, self::ADMIN2]]);
        $this->app->forgetScopedInstances();
        $this->assertSame([], (array) (app(AppState::class)->rules()['destinatariosAvisos']['cambios'] ?? []));
        $this->assertSame([[1, 2, self::ADMIN2], [1, 2, self::ADMIN2]], $this->cambioAceptado(40));
    }

    public function test_02_si_no_queda_nadie_marcado_se_avisa_a_quien_puede(): void
    {
        // El AP de SOL solo lo aprueba su responsable (2). Si el administrador marca solo al 1, se avisa igual al 2.
        $this->ok(1, '/destinatarios-avisos/ap', ['app' => [1], 'telegram' => [1]]);
        [$f, $t] = $this->diaTrabajo(self::SOL, $this->dia(6));
        $this->ok(self::SOL, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Prueba de avisos']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 2)->where('hash', "/ap/{$ap->id}")->exists(), 'El responsable recibe el aviso aunque no esté marcado');
        $this->assertFalse(DB::table('app_notificaciones')->where('user_id', 1)->where('hash', "/ap/{$ap->id}")->exists(), 'El administrador no puede aprobarlo: no se le avisa');
        $this->assertContains('9002', $this->chats());
        $this->ok(self::SOL, "/ap/{$ap->id}/cancelar", ['motivo' => 'Fin de la prueba']);

        // Las demás pantallas también tienen la tarjeta; un apartado desconocido no existe.
        foreach (['/ap', '/vacaciones', '/bajas', '/compensacion', '/prolongacion', '/turnos-especificos'] as $url) {
            $this->como(1)->get($url)->assertOk()->assertSee('Quién recibe el aviso para aprobar');
        }
        $this->como(1)->post('/destinatarios-avisos/inventado', ['app' => [1]])->assertNotFound();
        $this->como(1)->get('/configuraciones')->assertOk();
    }
}
