<?php

namespace Tests\E2E;

use App\Support\AppState;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Support\Facades\DB;

/**
 * Configuraciones → Festivos y eventos: solo un evento marcado como «Alta asistencia» (y los festivos) impide compensar
 * el turno de tarde. Un evento normal no limita nada.
 */
class EventoAltaAsistenciaTest extends E2ETestCase
{
    private const AGENTE = 4;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(1), 'hasta' => $this->dia(120), 'fase' => 0]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_solicitudes_compensacion')->delete();
        $this->ponerDias([]);
    }

    /** @param  list<array<string, mixed>>  $dias */
    private function ponerDias(array $dias): void
    {
        $pl = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true) ?: [];
        $pl['meta']['rules']['diasEspeciales'] = $dias;
        DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($pl)]);
        $this->app->forgetScopedInstances();
    }

    /** Primera tarde del agente que no cae en viernes ni sábado. */
    private function tarde(): string
    {
        for ($i = 0; $i < 40; $i++) {
            [$f, $turno] = $this->diaTrabajo(self::AGENTE, $this->dia(20), $i);
            if (CuadranteMensual::normalizar((string) $turno) === 'noche' && ! in_array(Fechas::diaSemana($f), [5, 6], true)) {
                return $f;
            }
        }
        $this->fail('El agente no tiene tardes entre semana');
    }

    /** @return array{fecha: string, turno: string, motivo: string} */
    private function peticion(string $f): array
    {
        return ['fecha' => $f, 'turno' => 'noche', 'motivo' => ''];
    }

    /** Guarda Configuraciones con estas filas de «Festivos y eventos», como el formulario. */
    private function guardarFilas(array $filas): array
    {
        $datos = $this->formulario($this->puedeVer(1, '/configuraciones')->getContent(), '/configuraciones');
        $this->ok(1, '/configuraciones', ['dias' => $filas] + $datos);
        $this->app->forgetScopedInstances();

        return (array) app(AppState::class)->rules()['diasEspeciales'];
    }

    public function test_un_evento_normal_deja_compensar_la_tarde(): void
    {
        $f = $this->tarde();
        $this->ponerDias([['fecha' => $f, 'tipo' => 'evento', 'etiqueta' => 'Fira', 'altaAsistencia' => false]]);
        $this->ok(self::AGENTE, '/compensacion', $this->peticion($f));
        $this->assertSame($f, substr((string) $this->ultimo('app_solicitudes_compensacion')->fecha, 0, 10));
    }

    public function test_un_evento_de_alta_asistencia_o_un_festivo_no_dejan_compensar_la_tarde(): void
    {
        $f = $this->tarde();
        foreach ([
            'alta asistencia' => [['fecha' => $f, 'tipo' => 'evento', 'etiqueta' => 'Fira', 'altaAsistencia' => true]],
            'evento de antes de existir la casilla' => [['fecha' => $f, 'tipo' => 'evento', 'etiqueta' => 'Fira']],
            'festivo' => [['fecha' => $f, 'tipo' => 'festivo', 'etiqueta' => 'Sant Jaume']],
            'festivo y evento normal' => [['fecha' => $f, 'tipo' => 'evento', 'etiqueta' => 'Fira', 'altaAsistencia' => false], ['fecha' => $f, 'tipo' => 'festivo', 'etiqueta' => 'Sant Jaume']],
        ] as $caso => $dias) {
            $this->ponerDias($dias);
            $this->assertStringContainsString('no se puede compensar', $this->rechazado(self::AGENTE, '/compensacion', $this->peticion($f)), $caso);
        }
        $this->assertSame(0, DB::table('app_solicitudes_compensacion')->count());
    }

    public function test_si_se_marca_despues_de_pedirla_ya_no_se_puede_aprobar(): void
    {
        $f = $this->tarde();
        $evento = ['fecha' => $f, 'tipo' => 'evento', 'etiqueta' => 'Fira'];
        $this->ponerDias([$evento + ['altaAsistencia' => false]]);
        $this->ok(self::AGENTE, '/compensacion', $this->peticion($f));
        $id = $this->ultimo('app_solicitudes_compensacion')->id;

        $this->ponerDias([$evento + ['altaAsistencia' => true]]);
        $this->assertStringContainsString('no se puede compensar', $this->rechazado(1, "/compensacion/{$id}/aprobar"));
    }

    public function test_la_casilla_se_guarda_y_se_vuelve_a_ensenar(): void
    {
        [$a, $b, $c] = [$this->dia(30), $this->dia(31), $this->dia(32)];
        $guardados = $this->guardarFilas([
            ['fecha' => $a, 'tipo' => 'evento', 'etiqueta' => 'Concert', 'alta' => '1'],
            ['fecha' => $b, 'tipo' => 'evento', 'etiqueta' => 'Mercat'],
            ['fecha' => $c, 'tipo' => 'festivo', 'etiqueta' => 'Sant Jaume', 'alta' => '1'],
        ]);
        $this->assertSame([true, false], [$guardados[0]['altaAsistencia'], $guardados[1]['altaAsistencia']]);
        $this->assertArrayNotHasKey('altaAsistencia', $guardados[2], 'En un festivo la casilla no cuenta');

        // Volver a guardar sin tocar nada deja lo mismo.
        $filas = $this->formulario($this->puedeVer(1, '/configuraciones')->assertSee('Alta asistencia')->getContent(), '/configuraciones')['dias'];
        $this->assertSame($guardados, $this->guardarFilas($filas));

        $reglas = app(Reglas::class);
        $this->assertSame('Evento de alta asistencia: Concert', $reglas->etiquetaDiaEspecial($a));
        $this->assertSame('Evento: Mercat', $reglas->etiquetaDiaEspecial($b));
        $this->assertSame([true, false, true], array_map($reglas->esFestivoOAltaAsistencia(...), [$a, $b, $c]));
    }

    public function test_un_evento_ya_creado_sale_marcado_y_con_dos_el_mismo_dia_basta_uno(): void
    {
        $f = $this->dia(30);
        $this->ponerDias([['fecha' => $f, 'tipo' => 'evento', 'etiqueta' => 'Fira']]);
        $filas = $this->formulario($this->puedeVer(1, '/configuraciones')->getContent(), '/configuraciones')['dias'];
        $this->assertSame('1', $filas[0]['alta']);

        $guardados = $this->guardarFilas([['fecha' => $f, 'tipo' => 'evento', 'etiqueta' => 'Concert', 'alta' => '1'], ['fecha' => $f, 'tipo' => 'evento', 'etiqueta' => 'Mercat']]);
        $this->assertCount(1, $guardados);
        $this->assertTrue($guardados[0]['altaAsistencia']);
    }
}
