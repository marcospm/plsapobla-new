<?php

namespace Tests\E2E;

use App\Models\Policia;
use Illuminate\Support\Facades\DB;

/**
 * Rol «Jefe de policía»: quien no tiene cuadrante propio toca un día en «Mi cuadrante» y ve quién trabaja. No da
 * ningún otro permiso; si tiene cuadrante, lo ve como los demás.
 */
class JefePoliciaTest extends E2ETestCase
{
    private const JEFE = 8;

    protected function preparar(): void
    {
        $base = (array) DB::table('policias')->find(7);
        DB::table('policias')->insert(['id' => self::JEFE, 'username' => '23', 'numero_interno' => '23', 'nombre' => 'Subinspector', 'categoria' => 'Subinspector', 'grupo' => null, 'depende_de_id' => null] + $base);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-40), 'hasta' => $this->dia(90), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-40), 'hasta' => $this->dia(90), 'fase' => 3]);
    }

    public function test_01_se_asigna_en_la_ficha_y_se_conserva_con_otros_roles(): void
    {
        $this->puedeVer(1, '/policias/'.self::JEFE)->assertSee('value="ROLE_JEFE_POLICIA"', false)->assertSee('Jefe de policía');
        $ficha = ['nombre' => 'Subinspector', 'username' => '23', 'numero_interno' => '23', 'categoria' => 'Subinspector', 'activo' => 1];
        $this->ok(1, '/policias/'.self::JEFE, $ficha + ['roles' => ['ROLE_POLICIA', 'ROLE_SUPERVISOR', 'ROLE_JEFE_POLICIA']]);
        $jefe = Policia::find(self::JEFE);
        $this->assertTrue($jefe->esJefePolicia() && $jefe->isSupervisor());
        $this->ok(1, '/policias/'.self::JEFE, $ficha + ['roles' => ['ROLE_POLICIA', 'ROLE_JEFE_POLICIA']]);
        $jefe = Policia::find(self::JEFE);
        $this->assertTrue($jefe->esJefePolicia());
        $this->assertFalse($jefe->isSupervisor() || $jefe->isAdmin() || $jefe->gestionaCuadrante());
        $this->puedeVer(1, '/policias')->assertSee('data-jefe="1"', false);
        $this->puedeVer(self::JEFE, '/perfil')->assertSee('Jefe de policía');
    }

    public function test_02_sin_cuadrante_propio_ve_quien_trabaja_cada_dia(): void
    {
        $this->ponerRoles(self::JEFE, ['ROLE_JEFE_POLICIA']);
        [$f, $t] = $this->diaTrabajo(3, $this->dia(5));
        $r = $this->puedeVer(self::JEFE, '/cuadrante?mine=1&mes='.substr($f, 0, 7));
        $r->assertSee('id="mi-solo-consulta"', false)->assertSee('para ver quién trabaja')->assertSee('Quién trabaja ese día')->assertDontSee('No tienes días asignados en este mes.');
        $trabajan = json_encode($r->viewData('trabajanPorDia')[(int) substr($f, 8, 2)][$t]);
        $this->assertStringContainsString('102', $trabajan, 'El 102 trabaja ese día y sale en la lista');
        $this->assertStringContainsString('data-fecha="'.$f.'"', $r->getContent(), 'El día se puede tocar');
    }

    public function test_03_el_rol_no_da_ningun_otro_permiso(): void
    {
        $this->ponerRoles(self::JEFE, ['ROLE_JEFE_POLICIA']);
        foreach (['/cuadrantes', '/policias', '/configuraciones', '/auditoria', '/reportes/permisos-ausencias-cambios', '/turnos-especificos/asignar', '/prolongacion/asignar'] as $url) {
            $this->noPuedeVer(self::JEFE, $url);
        }
        [$f, $t] = $this->diaTrabajo(4, $this->dia(10));
        $this->ok(4, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto propio']);
        $id = $this->ultimo('app_solicitudes_ap')->id;
        $this->noPuedeVer(self::JEFE, "/ap/{$id}");
        $this->rechazado(self::JEFE, "/ap/{$id}/aprobar");
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_ap')->where('id', $id)->value('estado'));
    }

    public function test_04_con_cuadrante_propio_o_sin_el_rol_nada_cambia(): void
    {
        $this->ponerRoles(3, ['ROLE_JEFE_POLICIA']);
        $this->puedeVer(3, '/cuadrante?mine=1')->assertDontSee('id="mi-solo-consulta"', false);
        $this->ponerRoles(self::JEFE, []);
        $this->puedeVer(self::JEFE, '/cuadrante?mine=1')->assertDontSee('id="mi-solo-consulta"', false)->assertSee('No tienes días asignados en este mes.');
    }
}
