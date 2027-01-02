<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Services\TurnoMunicipalService;
use App\Support\Ausencias;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Los turnos extra respetan las reglas de jornada también con lo que no sale como turno en el cuadrante: un turno de otro
 * municipio ya asignado, una ausencia y, al cambiar la fecha de un turno ya asignado, las del agente en el día nuevo.
 */
class TurnoExtraReglasOtrosServiciosTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    private function municipal(string $fecha, string $desde, string $hasta): int
    {
        return app(TurnoMunicipalService::class)->crear(Policia::find(1), ['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => $fecha, 'fecha_fin' => $fecha,
            'hora_inicio' => $desde, 'hora_fin' => $hasta, 'detalle' => 'Feria', 'inscripcion_hasta' => $this->plazo()]);
    }

    /** @return array<string, mixed> */
    private function datos(string $fecha): array
    {
        return ['fecha' => $fecha, 'modalidad' => 'turno12', 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()];
    }

    public function test_01_un_turno_de_otro_municipio_asignado_cuenta_como_jornada(): void
    {
        $f = $this->diaLibreHolgado(5, $this->dia(20));
        $agente = Policia::find(5);
        $svc = app(TurnoMunicipalService::class);
        $svc->asignarManual(Policia::find(1), $this->municipal($f, '10:00', '14:00'), 5);
        $motivo = fn (string $turno) => app(TurnoExtraService::class)->validar($f, $turno, $agente)['motivo'] ?? null;
        $muro = 'Tiene un turno extra en Muro el '.Fechas::corta($f).' de 10:00 a 14:00: ';
        $this->assertSame("{$muro}las horas se pisan", $motivo('dia'));
        $this->assertSame("{$muro}solo habría 4 h de descanso y hacen falta 11 h", $motivo('noche'));
        $this->assertNull($motivo('extra@14:00-20:00'), 'Uno detrás de otro, 10 h');

        $otro = $svc->find($this->municipal($f, '12:00', '16:00'));
        $this->assertStringContainsString('se pisan', (string) $svc->motivoNoPuedeApuntarse($otro, $agente));
        $this->assertNull($svc->motivoNoPuedeApuntarse($otro, Policia::find(6)));
    }

    public function test_02_no_puede_apuntarse_a_otro_municipio_estando_de_vacaciones(): void
    {
        [$f] = $this->diaTrabajo(6, $this->dia(40));
        $svc = app(TurnoMunicipalService::class);
        $turno = $svc->find($this->municipal($f, '10:00', '14:00'));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 6, 'fecha' => $f, 'modo' => 'vacaciones']);
        $this->assertSame('No puedes apuntarte a este turno extra: estás de vacaciones el '.Fechas::corta($f).'.', $svc->motivoNoPuedeApuntarse($turno, Policia::find(6)));
    }

    public function test_02b_las_razones_se_dicen_claras_y_a_quien_las_lee(): void
    {
        $te = app(TurnoExtraService::class);
        // A quien está de vacaciones (prueba anterior), de «tú»; a quien reparte, hablando del agente.
        $f = substr((string) DB::table('app_solicitudes_vacaciones')->where('solicitante_id', 6)->orderByDesc('id')->value('fecha_inicio'), 0, 10);
        $val = $te->validar($f, 'dia', Policia::find(6));
        $this->assertSame('Ese día estás de vacaciones.', $val['porque']);
        $this->assertSame('No puedes apuntarte a este turno extra: ese día estás de vacaciones.', $val['self']);
        $this->assertSame('Ese día está de vacaciones', $val['motivo']);

        // Ponerle vacaciones a quien tiene un turno extra: el aviso habla del agente, no de quien lo lee.
        $m = DB::table('turnos_municipales')->where('municipio', 'Muro')->orderBy('id')->first();
        $dia = substr($m->fecha_inicio, 0, 10);
        $aviso = fn (?string $deOtro) => $this->assertNegocioTexto(fn () => app(Ausencias::class)->assertSinConflictos('vacaciones', 5, $dia, $dia, deOtro: $deOtro));
        $this->assertStringStartsWith('Nº 104 ya tiene un turno extra asignado', $aviso('104'));
        $this->assertStringStartsWith('Ya tienes un turno extra asignado', $aviso(null));

        // Sin cuadrante no se ofrece «Asignar igualmente», que tampoco serviría.
        $horas = ['policia_id' => 5, 'fecha' => '2039-06-01', 'motivo' => 'Refuerzo', 'hora_inicio' => '10:00', 'hora_fin' => '12:00'];
        $aviso = $this->rechazado(1, '/cuadrantes/ajuste/horas', $horas);
        $this->assertStringContainsString('no tiene cuadrante el 01/06/2039', $aviso);
        $this->assertStringNotContainsString('Asignar igualmente', $aviso);
        $this->assertStringContainsString('son la misma', $this->rechazado(1, '/cuadrantes/ajuste/horas', ['hora_fin' => '10:00'] + $horas));
    }

    public function test_03_al_cambiar_la_fecha_de_un_turno_asignado_se_miran_sus_ausencias_y_sus_horas_de_tutor(): void
    {
        $svc = app(TurnoExtraService::class);
        $admin = Policia::find(1);
        $antes = $this->diaLibreHolgado(7, $this->dia(60));
        [$vacaciones] = $this->diaTrabajo(7, $this->dia(75));
        $tutor = $this->diaLibreHolgado(7, $this->dia(90));
        $bien = $this->diaLibreHolgado(7, $this->dia(100));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 7, 'fecha' => $vacaciones, 'modo' => 'vacaciones']);
        DB::table('app_policia_tutor')->insert(['policia_id' => 7, 'fecha_inicio' => $tutor, 'fecha_fin' => $tutor, 'hora_inicio' => '08:00', 'hora_fin' => '15:00']);
        $id = $svc->crear($admin, $this->datos($antes));
        $svc->asignar($admin, $id, 7, true);

        foreach ([$vacaciones => 'está de vacaciones', $tutor => 'es policía tutor'] as $fecha => $motivo) {
            try {
                $svc->actualizar($admin, $id, $this->datos($fecha));
                $this->fail("Se ha movido al {$fecha}, que {$motivo}");
            } catch (ErrorNegocio $e) {
                $this->assertStringContainsString($motivo, $e->getMessage());
            }
            $this->assertSame($antes, substr((string) DB::table('app_vacantes')->where('id', $id)->value('fecha'), 0, 10));
        }
        $svc->actualizar($admin, $id, $this->datos($bien));
        $this->assertSame(['trabajo:dia'], $this->tiposDia(7, $bien));
        $this->assertSame(['libre'], $this->tiposDia(7, $antes));
    }

    public function test_04_quien_ya_tiene_el_turno_no_sigue_apuntado_a_la_plaza_que_se_anade_despues(): void
    {
        $svc = app(TurnoExtraService::class);
        $admin = Policia::find(1);
        $f = $this->diaLibreHolgado(5, $this->dia(30));
        $datos = $this->datos($f);
        $id = $svc->crear($admin, ['plazas' => 2] + $datos);
        foreach ([5, 6, 7] as $pid) {
            $svc->inscribirse(Policia::find($pid), $id);
        }
        $svc->asignar($admin, $id, 5, true);
        $svc->asignar($admin, $id, 6, true);
        $svc->actualizar($admin, $id, ['plazas' => 3] + $datos);
        $this->assertSame([7], array_keys(TurnoExtraService::apuntados($svc->grupo($id))));

        // Bajar las plazas a los ya asignados lo da por cubierto, aunque su plazo siga abierto.
        $this->assertSame('abierto', $svc->grupo($id)['estado']);
        $svc->actualizar($admin, $id, ['plazas' => 2] + $datos);
        $this->assertSame('cubierto', $svc->grupo($id)['estado']);
        $this->assertStringContainsString('cubierto', $this->assertNegocioTexto(fn () => $svc->inscribirse(Policia::find(4), $id)));
    }

    /** El aviso al agente vale también con otros municipios, por descanso, con varios a la vez y con plazos distintos. */
    public function test_05_se_avisa_de_los_turnos_de_su_lista_que_no_puede_hacer_juntos(): void
    {
        $svc = app(TurnoExtraService::class);
        $mun = app(TurnoMunicipalService::class);
        $reparto = app(RepartoExtraService::class);
        $admin = Policia::find(1);
        $agente = Policia::find(5);
        $f = $this->diaLibreHolgado(5, $this->dia(45));
        $muro = $this->municipal($f, '10:00', '14:00');
        $noche = $svc->crear($admin, ['turno' => 'noche', 'fecha' => $f] + $this->datos($f));
        $mun->inscribirse($agente, $muro);
        $svc->inscribirse($agente, $noche);
        $choques = fn () => $reparto->choques($agente, $reparto->miLista($agente));

        $avisos = $choques();
        $this->assertEqualsCanonicalizing([-$muro, $noche], array_keys($avisos));
        $this->assertStringContainsString('solo habría 4 h de descanso. Pon delante el que prefieras.', $avisos[$noche]['texto']);
        $this->assertStringContainsString(' en Muro: ', $avisos[$noche]['texto']);

        // Con un tercero que choca con los dos, cada uno nombra a los otros.
        $dia = $svc->crear($admin, $this->datos($f));
        $svc->inscribirse($agente, $dia);
        $avisos = $choques();
        $this->assertCount(3, $avisos);
        $this->assertSame('No puedes hacerlo junto con otros de tu lista', $avisos[$dia]['titulo']);
        $this->assertStringContainsString('(las horas se pisan)', $avisos[$dia]['texto']);
        $this->assertStringContainsString('(serían 24 h seguidas)', $avisos[$dia]['texto']);
        $svc->cancelarInscripcion($agente, $dia);

        // En plazos distintos no se pueden ordenar entre sí: se le dice cuál se reparte primero y qué hacer.
        $svc->actualizar($admin, $noche, ['turno' => 'noche', 'inscripcion_hasta' => $this->dia(9).'T12:00'] + $this->datos($f));
        $avisos = $choques();
        $this->assertCount(2, $avisos);
        $limites = [$noche => $svc->grupo($noche)['limite'], -$muro => $mun->grupo($muro)['limite']];
        $primero = $limites[$noche] < $limites[-$muro] ? $noche : -$muro;
        foreach ($avisos as $rep => $aviso) {
            $this->assertStringNotContainsString('Pon delante', $aviso['texto']);
            $this->assertStringContainsString('te quedas con el que te toque antes. '.($rep === $primero
                ? 'Este se suele repartir primero: si prefieres el otro, quítate de este.'
                : 'El otro se suele repartir primero: si prefieres este, quítate del otro.'), $aviso['texto']);
        }

        // Con uno de su plazo y otro de otro, las dos cosas.
        $svc->actualizar($admin, $dia, ['inscripcion_hasta' => $this->dia(9).'T12:00'] + $this->datos($f));
        $svc->inscribirse($agente, $dia);
        $this->assertStringContainsString(' Pon delante el que prefieras. Los de plazos distintos se reparten por separado', $choques()[$dia]['texto']);
        $svc->cancelarInscripcion($agente, $dia);

        // Asignado el de Muro, el otro ya no le puede tocar.
        $mun->asignarManual($admin, $muro, 5);
        $avisos = $choques();
        $this->assertSame([$noche], array_keys($avisos));
        $this->assertSame('Ya no te puede tocar', $avisos[$noche]['titulo']);
        $this->assertStringEndsWith('No hace falta que te quites.', $avisos[$noche]['texto']);
        // Si en esa lista le queda otro que sí puede hacer, se le dice que sigue contando.
        $otro = $svc->crear($admin, ['inscripcion_hasta' => $this->dia(9).'T12:00'] + $this->datos($this->diaLibreHolgado(5, date('Y-m-d', strtotime("{$f} +5 days")))));
        $svc->inscribirse($agente, $otro);
        $avisos = $choques();
        $this->assertSame([$noche], array_keys($avisos));
        $this->assertStringEndsWith('En el reparto se salta y cuentan los demás turnos de esa lista.', $avisos[$noche]['texto']);
        $this->assertSame([], $reparto->choques($agente, []));
    }

    private function assertNegocioTexto(\Closure $hacer): string
    {
        try {
            $hacer();
        } catch (ErrorNegocio $e) {
            return $e->getMessage();
        }
        $this->fail('Debía rechazarse.');
    }
}
