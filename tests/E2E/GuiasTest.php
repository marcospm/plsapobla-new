<?php

namespace Tests\E2E;

use App\Http\Controllers\GuiaController;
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
        $this->puedeVer(7, '/guias/'.$clave)->assertSee('David Uribe')->assertSee('Tornar a les guies');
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

    public function test_la_guia_del_buzon_de_sugerencias_explica_como_enviar_y_seguir(): void
    {
        $this->puedeVer(7, '/guias/sugerencias')
            ->assertSee('Com usar la bústia de suggeriments')
            ->assertSee('Nueva sugerencia')->assertSee('Anónimo')->assertSee('Con mi nombre')
            ->assertSee('Enviadas')->assertSee('Lecturas')->assertSee('Recibidas');
    }

    public function test_la_guia_de_turnos_extra_explica_la_diferencia_entre_un_turno_suelto_y_todo_el_mes(): void
    {
        $this->puedeVer(7, '/guias/turnos-extra')
            ->assertSee('Un torn solt o tots els del mes?')
            ->assertSee('id="solt-o-tot-el-mes"', false)
            ->assertSee('Ningú no rep un segon torn')
            ->assertSee('Un exemple')
            ->assertSee('Apuntarme a todos');
    }
}
