<?php

namespace Tests\E2E;

use App\Http\Controllers\NotificacionController;
use App\Http\Middleware\Inactividad;
use App\Mail\CodigoEntrar;
use App\Support\Avisos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Al tocar un aviso en el móvil se llega a lo que cuenta, también si antes hay que entrar. */
class AvisoTrasEntrarTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const COOKIE = 'aviso_pendiente';

    /** @return array{0: string, 1: string} id del aviso y dirección que se abre al tocarlo */
    private function aviso(string $texto = 'Tu AP ha sido aprobado.', string $hash = '/ap/1'): array
    {
        DB::table('app_solicitudes_ap')->insertOrIgnore(['id' => 1, 'solicitante_id' => self::AGENTE, 'fecha' => $this->dia(20), 'turno' => 'dia', 'motivo' => 'x', 'estado' => 'aprobada', 'anio' => (int) substr($this->dia(20), 0, 4), 'creado_en' => now()]);
        app(Avisos::class)->campana(self::AGENTE, 'info', $texto, $hash, null);
        $id = (string) DB::table('app_notificaciones')->where('message', $texto)->value('id');

        return [$id, "/notificaciones/{$id}/abrir?movil=1"];
    }

    /** @return array{username: string, password: string} */
    private function datos(int $id): array
    {
        return ['username' => (string) DB::table('policias')->where('id', $id)->value('username'), 'password' => 'desarrollo123'];
    }

    public function test_01_con_la_sesion_abierta_va_directo_y_dice_que_aviso_era(): void
    {
        [, $url] = $this->aviso('Aviso con la sesión abierta.');
        $this->como(self::AGENTE)->get($url)->assertRedirect(url('/ap/1'));
        $this->get('/ap/1')->assertOk()->assertSee('Tu aviso:')->assertSee('Aviso con la sesión abierta.');
        $this->get('/ap/1')->assertOk()->assertDontSee('Tu aviso:');
    }

    public function test_02_sin_sesion_pide_entrar_y_despues_lo_abre(): void
    {
        [$id, $url] = $this->aviso('Aviso sin sesión.');
        $this->get($url)->assertRedirect('/login')->assertCookie(self::COOKIE, $id);
        $this->post('/login', $this->datos(self::AGENTE))->assertRedirect(url($url));
        $this->get($url)->assertRedirect(url('/ap/1'));
    }

    public function test_03_si_la_sesion_se_pierde_mientras_entra_tampoco_se_pierde_el_aviso(): void
    {
        [$id, $url] = $this->aviso('Aviso con la sesión perdida.');
        // Solo queda la cookie del aviso: la sesión es nueva.
        $this->withCookie(self::COOKIE, $id)->post('/login', $this->datos(self::AGENTE))->assertRedirect(url($url))->assertCookieExpired(self::COOKIE);
    }

    public function test_04_caducada_por_inactividad_tambien_vuelve_al_aviso(): void
    {
        [$id, $url] = $this->aviso('Aviso tras un día sin usar la app.');
        $this->como(self::AGENTE)->withSession([Inactividad::CLAVE => time() - 24 * 3600])->get($url)
            ->assertRedirect(route('login'))->assertSessionHas('url.intended', url($url))->assertCookie(self::COOKIE, $id);
        $this->assertGuest();
        $this->post('/login', $this->datos(self::AGENTE))->assertRedirect(url($url));
    }

    public function test_05_si_entra_otro_agente_no_ve_el_aviso(): void
    {
        [$id] = $this->aviso('Aviso de otro agente.');
        $destino = (string) $this->withCookie(self::COOKIE, $id)->post('/login', $this->datos(4))->assertRedirect()->headers->get('Location');
        $this->assertStringNotContainsString($id, $destino);
    }

    public function test_06_el_aviso_de_un_permiso_abre_ese_permiso_y_no_la_lista(): void
    {
        $this->assertSame(url('/permisos/12'), NotificacionController::url('/permisos/12'));
    }

    public function test_07_desde_la_campana_tambien_se_ve_el_texto_del_aviso(): void
    {
        [$id] = $this->aviso('Aviso tocado en la campana.');
        $this->como(self::AGENTE)->get("/notificaciones/{$id}/abrir")->assertRedirect(url('/ap/1'));
        $this->get('/ap/1')->assertOk()->assertSee('Tu aviso:')->assertSee('Aviso tocado en la campana.');
    }

    public function test_08_con_el_codigo_por_correo_tambien_llega_al_aviso(): void
    {
        Mail::fake();
        $email = DB::table('policias')->where('id', self::AGENTE)->value('email');
        DB::table('policias')->where('id', self::AGENTE)->update(['email' => 'agente102@ejemplo.com', 'ultimo_login' => null]);
        $this->guardarReglas(['login' => ['segundoPaso' => true, 'codigoDesde' => time()]]);
        $this->app->forgetScopedInstances();
        auth()->forgetGuards();
        $this->flushSession();
        [, $url] = $this->aviso('Aviso con código.');
        $this->get($url)->assertRedirect('/login');
        $this->post('/login', $this->datos(self::AGENTE))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post('/login/verificar', ['codigo' => Mail::sent(CodigoEntrar::class)->last()->codigo])->assertRedirect(url($url));
        $this->get($url)->assertRedirect(url('/ap/1'));
        $this->get('/ap/1')->assertOk()->assertSee('Aviso con código.');
        $this->guardarReglas(['login' => ['segundoPaso' => false]]);
        DB::table('policias')->where('id', self::AGENTE)->update(['email' => $email]);
    }

    public function test_09_los_avisos_con_mes_o_con_apartado_llevan_a_ese_sitio(): void
    {
        $this->assertSame(url('/cuadrante').'?mes=2027-03', NotificacionController::url('/cuadrante?mes=2027-03'));
        $this->assertSame(url('/turnos-extra').'#no-te-han-tocado', NotificacionController::url('/turnos-extra#no-te-han-tocado'));
        $this->puedeVer(1, '/cuadrante?mes=2027-03')->assertSee('Marzo');
    }
}
