<?php

namespace Tests\E2E;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GuiaController;
use App\Support\AppState;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** Guías de uso: todas se abren, salen en el índice y ninguna enseña una captura que no existe. */
class GuiasTest extends E2ETestCase
{
    /** @return array<string, array{string}> */
    public static function guias(): array
    {
        return array_combine(array_keys(GuiaController::GUIAS), array_map(fn ($k) => [$k], array_keys(GuiaController::GUIAS)));
    }

    #[DataProvider('guias')]
    public function test_cada_guia_sale_en_el_indice_y_se_abre(string $clave): void
    {
        $this->puedeVer(7, '/guias')->assertSee(GuiaController::GUIAS[$clave]['titulo'])->assertSee(route('guias.show', $clave), false);
        $this->puedeVer(7, '/guias/'.$clave)->assertSee('David Uribe')->assertSee('Volver a las guías');
    }

    #[DataProvider('guias')]
    public function test_las_capturas_de_cada_guia_existen(string $clave): void
    {
        $vista = (string) file_get_contents(resource_path("views/guias/{$clave}.blade.php"));
        preg_match_all('#img="([^"]+)"|images/guias/([^\'")]+)#', $vista, $m);
        foreach (array_filter([...$m[1], ...$m[2]]) as $img) {
            $this->assertFileExists(public_path('images/guias/'.$img), "La guía «{$clave}» enseña {$img}, que no existe");
        }
    }

    /** @var array<string, mixed> Botones de Inicio tal como estaban al empezar, para dejarlos igual tras cada prueba. */
    private static array $modulosOriginales = [];

    protected function preparar(): void
    {
        $payload = json_decode((string) DB::table('cuadrante_app_state')->value('payload'), true);
        self::$modulosOriginales = array_replace(array_fill_keys(array_keys(AppState::MODULOS), null), (array) ($payload['meta']['rules']['dashboard']['modulos'] ?? []));
    }

