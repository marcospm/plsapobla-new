<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\ApService;
use Illuminate\Support\Facades\DB;

/**
 * Año de los AP: al pedirlo (el agente o quien lo registra en su nombre) se indica de qué año son los días que
 * gasta, el de la fecha o el anterior (hay quien arrastra AP del año pasado). El cupo se cuenta por ese año, y el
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
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [5]]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 3]);
        self::$dia4 = $this->diaTrabajo(4, $this->dia(10));
        self::$anio = (int) substr(self::$dia4[0], 0, 4);
        // El 103 tiene 1 AP al año, y el del año anterior ya lo gastó con un AP que se hace este año.
        DB::table('policias')->where('id', 4)->update(['dias_ap_defecto' => 1]);
        self::$apPrevio = (int) DB::table('app_solicitudes_ap')->insertGetId(['solicitante_id' => 4, 'fecha' => $this->dia(60), 'turno' => 'dia',
            'anio' => self::$anio - 1, 'estado' => 'aprobada', 'creado_en' => now()]);
    }

    public function test_01_el_formulario_pide_el_ano_con_el_de_la_fecha_y_el_anterior(): void
    {
        $html = $this->puedeVer(4, '/ap/nueva?fecha='.self::$dia4[0])->assertSee('Año de los AP')->getContent();
        $y = self::$anio;
        $this->assertMatchesRegularExpression('/<option value="'.($y - 1).'"\s*>'.($y - 1).'[^<]*<\/option>\s*<option value="'.$y.'"\s*selected\s*>'.$y.'<\/option>/u', $html, 'Por defecto, el año de la fecha');

        $this->assertStringNotContainsString('Año de los AP', (string) $this->puedeVer(4, '/compensacion/nueva')->getContent(), 'Solo en los AP');
    }

    public function test_02_el_cupo_se_cuenta_por_el_ano_elegido(): void
    {
        [$f, $t] = self::$dia4;
        $y = self::$anio;
        $this->assertStringContainsString('No te quedan días de AP disponibles para '.($y - 1), $this->rechazado(4, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico de prueba', 'anio' => $y - 1]));
        $this->assertStringContainsString('El año de los AP tiene que ser', $this->rechazado(4, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico de prueba', 'anio' => $y + 1]));

        $this->ok(4, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico de prueba', 'anio' => $y]);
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

    public function test_03_sin_ano_cuenta_el_de_la_fecha(): void
    {
        [$f, $t] = $this->diaTrabajo(3, $this->dia(20));
        $this->ok(3, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Sin año indicado']);
        $this->assertSame((int) substr($f, 0, 4), (int) $this->ultimo('app_solicitudes_ap')->anio);
    }

    public function test_04_en_nombre_de_otro_tambien_se_elige_el_ano(): void
    {
        [$f, $t] = $this->diaTrabajo(6, $this->dia(12));
        $y = (int) substr($f, 0, 4);
        $this->ok(1, '/ap', ['policia_id' => 6, 'fecha' => $f, 'turno' => $t, 'motivo' => 'Registrado por el admin', 'anio' => $y - 1]);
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
    }
}
