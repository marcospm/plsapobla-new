<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\TurnoExtraService;
use App\Support\Prioridad;
use Illuminate\Support\Facades\DB;

/**
 * Al poner una baja desde el cuadrante general (o «Registrar baja») se pregunta si la cubre alguien por urgencia: si es que
 * sí, el turno se le asigna como turno extra y cuenta como cualquier otro.
 */
class BajaCubiertaPorUrgenciaTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const SUSTITUTO = 5;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    /**
     * Día en que trabaja el agente y el sustituto puede (o no) hacer su turno.
     *
     * @return array{0: string, 1: string}
     */
    private function turnoPara(bool $puede, int $desde = 5): array
    {
        for ($i = 0; $i < 60; $i++) {
            [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia($desde), $i);
            $val = app(TurnoExtraService::class)->validar($f, $t, Policia::find(self::SUSTITUTO));
            if ($val['ok'] === $puede && ($puede || $this->tiposDia(self::SUSTITUTO, $f) === ['libre'])) {
                return [$f, $t];
            }
        }
        $this->fail('Sin día adecuado');
    }

    /** @return array<string, mixed> */
    private function ajuste(string $f, array $mas = []): array
    {
        return $mas + ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'baja', 'motivo' => 'Gripe con fiebre'];
    }

    private function horas(int $pid, string $f): float
    {
        return Prioridad::stats((int) substr($f, 0, 4))[$pid]['extra'] ?? 0.0;
    }

    private function avisosPorCubrir(): int
    {
        return DB::table('app_notificaciones')->where('message', 'like', '%quedan menos de 2 policías%')->count();
    }

    public function test_si_se_cubre_el_turno_cuenta_como_turno_extra_del_sustituto(): void
    {
        [$f, $t] = $this->turnoPara(true);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [6]]]);
        $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}")->assertSee('¿Se va a cubrir por urgencia?')->assertSee("name=\"sustitutos[{$t}]\"", false);
        $antes = $this->horas(self::SUSTITUTO, $f);
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, ['cubrir' => '1', 'sustitutos' => [$t => self::SUSTITUTO]]));
        $this->assertStringContainsString('Turno cubierto por Nº 104', $this->ultimoAviso);

        $baja = $this->ultimo('app_solicitudes_baja');
        $v = $this->ultimo('app_vacantes');
        $this->assertSame(['aprobada', self::AGENTE], [$baja->estado, (int) $baja->solicitante_id]);
        $this->assertSame([$f, $t, self::SUSTITUTO, (int) $baja->id], [substr($v->fecha, 0, 10), $v->turno, (int) $v->policia_asignado_id, (int) $v->solicitud_baja_id]);
        $this->assertSame(["trabajo:{$t}"], $this->tiposDia(self::SUSTITUTO, $f));
        $this->assertSame($antes + 12, $this->horas(self::SUSTITUTO, $f));
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::SUSTITUTO)->where('message', 'like', 'Te han asignado por urgencia un turno extra%')->exists());
        $this->assertSame(0, $this->avisosPorCubrir());
        $this->assertTrue(collect(app(TurnoExtraService::class)->ausenciasPorCubrir())->contains(fn ($a) => $a['fecha'] === $f && $a['agente']->id === self::AGENTE && $a['asignada']));
        $this->puedeVer(1, "/turnos-extra/local-{$v->id}")->assertSee('104');
    }

    public function test_si_no_se_cubre_queda_solo_la_baja(): void
    {
        [$f] = $this->turnoPara(true);
        $n = DB::table('app_vacantes')->count();
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, ['cubrir' => '0', 'sustitutos' => ['dia' => self::SUSTITUTO]]));
        $this->assertSame('aprobada', $this->ultimo('app_solicitudes_baja')->estado);
        $this->assertSame($n, DB::table('app_vacantes')->count());
    }

    public function test_si_no_se_puede_asignar_tampoco_se_guarda_la_baja_salvo_que_se_fuerce(): void
    {
        // El sustituto entra de Día justo al acabar la Tarde del agente: no le quedaría descanso.
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 4, 'forzar' => 1]);
        [$f, $t] = $this->turnoPara(false);
        $n = [DB::table('app_solicitudes_baja')->count(), DB::table('app_vacantes')->count()];
        $this->assertStringContainsString('Elige quién', $this->rechazado(1, '/cuadrantes/ajuste', $this->ajuste($f, ['cubrir' => '1'])));
        $this->assertStringContainsString('otro agente', $this->rechazado(1, '/cuadrantes/ajuste', $this->ajuste($f, ['cubrir' => '1', 'sustitutos' => [$t => self::AGENTE]])));
        $datos = $this->ajuste($f, ['cubrir' => '1', 'sustitutos' => [$t => self::SUSTITUTO]]);
        $this->assertStringContainsString('Asignar igualmente', $this->rechazado(1, '/cuadrantes/ajuste', $datos));
        $this->assertSame($n, [DB::table('app_solicitudes_baja')->count(), DB::table('app_vacantes')->count()]);
        $this->assertContains("trabajo:{$t}", $this->tiposDia(self::AGENTE, $f));

        $this->ok(1, '/cuadrantes/ajuste', $datos + ['cubrir_forzar' => '1']);
        $this->assertContains("trabajo:{$t}", $this->tiposDia(self::SUSTITUTO, $f));
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'turno_extra_igualmente')->exists());

        // Día y Tarde el mismo día se avisa y se puede forzar; quien está ausente ese día, ni así.
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 1, 'forzar' => 1]);
        for ($i = 0, $junto = null; $i < 60 && $junto === null; $i++) {
            [$x, $tx] = $this->diaTrabajo(self::AGENTE, date('Y-m-d', strtotime("{$f} +4 days")), $i);
            $junto = $this->tiposDia(self::SUSTITUTO, $x) === ['trabajo:'.($tx === 'dia' ? 'noche' : 'dia')] ? $x : null;
        }
        $cubrir = $this->ajuste((string) $junto, ['cubrir' => '1', 'sustitutos' => [$tx => self::SUSTITUTO]]);
        $this->assertStringContainsString('24 h seguidas', $this->rechazado(1, '/cuadrantes/ajuste', $cubrir));
        $this->ok(1, '/cuadrantes/ajuste', $cubrir + ['cubrir_forzar' => '1']);
        $this->assertEqualsCanonicalizing(['trabajo:dia', 'trabajo:noche'], $this->tiposDia(self::SUSTITUTO, (string) $junto));
        for ($i = 0, $d = null; $i < 60 && $d === null; $i++) {
            [$x, $tx] = $this->diaTrabajo(self::AGENTE, date('Y-m-d', strtotime("{$f} +4 days")), $i);
            $d = str_starts_with($this->tiposDia(self::SUSTITUTO, $x)[0] ?? '', 'trabajo') ? $x : null;
        }
        $this->assertNotNull($d);
        $this->ok(1, '/bajas', ['policia_id' => self::SUSTITUTO, 'fecha_inicio' => $d, 'fecha_fin' => $d, 'motivo' => 'Gripe con fiebre']);
        $this->assertStringContainsString('baja', $this->rechazado(1, '/cuadrantes/ajuste', $this->ajuste($d, ['cubrir' => '1', 'cubrir_forzar' => '1', 'sustitutos' => [$tx => self::SUSTITUTO]])));
    }

    public function test_no_gasta_otra_plaza_ya_publicada_del_mismo_turno(): void
    {
        [$f, $t] = $this->turnoPara(true);
        $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => $t, 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $publicada = $this->ultimo('app_vacantes');
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, ['cubrir' => '1', 'sustitutos' => [$t => self::SUSTITUTO]]));
        $this->assertNull(DB::table('app_vacantes')->where('id', $publicada->id)->value('policia_asignado_id'));
        $this->assertSame(self::SUSTITUTO, (int) $this->ultimo('app_vacantes')->policia_asignado_id);
    }

    public function test_un_turno_extra_del_que_esta_de_baja_pasa_al_sustituto(): void
    {
        $te = app(TurnoExtraService::class);
        for ($i = 5, $f = null; $i < 90 && $f === null; $i++) {
            $d = $this->dia($i);
            $f = $te->validar($d, 'dia', Policia::find(self::AGENTE))['ok'] && $te->validar($d, 'dia', Policia::find(self::SUSTITUTO))['ok'] ? $d : null;
        }
        $this->assertNotNull($f);
        $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $v = $this->ultimo('app_vacantes');
        $te->asignar(Policia::find(1), (int) $v->id, self::AGENTE, true);
        $n = DB::table('app_vacantes')->count();
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, ['cubrir' => '1', 'sustitutos' => ['dia' => self::SUSTITUTO]]));
        $this->assertSame([$n, self::SUSTITUTO], [DB::table('app_vacantes')->count(), (int) DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id')]);
    }

    public function test_con_horario_a_medida_cuenta_las_horas_de_ese_horario(): void
    {
        [$f, $t] = $this->turnoPara(true);
        [$ini, $fin] = $t === 'dia' ? ['08:00', '12:00'] : ['19:00', '23:00'];
        $this->ok(1, '/cuadrantes/ajuste', ['modo' => $t, 'horario_medida' => '1', 'jornada_inicio' => $ini, 'jornada_fin' => $fin] + $this->ajuste($f));
        $antes = $this->horas(self::SUSTITUTO, $f);
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, ['cubrir' => '1', 'sustitutos' => ["{$t}@{$ini}-{$fin}" => self::SUSTITUTO]]));
        $this->assertSame($antes + 4, $this->horas(self::SUSTITUTO, $f));
    }

    public function test_desde_registrar_baja_cubre_el_primer_dia(): void
    {
        [$f, $t] = $this->turnoPara(true);
        $fin = date('Y-m-d', strtotime("{$f} +3 days"));
        $datos = ['policia_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $fin, 'motivo' => 'Gripe con fiebre', 'cubrir' => '1', 'sustituto' => self::SUSTITUTO];
        $this->rechazado(1, '/bajas', ['policia_id' => ''] + $datos);
        $this->rechazado(7, '/bajas', $datos);
        $this->ok(1, '/bajas', $datos);
        $this->assertStringContainsString('Turno cubierto por Nº 104', $this->ultimoAviso);
        $v = $this->ultimo('app_vacantes');
        $this->assertSame([$f, $t, self::SUSTITUTO], [substr($v->fecha, 0, 10), $v->turno, (int) $v->policia_asignado_id]);

        // Cancelar la baja no quita el turno extra a quien la cubría.
        $this->ok(1, '/bajas/'.$this->ultimo('app_solicitudes_baja')->id.'/cancelar', ['motivo' => 'Ya está bien']);
        $this->assertSame(self::SUSTITUTO, (int) DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'));
    }
}
