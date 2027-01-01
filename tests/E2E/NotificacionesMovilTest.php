<?php

namespace Tests\E2E;

use App\Http\Controllers\NotificacionController;
use App\Models\Policia;
use App\Services\PushMovilService;
use App\Support\Avisos;
use App\Support\CifradoPush;
use App\Support\Reglas;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** Notificaciones al móvil: nadie recibe nada hasta que activa su móvil; desde entonces, todo menos lo que desmarque. */
class NotificacionesMovilTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const OTRO = 4;

    private const CHROME = 'Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 Chrome/140.0 Mobile Safari/537.36';

    private const URL = 'https://fcm.googleapis.com/fcm/send/movil-a';

    /** @var array{publica: string, privada: string} */
    private static array $claves;

    private static string $auth;

    protected function preparar(): void
    {
        self::$claves = CifradoPush::claves();
        self::$auth = CifradoPush::b64(random_bytes(16));
    }

    /** @return array<string, string> */
    private function datos(string $endpoint = self::URL): array
    {
        return ['endpoint' => $endpoint, 'p256dh' => self::$claves['publica'], 'auth' => self::$auth];
    }

    private function activar(int $id, string $endpoint = self::URL): void
    {
        $this->como($id)->withHeader('User-Agent', self::CHROME)->postJson('/notificaciones/movil', $this->datos($endpoint))->assertOk();
    }

    /** @param  list<string>  $movil */
    private function marcar(int $id, array $movil, bool $app = true): void
    {
        $todo = ['ap' => 1, 'cambios' => 1, 'turnos-extra' => 1];
        $this->ok($id, '/notificaciones/preferencias', ['app' => $app ? $todo : [], 'tg' => $todo, 'movil' => array_fill_keys($movil, 1)] + ($app ? ['app_enabled' => 1] : []));
    }

    /** Lo que se envía al móvil al ejecutar $fn y terminar la petición. @return list<Request> */
    private function enviados(callable $fn, int $estado = 201): array
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', $estado)]);
        $this->app->forgetScopedInstances();
        $fn(app(Avisos::class));
        $this->app->terminate();

        return Http::recorded()->map(fn ($par) => $par[0])->values()->all();
    }

    /** Descifra como lo haría el móvil. @return array<string, string> */
    private function leer(Request $r): array
    {
        $cuerpo = $r->body();
        $sal = substr($cuerpo, 0, 16);
        $suya = substr($cuerpo, 21, 65);
        $cifrado = substr($cuerpo, 86);
        $privada = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode(hex2bin('30770201010420').CifradoPush::deB64(self::$claves['privada'])
            .hex2bin('a00a06082a8648ce3d030107a144034200').CifradoPush::deB64(self::$claves['publica'])), 64, "\n")."-----END EC PRIVATE KEY-----\n");
        $comun = openssl_pkey_derive(CifradoPush::pemPublica($suya), $privada, 32);
        $base = hash_hkdf('sha256', $comun, 32, "WebPush: info\0".CifradoPush::deB64(self::$claves['publica']).$suya, CifradoPush::deB64(self::$auth));
        $texto = openssl_decrypt(substr($cifrado, 0, -16), 'aes-128-gcm', hash_hkdf('sha256', $base, 16, "Content-Encoding: aes128gcm\0", $sal), OPENSSL_RAW_DATA,
            hash_hkdf('sha256', $base, 12, "Content-Encoding: nonce\0", $sal), substr($cifrado, -16));
        $this->assertStringEndsWith("\x02", (string) $texto);

        return json_decode(rtrim((string) $texto, "\x02"), true);
    }

    protected function tearDown(): void
    {
        set_time_limit(0); // el botón de prueba pone un límite, y aquí todas las pruebas van en el mismo proceso
        parent::tearDown();
    }

    public function test_01_todo_marcado_de_entrada_y_llega_al_activar_el_movil(): void
    {
        $casilla = 'name="movil[ap]" value="1" class="js-pref-movil" aria-label="AP en el móvil" checked';
        $avisos = function (Avisos $a) {
            $a->campana(self::AGENTE, 'success', 'Tu AP ha sido aprobado.', '/ap/1', 'ap');
            $a->campana(self::AGENTE, 'info', 'Cambio de turno', '/cambios/1', 'cambios');
            $a->campana(self::AGENTE, 'info', 'Sin tipo', '/inicio', null);
        };
        $this->puedeVer(self::AGENTE, '/notificaciones')->assertSee('Avisos en el móvil')->assertSee('Activar en este móvil')->assertDontSee('Dispositivos activados')->assertSee($casilla, false);
        $this->puedeVer(self::AGENTE, '/perfil')->assertSee('Avisos en el móvil')->assertDontSee('Probar en 1 minuto');
        $this->assertSame([], $this->enviados($avisos), 'Sin activar el móvil no sale nada');

        // Basta con activarlo desde Mi perfil.
        $this->activar(self::AGENTE);
        $this->puedeVer(self::AGENTE, '/perfil')->assertSee('Chrome en Android')->assertSee('Probar en 1 minuto')->assertDontSee('No te llegará ningún aviso');
        $this->assertCount(3, $this->enviados($avisos));

        // Con todo desmarcado no llega nada, y se le dice.
        $this->marcar(self::AGENTE, []);
        $this->puedeVer(self::AGENTE, '/perfil')->assertSee('No te llegará ningún aviso');
        $this->puedeVer(self::AGENTE, '/notificaciones')->assertDontSee($casilla, false);
        $this->assertSame([], $this->enviados($avisos));

        // Quien guardó cuando empezaban sin marcar pasa a tenerlos todos; quien eligió alguno, no cambia.
        $this->marcar(self::OTRO, ['ap']);
        (require database_path('migrations/2026_12_24_210000_avisos_al_movil_todos_marcados.php'))->up();
        $this->app->forgetScopedInstances();
        $this->assertCount(3, $this->enviados($avisos));
        $this->assertCount(1, array_filter(array_intersect_key(app(Reglas::class)->prefsAvisos(self::OTRO)['movilByKey'], NotificacionController::tiposDe(Policia::find(self::OTRO)))));
    }

    public function test_01b_cada_uno_ve_arriba_solo_los_avisos_que_le_afectan(): void
    {
        $mandos = 'Lo tuyo y lo que piden los agentes';
        $agente = $this->puedeVer(self::OTRO, '/notificaciones')->assertSeeInOrder(['Avisos en el móvil', 'Qué avisos quiero recibir', 'Avisos recibidos'])
            ->assertSee('name="app[ap]"', false)->assertDontSee($mandos);
        foreach (['sugerencias', 'configuraciones', 'policias'] as $clave) {
            $agente->assertDontSee("name=\"app[{$clave}]\"", false);
        }
        // El administrador no recibe el buzón: le llega al subinspector.
        $this->puedeVer(1, '/notificaciones')->assertSee($mandos)->assertDontSee('name="app[sugerencias]"', false)->assertDontSee('name="app[configuraciones]"', false);

        // Lo que no ve no se guarda como desmarcado: si un día le toca, le llega.
        $this->marcar(self::OTRO, ['ap']);
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [self::OTRO]]]);
        $this->puedeVer(self::OTRO, '/notificaciones')->assertSeeInOrder(['name="app[sugerencias]"', 'checked', 'name="movil[sugerencias]"', 'checked'], false);
    }

    public function test_02_llega_solo_lo_marcado_cifrado_y_con_el_enlace_al_aviso(): void
    {
        $this->marcar(self::AGENTE, ['ap']);
        $this->puedeVer(self::AGENTE, '/notificaciones')->assertDontSee('No te llegará ningún aviso')->assertSee('name="movil[ap]" value="1" class="js-pref-movil" aria-label="AP en el móvil" checked', false);
        DB::table('app_solicitudes_ap')->insert(['id' => 1, 'solicitante_id' => self::AGENTE, 'fecha' => $this->dia(20), 'turno' => 'dia', 'motivo' => 'x', 'estado' => 'aprobada', 'anio' => (int) substr($this->dia(20), 0, 4), 'creado_en' => now()]);
        $envios = $this->enviados(function (Avisos $a) {
            $a->campana(self::AGENTE, 'success', 'Tu AP del 9 de enero ha sido aprobado.', '/ap/1', 'ap');
            $a->campana(self::AGENTE, 'info', 'Otra cosa', '/cambios/1', 'cambios');
            $a->campana(self::OTRO, 'info', 'No es para él', '/ap/2', 'ap');
        });
        $this->assertCount(1, $envios);
        $this->assertSame(self::URL, $envios[0]->url());
        $this->assertSame(['aes128gcm', '86400', 'high'], [$envios[0]->header('Content-Encoding')[0], $envios[0]->header('TTL')[0], $envios[0]->header('Urgency')[0]]);
        $this->assertStringEndsWith('k='.DB::table(PushMovilService::CLAVES)->value('publica'), $envios[0]->header('Authorization')[0]);
        $this->assertStringNotContainsString('enero', $envios[0]->body());

        $aviso = $this->leer($envios[0]);
        $this->assertSame(['AP', 'Tu AP del 9 de enero ha sido aprobado.'], [$aviso['titulo'], $aviso['texto']]);
        $id = DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', $aviso['texto'])->value('id');
        $this->assertSame("/notificaciones/{$id}/abrir?movil=1", $aviso['url']);
        $this->como(self::AGENTE)->get($aviso['url'])->assertRedirect(url('/ap/1'));
        $this->assertTrue((bool) DB::table('app_notificaciones')->where('id', $id)->value('read'));
        // Si ya lo había borrado de la campana, va a la lista.
        DB::table('app_notificaciones')->where('id', $id)->delete();
        $this->como(self::AGENTE)->get($aviso['url'])->assertRedirect(route('notificaciones'));

        // Con la campana apagada, al móvil le sigue llegando, con la pantalla de lo que cuenta.
        $this->marcar(self::AGENTE, ['ap'], app: false);
        $envios = $this->enviados(fn (Avisos $a) => $a->campana(self::AGENTE, 'info', 'Solo al móvil', '/ap/7', 'ap'));
        $this->assertSame('/ap/7', $this->leer($envios[0])['url']);
        $this->assertSame(0, DB::table('app_notificaciones')->where('message', 'Solo al móvil')->count());
        $this->marcar(self::AGENTE, ['ap']);
    }

    public function test_03_si_lo_guardado_se_deshace_no_sale_y_quien_esta_de_baja_no_recibe(): void
    {
        $aviso = fn (Avisos $a) => $a->campana(self::AGENTE, 'info', 'Aviso', '/ap/1', 'ap');
        $this->assertSame([], $this->enviados(function (Avisos $a) use ($aviso) {
            DB::beginTransaction();
            $aviso($a);
            DB::rollBack();
        }));
        $this->assertCount(1, $this->enviados(fn (Avisos $a) => DB::transaction(fn () => $aviso($a))));
        DB::table('policias')->where('id', self::AGENTE)->update(['activo' => false]);
        $this->assertSame([], $this->enviados($aviso));
        DB::table('policias')->where('id', self::AGENTE)->update(['activo' => true]);
    }

    public function test_04_un_turno_extra_publicado_llega_al_movil_en_la_misma_peticion(): void
    {
        $this->marcar(self::AGENTE, ['turnos-extra']);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(0), 'hasta' => $this->dia(40), 'fase' => 0, 'forzar' => 1]);
        $libre = $this->diaLibreHolgado(self::AGENTE, $this->dia(20));
        $envios = $this->enviados(fn () => $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $libre, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]));
        $push = array_values(array_filter($envios, fn (Request $r) => $r->url() === self::URL));
        $this->assertNotEmpty($push);
        $this->assertSame('Turnos extra', $this->leer($push[0])['titulo']);
    }

    public function test_05_solo_servidores_de_avisos_conocidos_y_datos_correctos(): void
    {
        foreach (['http://fcm.googleapis.com/x', 'https://ejemplo.com/x', 'https://fcm.googleapis.com.ejemplo.com/x', 'https://127.0.0.1/x', 'https://a@fcm.googleapis.com/x', 'https://fcm.googleapis.com:8080/x'] as $malo) {
            $this->como(self::OTRO)->postJson('/notificaciones/movil', $this->datos($malo))->assertStatus(422);
        }
        $this->como(self::OTRO)->postJson('/notificaciones/movil', ['auth' => 'corto'] + $this->datos())->assertStatus(422);
        $this->assertSame(0, DB::table(PushMovilService::MOVILES)->where('policia_id', self::OTRO)->count());
        foreach (['https://web.push.apple.com/a', 'https://updates.push.services.mozilla.com/wpush/v2/a', 'https://db5p.notify.windows.com/w/?token=a'] as $bueno) {
            $this->activar(self::OTRO, $bueno);
        }
        $this->assertSame(3, DB::table(PushMovilService::MOVILES)->where('policia_id', self::OTRO)->count());
    }

    public function test_06_cada_uno_quita_lo_suyo_y_el_movil_pasa_a_quien_lo_activa(): void
    {
        $id = DB::table(PushMovilService::MOVILES)->where('policia_id', self::AGENTE)->value('id');
        $this->como(self::OTRO)->post("/notificaciones/movil/{$id}/quitar")->assertNotFound();
        $this->activar(self::OTRO);
        $this->assertSame([self::OTRO], DB::table(PushMovilService::MOVILES)->where('huella', hash('sha256', self::URL))->pluck('policia_id')->map(fn ($p) => (int) $p)->all());
        $this->ok(self::OTRO, "/notificaciones/movil/{$id}/quitar");
        $this->assertFalse(DB::table(PushMovilService::MOVILES)->where('id', $id)->exists());
    }

    public function test_07_la_prueba_espera_menos_de_un_minuto_y_quita_los_moviles_caducados(): void
    {
        Sleep::fake();
        $this->como(self::AGENTE)->postJson('/notificaciones/movil/probar')->assertStatus(422)->assertJson(['message' => 'No tienes ningún dispositivo activado.']);
        Sleep::assertNeverSlept();
        $this->activar(self::AGENTE);
        $envios = $this->enviados(fn () => $this->como(self::AGENTE)->postJson('/notificaciones/movil/probar')->assertOk());
        $this->assertSame('Aviso de prueba', $this->leer($envios[0])['titulo']);
        Sleep::assertSequence([Sleep::for(50)->seconds()]);

        // Recién activado, el servidor de avisos puede no reconocerlo todavía: no se quita.
        $this->enviados(fn () => $this->como(self::AGENTE)->postJson('/notificaciones/movil/probar')->assertStatus(422), 410);
        $this->assertSame(1, DB::table(PushMovilService::MOVILES)->where('policia_id', self::AGENTE)->count());

        // Pasado un rato, si dice que ese móvil ya no existe, se quita.
        $this->travel(11)->minutes();
        $this->enviados(fn () => $this->como(self::AGENTE)->postJson('/notificaciones/movil/probar')->assertStatus(422)->assertJsonFragment(['message' => 'Ese dispositivo ya no aceptaba avisos y se ha quitado de la lista. Vuelve a activarlo.']), 410);
        $this->assertSame(0, DB::table(PushMovilService::MOVILES)->where('policia_id', self::AGENTE)->count());
    }

    public function test_08_actuando_como_otro_no_se_activa(): void
    {
        $this->como(1)->post('/policias/'.self::AGENTE.'/impersonar')->assertRedirect();
        $this->postJson('/notificaciones/movil', $this->datos())->assertStatus(422)->assertJson(['message' => 'Vuelve a tu cuenta para activar o probar los avisos en el móvil.']);
        $this->assertSame(0, DB::table(PushMovilService::MOVILES)->where('policia_id', self::AGENTE)->count());
    }

    public function test_09_si_cambia_la_clave_de_la_app_se_hacen_nuevas_y_se_vuelve_a_activar(): void
    {
        $antes = DB::table(PushMovilService::CLAVES)->value('publica');
        DB::table(PushMovilService::CLAVES)->update(['privada' => 'no se puede leer']);
        $this->puedeVer(self::OTRO, '/notificaciones')->assertDontSee('Dispositivos activados');
        $this->assertNotSame($antes, DB::table(PushMovilService::CLAVES)->value('publica'));
        $this->assertSame(0, DB::table(PushMovilService::MOVILES)->count());
    }
}
