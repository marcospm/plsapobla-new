<?php

namespace Tests\E2E;

use App\Http\Controllers\Auth\LoginController;
use App\Mail\CodigoEntrar;
use App\Models\Policia;
use App\Support\AppState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use RuntimeException;

/**
 * Al entrar desde un dispositivo nuevo se pide un código que llega por correo. A quien ya había entrado alguna vez no se
 * le pide hasta 30 días después de encenderlo en Configuraciones.
 */
class CodigoEntrarTest extends E2ETestCase
{
    private const AGENTE = 4;

    private const EMAIL = 'agente103@ejemplo.com';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('login-codigo-fallos|'.self::AGENTE);
        RateLimiter::clear('login-codigo-envios|'.self::AGENTE);
        DB::table('policias')->where('id', self::AGENTE)->update(['email' => self::EMAIL, 'ultimo_login' => null, 'password' => password_hash('desarrollo123', PASSWORD_BCRYPT)]);
        $this->encendidoHace(0);
        $this->salir();
    }

    private function encendidoHace(int $dias): void
    {
        $this->guardarReglas(['login' => ['segundoPaso' => true, 'codigoDesde' => time() - $dias * 86400]]);
    }

    private function salir(): void
    {
        $this->app->forgetScopedInstances();
        auth()->forgetGuards();
        $this->flushSession();
    }

    private function entrar(): TestResponse
    {
        return $this->post('/login', ['username' => '103', 'password' => 'desarrollo123']);
    }

    /** El código del último correo enviado. */
    private function codigo(): string
    {
        return Mail::sent(CodigoEntrar::class)->last()->codigo;
    }

    public function test_un_dispositivo_nuevo_pide_el_codigo_que_llega_por_correo(): void
    {
        $this->entrar()->assertRedirect(route('login'));
        $this->assertGuest();
        Mail::assertSent(CodigoEntrar::class, fn (CodigoEntrar $m) => $m->hasTo(self::EMAIL) && preg_match('/^\d{6}$/', $m->codigo) === 1);
        $this->assertStringNotContainsString($this->codigo(), json_encode(session()->all()));
        $this->get('/login')->assertSee('Por seguridad, te hemos enviado un código a')->assertSee('ag•••@ejemplo.com')->assertDontSee(self::EMAIL);

        $malo = $this->codigo() === '000000' ? '000001' : '000000';
        $this->post('/login/verificar', ['codigo' => $malo])->assertSessionHasErrors('codigo');
        $this->assertGuest();
        $this->post('/login/verificar', ['codigo' => $this->codigo()])->assertRedirect()->assertCookie('login_verificado_'.self::AGENTE);
        $this->assertAuthenticatedAs(Policia::find(self::AGENTE));
    }

    public function test_el_dispositivo_recordado_no_lo_pide_hasta_que_caduca(): void
    {
        $cookie = 'login_verificado_'.self::AGENTE;
        $this->encendidoHace(31);
        $this->withCookie($cookie, (string) (time() - 29 * 86400));
        $this->entrar();
        $this->assertAuthenticatedAs(Policia::find(self::AGENTE));
        Mail::assertNothingSent();

        // Caducada, o de la verificación antigua (guardaba una fecha futura).
        foreach ([time() - 30 * 86400, time() + 3600] as $valor) {
            $this->salir();
            $this->withCookie($cookie, (string) $valor);
            $this->entrar()->assertRedirect(route('login'));
            $this->assertGuest();
        }
        Mail::assertSent(CodigoEntrar::class, 2);
    }

    public function test_a_quien_ya_habia_entrado_no_se_le_pide_hasta_los_30_dias(): void
    {
        DB::table('policias')->where('id', self::AGENTE)->update(['ultimo_login' => now()->subDays(3)]);
        $this->encendidoHace(29);
        $this->entrar();
        $this->assertAuthenticatedAs(Policia::find(self::AGENTE));
        Mail::assertNothingSent();

        $this->salir();
        $this->encendidoHace(30);
        $this->entrar()->assertRedirect(route('login'));
        $this->assertGuest();
        Mail::assertSent(CodigoEntrar::class, 1);
    }

    public function test_los_dias_se_eligen_en_configuraciones(): void
    {
        DB::table('policias')->where('id', self::AGENTE)->update(['ultimo_login' => now()->subDays(3)]);
        $this->guardarReglas(['login' => ['diasCodigo' => 7]]);
        $this->encendidoHace(8);
        $this->salir();
        $this->withCookie('login_verificado_'.self::AGENTE, (string) (time() - 8 * 86400));
        $this->entrar()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get('/login')->assertSee('no se volverá a pedir en 7 días');

        $this->salir();
        $this->withCookie('login_verificado_'.self::AGENTE, (string) (time() - 6 * 86400));
        $this->entrar();
        $this->assertAuthenticatedAs(Policia::find(self::AGENTE));
        $this->guardarReglas(['login' => ['diasCodigo' => 30]]);
    }

    public function test_al_forzarlo_se_pide_a_todos_en_su_proximo_inicio_de_sesion(): void
    {
        DB::table('policias')->where('id', self::AGENTE)->update(['ultimo_login' => now()->subDays(3)]);
        DB::table('policias')->where('id', 1)->update(['email' => 'admin@ejemplo.com']);
        $this->encendidoHace(5);
        $this->rechazado(self::AGENTE, '/configuraciones/forzar-codigo');
        $this->puedeVer(1, '/configuraciones')->assertSee('Pedir el código a todos');
        $this->ok(1, '/configuraciones/forzar-codigo');

        // Ni el margen ni un dispositivo ya recordado lo evitan.
        $this->salir();
        $this->withCookie('login_verificado_'.self::AGENTE, (string) (time() - 3600));
        $this->entrar()->assertRedirect(route('login'));
        $this->assertGuest();

        // Al ponerlo, ese dispositivo vuelve a quedar recordado.
        $cookie = $this->post('/login/verificar', ['codigo' => $this->codigo()])->getCookie('login_verificado_'.self::AGENTE);
        $this->assertAuthenticatedAs(Policia::find(self::AGENTE));
        $this->salir();
        $this->withCookie('login_verificado_'.self::AGENTE, $cookie->getValue());
        $this->entrar();
        $this->assertAuthenticatedAs(Policia::find(self::AGENTE));

        $this->guardarReglas(['login' => ['segundoPaso' => false, 'codigoForzado' => 0]]);
        $this->assertStringContainsString('Enciende antes', $this->rechazado(1, '/configuraciones/forzar-codigo'));
    }

    public function test_se_puede_forzar_a_un_solo_agente(): void
    {
        DB::table('policias')->whereIn('id', [self::AGENTE, 5])->update(['ultimo_login' => now()->subDays(3)]);
        DB::table('policias')->where('id', 5)->update(['email' => 'agente104@ejemplo.com', 'password' => password_hash('desarrollo123', PASSWORD_BCRYPT)]);
        $this->encendidoHace(5);
        $ruta = '/configuraciones/forzar-codigo-agente';
        $this->rechazado(self::AGENTE, $ruta, ['agente' => self::AGENTE]);
        $this->puedeVer(1, '/configuraciones')->assertSee('Pedir el código a este agente');
        $this->assertStringContainsString('Elige el agente', $this->rechazado(1, $ruta, ['agente' => '']));
        $this->ok(1, $ruta, ['agente' => self::AGENTE]);

        // A él, aunque esté en el margen y con el dispositivo recordado; a los demás, no.
        $this->salir();
        $this->withCookie('login_verificado_'.self::AGENTE, (string) (time() - 3600));
        $this->entrar()->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post('/login/verificar', ['codigo' => $this->codigo()])->assertCookie('login_verificado_'.self::AGENTE);
        $this->assertAuthenticatedAs(Policia::find(self::AGENTE));
        $this->salir();
        $this->post('/login', ['username' => '104', 'password' => 'desarrollo123']);
        $this->assertAuthenticatedAs(Policia::find(5));
        Mail::assertSent(CodigoEntrar::class, 1);

        // Guardar Configuraciones no lo olvida, y sin email no se puede forzar.
        $this->ok(1, '/configuraciones', ['login_segundo_paso' => 1]);
        $this->assertArrayHasKey(self::AGENTE, $this->reglasLogin()['codigoForzadoAgentes']);
        DB::table('policias')->where('id', 5)->update(['email' => null]);
        $this->assertStringContainsString('no tiene email', $this->rechazado(1, $ruta, ['agente' => 5]));
        $this->guardarReglas(['login' => ['codigoForzadoAgentes' => [self::AGENTE => 0]]]);
    }

    public function test_el_codigo_caduca_y_el_anterior_no_vale_si_se_pide_otro(): void
    {
        $this->entrar();
        $primero = $this->codigo();
        do {
            RateLimiter::clear('login-codigo-envios|'.self::AGENTE);
            $this->post('/login/reenviar')->assertRedirect(route('login'))->assertSessionHas('status');
        } while ($this->codigo() === $primero);
        $this->post('/login/verificar', ['codigo' => $primero])->assertSessionHasErrors('codigo');

        $this->travel(11)->minutes();
        $this->withSession([LoginController::PENDIENTE => ['hasta' => time() - 1] + session(LoginController::PENDIENTE)]);
        $this->post('/login/verificar', ['codigo' => $this->codigo()])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_hay_un_tope_de_fallos_y_de_correos_por_agente(): void
    {
        $this->entrar();
        $malo = $this->codigo() === '000000' ? '000001' : '000000';
        for ($i = 0; $i < 10; $i++) {
            RateLimiter::hit('login-codigo-fallos|'.self::AGENTE, 3600);
        }
        $this->post('/login/verificar', ['codigo' => $malo])->assertSessionHasErrors(['codigo' => 'Demasiados códigos incorrectos. Espera una hora y vuelve a intentarlo.']);
        $this->post('/login/verificar', ['codigo' => $this->codigo()])->assertSessionHasErrors('codigo');
        $this->assertGuest();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login/reenviar');
        }
        Mail::assertSent(CodigoEntrar::class, 5);
    }

    public function test_a_quien_no_tiene_email_no_se_le_pide_hasta_que_lo_tenga(): void
    {
        // Ni acabado el margen ni forzándolo.
        $this->guardarReglas(['login' => ['segundoPaso' => true, 'codigoDesde' => time() - 40 * 86400, 'codigoForzado' => time() - 60]]);
        foreach ([null, '', '103@plsapobla.local'] as $sinEmail) {
            $this->salir();
            DB::table('policias')->where('id', self::AGENTE)->update(['email' => $sinEmail]);
            $this->entrar();
            $this->assertAuthenticatedAs(Policia::find(self::AGENTE));
        }
        Mail::assertNothingSent();

        $this->salir();
        DB::table('policias')->where('id', self::AGENTE)->update(['email' => self::EMAIL]);
        $this->entrar()->assertRedirect(route('login'));
        $this->assertGuest();
        Mail::assertSent(CodigoEntrar::class, 1);
        $this->guardarReglas(['login' => ['codigoForzado' => 0]]);
    }

    public function test_si_falla_el_correo_se_explica_y_no_se_entra(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('sin correo'));
        $this->entrar()->assertSessionHasErrors('username');
        $this->assertStringContainsString('No se ha podido enviar el código', session('errors')->first());
        $this->assertGuest();
    }

    public function test_el_correo_lleva_el_codigo(): void
    {
        $correo = new CodigoEntrar(Policia::find(self::AGENTE), '012345', 10);
        $correo->assertSeeInHtml('012345')->assertSeeInText('012345')->assertSeeInText('Caduca en 10 minutos');
    }

    public function test_al_encenderlo_empieza_el_margen(): void
    {
        $this->guardarReglas(['login' => ['segundoPaso' => false, 'codigoDesde' => 1]]);
        $antes = time();
        $this->ok(1, '/configuraciones', ['login_segundo_paso' => 1]);
        $desde = $this->reglasLogin()['codigoDesde'];
        $this->assertGreaterThanOrEqual($antes, $desde);

        // Guardar otra vez no alarga el margen.
        $this->guardarReglas(['login' => ['codigoDesde' => $desde - 86400]]);
        $this->ok(1, '/configuraciones', ['login_segundo_paso' => 1]);
        $this->assertSame($desde - 86400, $this->reglasLogin()['codigoDesde']);
        $this->puedeVer(1, '/configuraciones')->assertSee('A quienes ya habían entrado se les pedirá a partir del')->assertSee('id="login-sin-email"', false);
    }

    /** @return array<string, mixed> */
    private function reglasLogin(): array
    {
        $this->app->forgetInstance(AppState::class);

        return app(AppState::class)->rules()['login'];
    }
}
