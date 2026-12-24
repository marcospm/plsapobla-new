<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\ApService;
use App\Services\VacacionesService;
use Illuminate\Support\Facades\DB;

/**
 * Días de AP y vacaciones de un año sin cupo en la app (como 2026, que no está informatizado): no se comprueba cuántas
 * vacaciones quedan y se dice cuántas lleva cada uno; los AP pendientes están en la ficha de cada policía, con su fecha
 * límite. Del año siguiente en adelante, el cupo se comprueba como siempre.
 */
class AnioSinCupoTest extends E2ETestCase
{
    private const AGENTE = 4;

    private const RESPONSABLE = 5;

    private int $anio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->anio = (int) substr($this->dia(40), 0, 4);
        $this->anioSinCupo($this->anio - 1);
    }

    protected function preparar(): void
    {
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE]], 'ap' => ['minAgentesEnTurno' => 0]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 3]);
        // Sin ningún día de cupo: lo que se comprueba falla y lo que no, entra.
        DB::table('policias')->where('id', self::AGENTE)->update(['dias_ap_defecto' => 0, 'bloques_anuales_defecto' => null, 'dias_por_bloque' => null]);
        DB::table('app_cuotas')->updateOrInsert(['policia_id' => self::AGENTE, 'anio' => (int) substr($this->dia(40), 0, 4)], ['id' => 9001, 'dias_ap' => 0, 'dias_vacaciones' => 0]);
    }

    /** @return array{0: string, 1: string} día de trabajo del agente dentro del año con cupo y a menos de 30 días */
    private function diaAp(int $saltar = 0): array
    {
        return $this->diaTrabajo(self::AGENTE, max($this->dia(3), "{$this->anio}-01-01"), $saltar);
    }

    private function diaVacaciones(int $desde): string
    {
        return $this->diaTrabajo(self::AGENTE, $this->dia($desde))[0];
    }

    private function arrastrados(array $d, int $quien = self::RESPONSABLE): void
    {
        $this->ok($quien, '/policias/'.self::AGENTE.'/ap-pendientes', $d + ['ap_arrastrados_hasta' => $this->dia(60)]);
    }

    private function quedan(): int
    {
        return app(ApService::class)->diasRestantes(Policia::find(self::AGENTE), $this->anio - 1);
    }

    public function test_01_el_agente_pide_los_ap_pendientes_del_ano_anterior_que_tiene_en_su_ficha_y_dentro_del_plazo(): void
    {
        [$f, $t] = $this->diaAp();
        $sin = $this->anio - 1;
        $ap = ['fecha' => $f, 'turno' => $t, 'motivo' => 'Médico de prueba', 'anio' => $sin];
        $this->assertStringContainsString("No te quedan días de AP disponibles para {$this->anio}", $this->rechazado(self::AGENTE, '/ap', $ap));

        // Los pone el responsable del cuadrante; el agente, no.
        $this->noPuedeVer(self::AGENTE, '/policias/'.self::AGENTE.'/ap-pendientes');
        $this->rechazado(self::AGENTE, '/policias/'.self::AGENTE.'/ap-pendientes', ['ap_arrastrados' => 9, 'ap_arrastrados_hasta' => $this->dia(60)]);
        $this->puedeVer(self::RESPONSABLE, '/policias/'.self::AGENTE.'/ap-pendientes')->assertSee("AP pendientes de {$sin}")->assertSee('value="'.$this->dia(60).'"', false);
        $this->rechazado(self::RESPONSABLE, '/policias/'.self::AGENTE.'/ap-pendientes', ['ap_arrastrados' => 4, 'ap_arrastrados_hasta' => '']);
        $this->arrastrados(['ap_arrastrados' => 4, 'ap_arrastrados_antes' => 0]);
        $this->assertSame(4, $this->quedan());
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'ap_pendientes')->where('objetivo_id', self::AGENTE)->exists());

        $this->puedeVer(self::AGENTE, '/ap')->assertSee("e {$sin}: <strong>4</strong> (hasta el", false);
        $this->assertStringContainsString("{$sin} (te quedan 4)", (string) $this->como(self::AGENTE)->getJson("/ap/turnos?fecha={$f}")->json('anios.0.texto'));
        // En el formulario se ven los dos años, aunque el nuevo todavía no se pueda gastar.
        $saldos = fn (int $quien, string $url) => array_column((array) $this->como($quien)->getJson($url)->json('saldos'), null, 'anio');
        $ve = $saldos(self::AGENTE, "/ap/turnos?fecha={$f}");
        $this->assertStringContainsString('te quedan 4 de 4, hasta el', $ve[$sin]['texto']);
        $this->assertStringContainsString("te quedan 0 de 0. Se gastan cuando se acaben los de {$sin}.", $ve[$this->anio]['texto']);
        $this->assertSame([true, false], [$ve[$sin]['toca'], $ve[$this->anio]['toca']]);
        $this->assertStringContainsString('le quedan 4 de 4', $saldos(self::RESPONSABLE, "/ap/turnos?fecha={$f}&policia_id=".self::AGENTE)[$sin]['texto']);
        $this->puedeVer(self::AGENTE, '/ap/nueva')->assertSee('Días de AP por año')->assertSee('te quedan 4 de 4')->assertSee("Se gastan cuando se acaben los de {$sin}.");
        $this->ok(self::AGENTE, '/ap', ['anio' => $this->anio] + $ap);
        $s = $this->ultimo('app_solicitudes_ap');
        $this->assertSame([$sin, 'pendiente_aprobacion', 3], [(int) $s->anio, $s->estado, $this->quedan()]);
        $this->puedeVer(self::RESPONSABLE, "/ap/{$s->id}")->assertDontSee('la app no sabe cuántos días');

        // Guardar la ficha con el número que se vio antes no pisa lo que ha gastado entretanto.
        $this->arrastrados(['ap_arrastrados' => 4, 'ap_arrastrados_antes' => 4]);
        $this->assertSame(3, $this->quedan());
        $this->ok(self::AGENTE, "/ap/{$s->id}/cancelar");
        $this->assertSame(4, $this->quedan());
    }

    public function test_02_quien_gestiona_gasta_los_mismos_ap_pendientes_por_todas_las_vias_y_con_el_mismo_plazo(): void
    {
        $sin = $this->anio - 1;
        [$f1, $t1] = $this->diaAp();
        $motivo = 'Arrastra del año pasado';
        $this->ok(self::RESPONSABLE, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $f1, 'turno' => $t1, 'motivo' => $motivo, 'anio' => $sin]);
        [$f2] = $this->diaAp(1);
        $ajuste = ['policia_id' => self::AGENTE, 'fecha' => $f2, 'modo' => 'ap', 'motivo' => $motivo, 'anio' => $sin];
        $this->puedeVer(self::RESPONSABLE, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f2}")->assertSee("<strong>{$sin} (le quedan 3)</strong>", false);

        // Pasada la fecha límite, nadie gasta de ese año: toca el siguiente, del que aquí no hay cupo.
        $this->arrastrados(['ap_arrastrados' => 3, 'ap_arrastrados_antes' => 3, 'ap_arrastrados_hasta' => $this->dia(-1)], 1);
        [$fx, $tx] = $this->diaAp(1);
        $cerrado = "quedan días de AP disponibles para {$this->anio}";
        $this->assertStringContainsString($cerrado, $this->rechazado(self::AGENTE, '/ap', ['fecha' => $fx, 'turno' => $tx, 'motivo' => $motivo, 'anio' => $sin]));
        foreach ([1, self::RESPONSABLE] as $gestor) {
            $this->assertStringContainsString($cerrado, $this->rechazado($gestor, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $fx, 'turno' => $tx, 'motivo' => $motivo, 'anio' => $sin]));
            $this->assertStringContainsString($cerrado, $this->rechazado($gestor, '/cuadrantes/ajuste', $ajuste));
        }
        $this->puedeVer(self::RESPONSABLE, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f2}")->assertDontSee("{$sin} (plazo cerrado)")->assertDontSee("{$sin} (le quedan");
        $id = (int) DB::table('app_solicitudes_ap')->where('solicitante_id', self::AGENTE)->where('estado', 'aprobada')->value('id');
        $this->puedeVer(self::RESPONSABLE, "/ap/{$id}")->assertSee("{$sin} (plazo cerrado)");
        $this->puedeVer(self::AGENTE, '/ap')->assertDontSee("{$sin}: <strong>", false);
        $this->arrastrados(['ap_arrastrados' => 3, 'ap_arrastrados_antes' => 3]);

        $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', $ajuste);
        [$f3] = $this->diaAp(2);
        $this->ok(1, '/cuadrantes/ajuste/varios', ['policias' => [self::AGENTE], 'desde' => $f3, 'hasta' => $f3, 'modo' => 'ap', 'motivo' => $motivo, 'anio' => $sin]);
        $this->assertSame(1, $this->quedan());
        $this->arrastrados(['ap_arrastrados' => 0, 'ap_arrastrados_antes' => 1]);

        // Sin pendientes, tampoco quien gestiona, y el año ya no sale en ningún sitio donde se elige.
        [$f4, $t4] = $this->diaAp(3);
        foreach ([self::AGENTE => '', self::RESPONSABLE => '&policia_id='.self::AGENTE] as $quien => $de) {
            $this->assertSame([$this->anio], array_column((array) $this->como($quien)->getJson("/ap/turnos?fecha={$f4}{$de}")->json('anios'), 'anio'));
        }
        $this->puedeVer(self::AGENTE, "/ap/nueva?fecha={$f4}")->assertDontSee("<option value=\"{$sin}\"", false);
        $this->puedeVer(self::AGENTE, '/ap')->assertDontSee("{$sin}: <strong>", false);
        $this->assertStringContainsString("auméntale el cupo de AP de {$this->anio}", $this->rechazado(self::RESPONSABLE, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $f4, 'turno' => $t4, 'motivo' => $motivo, 'anio' => $sin]));

        $aprobados = DB::table('app_solicitudes_ap')->where('solicitante_id', self::AGENTE)->where('estado', 'aprobada')->pluck('anio', 'id');
        $this->assertSame([$sin, $sin, $sin], $aprobados->map(fn ($a) => (int) $a)->values()->all());
        $this->assertSame(0, app(ApService::class)->diasUsados(self::AGENTE, $this->anio), 'No gastan días del año nuevo');
        $this->assertStringContainsString("que van antes que los de {$this->anio}", $this->rechazado(self::RESPONSABLE, "/ap/{$aprobados->keys()->first()}/anio", ['anio' => $this->anio]));
    }

    public function test_03_el_agente_no_pide_vacaciones_del_ano_sin_cupo_y_quien_gestiona_se_las_pasa_a_ese_ano(): void
    {
        $sin = $this->anio - 1;
        $f = $this->diaVacaciones(40);
        $this->assertStringContainsString('No te quedan días de vacaciones', $this->rechazado(self::AGENTE, '/vacaciones', ['periodos' => [['inicio' => $f, 'fin' => '', 'anio' => $this->anio]]]));
        $this->assertStringContainsString('El año de las vacaciones tiene que ser', $this->rechazado(self::AGENTE, '/vacaciones', ['periodos' => [['inicio' => $f, 'fin' => '', 'anio' => $sin - 1]]]));
        $this->assertStringContainsString("Las vacaciones de {$sin} no se piden desde la app", $this->rechazado(self::AGENTE, '/vacaciones', ['periodos' => [['inicio' => $f, 'fin' => '', 'anio' => $sin]]]));
        $this->assertSame([$this->anio], array_column((array) $this->como(self::AGENTE)->getJson("/vacaciones/turnos?fecha={$f}")->json('anios'), 'anio'));
        $this->assertSame([$sin, $this->anio], array_column((array) $this->como(self::RESPONSABLE)->getJson("/vacaciones/turnos?fecha={$f}&policia_id=".self::AGENTE)->json('anios'), 'anio'));
        $this->puedeVer(self::AGENTE, '/vacaciones/nueva')->assertDontSee("<option value=\"{$sin}\"", false);

        $this->puedeVer(self::AGENTE, '/vacaciones/nueva')->assertSee('Días de vacaciones por año')->assertSee('la app no lleva los de ese año');
        $this->puedeVer(self::RESPONSABLE, '/vacaciones/nueva')->assertSee('La app no sabe cuántos quedan de ese año');

        // Las pide del año nuevo y el responsable las pasa al anterior antes de aprobarlas.
        $cuota = fn (int $n) => DB::table('app_cuotas')->where('policia_id', self::AGENTE)->where('anio', $this->anio)->update(['dias_vacaciones' => $n]);
        $cuota(1);
        $this->ok(self::AGENTE, '/vacaciones', ['periodos' => [['inicio' => $f, 'fin' => '']]]);
        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->assertSame($this->anio, (int) $v->anio);
        $this->ok(self::RESPONSABLE, "/vacaciones/{$v->id}/anio", ['anio' => $sin]);
        $cuota(0);
        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->assertSame([$sin, 'pendiente_aprobacion'], [(int) $v->anio, $v->estado]);

        $this->puedeVer(self::RESPONSABLE, "/vacaciones/{$v->id}")->assertSee("Es de {$sin}: la app no sabe cuántos días le quedan de ese año. Contando esta solicitud, lleva 1 gastado.")->assertSee("{$sin} (lleva 1 gastado)")
            ->assertSee('Año de las vacaciones:</strong> '.$sin, false)->assertSee('Cambiar año');
        $this->puedeVer(self::AGENTE, "/vacaciones/{$v->id}")->assertDontSee('Cambiar año')->assertDontSee('la app no sabe cuántos');
        $this->puedeVer(self::RESPONSABLE, '/inicio')->assertSee("días de {$sin}");

        // Se planifican en el año en que se disfrutan.
        $this->assertSame([(int) $v->id], array_map(fn ($x) => (int) $x['s']->id, app(VacacionesService::class)->planificar($this->anio, true)));
        $this->assertSame([], app(VacacionesService::class)->planificar($sin));

        // Si el agente las edita, siguen siendo de ese año, y aprobarlas no mira el cupo.
        $this->ok(self::AGENTE, "/vacaciones/{$v->id}/editar", ['fecha_inicio' => $f, 'fecha_fin' => $f, 'anio' => $this->anio]);
        $this->ok(self::RESPONSABLE, "/vacaciones/{$v->id}/aprobar");
        $this->assertSame([$sin, 'aprobada'], [(int) $this->ultimo('app_solicitudes_vacaciones')->anio, $this->ultimo('app_solicitudes_vacaciones')->estado]);
    }

    public function test_04_quien_gestiona_pone_vacaciones_del_ano_sin_cupo_por_todas_las_vias_y_las_corrige(): void
    {
        $sin = $this->anio - 1;
        $this->ok(self::RESPONSABLE, '/vacaciones', ['policia_id' => self::AGENTE, 'periodos' => [['inicio' => $this->diaVacaciones(60), 'fin' => '', 'anio' => $sin]]]);
        $this->ok(self::RESPONSABLE, '/vacaciones/planificacion', ['policia_id' => self::AGENTE, 'periodos' => [['inicio' => $this->diaVacaciones(70), 'fin' => '', 'anio' => $sin]]]);
        $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $this->diaVacaciones(80), 'modo' => 'vacaciones', 'anio' => $sin]);
        $f = $this->diaVacaciones(90);
        $this->ok(1, '/cuadrantes/ajuste/varios', ['policias' => [self::AGENTE], 'desde' => $f, 'hasta' => $f, 'modo' => 'vacaciones', 'anio' => $sin]);
        $this->assertSame(0, DB::table('app_solicitudes_vacaciones')->where('solicitante_id', self::AGENTE)->where('anio', '!=', $sin)->count());
        $this->assertSame(5, app(VacacionesService::class)->diasUsados(self::AGENTE, $sin));

        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->rechazado(self::RESPONSABLE, "/vacaciones/{$v->id}/anio", ['anio' => $this->anio]);
        DB::table('app_cuotas')->where('policia_id', self::AGENTE)->where('anio', $this->anio)->update(['dias_vacaciones' => 5]);
        $this->rechazado(self::AGENTE, "/vacaciones/{$v->id}/anio", ['anio' => $this->anio]);
        $this->ok(self::RESPONSABLE, "/vacaciones/{$v->id}/anio", ['anio' => $this->anio]);
        $this->assertSame(4, app(VacacionesService::class)->diasRestantes(Policia::find(self::AGENTE), $this->anio));
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'cambiar_anio_vacaciones')->exists());
    }

    public function test_05_unas_vacaciones_arrastradas_que_se_parten_siguen_siendo_del_ano_sin_cupo(): void
    {
        $sin = $this->anio - 1;
        $ini = $this->diaVacaciones(110);
        $fin = date('Y-m-d', strtotime("{$ini} +12 days"));
        $this->ok(self::RESPONSABLE, '/vacaciones', ['policia_id' => self::AGENTE, 'periodos' => [['inicio' => $ini, 'fin' => $fin, 'anio' => $sin]]]);
        $medio = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->where('c.policia_id', self::AGENTE)
            ->where('d.tipo', 'vacaciones')->whereBetween('d.fecha', [date('Y-m-d', strtotime("{$ini} +1 day")), date('Y-m-d', strtotime("{$fin} -5 days"))])->orderByDesc('d.fecha')->value('d.fecha');
        $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => substr((string) $medio, 0, 10), 'modo' => 'libre']);
        $partes = DB::table('app_solicitudes_vacaciones')->where('solicitante_id', self::AGENTE)->where('estado', 'aprobada')->whereBetween('fecha_inicio', [$ini, $fin])->pluck('anio');
        $this->assertCount(2, $partes);
        $this->assertSame([$sin], $partes->map(fn ($a) => (int) $a)->unique()->values()->all());
    }

    public function test_06_dias_por_ano_cada_agente_los_suyos_y_quien_gestiona_los_de_todos_en_policias(): void
    {
        $sin = $this->anio - 1;
        $vacaciones = app(VacacionesService::class)->diasUsados(self::AGENTE, $sin);
        foreach (['ap', 'vacaciones'] as $ruta) {
            $this->puedeVer(self::AGENTE, "/{$ruta}")->assertSee('Días por año');
            $this->puedeVer(self::AGENTE, "/{$ruta}/dias-por-anio")->assertSee('tus días por año')->assertSee((string) $this->anio);
        }
        $this->puedeVer(self::AGENTE, '/ap/dias-por-anio')->assertSee("<strong>{$sin}</strong>", false);
        $this->puedeVer(self::AGENTE, '/vacaciones/dias-por-anio')->assertDontSee("<strong>{$sin}</strong>", false);
        foreach ([1, self::RESPONSABLE] as $gestor) {
            $this->puedeVer($gestor, '/policias')->assertSee("{$sin}: 3 usados de 3")->assertSee("{$sin} </span>{$vacaciones} gastados", false);
        }

        // Al año siguiente, con cupo: se ve lo que queda del pasado y se puede pedir de él.
        $this->anioSinCupo($sin - 1);
        DB::table('policias')->where('id', self::AGENTE)->update(['dias_ap_defecto' => 5]);
        $dias = app(ApService::class)->diasPorAnio(Policia::find(self::AGENTE))[$sin];
        $this->assertSame(['usados' => 3, 'total' => 5, 'restantes' => 2, 'hasta' => null], $dias);
        $this->puedeVer(self::AGENTE, '/ap/dias-por-anio')->assertSee("<strong>{$sin}</strong>", false);
        [$f, $t] = $this->diaAp(3);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Me queda del año pasado', 'anio' => $sin]);
        $this->assertSame($sin, (int) $this->ultimo('app_solicitudes_ap')->anio);
    }

    public function test_07_el_responsable_del_cuadrante_consulta_la_lista_de_policias_sin_poder_cambiarla(): void
    {
        $this->puedeVer(self::RESPONSABLE, '/inicio')->assertSee('href="'.route('policias.index').'"', false);
        $this->puedeVer(self::RESPONSABLE, '/policias')->assertSee('Gestión de policías')->assertDontSee('Nuevo policía')->assertSee('AP de '.($this->anio - 1))->assertDontSee('Entrar como')->assertDontSee('>Editar<', false);
        $this->noPuedeVer(self::RESPONSABLE, '/policias/'.self::AGENTE);
        $this->noPuedeVer(self::RESPONSABLE, '/policias/nuevo');
        $this->rechazado(self::RESPONSABLE, '/policias/'.self::AGENTE.'/impersonar');
        $this->rechazado(self::RESPONSABLE, '/policias/'.self::AGENTE.'/eliminar');
        foreach ([self::AGENTE, 2] as $otro) {
            $this->noPuedeVer($otro, '/policias');
        }
        $this->puedeVer(1, '/policias')->assertSee('Nuevo policía')->assertSee('Entrar como');
        $this->puedeVer(1, '/policias/'.self::AGENTE)->assertSee('AP pendientes de '.($this->anio - 1))->assertSee('Último día para pedirlos');
    }

    public function test_08_la_migracion_carga_la_relacion_de_2026_sin_contar_dos_veces_lo_ya_gastado(): void
    {
        $migracion = require database_path('migrations/2026_12_23_150000_ap_pendientes_de_2026_en_la_ficha.php');
        $migracion->down();
        DB::table('policias')->where('id', self::AGENTE)->update(['numero_interno' => '20']);
        DB::table('policias')->where('id', 7)->update(['numero_interno' => '46']);
        DB::table('app_solicitudes_ap')->whereIn('solicitante_id', [self::AGENTE, 7])->delete();
        foreach ([[self::AGENTE, 2026, 'aprobada'], [self::AGENTE, null, 'aprobada'], [self::AGENTE, 2026, 'cancelada'], [self::AGENTE, 2027, 'aprobada'], [7, 2026, 'aprobada']] as $i => [$pid, $anio, $estado]) {
            DB::table('app_solicitudes_ap')->insert(['solicitante_id' => $pid, 'fecha' => '2026-0'.($i + 1).'-10', 'turno' => 'dia', 'anio' => $anio, 'estado' => $estado, 'creado_en' => now()]);
        }
        $migracion->up();

        $this->anioSinCupo(2026);
        config(['app.ap_arrastrados_hasta' => '2027-03-31']);
        $ap = app(ApService::class);
        $this->assertSame([3, 0], [$ap->diasRestantes(Policia::find(self::AGENTE), 2026), $ap->diasRestantes(Policia::find(7), 2026)]);
        $this->assertSame('2027-03-31', $ap->limiteDe(Policia::find(self::AGENTE), 2026));
    }
}
