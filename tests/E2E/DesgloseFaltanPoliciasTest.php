<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\TurnoExtraService;
use App\Support\CuadranteRepository;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * «Desglose», debajo de «Publicar turnos»: en qué turnos faltan policías y por qué, incluido lo que no es una ausencia
 * (policía tutor o un grupo más pequeño que el mínimo). Suma lo mismo que «policías faltan en turnos bajo mínimo».
 *
 * Grupo 1 = ids 2, 3, 4 (Nº 101, 102, 103) · grupo 2 = ids 5, 6, 7 (Nº 104, 105, 106).
 */
class DesgloseFaltanPoliciasTest extends E2ETestCase
{
    private static string $tutor = '';

    private static string $mezcla = '';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(90), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(90), 'fase' => 3]);
        // El 5 es policía tutor dos días de trabajo; en el segundo, además, el 6 está de vacaciones.
        $this->rolTutor(5);
        foreach ([20, 50] as $n => $desde) {
            [$f, $t] = $this->diaTrabajo(5, $this->dia($desde));
            DB::table('app_policia_tutor')->insert(['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'hora_inicio' => '08:00', 'hora_fin' => '15:00']);
            $n === 0 ? self::$tutor = "{$f}|{$t}" : self::$mezcla = "{$f}|{$t}";
        }
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 6, 'fecha' => explode('|', self::$mezcla)[0], 'modo' => 'vacaciones']);
    }

    /** @return array{0: array<string, array<string, mixed>>, 1: array<string, mixed>} desglose por «fecha|turno» y recuento */
    private function datos(): array
    {
        $this->app->forgetScopedInstances();
        $filas = app(TurnoExtraService::class)->turnosPorCubrir();

        return [collect(TurnoExtraService::desglose($filas))->keyBy(fn ($d) => $d['fecha'].'|'.$d['turno'])->all(), TurnoExtraService::cuadre($filas)];
    }

    public function test_01_dice_por_su_nombre_lo_que_antes_salia_como_otros(): void
    {
        [$desglose, $cuadre] = $this->datos();
        $this->assertSame([['quien' => 'Nº 104', 'motivo' => 'Policía tutor']], $desglose[self::$tutor]['faltanPor']);
        $this->assertEqualsCanonicalizing(['Vacaciones', 'Policía tutor'], array_column($desglose[self::$mezcla]['faltanPor'], 'motivo'));
        $this->assertSame(3, $cuadre['faltan']);
        $this->assertSame('Faltan por: policía tutor 2 · vacaciones 1', $cuadre['texto']);
        $this->puedeVer(1, '/inicio')->assertSee('Faltan por: policía tutor 2 · vacaciones 1')->assertDontSee('grupo corto');
    }

    public function test_02_la_ventana_la_ve_quien_gestiona_con_sus_motivos(): void
    {
        $html = $this->puedeVer(1, '/turnos-extra')->getContent();
        $this->assertStringContainsString('id="te-desglose-abrir"', $html);
        $ventana = (string) str($html)->after('id="te-desglose"')->before('app-modal-footer');
        $this->assertStringContainsString('Faltan 3 policías en 2 turnos', $ventana);
        // Por motivo y por mes: cada vista reparte los mismos 3 policías en bloques que se despliegan.
        foreach (['motivo' => ['Policía tutor' => 2, 'Vacaciones' => 1], 'mes' => null] as $vista => $esperado) {
            $html = (string) str($ventana)->after("data-desglose-vista=\"{$vista}\"")->before('data-desglose-vista=');
            preg_match_all('/te-desglose-bloque"[^>]*>\s*<summary><span>([^<]+)<\/span><span class="te-desglose-num">(\d+)</', $html, $bloques);
            $this->assertSame(3, array_sum($bloques[2]), "Bloques por {$vista}");
            if ($esperado) {
                $this->assertEquals($esperado, array_combine($bloques[1], array_map('intval', $bloques[2])));
            }
            preg_match_all('/te-desglose-sub"[^>]*>\s*<summary><span>[^<]+<\/span><span class="te-desglose-num">(\d+)</', $html, $subs);
            $this->assertSame(3, array_sum($subs[1]), "Subbloques por {$vista}");
            $this->assertSame(3, substr_count($html, '<li>'));
            $this->assertStringContainsString('Nº 104', $html);
        }
        foreach ([2, 5] as $quien) {
            $this->puedeVer($quien, '/turnos-extra')->assertDontSee('te-desglose', false);
        }
    }

    public function test_03_un_grupo_mas_pequeno_que_el_minimo_se_explica(): void
    {
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 4]]);
        [$desglose, $cuadre] = $this->datos();
        $this->assertSame(['Policía tutor', TurnoExtraService::GRUPO_PEQUENO], array_column($desglose[self::$tutor]['faltanPor'], 'motivo'));
        $this->assertSame($cuadre['faltan'], collect($desglose)->sum(fn ($d) => count($d['faltanPor'])), 'Los motivos suman lo que falta');
        $this->puedeVer(1, '/turnos-extra')->assertSee(TurnoExtraService::GRUPO_PEQUENO);
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 3]]);
    }

    public function test_04_lo_ya_convocado_sigue_en_el_desglose_y_cuenta_como_convocado(): void
    {
        [$f, $t] = explode('|', self::$tutor);
        $this->ok(1, '/turnos-extra/lote', ['turnos' => ["tur|{$f}|{$t}"], 'inscripcion_hasta' => $this->plazo()]);
        [$desglose, $cuadre] = $this->datos();
        $this->assertSame([1, 1], [$desglose[self::$tutor]['faltan'], $desglose[self::$tutor]['convocadas']]);
        $this->assertSame([3, 2, 1], [$cuadre['faltan'], $cuadre['porPublicar'], $cuadre['convocadas']]);
    }

    public function test_05_el_tutor_cuenta_en_el_turno_extra_que_tiene_asignado(): void
    {
        [$f, $t] = explode('|', self::$tutor);
        $celda = fn () => collect(app(CuadranteRepository::class)->vistaMensual((int) substr($f, 0, 4), (int) substr($f, 5, 2), date('Y-m-d'))['filas'])->firstWhere('policiaId', 5)['celdas'][(int) substr($f, 8, 2)];
        $this->assertSame('PT', $celda()['codigo']);
        // Se le da a él el turno que faltaba por cubrir (su turno de siempre, tapado por ser tutor, no contaba).
        DB::table(TurnoExtraService::TABLA)->where('fecha', $f)->where('turno', $t)->update(['policia_asignado_id' => 5, 'asignado_en' => now()]);
        [$desglose, $cuadre] = $this->datos();
        $this->assertArrayNotHasKey(self::$tutor, $desglose, 'Ya no falta nadie en ese turno');
        $this->assertSame(2, $cuadre['faltan']);
        $this->assertSame('PT+'.($t === 'dia' ? 'D' : 'T').'*', $celda()['codigo']);
        $this->assertStringContainsString('servicio extraordinario', $celda()['title']);
        $this->puedeVer(1, '/cuadrante?mes='.substr($f, 0, 7));
    }

    public function test_06_las_horas_de_tutor_siguen_las_reglas_de_jornada_al_coger_un_turno_extra(): void
    {
        $f = $this->diaLibreHolgado(5, $this->dia(60));
        $agente = Policia::find(5);
        $motivo = fn (string $turno, int $dias = 0) => app(TurnoExtraService::class)->validar(date('Y-m-d', strtotime("{$f} {$dias} days")), $turno, $agente)['motivo'] ?? null;
        $this->assertNull($motivo('dia'));
        $this->assertNull($motivo('noche'));
        DB::table('app_policia_tutor')->insert(['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'hora_inicio' => '08:00', 'hora_fin' => '15:00']);
        $tutor = 'Es policía tutor el '.Fechas::corta($f).' de 08:00 a 15:00: ';
        $this->assertSame("{$tutor}las horas se pisan", $motivo('dia'));
        $this->assertSame("{$tutor}las horas se pisan", $motivo('extra@14:00-20:00'));
        $this->assertSame("{$tutor}solo habría 3 h de descanso y hacen falta 11 h", $motivo('noche'));
        $this->assertSame("{$tutor}serían 18 h seguidas y el máximo son 16 h", $motivo('extra@15:00-02:00'));
        $this->assertNull($motivo('extra@15:00-20:00'), 'Uno detrás de otro, 12 h');
        $this->assertStringNotContainsString('tutor', (string) $motivo('dia', 1), 'Al día siguiente ya ha descansado');
    }
}
