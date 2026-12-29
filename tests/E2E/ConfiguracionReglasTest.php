<?php

namespace Tests\E2E;

use App\Http\Middleware\Inactividad;
use App\Services\CambioTurnoService;
use App\Services\TurnoExtraService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Support\Facades\DB;

/**
 * Reglas que antes estaban fijas en el código y ahora se cambian en Configuraciones:
 * jornada máxima, descanso, dotación mínima, duración mínima de un turno extra e inactividad.
 */
class ConfiguracionReglasTest extends E2ETestCase
{
    private const DEFECTO = [
        'jornada' => ['maxHoras' => null, 'minHorasDescanso' => null],
        'cuadrante' => ['minPoliciasTurno' => null],
        'turnosExtra' => ['minMinutosRango' => null],
        'sesion' => ['horasInactividad' => null],
        'cambiosTurno' => ['requiereAprobacionResponsable' => null, 'minHorasAntelacion' => null],
    ];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 0]);
    }

    protected function tearDown(): void
    {
        $this->guardarReglas(self::DEFECTO);
        parent::tearDown();
    }

    /** Envía el formulario de Configuraciones tal cual sale, cambiando solo las cifras indicadas. */
    private function guardarFormulario(array $numeros): void
    {
        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        $datos = $this->formulario($html, '/configuraciones');
        foreach ($numeros as $campo => $valor) {
            $this->assertArrayHasKey($campo, $datos['n'], "El formulario no tiene el campo {$campo}");
            $datos['n'][$campo] = $valor;
        }
        $this->como(1)->post('/configuraciones', $datos);
    }

    private function reglas(): Reglas
    {
        $this->app->forgetScopedInstances();

        return app(Reglas::class);
    }

    public function test_sin_configurar_se_usan_los_valores_de_la_norma(): void
    {
        $r = $this->reglas();

        $this->assertSame(['maxHoras' => 16, 'minHorasDescanso' => 11], $r->jornada());
        $this->assertSame(3, $r->dotacionMinima());
        $this->assertSame(30, $r->turnosExtra()['minMinutosRango']);
        $this->assertSame(23, $r->horasInactividad());
    }

    public function test_las_reglas_nuevas_se_guardan_desde_configuraciones(): void
    {
        $this->guardarFormulario(['jornada_maxHoras' => '12', 'jornada_minHorasDescanso' => '10', 'cuadrante_minPoliciasTurno' => '4',
            'turnosExtra_minMinutosRango' => '60', 'sesion_horasInactividad' => '15']);

        $this->assertSame([], self::errores());
        $r = $this->reglas();
        $this->assertSame(['maxHoras' => 12, 'minHorasDescanso' => 10], $r->jornada());
        $this->assertSame(4, $r->dotacionMinima());
        $this->assertSame(60, $r->turnosExtra()['minMinutosRango']);
        $this->assertSame(15, $r->horasInactividad());
    }

    public function test_la_aprobacion_del_responsable_en_cambios_de_turno_va_por_configuracion(): void
    {
        $requiere = function (): bool {
            $this->app->forgetScopedInstances();

            return app(CambioTurnoService::class)->requiereAprobacionResponsable();
        };
        $this->assertTrue($requiere(), 'Por defecto hace falta la aprobación de un responsable');

        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        $this->assertStringContainsString('name="ct_requiere_responsable"', $html);
        $datos = $this->formulario($html, '/configuraciones');
        $this->assertSame('1', $datos['ct_requiere_responsable'] ?? null, 'Sale encendido');

        unset($datos['ct_requiere_responsable']);
        $this->como(1)->post('/configuraciones', $datos);
        $this->assertSame([], self::errores());
        $this->assertFalse($requiere(), 'Se puede apagar');

        $datos = $this->formulario($this->como(1)->get('/configuraciones')->getContent(), '/configuraciones');
        $this->assertArrayNotHasKey('ct_requiere_responsable', $datos, 'Sale apagado tras guardarlo');
        $this->como(1)->post('/configuraciones', $datos + ['ct_requiere_responsable' => '1']);
        $this->assertTrue($requiere());
    }

    public function test_una_cifra_fuera_de_rango_no_se_guarda(): void
    {
        $this->guardarFormulario(['jornada_maxHoras' => '30']);

        $this->assertStringContainsString('Jornada máxima seguida', implode(' ', self::errores()));
        $this->assertSame(16, $this->reglas()->jornada()['maxHoras']);
    }

    public function test_la_dotacion_minima_cambia_el_aviso_del_cuadrante(): void
    {
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 5]]);

        $this->como(1)->get('/cuadrante?mes='.$this->mes(30))->assertOk()->assertSee('Menos de 5 policías')->assertSee('(mínimo 5)', false);
    }

    public function test_los_turnos_extra_por_horas_respetan_la_jornada_y_el_minimo_configurados(): void
    {
        $this->guardarReglas(['jornada' => ['maxHoras' => 8], 'turnosExtra' => ['minMinutosRango' => 60]]);
        $this->reglas();

        $this->assertSame('extra@08:00-16:00', TurnoExtraService::turnoDe('rango', null, '08:00', '16:00'));
        $this->assertNegocio('no puede superar 8 horas', fn () => TurnoExtraService::turnoDe('rango', null, '08:00', '17:00'));
        $this->assertNegocio('al menos 60 minutos', fn () => TurnoExtraService::turnoDe('rango', null, '08:00', '08:30'));
    }

    public function test_la_sesion_se_cierra_tras_las_horas_configuradas(): void
    {
        $this->guardarReglas(['sesion' => ['horasInactividad' => 2]]);
        $this->reglas();

        $this->como(3)->withSession([Inactividad::CLAVE => time() - 5400])->get('/inicio')->assertOk();
        $this->como(3)->withSession([Inactividad::CLAVE => time() - 9000])->get('/inicio')->assertRedirect(route('login'));
        $this->assertGreaterThan(24 * 60, config('session.lifetime'), 'La cookie de la sesión dura más que el máximo de Configuraciones');
        $this->assertSame(['La sesión ha expirado por inactividad (más de 2 horas sin uso).'], self::errores());
    }

    public function test_las_sugerencias_de_cambio_dejan_fuera_los_turnos_sin_antelacion(): void
    {
        $this->guardarReglas(['cambiosTurno' => ['minHorasAntelacion' => 72]]);
        $limite = (new \DateTimeImmutable('now', Fechas::tz()))->modify('+72 hours');
        $pronto = null;
        $valido = null;
        for ($i = 0; $i < 40 && ($pronto === null || $valido === null); $i++) {
            [$f, $t] = $this->diaTrabajo(4, $this->dia(0), $i);
            $inicio = Fechas::inicioTurno($f, $t);
            if ($inicio < $limite && $pronto === null) {
                $pronto = [$f, $t];
            }
            if ($inicio >= $limite && $valido === null) {
                $valido = [$f, $t];
            }
        }
        $this->assertNotNull($pronto, 'El cuadrante de prueba no tiene un turno dentro de las 72 h');
        $this->assertNotNull($valido, 'El cuadrante de prueba no tiene un turno con 72 h de antelación');

        $html = $this->como(4)->get('/cambios/nueva')->assertOk()->getContent();
        $this->assertStringContainsString('min="'.$limite->format('Y-m-d').'"', $html);
        $this->assertStringContainsString('data-fecha="'.$valido[0].'"', $html);
        $turnosPronto = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', 4)->where('d.fecha', $pronto[0])->where('d.tipo', 'trabajo')->pluck('d.turno');
        $algunoATiempo = $turnosPronto->contains(fn ($t) => Fechas::inicioTurno($pronto[0], (string) $t) >= $limite);
        if (! $algunoATiempo) {
            $this->assertStringNotContainsString('data-fecha="'.$pronto[0].'"', $html);
        }

        $cerca = $this->como(4)->get('/cambios/asignaciones?fecha='.$pronto[0])->assertOk()->json();
        $this->assertNotContains($pronto[1], array_column($cerca['opciones'], 'value'));
        if (! $algunoATiempo) {
            $this->assertSame([], $cerca['opciones']);
            $this->assertStringContainsString('72', $cerca['mensaje']);
        }

        $rechazada = $this->como(4)->get('/cambios/sugerencias?fecha='.$pronto[0].'&turno='.$pronto[1])->assertOk()->json();
        $this->assertFalse($rechazada['ok']);
        $this->assertStringContainsString('72', $rechazada['motivo']);

        // El otro grupo va desfasado: si no, todo el grupo 1 trabaja y libra los mismos días y no hay intercambio.
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 3]);

        $sug = $this->como(4)->get('/cambios/sugerencias?fecha='.$valido[0].'&turno='.$valido[1])->assertOk()->json();
        $this->assertTrue($sug['ok'], $sug['motivo'] ?? '');
        $this->assertGreaterThan(0, $sug['total']);
        foreach ($sug['items'] as $item) {
            $this->assertGreaterThanOrEqual($limite->getTimestamp(), Fechas::inicioTurno($item['fecha'], $item['turno'])->getTimestamp());
        }
    }

    private function assertNegocio(string $texto, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Debía rechazarse con «{$texto}».");
        } catch (ErrorNegocio $e) {
            $this->assertStringContainsString($texto, $e->getMessage());
        }
    }
}
