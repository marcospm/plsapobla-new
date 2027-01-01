<?php

namespace Tests\E2E;

use App\Services\AvisosTurnoService;
use App\Services\HojaServicioService;
use App\Services\InformeFdsService;
use App\Support\Fechas;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * Avisos automáticos de cada turno, en la app: órdenes e instrucciones previstas X minutos antes de empezar (solo si hay
 * alguna), recordatorio del parte diario X minutos antes de acabar y, el domingo a las 19:30, el del informe de fin de semana.
 * Cada uno sale una sola vez y solo con su módulo activado en Configuraciones.
 */
class AvisosTurnoTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(95), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(95), 'fase' => 3]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardarReglas(['avisosTurno' => ['minutosAntesInicio' => null, 'minutosAntesFin' => null], 'informeFinDeSemana' => ['recordatorio' => ['enviar' => true, 'dia' => 0, 'hora' => '19:30']]]);
        $this->modulo('hojasServicio', true);
        $this->modulo('informeFinDeSemana', true);
        DB::table('app_notificaciones')->delete();
    }

    private function modulo(string $clave, bool $activo): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => [$clave => $activo]]]);
        $this->app->forgetScopedInstances();
    }

    /** Envía el formulario de Configuraciones tal cual sale, cambiando solo las cifras indicadas. */
    private function guardarMinutos(string $inicio, string $fin): TestResponse
    {
        $datos = $this->formulario($this->como(1)->get('/configuraciones')->assertOk()->getContent(), '/configuraciones');
        $this->assertArrayHasKey('avisosTurno_minutosAntesInicio', $datos['n']);
        $datos['n']['avisosTurno_minutosAntesInicio'] = $inicio;
        $datos['n']['avisosTurno_minutosAntesFin'] = $fin;

        return $this->como(1)->post('/configuraciones', $datos);
    }

    /** @return list<array{tipo: string, fecha: string, turno: string, destinatarios: int}> */
    private function enviar(string $momento, ?string $tipo = null): array
    {
        $this->app->forgetScopedInstances();
        $hecho = app(AvisosTurnoService::class)->enviarPendientes(new DateTimeImmutable($momento, Fechas::tz()));

        return array_values(array_filter($hecho, fn (array $a) => $tipo === null || $a['tipo'] === $tipo));
    }

    /** @return list<int> a quién le ha llegado un aviso con ese texto */
    private function avisados(string $texto): array
    {
        return DB::table('app_notificaciones')->where('message', 'like', "%{$texto}%")->orderBy('user_id')->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Primera fecha desde hoy + $desde en la que alguien trabaja ese turno.
     *
     * @return array{0: string, 1: list<int>}
     */
    private function turnoConAgentes(int $desde, string $turno): array
    {
        for ($i = $desde; $i < $desde + 8; $i++) {
            if ($ids = $this->deTurno($this->dia($i), $turno)) {
                return [$this->dia($i), $ids];
            }
        }
        $this->fail("Nadie trabaja de {$turno} desde el día {$desde}");
    }

    /** @return list<int> agentes de trabajo en ese turno */
    private function deTurno(string $f, string $turno): array
    {
        return app(HojaServicioService::class)->deTurno($f, $turno)->pluck('id')->map(fn ($v) => (int) $v)->sort()->values()->all();
    }

    public function test_01_recordatorio_del_parte_antes_de_acabar_una_sola_vez(): void
    {
        [$f, $agentes] = $this->turnoConAgentes(3, 'dia');

        // Antes de la hora configurada (60 min antes de las 18:00) no sale nada.
        $this->assertSame([], $this->enviar("{$f} 16:59", 'parte'));

        $this->assertSame([['tipo' => 'parte', 'fecha' => $f, 'turno' => 'dia', 'destinatarios' => count($agentes)]], $this->enviar("{$f} 17:00"));
        $this->assertSame($agentes, $this->avisados('recuerda rellenar el parte diario de servicio'));
        $this->assertSame(['/hojas-servicio'], DB::table('app_notificaciones')->distinct()->pluck('hash')->all());

        // No se repite en la siguiente ejecución.
        $this->assertSame([], $this->enviar("{$f} 17:10", 'parte'));
        $this->assertSame($agentes, $this->avisados('recuerda rellenar el parte diario de servicio'));

        // Sin órdenes ni instrucciones previstas, no hay aviso de inicio.
        $this->assertSame([], $this->enviar("{$f} 17:50", 'instrucciones'));
    }

    public function test_02_ordenes_e_instrucciones_antes_de_empezar(): void
    {
        [$f, $agentes] = $this->turnoConAgentes(12, 'noche');
        $ordenId = DB::table('ordenes_servicio')->insertGetId(['titulo' => 'Control de alcoholemia', 'fecha' => $f, 'archivo_nombre' => 'o.pdf', 'storage_path' => "{$f}/o.pdf", 'subido_por_id' => 1, 'creado_en' => now()]);
        $this->ok(1, '/hojas-servicio/planificar', ['turnos' => ["{$f}|noche"], 'orden_ids' => [$ordenId], 'instrucciones' => ['Vigilar la feria']]);
        DB::table('app_notificaciones')->delete();

        $this->assertSame([], $this->enviar("{$f} 17:49", 'instrucciones'));
        $this->assertSame([['tipo' => 'instrucciones', 'fecha' => $f, 'turno' => 'noche', 'destinatarios' => count($agentes)]], $this->enviar("{$f} 17:50", 'instrucciones'));
        $this->assertSame($agentes, $this->avisados('Control de alcoholemia'));
        $this->assertSame($agentes, $this->avisados('Vigilar la feria'));

        // El parte de la noche llega al día siguiente, una hora antes de las 06:00.
        $sig = date('Y-m-d', strtotime("{$f} +1 day"));
        $this->assertNotContains($f, array_column($this->enviar("{$sig} 04:59", 'parte'), 'fecha'));
        $this->assertContains(['tipo' => 'parte', 'fecha' => $f, 'turno' => 'noche', 'destinatarios' => count($agentes)], $this->enviar("{$sig} 05:00"));
    }

    public function test_03_minutos_configurables_modulo_apagado_y_retraso_de_la_tarea(): void
    {
        [$f] = $this->turnoConAgentes(20, 'dia');
        $this->ok(1, '/hojas-servicio/planificar', ['turnos' => ["{$f}|dia"], 'instrucciones' => ['Reunión a las 7']]);
        $this->guardarReglas(['avisosTurno' => ['minutosAntesInicio' => 30, 'minutosAntesFin' => 15]]);
        $this->assertSame([], $this->enviar("{$f} 05:29", 'instrucciones'));

        // Con «Hojas de servicio» apagado no sale nada; al encenderlo a tiempo, sí.
        $this->modulo('hojasServicio', false);
        $this->assertSame([], $this->enviar("{$f} 05:30"));
        $this->assertSame([], $this->enviar("{$f} 17:45"));
        $this->modulo('hojasServicio', true);
        $this->assertCount(1, $this->enviar("{$f} 05:30", 'instrucciones'));
        $this->assertSame([], $this->enviar("{$f} 17:44", 'parte'));
        $this->assertCount(1, $this->enviar("{$f} 17:45", 'parte'));

        // Si la tarea se retrasa, se envía hasta 15 minutos después de la hora; más tarde, ya no.
        $this->guardarReglas(['avisosTurno' => ['minutosAntesFin' => 0]]);
        [$g] = $this->turnoConAgentes(28, 'dia');
        $this->assertSame([$g], array_column($this->enviar("{$g} 18:14", 'parte'), 'fecha'));
        [$h] = $this->turnoConAgentes(36, 'dia');
        $this->assertSame([], $this->enviar("{$h} 18:15", 'parte'));

        $this->assertSame(0, Artisan::call('avisos:turno'));
    }

    public function test_04_configuraciones_guarda_los_minutos(): void
    {
        $this->como(1)->get('/configuraciones')->assertOk()->assertSee('Avisos automáticos del turno')->assertSee('Recordatorio del informe de fin de semana');
        $this->guardarMinutos('20', '45');
        $this->app->forgetScopedInstances();
        $this->assertSame(['minutosAntesInicio' => 20, 'minutosAntesFin' => 45], app(Reglas::class)->avisosTurno());
        $this->guardarMinutos('61', '45');
        $this->app->forgetScopedInstances();
        $this->assertSame(20, app(Reglas::class)->avisosTurno()['minutosAntesInicio'], 'Fuera de rango no se guarda');
        $this->guardarMinutos('', '');
        $this->app->forgetScopedInstances();
        $this->assertSame(['minutosAntesInicio' => 10, 'minutosAntesFin' => 60], app(Reglas::class)->avisosTurno());
    }

    public function test_05_el_domingo_a_las_19_30_se_recuerda_el_informe_semanal_a_quien_trabaja(): void
    {
        $domingos = array_values(array_filter(array_map(fn (int $i) => $this->dia($i), range(1, 85)), fn (string $f) => Fechas::diaSemana($f) === 0 && $this->deTurno($f, 'noche') !== []));
        $this->assertGreaterThanOrEqual(3, count($domingos));
        [$f, $otro, $tercero] = $domingos;
        $agentes = $this->deTurno($f, 'noche');

        // Ni antes de la hora, ni otro día, ni con el botón «Informe de fin de semana» apagado.
        $this->assertSame([], $this->enviar("{$f} 19:29", 'informe'));
        $this->assertSame([], $this->enviar(date('Y-m-d', strtotime("{$f} -1 day")).' 19:30', 'informe'));
        $this->modulo('informeFinDeSemana', false);
        $this->assertSame([], $this->enviar("{$f} 19:30", 'informe'));

        $this->modulo('informeFinDeSemana', true);
        $this->assertSame([['tipo' => 'informe', 'fecha' => $f, 'turno' => 'noche', 'destinatarios' => count($agentes)]], $this->enviar("{$f} 19:30", 'informe'));
        $this->assertSame($agentes, $this->avisados('Recuerda que hoy toca hacer el informe de fin de semana. Puedes hacerlo desde «Informe de fin de semana»'));
        $this->assertSame([], $this->enviar("{$f} 20:30", 'informe'), 'Una sola vez');

        // Si el de ese fin de semana ya está notificado, no se recuerda; si está a medias, sí.
        $viernes = InformeFdsService::rango($otro)['viernes'];
        $this->ok($agentes[0], '/informes-fin-de-semana', ['fecha_ref' => $otro, 'idioma' => 'es']);
        DB::table(InformeFdsService::TABLA)->where('fecha_viernes', $viernes)->update(['notificado_en' => now()]);
        $this->assertSame([], $this->enviar("{$otro} 19:30", 'informe'));
        DB::table(InformeFdsService::TABLA)->where('fecha_viernes', $viernes)->update(['notificado_en' => null]);
        $this->assertCount(1, $this->enviar("{$otro} 19:40", 'informe'));

        // Demasiado tarde ya no.
        $this->assertSame([], $this->enviar("{$tercero} 22:00", 'informe'));
    }

    public function test_06_el_recordatorio_del_informe_se_puede_quitar_o_cambiar_de_dia_y_hora(): void
    {
        $responsable = 3;
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [$responsable]]]);
        $url = '/informes-fin-de-semana/recordatorio';
        $elegir = fn (array $r) => ['recordatorio' => $r];
        $reglas = function (): array {
            $this->app->forgetScopedInstances();

            return app(Reglas::class)->recordatorioInforme();
        };

        // Lo ve y lo cambia el administrador o un responsable del cuadrante; un agente, no.
        $this->puedeVer(4, '/informes-fin-de-semana')->assertDontSee('Recordatorio del informe de fin de semana');
        $this->rechazado(4, $url, $elegir(['enviar' => '1', 'dia' => '3', 'hora' => '10:00']));
        foreach ([['dia' => '7', 'hora' => '10:00'], ['dia' => '3', 'hora' => '10:15'], ['dia' => '3'], []] as $mal) {
            $this->rechazado($responsable, $url, $elegir($mal));
        }
        $this->assertSame(['enviar' => true, 'dia' => 0, 'hora' => '19:30'], $reglas());
        $this->puedeVer($responsable, '/informes-fin-de-semana')->assertSee('Recordatorio del informe de fin de semana');
        $this->ok($responsable, $url, $elegir(['enviar' => '1', 'dia' => '3', 'hora' => '10:00']));
        $this->assertSame(['enviar' => true, 'dia' => 3, 'hora' => '10:00'], $reglas());

        // El miércoles a las 10:00, a quien está de día, por el fin de semana que acaba de pasar.
        $miercoles = array_values(array_filter(array_map(fn (int $i) => $this->dia($i), range(1, 85)), fn (string $f) => Fechas::diaSemana($f) === 3 && $this->deTurno($f, 'dia') !== []));
        [$f, $otro] = $miercoles;
        $this->assertSame([], $this->enviar("{$f} 09:59", 'informe'));
        $viernes = date('Y-m-d', strtotime("{$f} -5 days"));
        $this->ok($this->deTurno($f, 'dia')[0], '/informes-fin-de-semana', ['fecha_ref' => $viernes, 'idioma' => 'es']);
        DB::table(InformeFdsService::TABLA)->where('fecha_viernes', $viernes)->update(['notificado_en' => now()]);
        $this->assertSame([], $this->enviar("{$f} 10:00", 'informe'));
        DB::table(InformeFdsService::TABLA)->where('fecha_viernes', $viernes)->update(['notificado_en' => null]);
        $this->assertSame([['tipo' => 'informe', 'fecha' => $f, 'turno' => 'dia', 'destinatarios' => count($this->deTurno($f, 'dia'))]], $this->enviar("{$f} 10:00", 'informe'));

        // De madrugada es aún la noche de la víspera, y el margen puede pasar de medianoche.
        $noche = array_values(array_filter(array_map(fn (int $i) => $this->dia($i), range(1, 85)), fn (string $f) => $this->deTurno($f, 'noche') !== []))[0];
        $siguiente = date('Y-m-d', strtotime("{$noche} +1 day"));
        // Esa noche puede ser la del domingo ya avisado en la prueba anterior.
        DB::table(AvisosTurnoService::TABLA)->where('tipo', 'informe')->delete();
        $this->guardarReglas(['informeFinDeSemana' => ['recordatorio' => ['enviar' => true, 'dia' => Fechas::diaSemana($siguiente), 'hora' => '02:00']]]);
        $this->assertSame([$noche], array_column($this->enviar("{$siguiente} 02:00", 'informe'), 'fecha'));
        DB::table(AvisosTurnoService::TABLA)->where('tipo', 'informe')->delete();
        $this->guardarReglas(['informeFinDeSemana' => ['recordatorio' => ['enviar' => true, 'dia' => Fechas::diaSemana($noche), 'hora' => '23:30']]]);
        $this->assertSame([$noche], array_column($this->enviar("{$siguiente} 00:10", 'informe'), 'fecha'));

        // Desactivado desde Configuraciones, con el mismo formulario: no se envía y conserva el día y la hora.
        $this->guardarReglas(['informeFinDeSemana' => ['recordatorio' => ['enviar' => true, 'dia' => 3, 'hora' => '10:00']]]);
        $datos = $this->formulario($this->como(1)->get('/configuraciones')->assertOk()->getContent(), '/configuraciones');
        $this->assertSame(['enviar' => '1', 'dia' => '3', 'hora' => '10:00'], $datos['recordatorio']);
        unset($datos['recordatorio']['enviar']);
        $this->como(1)->post('/configuraciones', $datos)->assertSessionHasNoErrors();
        $this->assertSame(['enviar' => false, 'dia' => 3, 'hora' => '10:00'], $reglas());
        $this->assertSame([], $this->enviar("{$otro} 10:00", 'informe'));
    }
}
