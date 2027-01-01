<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\PendientesService;
use App\Support\Ausencias;
use App\Support\Fechas;
use App\Support\TrazaSolicitud;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Bajas con tope, avisos al deshacerlas, Sant Antoni, días que se ofrecen para pedir y horas de aquí en lugar de UTC. */
class AusenciasYHorasDeAquiTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(80), 'fase' => 0]);
        DB::table('policias')->where('id', self::AGENTE)->update(['dias_compensacion' => 5]);
    }

    /** @return Collection<int, string> */
    private function avisos(int $pid): Collection
    {
        return DB::table('app_notificaciones')->where('user_id', $pid)->orderBy('created_at')->pluck('message');
    }

    public function test_una_baja_no_puede_pasar_de_dos_anios(): void
    {
        $f = $this->diaTrabajo(self::AGENTE, $this->dia(2))[0];
        $lejos = date('Y-m-d', strtotime("{$f} +3 years"));
        foreach ([1, self::AGENTE] as $quien) {
            $this->assertStringContainsString('máximo de dos años', $this->rechazado($quien, '/bajas', ['policia_id' => $quien === 1 ? self::AGENTE : null, 'fecha_inicio' => $f, 'fecha_fin' => $lejos, 'motivo' => 'Lesión de rodilla']));
        }
        $this->assertStringContainsString('Revisa el año', $this->rechazado(self::AGENTE, '/bajas', ['fecha_inicio' => $f, 'fecha_fin' => '9999-12-31', 'motivo' => 'Lesión de rodilla']));
        $this->assertSame(0, DB::table('app_solicitudes_baja')->count());

        // Una guardada antes con un fin imposible se aprueba sin quedarse colgada.
        $this->ok(self::AGENTE, '/bajas', ['fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Lesión de rodilla']);
        $id = (int) $this->ultimo('app_solicitudes_baja')->id;
        $this->assertStringContainsString('máximo de dos años', $this->rechazado(self::AGENTE, "/bajas/{$id}/editar", ['fecha_inicio' => $f, 'fecha_fin' => $lejos, 'motivo' => 'Lesión de rodilla']));
        DB::table('app_solicitudes_baja')->where('id', $id)->update(['fecha_fin' => '9999-12-31']);
        $inicio = microtime(true);
        $this->ok(1, "/bajas/{$id}/aprobar");
        $this->assertLessThan(20, microtime(true) - $inicio);
        $this->ok(1, "/bajas/{$id}/cancelar", ['motivo' => 'Era una prueba']);
    }

    public function test_al_deshacer_una_baja_se_avisa_a_quien_perdio_su_ap(): void
    {
        [$f, $turno] = $this->diaTrabajo(self::AGENTE, $this->dia(6));
        $grupo = DB::table('policias')->where('id', self::AGENTE)->value('grupo');
        $otro = (int) DB::table('policias')->where('grupo', $grupo)->where('id', '>', self::AGENTE)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $otro);
        $ap = (int) DB::table('app_solicitudes_ap')->insertGetId(['id' => 7001, 'solicitante_id' => $otro, 'fecha' => $f, 'turno' => $turno, 'estado' => 'aprobada', 'creado_en' => now(), 'aprobada_en' => now()]);
        $this->ok(1, '/bajas', ['policia_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe fuerte']);
        $this->assertSame('cancelada', DB::table('app_solicitudes_ap')->where('id', 7001)->value('estado'), "AP {$ap}");
        $id = (int) $this->ultimo('app_solicitudes_baja')->id;
        $this->puedeVer(1, "/bajas/{$id}")->assertSee('no vuelven solos');

        DB::table('app_notificaciones')->delete();
        $this->ok(1, "/bajas/{$id}/cancelar", ['motivo' => 'Ya está bien']);
        $this->assertCount(1, $this->avisos($otro)->filter(fn (string $m) => str_contains($m, 'El AP no vuelve solo')));
        $this->assertSame('cancelada', DB::table('app_solicitudes_ap')->where('id', 7001)->value('estado'), 'No se repone');
        $this->assertStringNotContainsString('turnos extra', $this->avisos(self::AGENTE)->implode(' '), 'No tenía ninguno');
    }

    public function test_al_deshacer_una_baja_se_dice_que_el_turno_extra_no_vuelve(): void
    {
        $f = $this->diaTrabajo(self::AGENTE, $this->dia(14))[0];
        DB::table('app_vacantes')->insert(['id' => 7100, 'fecha' => $f, 'turno' => 'extra@19:00-21:00', 'motivo' => 'Fiestas', 'creado_por_id' => 1, 'policia_asignado_id' => self::AGENTE,
            'asignado_por_id' => 1, 'asignado_en' => now(), 'inscripciones' => json_encode([['policiaId' => self::AGENTE, 'estado' => 'asignado']]), 'creado_en' => now()]);
        $cuadrante = DB::table('app_cuadrantes')->where('policia_id', self::AGENTE)->value('id');
        DB::table('app_cuadrante_dias')->insert(['cuadrante_id' => $cuadrante, 'fecha' => $f, 'tipo' => 'trabajo', 'turno' => 'extra@19:00-21:00']);

        // Con un extra asignado, ese día no se ofrece para pedir un AP ni compensación.
        $ofrecidos = fn (?string $clave) => array_column(app(Ausencias::class)->proximosDiasConTurno(self::AGENTE, $this->dia(0), null, 99, null, $clave), 'fecha');
        $this->assertContains($f, $ofrecidos(null));
        $this->assertNotContains($f, $ofrecidos('ap'));

        $this->ok(1, '/bajas', ['policia_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe fuerte']);
        DB::table('app_notificaciones')->delete();
        $this->ok(1, '/bajas/'.$this->ultimo('app_solicitudes_baja')->id.'/cancelar', ['motivo' => 'Ya está bien']);
        $this->assertStringContainsString('no vuelven solos', $this->avisos(self::AGENTE)->implode(' '));
        $this->assertNull(DB::table('app_vacantes')->where('id', 7100)->value('policia_asignado_id'));
    }

    public function test_sant_antoni_ni_ap_ni_vacaciones_ni_compensacion(): void
    {
        [$f, $turno] = $this->diaCompensable(self::AGENTE, $this->dia(22));
        $this->ok(self::AGENTE, '/compensacion', ['fecha' => $f, 'turno' => $turno]);
        $id = (int) $this->ultimo('app_solicitudes_compensacion')->id;
        $this->guardarReglas(['santAntoni' => ['inicio' => $f, 'fin' => $f]]);

        $this->assertStringContainsString('Sant Antoni', $this->rechazado(1, "/compensacion/{$id}/aprobar"), 'Una ya pedida tampoco se aprueba');
        $this->ok(self::AGENTE, "/compensacion/{$id}/cancelar", ['motivo' => '']);
        $this->assertStringContainsString('del '.Fechas::corta($f).' al '.Fechas::corta($f), $this->rechazado(self::AGENTE, '/compensacion', ['fecha' => $f, 'turno' => $turno]));
        $this->rechazado(1, '/compensacion', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $turno]);
        foreach (['ap', 'compensacion', 'vacaciones'] as $ruta) {
            $this->assertStringContainsString('Sant Antoni', implode(' ', $this->como(self::AGENTE)->getJson("/{$ruta}/turnos?fecha={$f}")->json('conflictos')), "{$ruta}: se avisa al elegir la fecha");
        }
        $this->assertSame([], $this->como(self::AGENTE)->getJson("/bajas/turnos?fecha={$f}&hasta={$f}")->json('conflictos'), 'Una baja sí');
        $this->puedeVer(self::AGENTE, '/compensacion/nueva')->assertDontSee('data-fecha="'.$f.'"', false);
        $this->guardarReglas(['santAntoni' => ['inicio' => null, 'fin' => null]]);
        $this->puedeVer(self::AGENTE, '/compensacion/nueva')->assertSee('data-fecha="'.$f.'"', false);
    }

    public function test_los_dias_ofrecidos_para_un_ap_llegan_a_la_antelacion(): void
    {
        $minimo = new DateTimeImmutable('now +48 hours', Fechas::tz());
        $this->guardarReglas(['ap' => ['minHorasAntelacion' => 48]]);
        preg_match_all('/class="dias-turno-btn" data-fecha="([\d-]+)"/', (string) $this->puedeVer(self::AGENTE, '/ap/nueva')->getContent(), $m);
        $this->assertNotSame([], $m[1]);
        $this->assertGreaterThanOrEqual($minimo->format('Y-m-d'), min($m[1]));
    }

    public function test_los_avisos_de_compensacion_llevan_el_motivo_y_respetan_la_preferencia(): void
    {
        [$f, $turno] = $this->diaCompensable(self::AGENTE, $this->dia(30));
        $pedir = function () use ($f, $turno): int {
            $this->ok(1, '/compensacion', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $turno]);

            return (int) $this->ultimo('app_solicitudes_compensacion')->id;
        };
        $id = $pedir();
        DB::table('app_notificaciones')->delete();
        $this->ok(1, "/compensacion/{$id}/cancelar", ['motivo' => 'Falta gente ese día']);
        $this->assertStringContainsString('ha sido cancelado: Falta gente ese día', $this->avisos(self::AGENTE)->implode(' '));

        // Lo que cancela el propio agente no se le avisa a él.
        $this->ok(self::AGENTE, '/compensacion', ['fecha' => $f, 'turno' => $turno]);
        $id = (int) $this->ultimo('app_solicitudes_compensacion')->id;
        DB::table('app_notificaciones')->delete();
        $this->ok(self::AGENTE, "/compensacion/{$id}/cancelar", ['motivo' => '']);
        $this->assertCount(0, $this->avisos(self::AGENTE));

        $pl = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true);
        $pl['meta']['notifPrefsByUser'][(string) self::AGENTE] = ['appEnabled' => true, 'appByKey' => ['compensacion' => false]];
        DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($pl)]);
        $pedir();
        $this->assertCount(0, $this->avisos(self::AGENTE), 'Ha quitado los avisos de compensación');
    }

    public function test_las_horas_guardadas_salen_en_la_hora_de_aqui(): void
    {
        // 23:30 en UTC ya es el día siguiente aquí.
        $this->assertSame('02/07/2027 01:30', Fechas::deBd('2027-07-01 23:30:00')->format('d/m/Y H:i'));
        $pasos = TrazaSolicitud::pasos((object) ['estado' => 'pendiente_aprobacion', 'solicitante_id' => self::AGENTE, 'creado_en' => '2027-07-01 23:30:00'], 'La aprueba el administrador');
        $this->assertSame('viernes 02/07/2027 01:30', $pasos[0]['nota']);

        DB::table('app_auditoria')->insert(['accion' => 'prueba.hora', 'actor_id' => 1, 'actor_label' => 'x', 'resumen' => 'De madrugada', 'canal' => 'app', 'creado_en' => '2027-07-01 22:30:00']);
        $ver = fn (string $dia) => (string) $this->puedeVer(1, "/auditoria?desde={$dia}&hasta={$dia}")->getContent();
        $this->assertStringContainsString('De madrugada', $ver('2027-07-02'));
        $this->assertStringNotContainsString('De madrugada', $ver('2027-07-01'));
    }

    public function test_en_pendientes_sale_el_periodo_entero(): void
    {
        $f = $this->diaTrabajo(self::AGENTE, $this->dia(50))[0];
        $fin = date('Y-m-d', strtotime("{$f} +6 days"));
        $this->ok(self::AGENTE, '/bajas', ['fecha_inicio' => $f, 'fecha_fin' => $fin, 'motivo' => 'Operación prevista']);
        $baja = collect(app(PendientesService::class)->items(Policia::findOrFail(1)))->firstWhere('tipo', 'bajas');
        $this->assertStringContainsString(Fechas::corta($f).' – '.Fechas::corta($fin), $baja['detalle']);
    }

    public function test_no_hay_errores_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