    protected function tearDown(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => self::$modulosOriginales]]);
        parent::tearDown();
    }

    public function test_cada_guia_depende_de_botones_que_existen_y_va_en_un_apartado(): void
    {
        foreach (GuiaController::GUIAS as $clave => $g) {
            $this->assertArrayHasKey($g['grupo'], GuiaController::GRUPOS, "La guía «{$clave}» no tiene un apartado válido");
            foreach ($g['modulos'] as $modulo) {
                $this->assertArrayHasKey($modulo, AppState::MODULOS, "La guía «{$clave}» depende de un botón que no existe: {$modulo}");
            }
            $this->assertFileExists(resource_path("views/guias/{$clave}.blade.php"));
        }
    }

    public function test_con_su_boton_apagado_la_guia_no_sale_ni_se_abre(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => ['vacaciones' => false]]]);

        $this->puedeVer(7, '/guias')->assertDontSee(GuiaController::GUIAS['vacaciones']['titulo'])
            ->assertDontSee(route('guias.show', 'vacaciones'), false)
            ->assertSee(GuiaController::GUIAS['ap']['titulo']);
        $this->como(7)->get('/guias/vacaciones')->assertNotFound();
        $this->como(1)->get('/guias/vacaciones')->assertNotFound();

        $this->guardarReglas(['dashboard' => ['modulos' => ['vacaciones' => true]]]);
        $this->puedeVer(7, '/guias')->assertSee(GuiaController::GUIAS['vacaciones']['titulo']);
        $this->puedeVer(7, '/guias/vacaciones')->assertSee('Cómo pedir vacaciones');
    }

    public function test_una_guia_de_dos_botones_sale_si_queda_uno_y_pasos_basicos_sale_siempre(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => ['vestuario' => false, 'armamento' => true]]]);
        $this->puedeVer(7, '/guias/material');

        $this->guardarReglas(['dashboard' => ['modulos' => ['armamento' => false]]]);
        $this->como(7)->get('/guias/material')->assertNotFound();

        $todoApagado = array_fill_keys(array_keys(AppState::MODULOS), false);
        unset($todoApagado['guias']);
        $this->guardarReglas(['dashboard' => ['modulos' => $todoApagado]]);
        $indice = $this->puedeVer(7, '/guias')->assertSee(GuiaController::GUIAS['pasos-basicos']['titulo'])->getContent();
        $this->assertSame(1, substr_count($indice, 'class="guia-tarjeta"'), 'Con todos los botones apagados solo queda «Pasos básicos»');
    }

    public function test_con_documentacion_e_informes_apagado_no_sale_ninguna_de_sus_guias(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => ['hojasServicio' => false, 'ordenesServicio' => false, 'informeFinDeSemana' => false, 'reportes' => false, 'normativa' => false]]]);

        $inicio = $this->puedeVer(7, '/inicio')->getContent();
        $this->assertStringNotContainsString('aria-label="Documentación e informes"', $inicio, 'Inicio tampoco enseña el apartado');
        $indice = $this->puedeVer(7, '/guias')->assertDontSee('Documentación e informes')->assertDontSee('id="grupo-documentacion"', false)->getContent();
        foreach (['hojas-servicio', 'ordenes-servicio', 'informe-semanal'] as $guia) {
            $this->assertStringNotContainsString(route('guias.show', $guia), $indice, "La guía «{$guia}» no debía salir");
            $this->assertStringNotContainsString(GuiaController::GUIAS[$guia]['titulo'], $indice);
            foreach ([7, 2, 1] as $quien) {
                $this->como($quien)->get('/guias/'.$guia)->assertNotFound();
            }
        }
        // Las guías vecinas no enlazan a las ocultas.
        $this->puedeVer(7, '/guias/turnos-especificos')->assertDontSee(route('guias.show', 'hojas-servicio'), false);
    }

    /** Con botones encendidos y apagados al azar, el índice tiene justo las guías de los botones que el agente ve en Inicio. */
    public function test_las_guias_del_indice_son_las_de_los_botones_que_salen_en_inicio(): void
    {
        $modulos = array_unique(array_merge(...array_column(GuiaController::GUIAS, 'modulos')));
        foreach ([0, 1] as $vuelta) {
            $config = [];
            foreach (array_values($modulos) as $i => $m) {
                $config[$m] = ($i + $vuelta) % 2 === 0;
            }
            $this->guardarReglas(['dashboard' => ['modulos' => $config]]);
            // Solo los botones de Inicio: la cabecera enlaza siempre a las notificaciones (la campana).
            $inicio = (string) str($this->puedeVer(7, '/inicio')->getContent())->after('<main');
            $indice = $this->puedeVer(7, '/guias')->getContent();
            foreach (GuiaController::GUIAS as $clave => $g) {
                if ($g['modulos'] === []) {
                    continue;
                }
                $enInicio = collect($g['modulos'])->contains(fn ($m) => str_contains($inicio, 'href="'.DashboardController::href($m).'"'));
                $this->assertSame($enInicio, str_contains($indice, 'href="'.route('guias.show', $clave).'"'),
                    "Vuelta {$vuelta}: la guía «{$clave}» ".($enInicio ? 'debía salir' : 'no debía salir').' (sus botones: '.implode(', ', $g['modulos']).')');
            }
        }
    }

    public function test_el_indice_va_por_apartados_con_buscador_y_cada_guia_enlaza_la_anterior_y_la_siguiente(): void
    {
        $indice = $this->puedeVer(7, '/guias')->assertSee('id="guias-buscar"', false)->getContent();
        foreach (GuiaController::GRUPOS as $clave => $nombre) {
            $this->assertStringContainsString('href="#grupo-'.$clave.'"', $indice, "Falta el salto al apartado {$nombre}");
            $this->assertStringContainsString('id="grupo-'.$clave.'"', $indice);
        }

        $claves = array_keys(GuiaController::GUIAS);
        $this->puedeVer(7, '/guias/'.$claves[1])
            ->assertSee('id="guia-toc"', false)
            ->assertSee(route('guias.show', $claves[0]), false)->assertSee('Guía anterior')
            ->assertSee(route('guias.show', $claves[2]), false)->assertSee('Guía siguiente');
        $this->puedeVer(7, '/guias/'.$claves[0])->assertDontSee('Guía anterior');
    }

    public function test_la_guia_del_buzon_de_sugerencias_explica_como_enviar_y_seguir(): void
    {
        $this->puedeVer(7, '/guias/sugerencias')
            ->assertSee('Cómo usar el buzón de sugerencias')
            ->assertSee('Nueva sugerencia')->assertSee('Anónimo')->assertSee('Con mi nombre')
            ->assertSee('Enviadas')->assertSee('Lecturas')->assertSee('Recibidas');
    }

    public function test_la_guia_de_turnos_extra_explica_la_diferencia_entre_un_turno_suelto_y_todo_el_mes(): void
    {
        $this->puedeVer(7, '/guias/turnos-extra')
            ->assertSee('¿Un turno suelto o todos los del mes?')
            ->assertSee('id="suelto-o-todo-el-mes"', false)
            ->assertSee('Nadie recibe un segundo turno')
            ->assertSee('Un ejemplo')
            ->assertSee('Apuntarme a todos');
    }
}
