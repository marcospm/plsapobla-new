<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\ApService;
use Illuminate\Support\Facades\DB;

/**
 * Año de los AP: lo decide la app, lo pida el agente o quien lo registra en su nombre. Gasta primero los que quedan
 * del año anterior y, cuando se acaban, los del año de la fecha. El cupo se cuenta por ese año, y el
 * administrador o un responsable del cuadrante lo puede cambiar, también con el AP ya aprobado.
 */
class AnioApTest extends E2ETestCase
{
    /** @var array{0: string, 1: string} */
    private static array $dia4 = ['', ''];

    private static int $anio = 0;

    private static int $apPrevio = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // Los dos años con cupo: aquí no se prueba el año arrastrado (AnioSinCupoTest).
        $this->anioSinCupo((int) substr($this->dia(10), 0, 4) - 2);
    }

    protected function preparar(): void
    {
        $this->ponerRoles(2, ['ROLE_SUPERVISOR']);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [5]], 'ap' => ['minAgentesEnTurno' => 0]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 3]);
        self::$dia4 = $this->diaTrabajo(4, $this->dia(10));
        self::$anio = (int) substr(self::$dia4[0], 0, 4);
        // El 103 tiene 1 AP al año, y el del año anterior ya lo gastó con un AP que se hace este año.
        DB::table('policias')->where('id', 4)->update(['dias_ap_defecto' => 1]);
        self::$apPrevio = (int) DB::table('app_solicitudes_ap')->insertGetId(['solicitante_id' => 4, 'fecha' => $this->dia(60), 'turno' => 'dia',
            'anio' => self::$anio - 1, 'estado' => 'aprobada', 'creado_en' => now()]);
    }

    public function test_01_el_formulario_dice_el_ano_que_toca_sin_dejar_elegirlo(): void
    {
        $html = $this->puedeVer(4, '/ap/nueva?fecha='.self::$dia4[0])->assertSee('Año de los AP')->getContent();
        $y = self::$anio;
        $this->assertStringContainsString("<strong>{$y} (te queda 1)</strong>", $html, 'Del año anterior ya no le quedan');
        $this->assertStringNotContainsString('name="anio"', $html);
        [$f3] = $this->diaTrabajo(3, $this->dia(20));
        $this->puedeVer(3, "/ap/nueva?fecha={$f3}")->assertSee('<strong>'.((int) substr($f3, 0, 4) - 1).' (te quedan', false);

        $this->assertStringNotContainsString('Año de los AP', (string) $this->puedeVer(4, '/compensacion/nueva')->getContent(), 'Solo en los AP');
    }

    public function test_02_sin_dias_del_ano_anterior_gasta_del_ano_de_la_fecha(): void
    {
        [$f, $t] = self::$dia4;
        $y = self::$anio;
        $this->ok(4, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico de prueba', 'anio' => $y - 1]);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame($y, (int) $ap->anio);
        $this->assertSame(0, app(ApService::class)->diasRestantes(Policia::find(4), $y));
        $this->puedeVer(4, '/ap/'.$ap->id)->assertSee('Año de los AP:</strong> '.$y, false)->assertDontSee('Cambiar año');

        // El año sale en su lista y, a quien aprueba, en los pendientes.
        $this->puedeVer(4, '/ap')->assertSee('<td data-label="Año de los AP">'.$y.'</td>', false)->assertSee('<td data-label="Año de los AP">'.($y - 1).'</td>', false);
        $this->puedeVer(1, '/ap')->assertSee('· AP de '.$y);

        // Se aprueba: el cupo del año elegido aún da para él.
        $this->ok(1, "/ap/{$ap->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_ap')->where('id', $ap->id)->value('estado'));
    }

    public function test_03_el_agente_gasta_primero_los_del_ano_anterior_aunque_pida_otro(): void
    {
        [$f, $t] = $this->diaTrabajo(3, $this->dia(20));
        $this->ok(3, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Pide el año nuevo', 'anio' => (int) substr($f, 0, 4)]);
        $this->assertSame((int) substr($f, 0, 4) - 1, (int) $this->ultimo('app_solicitudes_ap')->anio);
    }

    public function test_04_en_nombre_de_otro_tambien_van_primero_los_del_ano_anterior(): void
    {
        [$f, $t] = $this->diaTrabajo(6, $this->dia(12));
        $y = (int) substr($f, 0, 4);
        $this->ok(1, '/ap', ['policia_id' => 6, 'fecha' => $f, 'turno' => $t, 'motivo' => 'Registrado por el admin', 'anio' => $y]);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame([6, $y - 1, 'aprobada'], [(int) $ap->solicitante_id, (int) $ap->anio, $ap->estado]);
    }

    public function test_05_gestion_cambia_el_ano_de_un_ap_aprobado_y_queda_en_la_auditoria(): void
    {
        $y = self::$anio;
        $ap = (int) DB::table('app_solicitudes_ap')->where('solicitante_id', 4)->where('anio', $y)->value('id');
        $this->puedeVer(1, "/ap/{$ap}")->assertSee('Cambiar año');

        foreach ([4, 2, 7] as $sinPermiso) {
            $this->rechazado($sinPermiso, "/ap/{$ap}/anio", ['anio' => $y - 1]);
        }
        $this->assertSame($y, (int) DB::table('app_solicitudes_ap')->where('id', $ap)->value('anio'));
        // El del año anterior ya lo tiene gastado: no cabe, y se dice cómo arreglarlo.
        $this->assertStringContainsString('no le quedan días de AP disponibles para '.($y - 1), $this->rechazado(5, "/ap/{$ap}/anio", ['anio' => $y - 1]));
        DB::table('policias')->where('id', 4)->update(['dias_ap_defecto' => 2]);
        $this->ok(5, "/ap/{$ap}/anio", ['anio' => $y - 1]);
        $this->assertSame($y - 1, (int) DB::table('app_solicitudes_ap')->where('id', $ap)->value('anio'));
        $this->assertSame('aprobada', DB::table('app_solicitudes_ap')->where('id', $ap)->value('estado'), 'Sigue aprobado: el cuadrante no cambia');
        $this->assertSame(2, app(ApService::class)->diasRestantes(Policia::find(4), $y), 'Ya no gasta días de este año');
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'cambiar_anio_ap')->where('resumen', 'like', "%año {$y} → ".($y - 1).'%')->exists());

        $this->assertStringContainsString('El año de los AP tiene que ser', $this->rechazado(1, "/ap/{$ap}/anio", ['anio' => $y - 2]));

        // Mientras pueda gastar los del anterior, no se pasa al año nuevo.
        $this->assertStringContainsString('que van antes que los de '.$y, $this->rechazado(1, "/ap/{$ap}/anio", ['anio' => $y]));
        $this->puedeVer(1, "/ap/{$ap}")->assertDontSee('Cambiar año');
    }

    public function test_06_lo_ya_pedido_o_concedido_conserva_su_ano(): void
    {
        [$f, $t] = $this->diaTrabajo(3, $this->dia(24));
        [$f2, $t2] = $this->diaTrabajo(3, $this->dia(24), 1);
        $y = (int) substr($f, 0, 4);
        $fila = ['solicitante_id' => 3, 'motivo' => 'De antes del cambio', 'anio' => $y, 'creado_en' => now()];
        $pendiente = (int) DB::table('app_solicitudes_ap')->insertGetId(['fecha' => $f, 'turno' => $t, 'estado' => 'pendiente_aprobacion'] + $fila);
        $aprobado = (int) DB::table('app_solicitudes_ap')->insertGetId(['fecha' => $this->dia(90), 'turno' => 'dia', 'estado' => 'aprobada'] + $fila);
        $this->assertGreaterThan(0, app(ApService::class)->diasRestantes(Policia::find(3), $y - 1), 'Aún le quedan del año anterior');

        $this->ok(3, "/ap/{$pendiente}/editar", ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Cambio de día']);
        $this->ok(1, "/ap/{$pendiente}/aprobar");
        $this->assertSame([$y, $y], DB::table('app_solicitudes_ap')->whereIn('id', [$pendiente, $aprobado])->pluck('anio')->map(fn ($a) => (int) $a)->all());
    }

    public function test_07_el_cuadro_de_dias_por_ano_solo_mira_el_ano_anterior_al_de_la_fecha(): void
    {
        [$f] = $this->diaTrabajo(3, $this->dia(20));
        $y = (int) substr($f, 0, 4);
        $saldos = array_column((array) $this->como(3)->getJson("/ap/turnos?fecha={$f}")->json('saldos'), null, 'anio');
        $this->assertArrayNotHasKey($y - 2, $saldos);
        $this->assertSame([true, false], [$saldos[$y - 1]['toca'], $saldos[$y]['toca']]);
        $this->assertStringContainsString('Se gastan cuando se acaben los de '.($y - 1).'.', $saldos[$y]['texto']);
        $this->puedeVer(3, "/ap/nueva?fecha={$f}")->assertSee('Se gasta de este año')->assertDontSee('se acaben los de '.($y - 2));
        $this->assertSame([], (array) $this->como(3)->getJson("/compensacion/turnos?fecha={$f}")->json('saldos'), 'Solo AP y vacaciones');
    }
}
