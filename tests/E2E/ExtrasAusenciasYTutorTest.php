<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Support\Prioridad;
use Illuminate\Support\Facades\DB;

/** Turnos extra asignados y ausencias no pueden coincidir, y las vacaciones quitan los días de policía tutor. */
class ExtrasAusenciasYTutorTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->guardarReglas(['ap' => ['minAgentesEnTurno' => 0, 'maxHorasAntelacion' => 8000], 'compensacion' => ['minAgentesEnTurno' => 0],
            'vacaciones' => ['minDotacionPorTurno' => 0, 'maxPersonasPorGrupo' => 9]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(150), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(150), 'fase' => 3]);
    }

    /** Publica un extra de Sa Pobla ese día y, si se dice, se lo asigna al agente. */
    private function extra(string $f, string $turno = 'dia', bool $asignar = true): int
    {
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => $turno, 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $plaza = (int) $this->ultimo('app_vacantes')->id;
        if ($asignar) {
            $this->ok(1, "/turnos-extra/local-{$plaza}/asignar", ['policia_id' => self::AGENTE, 'manual' => 1]);
        }

        return $plaza;
    }

    private function extraEnMuro(string $f): int
    {
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $f, 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira', 'inscripcion_hasta' => $this->plazo()]);

        return (int) DB::table('turnos_municipales')->max('id');
    }

    private function asignadoA(int $plaza): ?int
    {
        return DB::table('app_vacantes')->where('id', $plaza)->value('policia_asignado_id');
    }

    public function test_no_se_pide_ni_se_aprueba_una_ausencia_el_dia_de_un_extra(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(20));
        $plaza = $this->extra($f);
        $permiso = ['tipo_permiso_id' => DB::table('app_tipos_permiso')->min('id'), 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Cita médica'];
        $pedir = [['/ap', ['fecha' => $f, 'turno' => 'dia', 'motivo' => '']], ['/compensacion', ['fecha' => $f, 'turno' => 'dia', 'motivo' => '']],
            ['/permisos', $permiso], ['/vacaciones', ['periodos' => [['inicio' => $f, 'fin' => '']]]]];
        foreach ($pedir as [$url, $datos]) {
            $this->assertStringContainsString('turno extra asignado', $this->rechazado(self::AGENTE, $url, $datos), $url);
        }
        $this->assertStringContainsString('turno extra asignado', $this->rechazado(1, '/vacaciones/planificacion', ['policia_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $f]));
        $this->assertSame(['trabajo:dia'], $this->tiposDia(self::AGENTE, $f));

        // Pedida antes de asignarle el extra: tampoco se aprueba hasta quitárselo.
        $this->ok(1, "/turnos-extra/local-{$plaza}/desasignar", ['vacante_id' => $plaza]);
        [$t, $turno] = $this->diaTrabajo(self::AGENTE, $this->dia(40));
        $this->ok(self::AGENTE, '/ap', ['fecha' => $t, 'turno' => $turno, 'motivo' => '']);
        $ap = (int) $this->ultimo('app_solicitudes_ap')->id;
        $muro = $this->extraEnMuro($t);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $muro, 'policia_id' => self::AGENTE, 'estado' => 'asignado', 'inscrito_en' => now(), 'asignado_en' => now()]);
        $this->assertStringContainsString('en Muro', $this->rechazado(1, "/ap/{$ap}/aprobar"));
        DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $muro)->update(['estado' => 'inscrito']);
        $this->ok(1, "/ap/{$ap}/aprobar");
    }

    public function test_cambiar_el_dia_a_mano_libera_el_extra_y_pide_un_plazo_para_abrirlo(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(50));
        $plaza = $this->extra($f);
        $ajuste = ['policia_id' => self::AGENTE, 'fecha' => $f];

        // Con otro horario, el extra sigue siendo suyo y cuentan las horas nuevas.
        $this->ok(1, '/cuadrantes/ajuste', $ajuste + ['modo' => 'dia', 'horario_medida' => 1, 'jornada_inicio' => '08:00', 'jornada_fin' => '18:00']);
        $this->assertSame(self::AGENTE, $this->asignadoA($plaza));
        $this->assertSame('extra@08:00-18:00', DB::table('app_vacantes')->where('id', $plaza)->value('turno'));
        $this->assertSame(['trabajo:extra@08:00-18:00'], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame(10.0, Prioridad::stats((int) substr($f, 0, 4))[self::AGENTE]['extra']);

        $this->ok(1, '/cuadrantes/ajuste', $ajuste + ['modo' => 'libre']);
        $this->assertNull($this->asignadoA($plaza));
        $this->assertSame(['libre'], $this->tiposDia(self::AGENTE, $f));
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', 'like', 'Por un cambio en tu cuadrante, se te ha quitado el turno extra%')->exists());
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 1)->where('message', 'like', 'Plaza libre en el turno extra%pon un plazo%')->exists());

        $url = '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}";
        $this->como(1)->withSession(['plazas_libres' => [$plaza]])->get($url)->assertOk()->assertSee('Ha quedado libre el turno extra')->assertSee('Abrir y avisar a la plantilla');
        $abrir = "/cuadrantes/ajuste/abrir-plaza/{$plaza}";
        $this->assertStringContainsString('ya habría terminado', $this->rechazado(1, $abrir, $ajuste + ['inscripcion_hasta' => $this->dia(-1).'T10:00']));
        $this->rechazado(4, $abrir, $ajuste + ['inscripcion_hasta' => $this->dia(5).'T10:00']);
        $this->ok(1, $abrir, $ajuste + ['inscripcion_hasta' => $this->dia(5).'T10:00']);
        $this->assertStringStartsWith($this->dia(5), (string) DB::table('app_vacantes')->where('id', $plaza)->value('inscripcion_hasta'));
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 5)->where('hash', "/turnos-extra/local-{$plaza}")->exists());
        $this->ok(self::AGENTE, "/turnos-extra/local-{$plaza}/apuntarse");
    }

    public function test_quitar_el_ajuste_no_devuelve_el_extra(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(80));
        $plaza = $this->extra($f, 'noche');
        $this->assertStringContainsString('Día y Tarde juntos', $this->rechazado(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'dia', 'forzar' => 1]));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'libre']);
        $this->assertNull($this->asignadoA($plaza));
        $this->ok(1, '/cuadrantes/ajuste/quitar', ['policia_id' => self::AGENTE, 'fecha' => $f]);
        $this->assertSame(['libre'], $this->tiposDia(self::AGENTE, $f));
    }

    public function test_asignar_igualmente_no_sirve_para_quien_esta_ausente(): void
    {
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(30));
        $this->ok(1, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, 'motivo' => '']);
        $ap = (int) $this->ultimo('app_solicitudes_ap')->id;
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'rango', 'fecha' => $f, 'hora_inicio' => $t === 'dia' ? '18:00' : '14:00', 'hora_fin' => $t === 'dia' ? '23:00' : '18:00', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $plaza = (int) $this->ultimo('app_vacantes')->id;
        $muro = $this->extraEnMuro($f);
        $datos = ['policia_id' => self::AGENTE, 'manual' => 1, 'forzar' => 1];
        foreach (["local-{$plaza}", "mun-{$muro}"] as $ref) {
            $this->assertStringContainsString('Primero hay que cancelar esa ausencia', $this->rechazado(1, "/turnos-extra/{$ref}/asignar", $datos));
        }
        $this->assertNull($this->asignadoA($plaza));
        $this->ok(1, "/ap/{$ap}/cancelar", ['motivo' => 'Viene a trabajar']);
        $this->ok(1, "/turnos-extra/local-{$plaza}/asignar", $datos);
        $this->assertSame(self::AGENTE, $this->asignadoA($plaza));
    }

    public function test_una_baja_libera_el_extra_de_otro_municipio_y_avisa(): void
    {
        [$trabajo] = $this->diaTrabajo(self::AGENTE, $this->dia(15));
        $f = $this->diaLibreHolgado(self::AGENTE, $trabajo);
        $muro = $this->extraEnMuro($f);
        $this->ok(1, "/turnos-extra/mun-{$muro}/asignar", ['policia_id' => self::AGENTE, 'manual' => 1]);
        $this->ok(1, '/bajas', ['policia_id' => self::AGENTE, 'fecha_inicio' => $trabajo, 'fecha_fin' => $f, 'motivo' => 'Gripe']);
        $this->assertSame('cancelado', DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $muro)->value('estado'));
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', 'like', 'Por tu baja, se te ha quitado el turno extra en Muro%')->exists());
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 1)->where('message', 'like', '%Avisa a Muro%')->exists());
        $this->puedeVer(1, "/turnos-extra/mun-{$muro}");
    }

    /** @return list<string> periodos de tutor del agente, «inicio/fin» */
    private function periodos(): array
    {
        return DB::table('app_policia_tutor')->where('policia_id', self::AGENTE)->orderBy('fecha_inicio')->get()
            ->map(fn ($t) => substr($t->fecha_inicio, 0, 10).'/'.substr($t->fecha_fin, 0, 10))->all();
    }

    public function test_las_vacaciones_quitan_los_dias_de_policia_tutor_y_al_cancelarlas_vuelven(): void
    {
        DB::table('policias')->where('id', self::AGENTE)->update(['roles' => Policia::rolesParaBd(['ROLE_POLICIA', 'ROLE_POLICIA_TUTOR'])]);
        [$ini] = $this->diaTrabajo(self::AGENTE, $this->dia(60));
        $sumar = fn (string $f, int $n) => date('Y-m-d', strtotime("{$f} {$n} day"));
        $fin = $sumar($ini, 3);
        $tutor = fn (string $a, string $b) => ['fecha_inicio' => $a, 'fecha_fin' => $b, 'hora_inicio' => '08:00', 'hora_fin' => '15:00'];
        $entero = [$sumar($ini, -10).'/'.$sumar($ini, 20)];
        $partido = [$sumar($ini, -10).'/'.$sumar($ini, -1), $sumar($fin, 1).'/'.$sumar($ini, 20)];
        $this->ok(1, '/policias/'.self::AGENTE.'/tutor', $tutor($sumar($ini, -10), $sumar($ini, 20)));

        // Pedirlas no cambia nada; aprobarlas, sí.
        $this->ok(self::AGENTE, '/vacaciones', ['periodos' => [['inicio' => $ini, 'fin' => $fin]]]);
        $id = (int) $this->ultimo('app_solicitudes_vacaciones')->id;
        $this->assertSame($entero, $this->periodos());
        $this->ok(1, "/vacaciones/{$id}/aprobar");
        $this->assertSame($partido, $this->periodos());
        $this->assertStringStartsWith('vacaciones', $this->tiposDia(self::AGENTE, $ini)[0]);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', 'like', '%dejas de estar de policía tutor%')->exists());

        $this->ok(1, "/vacaciones/{$id}/cancelar", ['motivo' => 'Cambio de planes']);
        $this->assertSame($entero, $this->periodos());

        // Al revés: un periodo de tutor puesto sobre unas vacaciones se guarda sin esos días.
        $this->ok(1, '/policias/'.self::AGENTE.'/tutor/'.DB::table('app_policia_tutor')->where('policia_id', self::AGENTE)->value('id').'/quitar');
        $this->ok(1, '/vacaciones/planificacion', ['policia_id' => self::AGENTE, 'fecha_inicio' => $ini, 'fecha_fin' => $fin]);
        $this->assertStringContainsString('vacaciones todos esos días', $this->rechazado(1, '/policias/'.self::AGENTE.'/tutor', $tutor($ini, $fin)));
        $this->assertSame([], $this->periodos());
        $this->ok(1, '/policias/'.self::AGENTE.'/tutor', $tutor($sumar($ini, -10), $sumar($ini, 20)));
        $this->assertSame($partido, $this->periodos());
    }
}
