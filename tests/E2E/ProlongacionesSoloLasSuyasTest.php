<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/** Prolongación: cada agente ve solo las suyas; su responsable, también las de sus agentes; el administrador y los responsables del cuadrante, las de todos. */
class ProlongacionesSoloLasSuyasTest extends E2ETestCase
{
    private const AGENTE = 4;

    private const OTRO = 5;

    private const RESPONSABLE_CUADRANTE = 3;

    /** Tiene a AGENTE a su cargo, sin gestionar el cuadrante. */
    private const RESPONSABLE = 6;

    private const URL = '/prolongacion';

    /** @var array<int, int> */
    private static array $ids = [];

    protected function preparar(): void
    {
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE_CUADRANTE]], 'prolongacion' => ['maxHorasPlazoSolicitud' => 2000]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-30), 'hasta' => $this->dia(30), 'fase' => 3]);
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::RESPONSABLE]);
        foreach ([self::AGENTE, self::OTRO] as $agente) {
            self::$ids[$agente] = (int) DB::table('app_solicitudes_prolongacion')->insertGetId(['solicitante_id' => $agente, 'creado_por_id' => $agente, 'fecha' => $this->dia(0), 'turno' => 'dia',
                'minutos' => 60, 'estado' => 'aprobada', 'cuenta_para_prioridad' => 1, 'motivo' => "Motivo de {$agente}", 'creado_en' => now()]);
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

    public function test_el_computo_no_enlaza_a_prolongaciones_que_no_puede_abrir(): void
    {
        $enlace = url(self::URL.'/'.self::$ids[self::OTRO]).'"';
        $detalle = '/prioridad/'.self::OTRO.'?anio='.substr($this->dia(0), 0, 4);
        $this->puedeVer(self::AGENTE, $detalle)->assertSee('Motivo de '.self::OTRO)->assertDontSee($enlace, false);
        $this->puedeVer(self::RESPONSABLE_CUADRANTE, $detalle)->assertSee($enlace, false);
    }

    public function test_el_aviso_a_los_companeros_de_grupo_lleva_a_su_lista(): void
    {
        DB::table('policias')->where('id', 7)->update(['grupo' => DB::table('policias')->where('id', self::OTRO)->value('grupo')]);
        [$fecha, $turno] = $this->diaTrabajo(self::OTRO, $this->dia(-20));
        $this->ok(self::OTRO, self::URL, ['fecha' => $fecha, 'turno' => $turno, ...$this->trasTurno($turno, 60), 'motivo' => 'Atestado']);
        $avisos = DB::table('app_notificaciones')->where('user_id', 7)->where('message', 'like', '%de grupo%')->pluck('hash')->all();
        $this->assertSame(['/prolongacion'], $avisos);
    }
}
