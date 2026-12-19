<?php

namespace Tests\E2E;

use App\Http\Controllers\NotaDiaController;
use Illuminate\Support\Facades\DB;

/**
 * Notas personales en «Mi cuadrante», el botoncito de festivo del carrusel de Inicio y las etiquetas de rol de arriba.
 */
class NotasDiaTest extends E2ETestCase
{
    private const AGENTE = 4;

    private const OTRO = 5;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(40), 'fase' => 0]);
    }

    private function nota(int $pid, string $fecha): ?object
    {
        return DB::table(NotaDiaController::TABLA)->where('policia_id', $pid)->where('fecha', $fecha)->orderByDesc('id')->first();
    }

    public function test_el_agente_apunta_varias_notas_en_un_dia_y_el_calendario_lo_marca(): void
    {
        $f = $this->dia(10);
        $mes = substr($f, 0, 7);
        $antes = substr_count($this->puedeVer(self::AGENTE, "/cuadrante?mine=1&mes={$mes}")->getContent(), 'class="mi-cal-nota"');

        $this->como(self::AGENTE)->post('/cuadrante/notas', ['fecha' => $f, 'texto' => 'Llevar el uniforme de gala'])
            ->assertRedirect(route('cuadrante', ['mine' => 1, 'mes' => $mes, 'dia' => $f]));
        $this->ok(self::AGENTE, '/cuadrante/notas', ['fecha' => $f, 'texto' => 'Cambiar con el 105']);
        $this->assertSame(2, DB::table(NotaDiaController::TABLA)->where('policia_id', self::AGENTE)->where('fecha', $f)->count());

        // Un solo símbolo para el día, aunque tenga dos notas; y las dos salen al abrirlo.
        $html = $this->puedeVer(self::AGENTE, "/cuadrante?mine=1&mes={$mes}&dia={$f}")->assertSee('Mis notas de este día')->getContent();
        $this->assertSame($antes + 1, substr_count($html, 'class="mi-cal-nota"'));
        $this->assertStringContainsString('Llevar el uniforme de gala', $html);
        $this->assertStringContainsString('Cambiar con el 105', $html);
        $this->assertStringContainsString('var diaAbierto = "'.$f.'"', $html, 'Vuelve con el día abierto');
    }

    public function test_solo_las_ve_y_las_cambia_quien_las_escribe(): void
    {
        $f = $this->dia(12);
        $this->ok(self::AGENTE, '/cuadrante/notas', ['fecha' => $f, 'texto' => 'Nota privada del 103']);
        $n = $this->nota(self::AGENTE, $f);

        $this->como(self::OTRO)->get('/cuadrante?mine=1&mes='.substr($f, 0, 7))->assertDontSee('Nota privada del 103');
        $this->como(1)->get('/cuadrante?mes='.substr($f, 0, 7))->assertDontSee('Nota privada del 103');
        $this->como(self::OTRO)->post("/cuadrante/notas/{$n->id}", ['texto' => 'Cambiada'])->assertNotFound();
        $this->como(self::OTRO)->post("/cuadrante/notas/{$n->id}/borrar")->assertNotFound();
        $this->assertSame('Nota privada del 103', DB::table(NotaDiaController::TABLA)->where('id', $n->id)->value('texto'));

        $this->ok(self::AGENTE, "/cuadrante/notas/{$n->id}", ['texto' => 'Nota corregida']);
        $this->assertSame('Nota corregida', DB::table(NotaDiaController::TABLA)->where('id', $n->id)->value('texto'));
        $this->ok(self::AGENTE, "/cuadrante/notas/{$n->id}/borrar");
        $this->assertNull($this->nota(self::AGENTE, $f));
    }

    public function test_una_nota_vacia_o_demasiado_larga_no_se_guarda(): void
    {
        $f = $this->dia(14);
        $this->rechazado(self::AGENTE, '/cuadrante/notas', ['fecha' => $f, 'texto' => '   ']);
        $this->rechazado(self::AGENTE, '/cuadrante/notas', ['fecha' => $f, 'texto' => str_repeat('a', 501)]);
        $this->rechazado(self::AGENTE, '/cuadrante/notas', ['fecha' => 'mañana', 'texto' => 'Algo']);
        $this->assertNull($this->nota(self::AGENTE, $f));
    }

    public function test_el_festivo_del_carrusel_es_un_boton_que_dice_que_fiesta_es(): void
    {
        $f = $this->dia(2);
        $this->guardarReglas(['diasEspeciales' => [['fecha' => $f, 'tipo' => 'festivo', 'etiqueta' => 'Sant Antoni']]]);
        $html = $this->puedeVer(1, '/inicio')->getContent();
        $this->assertMatchesRegularExpression('#<details class="dotacion-festivo">\s*<summary>Festivo</summary>\s*<div class="dotacion-festivo-nombre">Festivo: Sant Antoni</div>#u', $html);
        $this->assertStringNotContainsString('>★</span>', $html);
    }

    public function test_arriba_salen_todas_las_etiquetas_de_rol_que_tiene(): void
    {
        $etiquetas = fn (int $pid) => preg_match_all('#<span class="nav-rol-badge[^"]*"[^>]*>([^<]+)</span>#u', $this->puedeVer($pid, '/inicio')->getContent(), $m) ? $m[1] : [];

        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => []]]);
        $this->assertSame(['Admin'], $etiquetas(1));
        $this->assertSame(['Supervisor'], $etiquetas(2));
        $this->assertSame([], $etiquetas(self::AGENTE));

        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [1, self::AGENTE]]]);
        $this->assertSame(['Admin', 'Resp. cuadrante'], $etiquetas(1));
        $this->assertSame(['Resp. cuadrante'], $etiquetas(self::AGENTE));
    }

    public function test_ningun_error_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
