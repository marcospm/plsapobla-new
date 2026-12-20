<?php

namespace Tests\E2E;

use App\Http\Controllers\PerfilController;
use Illuminate\Support\Facades\DB;

/**
 * Fecha de antigüedad: el agente la pone una sola vez desde Mi perfil; después solo la cambia el admin o un
 * responsable del cuadrante, desde la ficha de prioridad del agente, y queda en la auditoría.
 */
class AntiguedadSoloUnaVezTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const OTRO_AGENTE = 4;

    private const RESPONSABLE = 2;

    protected function preparar(): void
    {
        DB::table('policias')->update(['fecha_antiguedad' => null]);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE]]]);
    }

    private function antiguedad(int $id): ?string
    {
        $f = DB::table('policias')->where('id', $id)->value('fecha_antiguedad');

        return $f ? substr((string) $f, 0, 10) : null;
    }

    public function test_el_agente_la_pone_una_vez_y_despues_solo_la_cambia_el_admin_o_el_responsable(): void
    {
        // Sin fecha: formulario para ponerla, avisando de que luego no la podrá cambiar.
        $this->puedeVer(self::AGENTE, '/perfil')->assertSee('Guardar antigüedad')->assertSee('una vez guardada solo la puede cambiar el administrador o un responsable del cuadrante');
        $this->assertStringContainsString('no puede ser futura', $this->rechazado(self::AGENTE, '/perfil/antiguedad', ['fecha_antiguedad' => date('Y-m-d', strtotime('+1 year'))]));
        $this->ok(self::AGENTE, '/perfil/antiguedad', ['fecha_antiguedad' => '2015-03-01']);
        $this->assertSame('2015-03-01', $this->antiguedad(self::AGENTE));

        // Ya guardada: se ve pero no se puede cambiar ni borrar.
        $perfil = $this->puedeVer(self::AGENTE, '/perfil')->getContent();
        $this->assertStringContainsString('id="perfil-antiguedad-bloqueada"', $perfil);
        $this->assertStringContainsString('value="01/03/2015" readonly', $perfil);
        $this->assertStringNotContainsString('Guardar antigüedad', $perfil);
        foreach (['2010-01-01', ''] as $intento) {
            $this->assertStringContainsString(PerfilController::ANTIGUEDAD_BLOQUEADA, $this->rechazado(self::AGENTE, '/perfil/antiguedad', ['fecha_antiguedad' => $intento]));
        }
        $this->assertSame('2015-03-01', $this->antiguedad(self::AGENTE));

        // Otro agente no la puede cambiar ni ve el formulario en la ficha de prioridad.
        $this->assertStringNotContainsString('id="cambiar-antiguedad"', $this->puedeVer(self::OTRO_AGENTE, '/prioridad/'.self::AGENTE)->getContent());
        $this->rechazado(self::OTRO_AGENTE, '/prioridad/'.self::AGENTE.'/antiguedad', ['fecha_antiguedad' => '2001-01-01']);
        $this->assertSame('2015-03-01', $this->antiguedad(self::AGENTE));

        // El responsable del cuadrante la corrige desde la ficha de prioridad; queda en la auditoría.
        $ficha = $this->puedeVer(self::RESPONSABLE, '/prioridad/'.self::AGENTE)->getContent();
        foreach (['id="cambiar-antiguedad"', 'Fecha de antigüedad', 'Cambiar antigüedad'] as $texto) {
            $this->assertStringContainsString($texto, $ficha, 'Lo que cita la guía de prioridad');
        }
        $this->ok(self::RESPONSABLE, '/prioridad/'.self::AGENTE.'/antiguedad', ['fecha_antiguedad' => '2014-09-01']);
        $this->assertSame('2014-09-01', $this->antiguedad(self::AGENTE));
        $auditoria = DB::table('app_auditoria')->where('accion', 'cambiar_antiguedad')->orderByDesc('id')->first();
        $this->assertSame([self::RESPONSABLE, self::AGENTE], [(int) $auditoria->actor_id, (int) $auditoria->objetivo_id]);
        $this->assertStringContainsString('01/03/2015 → 01/09/2014', $auditoria->resumen);

        // El admin también.
        $this->ok(1, '/prioridad/'.self::AGENTE.'/antiguedad', ['fecha_antiguedad' => '2014-10-01']);
        $this->assertSame('2014-10-01', $this->antiguedad(self::AGENTE));
        $this->puedeVer(self::AGENTE, '/perfil')->assertSee('value="01/10/2014" readonly', false);
    }
}
