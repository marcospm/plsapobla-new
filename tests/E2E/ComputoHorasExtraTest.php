<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** «Cómputo actual horas extra»: la cuenta «admin» no sale en la lista, y se abre en el primer año con cuadrante. */
class ComputoHorasExtraTest extends E2ETestCase
{
    public function test_la_cuenta_admin_no_sale_aunque_entre_con_otro_usuario(): void
    {
        // Como en producción: «admin» es su número de agente, no su usuario. El 102 es administrador, pero sí es un agente.
        DB::table('policias')->where('id', 1)->update(['username' => '999', 'numero_interno' => 'admin', 'nombre' => 'Admin', 'categoria' => 'Policía']);
        $this->ponerRoles(3, ['ROLE_ADMIN']);
        $anio = (int) substr(Fechas::hoy(), 0, 4);
        foreach ([$anio, $anio + 1] as $a) {
            $html = (string) $this->puedeVer(3, "/prioridad?anio={$a}")->assertSee('Cómputo actual horas extra')->assertSee('Prolongación que cuenta como extra')->getContent();
            $this->assertStringNotContainsString('/prioridad/1?', $html);
            $this->assertStringContainsString('/prioridad/3?', $html);
        }
        $this->puedeVer(1, '/prioridad')->assertSee('Como cuenta admin no entras');
        // Tampoco en las demás listas de agentes; en Policías sí, para poder editarla.
        $this->assertFalse(Policia::query()->sinCuentaAdmin()->whereKey(1)->exists());
        $this->assertSame(Policia::query()->count() - 1, Policia::query()->sinCuentaAdmin()->count());
        $this->assertStringNotContainsString('admin · Admin', (string) $this->puedeVer(3, '/reportes/balance-servicios')->getContent());
        foreach (['/cuadrantes/ajuste', '/prolongacion/asignar', '/reportes/permisos-ausencias-cambios'] as $url) {
            $this->assertDoesNotMatchRegularExpression('/<option value="1"[^>]*>[^<]*admin/i', (string) $this->puedeVer(3, $url)->getContent(), $url);
        }
        $this->puedeVer(3, '/policias')->assertSee('/policias/1', false);
        $this->assertStringNotContainsString(';admin;', $this->como(3)->get('/prioridad?formato=csv')->streamedContent());
    }

    public function test_se_abre_en_el_primer_anio_con_cuadrante(): void
    {
        $anio = (int) substr(Fechas::hoy(), 0, 4);
        $elegido = fn (string $url) => preg_match('/<option value="(\d+)" selected/', (string) $this->puedeVer(3, $url)->getContent(), $m) ? (int) $m[1] : null;
        $this->assertSame($anio, $elegido('/prioridad'));
        $this->anioSinCupo($anio);
        $this->assertSame($anio + 1, $elegido('/prioridad'));
        $this->assertSame($anio, $elegido("/prioridad?anio={$anio}"), 'Se puede consultar otro año');
    }

    public function test_cada_agente_abre_su_historico_desde_turnos_extra(): void
    {
        $this->puedeVer(4, '/turnos-extra')->assertSee('Mi histórico de turnos extra')->assertSee('href="'.route('prioridad.show', 4).'"', false);
        $this->puedeVer(4, '/prioridad/4')->assertSee('Registros (');

        $this->guardarReglas(['dashboard' => ['modulos' => ['prioridadExtra' => false]]]);
        $this->puedeVer(4, '/turnos-extra')->assertDontSee('Mi histórico de turnos extra');
    }
}
