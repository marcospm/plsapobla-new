<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Quién puede aprobar cada tipo de solicitud del agente 5 (que depende del agente 4):
 * solo el administrador y el responsable del cuadrante (Configuraciones), que también aprueban lo suyo. No la
 * aprueban él mismo, otro compañero, el supervisor ni la persona de la que depende.
 */
class QuienApruebaSolicitudesTest extends E2ETestCase
{
    private const ADMIN = 1;

    private const SUPERVISOR = 2;

    private const COMPANERO = 3;

    private const JEFE = 4;

    private const AGENTE = 5;

    private const RESPONSABLE_CUADRANTE = 6;

    protected function preparar(): void
    {
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::JEFE]);
        DB::table('policias')->where('id', self::RESPONSABLE_CUADRANTE)->update(['depende_de_id' => self::JEFE]);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE_CUADRANTE]]]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(300), 'fase' => 0]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(300), 'fase' => 3]);
    }

    /**
     * Crea la solicitud con $crear, comprueba que $noPueden no la aprueban y que $aprueba sí.
     *
     * @param  list<int>  $noPueden
     */
    private function soloApruebanQuienesToca(string $tabla, string $ruta, callable $crear, array $noPueden, int $aprueba): void
    {
        $crear();
        $s = $this->ultimo($tabla);
        $this->assertSame('pendiente_aprobacion', $s->estado, "{$tabla}: debía quedar pendiente");
        foreach ($noPueden as $quien) {
            $this->rechazado($quien, "/{$ruta}/{$s->id}/aprobar");
        }
        $this->assertSame('pendiente_aprobacion', DB::table($tabla)->where('id', $s->id)->value('estado'));
        $this->ok($aprueba, "/{$ruta}/{$s->id}/aprobar");
        $this->assertSame('aprobada', DB::table($tabla)->where('id', $s->id)->value('estado'), "{$tabla}: Nº {$aprueba} debía poder aprobar");
    }

    public function test_compensacion_la_aprueban_solo_el_responsable_del_cuadrante_y_el_admin(): void
    {
        $ajenos = [self::AGENTE, self::COMPANERO, self::SUPERVISOR, self::JEFE];
        foreach ([self::RESPONSABLE_CUADRANTE, self::ADMIN] as $n => $aprueba) {
            [$f, $t] = $this->diaCompensable(self::AGENTE, $this->dia(30 + 20 * $n));
            $this->soloApruebanQuienesToca('app_solicitudes_compensacion', 'compensacion',
                fn () => $this->ok(self::AGENTE, '/compensacion', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Horas acumuladas']), $ajenos, $aprueba);
        }
    }

    public function test_vacaciones_las_aprueban_solo_el_responsable_del_cuadrante_y_el_admin(): void
    {
        foreach ([self::RESPONSABLE_CUADRANTE, self::ADMIN] as $n => $aprueba) {
            $ini = $this->dia(120 + 30 * $n);
            $this->soloApruebanQuienesToca('app_solicitudes_vacaciones', 'vacaciones',
                fn () => $this->ok(self::AGENTE, '/vacaciones', ['fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +2 days"))]),
                [self::AGENTE, self::COMPANERO, self::SUPERVISOR, self::JEFE], $aprueba);
        }
    }

    public function test_bajas_las_aprueban_solo_el_responsable_del_cuadrante_y_el_admin(): void
    {
        foreach ([self::RESPONSABLE_CUADRANTE, self::ADMIN] as $n => $aprueba) {
            [$f] = $this->diaTrabajo(self::AGENTE, $this->dia(40 + 5 * $n));
            $this->soloApruebanQuienesToca('app_solicitudes_baja', 'bajas',
                fn () => $this->ok(self::AGENTE, '/bajas', ['fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe']), [self::AGENTE, self::COMPANERO, self::SUPERVISOR, self::JEFE], $aprueba);
        }
    }

    public function test_el_responsable_del_cuadrante_se_aprueba_lo_suyo(): void
    {
        $ini = $this->dia(250);
        $this->soloApruebanQuienesToca('app_solicitudes_vacaciones', 'vacaciones',
            fn () => $this->ok(self::RESPONSABLE_CUADRANTE, '/vacaciones', ['fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +6 days"))]),
            [self::COMPANERO, self::AGENTE, self::SUPERVISOR, self::JEFE], self::RESPONSABLE_CUADRANTE);

        [$f] = $this->diaTrabajo(self::RESPONSABLE_CUADRANTE, $this->dia(60));
        $this->soloApruebanQuienesToca('app_solicitudes_baja', 'bajas',
            fn () => $this->ok(self::RESPONSABLE_CUADRANTE, '/bajas', ['fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe']),
            [self::COMPANERO, self::AGENTE, self::SUPERVISOR, self::JEFE], self::RESPONSABLE_CUADRANTE);
    }

    public function test_un_agente_sin_cargo_no_ve_ni_resuelve_solicitudes_ajenas(): void
    {
        [$f, $t] = $this->diaCompensable(self::RESPONSABLE_CUADRANTE, $this->dia(100));
        $this->ok(self::RESPONSABLE_CUADRANTE, '/compensacion', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Horas']);
        $c = $this->ultimo('app_solicitudes_compensacion');
        $this->noPuedeVer(self::COMPANERO, "/compensacion/{$c->id}");
        $this->rechazado(self::COMPANERO, "/compensacion/{$c->id}/rechazar", ['motivo' => 'No']);
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_compensacion')->where('id', $c->id)->value('estado'));
        // La persona de la que depende la ve, pero «depende de» no da permiso para resolverla; otro supervisor ni la ve.
        $this->puedeVer(self::JEFE, "/compensacion/{$c->id}")->assertDontSee('Aprobar y aplicar');
        $this->noPuedeVer(self::SUPERVISOR, "/compensacion/{$c->id}");
        foreach ([self::JEFE, self::SUPERVISOR] as $quien) {
            $this->rechazado($quien, "/compensacion/{$c->id}/aprobar");
            $this->rechazado($quien, "/compensacion/{$c->id}/cancelar", ['motivo' => 'No']);
        }
        $this->puedeVer(self::ADMIN, "/compensacion/{$c->id}");
    }

    public function test_ningun_error_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
