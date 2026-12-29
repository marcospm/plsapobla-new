<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\HojaHorasExtraService;
use App\Services\ProlongacionService;
use App\Services\TurnoEspecificoService;
use App\Services\TurnoExtraService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** Las prolongaciones y los servicios especiales llevan hora de inicio y de fin, y con ellas siguen las reglas de jornada. */
class HorasDeProlongacionesYEspecialesTest extends E2ETestCase
{
    private const AGENTE = 5;

    private static int $esp;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_solicitudes_prolongacion')->delete();
        DB::table('app_solicitudes_turno_especifico')->delete();
    }

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(120), 'fase' => 3]);
        $this->guardarReglas(['prolongacion' => ['maxHorasPlazoSolicitud' => 720]]);
        self::$esp = (int) DB::table('app_especialidades')->insertGetId(['codigo' => 'VIO', 'nombre' => 'VioGén', 'activo' => true]);
        DB::table('app_especialidades_asignacion')->insert(['especialidad_id' => self::$esp, 'policia_id' => self::AGENTE]);
    }

    private function especial(string $fecha, string $desde, string $hasta): object
    {
        return app(TurnoEspecificoService::class)->asignar(Policia::find(1), self::AGENTE, $fecha, self::$esp, $desde, $hasta, null);
    }

    private function falla(string $texto, callable $hacer): void
    {
        try {
            $hacer();
        } catch (ErrorNegocio $e) {
            $this->assertStringContainsString($texto, $e->getMessage());

            return;
        }
        $this->fail("Tenía que rechazarlo: {$texto}");
    }

    private function diaDe(string $turno): string
    {
        for ($i = 0; $i < 15; $i++) {
            [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(-18), $i);
            if ($t === $turno && $f < $this->dia(-1)) {
                return $f;
            }
        }
        $this->fail("Sin turno de {$turno}");
    }

    public function test_01_la_duracion_sale_de_las_horas(): void
    {
        $this->assertSame(90, ProlongacionService::minutosEntre('18:00', '19:30'));
        $this->assertSame(150, ProlongacionService::minutosEntre('22:30', '01:00'), 'Acaba al día siguiente');
        $this->falla('distinta de la de inicio', fn () => ProlongacionService::minutosEntre('18:00', '18:00'));
        $this->falla('Indica la hora de fin', fn () => ProlongacionService::minutosEntre('18:00', ''));
        $this->falla('Indica la hora de inicio', fn () => ProlongacionService::minutosEntre('25:00', '18:00'));
        $this->falla('no pueden superar', fn () => ProlongacionService::minutosEntre('18:00', '17:00', $this->dia(1)));
    }

    public function test_02_la_prolongacion_va_seguida_del_turno_tambien_el_de_tarde(): void
    {
        $agente = Policia::find(self::AGENTE);
        $svc = app(ProlongacionService::class);
        foreach (['dia' => ['18:00', '19:30', 0, '19:00'], 'noche' => ['06:00', '07:30', 1, '08:00']] as $turno => [$desde, $hasta, $dias, $mal]) {
            $f = $this->diaDe($turno);
            $this->falla("tiene que empezar a las {$desde}", fn () => $svc->crear($agente, $f, $turno, $mal, '20:00', 'Atestado'));
            $p = $svc->crear($agente, $f, $turno, $desde, $hasta, 'Atestado');
            $this->assertSame([90, date('Y-m-d', strtotime("{$f} +{$dias} days")), $desde, $hasta], [(int) $p->minutos, substr($p->dia_inicio, 0, 10), $p->hora_inicio, $p->hora_fin]);
            $this->puedeVer(self::AGENTE, "/prolongacion/{$p->id}")->assertSee("{$desde}–{$hasta}")->assertSee('1 h 30 min');
        }
        $this->puedeVer(self::AGENTE, '/prolongacion')->assertSee('1 h 30 min (18:00–19:30)');
    }

    public function test_02b_las_horas_especiales_se_comunican_de_cualquier_dia_y_cuando_se_quiera(): void
    {
        $agente = Policia::find(self::AGENTE);
        $svc = app(TurnoEspecificoService::class);
        // Un día libre ya pasado, sin plazo, y otro que aún no ha llegado.
        $this->puedeVer(self::AGENTE, '/turnos-especificos/nuevo')->assertSee('De cualquier día, también uno libre')->assertDontSee('dentro de plazo');
        foreach ([$this->diaLibreHolgado(self::AGENTE, $this->dia(-18)), $this->diaLibreHolgado(self::AGENTE, $this->dia(20))] as $f) {
            $this->ok(self::AGENTE, '/turnos-especificos', ['fecha' => $f, 'especialidad_id' => self::$esp, 'hora_inicio' => '09:00', 'hora_fin' => '13:00', 'motivo' => 'Instituto']);
        }
        $futura = $this->ultimo('app_solicitudes_turno_especifico');
        $this->assertSame([$f, 'pendiente_aprobacion'], [substr($futura->fecha, 0, 10), $futura->estado]);

        // Un día de trabajo, la hora de antes y la de después del turno.
        $trabajo = $this->diaDe('dia');
        $this->assertSame(60, (int) $svc->crear($agente, $trabajo, self::$esp, '05:00', '06:00', null)->minutos);
        $this->assertSame(60, (int) $svc->crear($agente, $trabajo, self::$esp, '18:00', '19:00', null)->minutos);

        // Las mismas reglas de jornada que el cuadrante, también si ya están hechas, y nunca estando ausente.
        $this->falla('de descanso y hacen falta 11 h', fn () => $svc->crear($agente, $trabajo, self::$esp, '19:00', '23:00', null));
        $ausente = $this->diaLibreHolgado(self::AGENTE, $this->dia(60));
        DB::table('app_solicitudes_baja')->insert(['solicitante_id' => self::AGENTE, 'fecha_inicio' => $ausente, 'fecha_fin' => $ausente, 'estado' => 'aprobada']);
        $this->falla('estás de baja', fn () => $svc->crear($agente, $ausente, self::$esp, '09:00', '10:00', null));
        DB::table('app_solicitudes_baja')->delete();

        // Al aprobar unas que aún no han llegado se vuelve a mirar; su hoja, desde que empiezan.
        DB::table('app_solicitudes_baja')->insert(['solicitante_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'estado' => 'aprobada']);
        $this->falla('está de baja', fn () => $svc->aprobar(Policia::find(1), (int) $futura->id));
        DB::table('app_solicitudes_baja')->delete();
        $svc->aprobar(Policia::find(1), (int) $futura->id);
        $hoja = app(HojaHorasExtraService::class);
        $this->assertFalse($hoja::rellenable($hoja->asignacion('especifico', (int) $futura->id, self::AGENTE)));
    }

    public function test_03_las_horas_especiales_no_se_pueden_pisar(): void
    {
        $agente = Policia::find(self::AGENTE);
        $svc = app(TurnoEspecificoService::class);
        $f = $this->diaDe('dia');
        $this->falla('Tienes turno en el cuadrante el '.Fechas::corta($f).' de 06:00 a 18:00: las horas se pisan', fn () => $svc->crear($agente, $f, self::$esp, '16:00', '19:00', null));
        $s = $svc->crear($agente, $f, self::$esp, '18:30', '20:00', null);
        $this->assertSame([90, '18:30', '20:00'], [(int) $s->minutos, $s->hora_inicio, $s->hora_fin]);
        $this->falla('un servicio especial', fn () => $svc->crear($agente, $f, self::$esp, '19:00', '21:00', null));
        $this->falla('un servicio especial', fn () => app(ProlongacionService::class)->crear($agente, $f, 'dia', '18:00', '19:00', 'Atestado'));
        // Corregirlo no choca consigo mismo.
        $s = $svc->editar($agente, (int) $s->id, $f, self::$esp, '18:30', '21:00', null);
        $this->assertSame([150, '21:00'], [(int) $s->minutos, $s->hora_fin]);
        $this->puedeVer(self::AGENTE, "/turnos-especificos/{$s->id}")->assertSee('18:30–21:00')->assertSee('2 h 30 min');

        $svc->aprobar(Policia::find(1), (int) $s->id);
        $a = app(HojaHorasExtraService::class)->asignacion('especifico', (int) $s->id, self::AGENTE);
        $this->assertSame('VioGén · 18:30–21:00', HojaHorasExtraService::textoTurno($a));
        $this->assertSame('21:00', HojaHorasExtraService::fin($a)->format('H:i'));
    }

    public function test_04_despues_de_la_tarde_se_reportan_con_la_fecha_del_dia_siguiente(): void
    {
        $f = date('Y-m-d', strtotime($this->diaDe('noche').' +1 day'));
        $s = app(TurnoEspecificoService::class)->crear(Policia::find(self::AGENTE), $f, self::$esp, '06:00', '08:00', null);
        $this->assertSame(120, (int) $s->minutos);
    }

    public function test_05_un_turno_especial_asignado_y_un_turno_extra_siguen_las_reglas_de_jornada(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(30));
        $agente = Policia::find(self::AGENTE);
        $motivo = fn (string $turno) => app(TurnoExtraService::class)->validar($f, $turno, $agente)['motivo'] ?? null;
        $s = $this->especial($f, '08:00', '10:00');
        $especial = 'Tiene un servicio especial el '.Fechas::corta($f).' de 08:00 a 10:00: ';
        $this->assertNull($motivo('extra@11:00-14:00'), 'De 8 a 14, 6 h en total');
        $this->assertSame("{$especial}las horas se pisan", $motivo('dia'));
        $this->assertSame("{$especial}las horas se pisan", $motivo('extra@09:00-12:00'));
        $this->assertSame("{$especial}solo habría 8 h de descanso y hacen falta 11 h", $motivo('noche'));

        app(TurnoEspecificoService::class)->cancelar(Policia::find(1), (int) $s->id, 'Ya no hace falta');
        $this->assertNull($motivo('dia'), 'Cancelado, ya no cuenta');
    }

    public function test_06_no_se_asigna_un_turno_especial_que_no_encaja_con_lo_que_ya_tiene(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(50));
        $svc = app(TurnoExtraService::class);
        $admin = Policia::find(1);
        $id = $svc->crear($admin, ['fecha' => $f, 'modalidad' => 'turno12', 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $svc->asignar($admin, $id, self::AGENTE, true);
        $this->falla('se pisan', fn () => $this->especial($f, '17:00', '19:00'));
        $this->falla('17 h seguidas', fn () => $this->especial($f, '18:00', '23:00'));
        $this->falla('de descanso', fn () => $this->especial($f, '22:00', '23:00'));
        $this->assertSame(120, (int) $this->especial($f, '18:00', '20:00')->minutos);
        $this->assertSame(0, DB::table('app_solicitudes_turno_especifico')->where('minutos', '!=', 120)->count(), 'Lo rechazado no se guarda');
    }

    public function test_07_lo_registrado_antes_sin_horas_se_sigue_viendo_y_se_completa_al_editarlo(): void
    {
        $f = $this->diaDe('dia');
        $id = (int) DB::table('app_solicitudes_prolongacion')->insertGetId(['solicitante_id' => self::AGENTE, 'creado_por_id' => self::AGENTE, 'fecha' => $f, 'turno' => 'dia',
            'minutos' => 60, 'motivo' => 'Atestado', 'estado' => 'aprobada', 'creado_en' => now()]);
        $this->puedeVer(self::AGENTE, "/prolongacion/{$id}")->assertSee('1 h')->assertDontSee('Horario:');
        $this->puedeVer(1, "/prolongacion/{$id}/editar")->assertSee('Se guardó sin horas: solo se sabe que fueron 1 h.');
        $this->assertStringContainsString('hora de fin', $this->rechazado(1, "/prolongacion/{$id}/editar", ['fecha' => $f, 'turno' => 'dia', 'hora_inicio' => '18:00', 'motivo' => 'Atestado']));
        $this->ok(1, "/prolongacion/{$id}/editar", ['fecha' => $f, 'turno' => 'dia', 'hora_inicio' => '18:00', 'hora_fin' => '19:00', 'motivo' => 'Atestado']);
        $this->puedeVer(self::AGENTE, "/prolongacion/{$id}")->assertSee('18:00–19:00');
    }

    public function test_08_el_formulario_recibe_a_que_hora_acaba_el_turno(): void
    {
        $f = $this->diaDe('noche');
        $this->puedeVer(self::AGENTE, "/prolongacion/turnos?fecha={$f}")->assertJsonFragment(['value' => 'noche', 'inicio' => '18:00', 'fin' => '06:00']);
        $this->puedeVer(self::AGENTE, '/prolongacion/nueva')->assertSee('Hora de inicio')->assertSee('Hora de fin')->assertDontSee('Minutos');
    }
}
