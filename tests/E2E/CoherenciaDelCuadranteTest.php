<?php

namespace Tests\E2E;

use App\Services\TurnoMunicipalService;
use App\Support\TextoConFormato;
use Illuminate\Support\Facades\DB;

/** Lo que se cancela, se deshace o se elimina no deja a medias lo que dependía de ello. */
class CoherenciaDelCuadranteTest extends E2ETestCase
{
    private const A = 3;

    private const B = 5;

    private const MOTIVO = 'Motivo de prueba';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(300), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(300), 'fase' => 3]);
    }

    /**
     * Cambio que A pide a B.
     *
     * @return array{0: int, 1: string, 2: string} id, día que recibe B y día que recibe A
     */
    private function pedirCambio(int $a, int $b, int $desde): array
    {
        for ($i = 0; $i < 40; $i++) {
            [$fa, $ta] = $this->diaTrabajo($a, $this->dia($desde), intdiv($i, 8));
            [$fb, $tb] = $this->diaTrabajo($b, $this->dia($desde), $i % 8);
            if ($this->tiposDia($a, $fb) === ['libre'] && $this->tiposDia($b, $fa) === ['libre']) {
                $this->ok($a, '/cambios', ['destinatario_id' => $b, 'fecha_solicitante' => $fa, 'turno_solicitante' => $ta, 'fecha_destinatario' => $fb, 'turno_destinatario' => $tb, 'motivo' => 'Prueba']);

                return [(int) $this->ultimo('app_solicitudes_cambio')->id, $fa, $fb];
            }
        }
        $this->fail('Sin días para el cambio');
    }

    /** @return array<string, mixed> */
    private function datosDe(string $ruta, string $ini, string $fin): array
    {
        return ['fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => self::MOTIVO]
            + ($ruta === 'permisos' ? ['tipo_permiso_id' => DB::table('app_tipos_permiso')->orderBy('id')->value('id')] : []);
    }

    private function ausenciaAprobada(string $ruta, int $pid, string $f): int
    {
        $this->ok($pid, "/{$ruta}", $this->datosDe($ruta, $f, $f));
        $id = (int) $this->ultimo($ruta === 'bajas' ? 'app_solicitudes_baja' : 'app_solicitudes_permiso')->id;
        $this->ok(1, "/{$ruta}/{$id}/aprobar");

        return $id;
    }

    public function test_no_se_deshace_un_cambio_con_una_baja_o_un_permiso_posterior(): void
    {
        foreach (['bajas' => [20, 'baja'], 'permisos' => [45, 'permiso']] as $ruta => [$desde, $tipo]) {
            [$id, $f] = $this->pedirCambio(self::A, self::B, $desde);
            $this->ok(self::B, "/cambios/{$id}/aceptar");
            $this->ok(1, "/cambios/{$id}/aprobar");
            $ausencia = $this->ausenciaAprobada($ruta, self::B, $f);
            $this->assertStringContainsString('Hay que cancelar esa ausencia antes', $this->rechazado(1, "/cambios/{$id}/cancelar", ['motivo' => self::MOTIVO]));
            $this->assertStringStartsWith($tipo, $this->tiposDia(self::B, $f)[0]);

            $this->ok(1, "/{$ruta}/{$ausencia}/cancelar", ['motivo' => self::MOTIVO]);
            $this->ok(1, "/cambios/{$id}/cancelar", ['motivo' => self::MOTIVO]);
            $this->assertSame(['libre'], $this->tiposDia(self::B, $f));
        }
    }

    public function test_al_cancelar_una_baja_o_un_permiso_se_retira_su_cobertura(): void
    {
        foreach (['bajas' => [70, 'baja'], 'permisos' => [85, 'permiso']] as $ruta => [$desde, $tipo]) {
            [$f, $turno] = $this->diaTrabajo(4, $this->dia($desde));
            $id = $this->ausenciaAprobada($ruta, 4, $f);
            $this->ok(1, '/turnos-extra/cobertura', ['tipo' => $tipo, 'fecha' => $f, 'turno' => $turno, 'policia_id' => 4, 'inscripcion_hasta' => $this->plazo()]);
            $plaza = (int) $this->ultimo('app_vacantes')->id;
            DB::table('app_vacantes')->where('id', $plaza)->update(['inscripciones' => json_encode([['policiaId' => 7, 'estado' => 'inscrito', 'inscritoEn' => now()->toIso8601String()]])]);
            DB::table('app_notificaciones')->delete();

            $this->ok(1, "/{$ruta}/{$id}/cancelar", ['motivo' => self::MOTIVO]);
            $this->assertFalse(DB::table('app_vacantes')->where('id', $plaza)->exists(), "{$ruta}: la cobertura ya no hace falta");
            $this->assertSame(1, DB::table('app_notificaciones')->where('user_id', 7)->where('message', 'like', 'Ya no hace falta cubrir%')->count());
        }
    }

    public function test_si_la_baja_se_acorta_solo_se_retira_la_cobertura_de_los_dias_que_salen(): void
    {
        [$f1, $t1] = $this->diaTrabajo(4, $this->dia(100));
        [$f2, $t2] = $this->diaTrabajo(4, $this->dia(100), 1);
        $this->ok(4, '/bajas', $this->datosDe('bajas', $f1, $f2));
        $id = (int) $this->ultimo('app_solicitudes_baja')->id;
        $this->ok(1, "/bajas/{$id}/aprobar");
        foreach ([[$f1, $t1], [$f2, $t2]] as [$f, $t]) {
            $this->ok(1, '/turnos-extra/cobertura', ['tipo' => 'baja', 'fecha' => $f, 'turno' => $t, 'policia_id' => 4, 'inscripcion_hasta' => $this->plazo()]);
        }
        $this->ok(1, "/bajas/{$id}/editar", $this->datosDe('bajas', $f1, $f1));
        $this->assertTrue(DB::table('app_vacantes')->where('fecha', $f1)->exists(), 'Sigue de baja ese día');
        $this->assertFalse(DB::table('app_vacantes')->where('fecha', $f2)->exists());
    }

    public function test_una_baja_pendiente_no_se_edita_encima_de_otra(): void
    {
        [$f1] = $this->diaTrabajo(7, $this->dia(120));
        [$f2] = $this->diaTrabajo(7, $this->dia(140));
        $this->ok(7, '/bajas', $this->datosDe('bajas', $f1, $f1));
        $primera = (int) $this->ultimo('app_solicitudes_baja')->id;
        $this->ok(7, '/bajas', $this->datosDe('bajas', $f2, $f2));
        $segunda = (int) $this->ultimo('app_solicitudes_baja')->id;
        $this->assertSame('Hay otra baja que solapa con esas fechas.', $this->rechazado(7, "/bajas/{$segunda}/editar", $this->datosDe('bajas', $f1, $f2)));
        $this->ok(7, "/bajas/{$segunda}/editar", $this->datosDe('bajas', $f2, date('Y-m-d', strtotime("{$f2} +1 day"))));
        $this->ok(1, "/bajas/{$primera}/aprobar");
        $this->ok(1, "/bajas/{$segunda}/aprobar");
    }

    public function test_al_regenerar_se_olvida_el_ajuste_a_mano_de_esos_dias(): void
    {
        [$f] = $this->diaTrabajo(6, $this->dia(200));
        $fuera = $this->diaTrabajo(6, $this->dia(250))[0];
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 6, 'fecha' => $f, 'modo' => 'libre', 'motivo' => 'Prueba']);
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 6, 'fecha' => $fuera, 'modo' => 'libre', 'motivo' => 'Prueba']);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(190), 'hasta' => $this->dia(230), 'fase' => 1, 'forzar' => 1]);
        $regenerado = $this->tiposDia(6, $f);
        $this->assertSame('Ese día no tiene un ajuste manual.', $this->rechazado(1, '/cuadrantes/ajuste/quitar', ['policia_id' => 6, 'fecha' => $f]));
        $this->assertSame($regenerado, $this->tiposDia(6, $f));

        // El de un día que no se ha regenerado se puede quitar.
        $this->ok(1, '/cuadrantes/ajuste/quitar', ['policia_id' => 6, 'fecha' => $fuera]);
        $this->assertStringStartsWith('trabajo', $this->tiposDia(6, $fuera)[0]);
    }

    public function test_el_informe_conserva_las_horas_y_los_miles_al_principio_de_linea(): void
    {
        $lineas = array_column(TextoConFormato::lineas("20.30 Control en la plaza\n3.000 asistentes\n1. Primero\n2) Segundo\n- Tercero"), 'html');
        $this->assertSame(['20.30 Control en la plaza', '3.000 asistentes', 'Primero', 'Segundo', 'Tercero'], $lineas);
    }

    public function test_al_registrar_vacaciones_a_otro_el_error_habla_de_el(): void
    {
        [$f] = $this->diaTrabajo(6, $this->dia(160));
        $this->ok(6, '/bajas', $this->datosDe('bajas', $f, $f));
        $this->ok(1, '/bajas/'.$this->ultimo('app_solicitudes_baja')->id.'/aprobar');
        $error = $this->rechazado(1, '/vacaciones', ['policia_id' => 6, 'solicitante_id' => 6, 'agente_id' => 6, 'periodos' => [['inicio' => $f, 'fin' => $f]]]);
        $this->assertStringContainsString('Nº 105 ya tiene una baja', $error);
        $this->assertStringNotContainsString('Ya tienes', $error);
    }

    public function test_zz_eliminar_a_un_agente_suelta_sus_turnos_extra_y_cancela_lo_que_tenia_a_medias(): void
    {
        $f = $this->diaLibreHolgado(self::B, $this->dia(30));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo']);
        $plaza = (int) $this->ultimo('app_vacantes')->id;
        $this->ok(self::B, "/turnos-extra/local-{$plaza}/apuntarse");
        $this->terminarPlazo("local-{$plaza}");
        $this->ok(1, "/turnos-extra/local-{$plaza}/asignar", ['policia_id' => self::B]);
        $fm = $this->diaLibreHolgado(self::B, $this->dia(60));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $fm, 'fecha_fin' => $fm, 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira', 'inscripcion_hasta' => $this->plazo()]);
        $mun = (int) $this->ultimo('turnos_municipales')->id;
        $this->ok(self::B, "/turnos-extra/mun-{$mun}/apuntarse");
        [$cambio] = $this->pedirCambio(self::B, self::A, 170);
        [$fp] = $this->diaTrabajo(self::B, $this->dia(210));
        $this->ok(self::B, '/permisos', $this->datosDe('permisos', $fp, $fp));
        $permiso = (int) $this->ultimo('app_solicitudes_permiso')->id;

        $que = '1 turno extra por hacer, 1 cambio de turno sin aprobar y 1 solicitud pendiente';
        $this->puedeVer(1, '/policias/'.self::B)->assertSee($que);
        DB::table('app_notificaciones')->delete();
        $this->ok(1, '/policias/'.self::B.'/eliminar');
        $this->assertStringContainsString($que, $this->ultimoAviso);

        $this->assertNull(DB::table('app_vacantes')->where('id', $plaza)->value('policia_asignado_id'));
        $this->assertStringNotContainsString('"inscrito"', (string) DB::table('app_vacantes')->where('id', $plaza)->value('inscripciones'));
        $this->assertSame('cancelado', DB::table(TurnoMunicipalService::I)->where('turno_municipal_id', $mun)->where('policia_id', self::B)->value('estado'));
        $this->assertSame('cancelada', DB::table('app_solicitudes_cambio')->where('id', $cambio)->value('estado'));
        $this->assertSame('cancelada', DB::table('app_solicitudes_permiso')->where('id', $permiso)->value('estado'));
        $this->assertSame(1, DB::table('app_notificaciones')->where('user_id', self::A)->where('hash', "/cambios/{$cambio}")->count(), 'El compañero se entera');
        $this->assertSame(0, DB::table('app_notificaciones')->where('user_id', self::B)->count(), 'Al eliminado no se le avisa');
    }
}
