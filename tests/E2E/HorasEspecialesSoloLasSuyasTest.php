<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/** Horas de servicios especiales: cada agente ve solo las suyas; su responsable, además, las de sus agentes; el administrador y los responsables del cuadrante, las de todos. */
class HorasEspecialesSoloLasSuyasTest extends E2ETestCase
{
    private const AGENTE = 4;

    private const OTRO = 5;

    private const RESPONSABLE_CUADRANTE = 3;

    private const ASIGNADOR = 6;

    private const RESPONSABLE = 2;

    private const URL = '/turnos-especificos';

    /** @var array<int, int> */
    private static array $ids = [];

    protected function preparar(): void
    {
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE_CUADRANTE]], 'turnoEspecifico' => ['asignadoresIds' => [self::ASIGNADOR]]]);
        DB::table('policias')->update(['depende_de_id' => null]);
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::RESPONSABLE]);
        $this->ok(1, '/especialidades', ['codigo' => 'SUYAS', 'nombre' => 'Suyas']);
        $especialidad = (int) $this->ultimo('app_especialidades')->id;
        foreach ([self::AGENTE => self::AGENTE, self::OTRO => self::ASIGNADOR] as $agente => $creador) {
            self::$ids[$agente] = (int) DB::table('app_solicitudes_turno_especifico')->insertGetId(['solicitante_id' => $agente, 'creado_por_id' => $creador, 'especialidad_id' => $especialidad,
                'fecha' => $this->dia(0), 'minutos' => 60, 'estado' => 'aprobada', 'motivo' => "Motivo de {$agente}", 'creado_en' => now()]);
        }
    }

    /** @param list<int> $salen */
    private function lista(int $quien, string $query, array $salen): string
    {
        $r = $this->puedeVer($quien, self::URL.$query);
        foreach (self::$ids as $agente => $id) {
            in_array($agente, $salen, true) ? $r->assertSee(url(self::URL."/{$id}").'"', false) : $r->assertDontSee(url(self::URL."/{$id}").'"', false);
        }

        return (string) $r->getContent();
    }

    public function test_el_agente_ve_solo_las_suyas(): void
    {
        foreach (['', '?agente=all', '?agente='.self::OTRO, '?texto=Motivo'] as $query) {
            $this->assertStringNotContainsString('id="flt-agente"', $this->lista(self::AGENTE, $query, [self::AGENTE]));
        }
        $this->puedeVer(self::AGENTE, self::URL.'/'.self::$ids[self::AGENTE]);
        $this->noPuedeVer(self::AGENTE, self::URL.'/'.self::$ids[self::OTRO]);
    }

    public function test_administrador_y_responsable_del_cuadrante_ven_todas(): void
    {
        foreach ([1, self::RESPONSABLE_CUADRANTE] as $quien) {
            $this->assertStringContainsString('id="flt-agente"', $this->lista($quien, '?ver=otros', [self::AGENTE, self::OTRO]));
            $this->lista($quien, '?agente=all', [self::AGENTE, self::OTRO]);
            $this->lista($quien, '?agente='.self::OTRO, [self::OTRO]);
            $this->puedeVer($quien, self::URL.'/'.self::$ids[self::OTRO]);
        }
    }

    public function test_quien_tiene_agentes_a_su_cargo_ve_tambien_las_de_ellos(): void
    {
        $this->assertStringContainsString('De mis agentes', $this->lista(self::RESPONSABLE, '', []));
        $this->lista(self::RESPONSABLE, '?ver=otros', [self::AGENTE]);
        $this->puedeVer(self::RESPONSABLE, self::URL.'/'.self::$ids[self::AGENTE]);
        $this->noPuedeVer(self::RESPONSABLE, self::URL.'/'.self::$ids[self::OTRO]);
    }

    public function test_quien_las_asigna_ve_las_que_ha_registrado(): void
    {
        $this->assertStringContainsString('De otros agentes', $this->lista(self::ASIGNADOR, '', []));
        $this->lista(self::ASIGNADOR, '?ver=otros', [self::OTRO]);
        $this->puedeVer(self::ASIGNADOR, self::URL.'/'.self::$ids[self::OTRO]);
        $this->noPuedeVer(self::ASIGNADOR, self::URL.'/'.self::$ids[self::AGENTE]);
    }

    public function test_el_computo_no_enlaza_a_horas_que_no_puede_abrir(): void
    {
        $enlace = url(self::URL.'/'.self::$ids[self::OTRO]).'"';
        $detalle = '/prioridad/'.self::OTRO.'?anio='.substr($this->dia(0), 0, 4);
        $this->puedeVer(self::AGENTE, $detalle)->assertSee('Motivo de '.self::OTRO)->assertDontSee($enlace, false);
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, $detalle)->assertSee($enlace, false);
    }
}
