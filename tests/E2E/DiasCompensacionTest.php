<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\CompensacionService;
use App\Services\PanelInicioService;
use Illuminate\Support\Facades\DB;

/** Cuenta de días de compensación: se añaden a mano o desde una hoja de horas extra procesada, y no caducan. */
class DiasCompensacionTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const OTRO = 5;

    private const CREADOR = 7;

    protected function preparar(): void
    {
        $this->guardarReglas(['compensacion' => ['minAgentesEnTurno' => 0], 'turnosExtra' => ['creadoresIds' => [self::CREADOR]]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        DB::table('policias')->update(['dias_compensacion' => 0]);
    }

    private function quedan(int $pid): int
    {
        return app(CompensacionService::class)->saldo(Policia::find($pid))['restantes'];
    }

    /** Hoja enviada por el agente de un turno extra ya hecho. */
    private function hoja(array $d, int $dias = -3): int
    {
        $f = $this->dia($dias);
        $id = (int) DB::table('app_vacantes')->max('id') + 1;
        DB::table('app_vacantes')->insert(['id' => $id, 'fecha' => $f, 'turno' => 'dia', 'motivo' => 'Refuerzo', 'creado_por_id' => 1, 'policia_asignado_id' => self::AGENTE, 'creado_en' => now()]);
        $this->ok(self::AGENTE, "/hojas-horas-extra/local/{$id}", ['accion' => 'enviar', 'd' => $d]);

        return (int) $this->ultimo('app_hojas_horas_extra')->id;
    }

    private function estado(int $hoja): ?string
    {
        return DB::table('app_hojas_horas_extra')->where('id', $hoja)->value('compensacion');
    }

    public function test_se_anaden_y_se_quitan_dias_con_su_motivo_y_el_agente_lo_ve(): void
    {
        $dar = ['policia_id' => self::OTRO, 'operacion' => 'sumar', 'dias' => 2, 'origen' => 'formacion', 'motivo' => 'Curso de tiro'];
        $this->rechazado(self::OTRO, '/compensacion/dias', $dar);
        $this->rechazado(1, '/compensacion/dias', ['motivo' => ''] + $dar);
        $this->rechazado(1, '/compensacion/dias', ['dias' => 0] + $dar);
        $this->ok(1, '/compensacion/dias', $dar);
        $this->assertSame(2, $this->quedan(self::OTRO));
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::OTRO)->where('message', 'Se te han añadido 2 días de compensación. Motivo: Curso de tiro. Tienes 2 días sin usar.')->exists());
        $this->puedeVer(self::OTRO, '/compensacion/dias')->assertSee('Curso de tiro')->assertSee('Formación')->assertDontSee('Añadir o quitar días');
        // Un agente no ve la cuenta de otro aunque cambie la dirección.
        $this->puedeVer(self::AGENTE, '/compensacion/dias?policia='.self::OTRO)->assertDontSee('Curso de tiro');
        $this->puedeVer(1, '/compensacion/dias?policia='.self::OTRO)->assertSee('Curso de tiro')->assertSee('Anular');
        $this->puedeVer(1, '/compensacion/dias')->assertSee('Añadir o quitar días');

        // Un día pedido, aunque sea de otro año, gasta de la misma cuenta.
        [$f, $t] = $this->diaCompensable(self::OTRO, $this->dia(30));
        $this->ok(self::OTRO, '/compensacion', ['fecha' => $f, 'turno' => $t, 'motivo' => '']);
        $this->assertSame(1, $this->quedan(self::OTRO));
        $m = DB::table('app_compensacion_movimientos')->where('policia_id', self::OTRO)->value('id');
        $this->assertStringContainsString('solo tiene 1 día', $this->rechazado(1, "/compensacion/dias/{$m}/anular"));
        $this->rechazado(1, '/compensacion/dias', ['operacion' => 'quitar'] + $dar);
        $this->ok(1, '/compensacion/dias', ['operacion' => 'quitar', 'dias' => 1] + $dar);
        $this->assertSame(0, $this->quedan(self::OTRO));
        $this->assertStringContainsString('No te quedan días de compensación', $this->rechazado(self::OTRO, '/compensacion', ['fecha' => $this->diaCompensable(self::OTRO, $this->dia(60))[0], 'turno' => $this->diaCompensable(self::OTRO, $this->dia(60))[1], 'motivo' => '']));
        $c = (int) $this->ultimo('app_solicitudes_compensacion')->id;
        $this->ok(1, "/compensacion/{$c}/aprobar");
        $this->assertSame(0, $this->quedan(self::OTRO));
    }

    public function test_al_procesar_una_hoja_se_piden_los_dias_que_marca(): void
    {
        $h = $this->hoja(['tipusCompensacio' => 'diesLliures', 'opcio' => 'lab_2']);
        $this->rechazado(1, "/compensacion/dias/hoja/{$h}", ['dias' => 2]);
        // En las tarjetas de Inicio solo hay turnos: la hoja por procesar está en los pendientes.
        $this->assertSame([], array_filter(array_column(app(PanelInicioService::class)->alertas(Policia::find(1)), 'texto'), fn (string $t) => ! str_contains($t, 'turno')));
        $this->puedeVer(1, '/inicio')->assertSee('1 hoja(s) de horas extra por procesar');
        $this->puedeVer(1, '/pendientes')->assertSee('1 hoja(s) de horas extra por procesar');
        $this->como(1)->post("/hojas-horas-extra/{$h}/procesar")->assertRedirect("/hojas-horas-extra/{$h}#compensacion-hoja");
        session()->flush();
        $this->assertSame('pendiente', $this->estado($h));
        $this->puedeVer(1, "/hojas-horas-extra/{$h}")->assertSee('Días de compensación de esta hoja')->assertSee('Dos días de compensación')->assertSee('value="2"', false);
        $this->puedeVer(self::AGENTE, "/hojas-horas-extra/{$h}")->assertDontSee('Guardar días');
        $this->puedeVer(1, '/pendientes')->assertSee('con días de compensación por decidir');
        $this->puedeVer(1, '/compensacion/dias')->assertSee('Pendientes de horas extra (1)')->assertSee("/compensacion/dias/hoja/{$h}", false);
        $this->puedeVer(1, '/compensacion')->assertSee('Gestionar días (1)');

        $this->rechazado(self::AGENTE, "/compensacion/dias/hoja/{$h}", ['dias' => 2]);
        $this->rechazado(1, "/compensacion/dias/hoja/{$h}", ['dias' => -1]);
        $this->ok(1, "/compensacion/dias/hoja/{$h}", ['dias' => 2]);
        $this->assertSame(2, $this->quedan(self::AGENTE));
        $this->assertStringContainsString('ya está gestionada', $this->rechazado(1, "/compensacion/dias/hoja/{$h}", ['dias' => 2]));
        $this->assertSame(2, $this->quedan(self::AGENTE));
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', 'like', 'Se te han añadido 2 días de compensación por la hoja de horas extra del %')->exists());
        $this->puedeVer(self::AGENTE, "/hojas-horas-extra/{$h}")->assertSee('Compensación por esta hoja');

        // Corregir la hoja no vuelve a pedir los días; para cambiarlos se anulan y se ponen otra vez.
        $this->ok(1, "/hojas-horas-extra/{$h}/editar", ['d' => ['opcio' => 'lab_4_25_1']]);
        $this->assertSame('gestionada', $this->estado($h));
        $m = (int) DB::table('app_compensacion_movimientos')->where('hoja_id', $h)->value('id');
        $this->ok(1, "/compensacion/dias/{$m}/anular");
        $this->rechazado(1, "/compensacion/dias/{$m}/anular");
        $this->assertSame(['pendiente', 0], [$this->estado($h), $this->quedan(self::AGENTE)]);
        $this->ok(1, "/compensacion/dias/hoja/{$h}", ['dias' => 0, 'motivo' => 'Ya se le pagó']);
        $this->assertSame(['gestionada', 0], [$this->estado($h), $this->quedan(self::AGENTE)]);
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'compensacion_anular')->where('objetivo_id', self::AGENTE)->exists());
        $this->puedeVer(1, '/auditoria');
    }

    public function test_solo_cobrar_no_pide_dias_y_lo_que_la_hoja_no_dice_lo_pone_quien_gestiona(): void
    {
        $noCuadra = $this->hoja(['tipusCompensacio' => 'diesLliures', 'opcio' => 'lab_4_25_1', 'tipusHores' => 'laborals', 'totalHores' => '12'], -9);
        $this->ok(1, "/hojas-horas-extra/{$noCuadra}/procesar");
        $this->puedeVer(1, "/hojas-horas-extra/{$noCuadra}")->assertSee('en la hoja hay algo que no cuadra')->assertSee('Pone 12 horas')->assertSee('value="1"', false);
        $this->ok(1, "/compensacion/dias/hoja/{$noCuadra}", ['dias' => 0]);
        $cobro = $this->hoja(['tipusCompensacio' => 'cobrament'], -4);
        $this->ok(1, "/hojas-horas-extra/{$cobro}/procesar");
        $this->assertSame('no', $this->estado($cobro));

        // Cobrar una parte y un día: hay que decidirlo. Quien solo procesa hojas no lo decide.
        $parte = $this->hoja(['tipusCompensacio' => 'cobrament', 'opcio' => 'fest_8_50_1'], -4);
        $this->ok(self::CREADOR, "/hojas-horas-extra/{$parte}/procesar");
        $this->assertSame('pendiente', $this->estado($parte));
        $this->puedeVer(self::CREADOR, "/hojas-horas-extra/{$parte}")->assertDontSee('Guardar días');
        $this->rechazado(self::CREADOR, "/compensacion/dias/hoja/{$parte}", ['dias' => 1]);

        $sinDecir = $this->hoja(['tipusCompensacio' => 'diesLliures', 'opcio' => 'pro_3'], -4);
        $this->ok(1, "/hojas-horas-extra/{$sinDecir}/procesar");
        $this->puedeVer(1, "/hojas-horas-extra/{$sinDecir}")->assertSee('La hoja no dice cuántos días le tocan');
    }

    private function cuenta(int $pid): array
    {
        $s = app(CompensacionService::class)->saldo(Policia::find($pid));

        return [$s['restantes'], $s['minutos']];
    }

    public function test_las_horas_sueltas_se_guardan_y_al_juntar_un_dia_se_convierten(): void
    {
        $a = 6;
        $dar = ['policia_id' => $a, 'operacion' => 'sumar', 'dias' => '', 'horas' => '7,5', 'origen' => 'otro', 'motivo' => 'Reunión'];
        $this->puedeVer(1, '/compensacion/dias')->assertSee('<strong>12 horas</strong>', false)->assertSee('Permisos y ausencias');
        $this->ok(1, '/compensacion/dias', $dar);
        $this->assertSame([0, 450], $this->cuenta($a));
        $this->puedeVer($a, '/compensacion')->assertSee('7,5 h');
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', $a)->where('message', 'Se te han añadido 7,5 h de compensación. Motivo: Reunión. Tienes 7,5 h sin usar.')->exists());
        // Con horas sueltas no se puede pedir un día.
        [$f, $t] = $this->diaCompensable($a, $this->dia(30));
        $this->rechazado($a, '/compensacion', ['fecha' => $f, 'turno' => $t, 'motivo' => '']);
        foreach (['0,2', 'x', '-3', '900', ''] as $mal) {
            $this->rechazado(1, '/compensacion/dias', ['horas' => $mal] + $dar);
        }

        // 7,5 + 6 = 13,5 h: un día y 1,5 h. Anular el último apunte deshace el día.
        $this->ok(1, '/compensacion/dias', ['horas' => '6'] + $dar);
        $this->assertSame([1, 90], $this->cuenta($a));
        $m = (int) DB::table('app_compensacion_movimientos')->where('policia_id', $a)->max('id');
        $this->ok(1, "/compensacion/dias/{$m}/anular");
        $this->assertSame([0, 450], $this->cuenta($a));
        $this->assertStringContainsString('solo tiene 7,5 h', $this->rechazado(1, '/compensacion/dias', ['operacion' => 'quitar', 'horas' => '8'] + $dar));
        $this->ok(1, '/compensacion/dias', ['horas' => '6'] + $dar);

        // El día ya gastado no se puede deshacer quitando horas.
        $this->ok($a, '/compensacion', ['fecha' => $f, 'turno' => $t, 'motivo' => '']);
        $this->rechazado(1, '/compensacion/dias', ['operacion' => 'quitar', 'horas' => '2'] + $dar);
        $this->ok(1, '/compensacion/dias', ['operacion' => 'quitar', 'horas' => '1,5'] + $dar);
        $this->assertSame([0, 0], $this->cuenta($a));
        $this->puedeVer(1, "/compensacion/dias?policia={$a}")->assertSee('+7,5 h')->assertSee('−1,5 h');

        // Desde una hoja, solo horas.
        $h = $this->hoja(['tipusCompensacio' => 'diesLliures', 'opcio' => 'pro_3'], -6);
        $this->ok(1, "/hojas-horas-extra/{$h}/procesar");
        $antes = $this->cuenta(self::AGENTE);
        $this->rechazado(1, "/compensacion/dias/hoja/{$h}", ['dias' => '', 'horas' => '']);
        $this->ok(1, "/compensacion/dias/hoja/{$h}", ['dias' => '', 'horas' => '4']);
        $this->assertSame([$antes[0], $antes[1] + 240], $this->cuenta(self::AGENTE));
        $this->puedeVer(1, "/hojas-horas-extra/{$h}")->assertSee('Compensación por esta hoja')->assertSee('4 h');
    }

    public function test_las_horas_que_son_un_dia_se_cambian_en_configuraciones(): void
    {
        $dar = ['policia_id' => 4, 'operacion' => 'sumar', 'dias' => 1, 'horas' => '9', 'origen' => 'otro', 'motivo' => 'Reunión'];
        $this->ok(1, '/compensacion/dias', $dar);
        $this->assertSame([1, 540], $this->cuenta(4));
        $in = $this->formulario($this->puedeVer(1, '/configuraciones')->assertSee('Horas que son un día libre')->getContent(), '/configuraciones');
        $this->rechazado(1, '/configuraciones', $this->conHoras($in, 0));
        $this->ok(1, '/configuraciones', $this->conHoras($in, 8));
        // Las 9 horas sueltas ya llegan para otro día; el que tenía no varía.
        $this->assertSame([2, 60], $this->cuenta(4));
        $this->puedeVer(1, '/compensacion/dias')->assertSee('<strong>8 horas</strong>', false);
        $this->ok(1, '/configuraciones', $this->conHoras($in, 12));
        $this->assertSame([2, 60], $this->cuenta(4));
    }

    private function conHoras(array $in, int $horas): array
    {
        if (isset($in['n'])) {
            $in['n']['compensacion_horasPorDia'] = $horas;
        } else {
            $in['n[compensacion_horasPorDia]'] = $horas;
        }

        return $in;
    }

    public function test_al_editar_el_cuadrante_se_ve_el_saldo_y_se_pueden_anadir_dias(): void
    {
        $a = 4;
        DB::table('policias')->where('id', $a)->update(['dias_compensacion' => 0, 'minutos_compensacion' => 180]);
        [$f, $t] = $this->diaCompensable($a, $this->dia(80));
        $url = "/cuadrantes/ajuste?policia={$a}&fecha={$f}";
        $this->puedeVer(1, $url)->assertSee('No le llega para un día de compensación')->assertSee('tiene 3 h')->assertSee("/compensacion/dias?para={$a}&amp;fecha={$f}#anadir-dias", false);
        $poner = ['policia_id' => $a, 'fecha' => $f, 'modo' => 'compensacion', 'turno' => $t];
        $this->rechazado(1, '/cuadrantes/ajuste', $poner);
        $this->puedeVer(1, "/compensacion/dias?para={$a}&fecha={$f}")->assertSee('name="volver_fecha" value="'.$f.'"', false);
        $this->como(1)->post('/compensacion/dias', ['policia_id' => $a, 'operacion' => 'sumar', 'dias' => '', 'horas' => '9', 'origen' => 'otro', 'motivo' => 'Reunión', 'volver_fecha' => $f])->assertRedirect($url);
        session()->flush();
        $this->puedeVer(1, $url)->assertSee('Al aplicarlo gasta');
        $this->ok(1, '/cuadrantes/ajuste', $poner);
        $this->assertSame([0, 0], $this->cuenta($a));
        $this->puedeVer(1, $url)->assertSee('Este día ya lo tiene como compensación');
        // Un agente no puede ponérsela desde el cuadrante.
        $this->noPuedeVer($a, $url);
    }

    public function test_avisa_si_el_agente_ya_no_tiene_el_turno_de_la_hoja(): void
    {
        $h = $this->hoja(['tipusCompensacio' => 'diesLliures', 'opcio' => 'lab_2'], -7);
        $this->ok(1, "/hojas-horas-extra/{$h}/procesar");
        $this->puedeVer(1, "/hojas-horas-extra/{$h}")->assertDontSee('ya no tiene asignado el turno');
        DB::table('app_vacantes')->where('id', DB::table('app_hojas_horas_extra')->where('id', $h)->value('referencia_id'))->update(['policia_asignado_id' => null]);
        $this->puedeVer(1, "/hojas-horas-extra/{$h}")->assertSee('ya no tiene asignado el turno');
        $this->puedeVer(1, '/compensacion/dias')->assertSee('ya no tiene asignado el turno');
    }

    public function test_la_ficha_ya_no_cambia_los_dias(): void
    {
        $this->puedeVer(1, '/policias/6')->assertDontSee('name="dias_compensacion"', false)->assertSee('/compensacion/dias?policia=6', false);
        $this->puedeVer(1, '/policias')->assertSee('la compensación no caduca');
        DB::table('policias')->where('id', 6)->update(['dias_compensacion' => 4]);
        $ficha = $this->formulario($this->puedeVer(1, '/policias/6')->getContent(), '/policias/6');
        $this->ok(1, '/policias/6', $ficha);
        $this->assertSame(4, (int) Policia::find(6)->dias_compensacion);
    }
}
