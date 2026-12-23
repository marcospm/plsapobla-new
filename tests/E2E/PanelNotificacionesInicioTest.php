<?php

namespace Tests\E2E;

use App\Support\Avisos;
use Illuminate\Support\Facades\DB;

/**
 * Panel plegado de Inicio con las notificaciones sin leer: las mismas de la campana, para quien no la mira.
 */
class PanelNotificacionesInicioTest extends E2ETestCase
{
    private const AGENTE = 4;

    private function avisar(int $cuantas, int $quien = self::AGENTE): void
    {
        for ($i = 1; $i <= $cuantas; $i++) {
            app(Avisos::class)->campana($quien, 'info', "Aviso de prueba {$i}", '/ap', 'ap');
        }
    }

    private function sinLeer(int $quien = self::AGENTE): int
    {
        return DB::table('app_notificaciones')->where('user_id', $quien)->where('read', false)->count();
    }

    public function test_01_sale_plegado_solo_si_hay_sin_leer_y_se_marcan_de_una_en_una(): void
    {
        DB::table('app_notificaciones')->delete();
        $this->puedeVer(self::AGENTE, '/inicio')->assertDontSee('Ver mis notificaciones');
        $this->avisar(3);
        $this->puedeVer(self::AGENTE, '/inicio')->assertSee('Ver mis notificaciones (3)')->assertSee('Aviso de prueba 2')->assertSee('id="inicio-notificaciones" >', false);
        $this->puedeVer(5, '/inicio')->assertDontSee('Ver mis notificaciones');

        $id = DB::table('app_notificaciones')->where('message', 'Aviso de prueba 2')->value('id');
        $this->como(5)->post("/notificaciones/{$id}/leer")->assertNotFound();
        $this->assertSame(3, $this->sinLeer(), 'Nadie marca las de otro');
        $this->ok(self::AGENTE, "/notificaciones/{$id}/leer");
        $this->assertSame(2, $this->sinLeer());
        $this->withSession(['notificacionesAbiertas' => true])->puedeVer(self::AGENTE, '/inicio')->assertSee('Ver mis notificaciones (2)')->assertDontSee('Aviso de prueba 2')
            ->assertSee('id="inicio-notificaciones"  open', false)->assertSee('(2 sin leer)');
    }

    public function test_02_abrir_una_o_marcarlas_en_la_campana_las_quita_del_panel(): void
    {
        $id = DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('read', false)->value('id');
        $this->como(self::AGENTE)->get("/notificaciones/{$id}/abrir")->assertRedirect(url('/ap'));
        $this->puedeVer(self::AGENTE, '/inicio')->assertSee('Ver mis notificaciones (1)')->assertDontSee('Marcar todas como leídas');
        $this->como(self::AGENTE)->post('/notificaciones/leer-todas')->assertRedirect(route('notificaciones'));
        $this->puedeVer(self::AGENTE, '/inicio')->assertDontSee('Ver mis notificaciones');
    }

    public function test_03_con_muchas_ensena_las_ultimas_y_se_marcan_todas_sin_salir_de_inicio(): void
    {
        $this->avisar(8);
        $html = (string) $this->puedeVer(self::AGENTE, '/inicio')->assertSee('Ver mis notificaciones (8)')->assertSee('Ver las 8')->getContent();
        $this->assertSame(5, substr_count($html, 'class="inicio-aviso"'));
        $this->como(self::AGENTE)->post('/notificaciones/leer-todas', ['volver' => 'inicio'])->assertRedirect(route('dashboard'));
        $this->assertSame(0, $this->sinLeer());
        $this->puedeVer(self::AGENTE, '/inicio')->assertDontSee('Ver mis notificaciones');
    }
}
