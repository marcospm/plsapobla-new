<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Mensajes generales con formato: el administrador da negrita, cursiva, listas, enlaces y colores con la barra del
 * editor; se guarda solo el formato permitido (nada de scripts, atributos ni enlaces raros) y la ventana del agente
 * lo enseña sin la línea de arriba («Mensaje general · fecha · editado el…»).
 */
class MensajesGeneralesFormatoTest extends E2ETestCase
{
    private const AGENTE = 3;

    private function ultimoTexto(): string
    {
        return (string) DB::table('app_mensajes_generales')->orderByDesc('id')->value('texto');
    }

    public function test_se_guarda_solo_el_formato_permitido_y_el_agente_lo_ve(): void
    {
        $this->puedeVer(1, '/mensajes-generales')->assertSee('data-mg-editor', false)->assertSee('aria-label="Negrita"', false)->assertSee('aria-label="Color rojo"', false);

        $enviado = '<div><b>Reunión</b> el <i>lunes</i> a las <u>9</u></div>'
            .'<ul><li onclick="alert(1)">Traed el chaleco</li><li><font color="#b91c1c">Puntuales</font></li></ul>'
            .'<ol><li><span style="color: rgb(29, 78, 216);">Uno</span></li><li><font color="#123456">sin color raro</font></li></ol>'
            .'<a href="https://ejemplo.com/orden">Orden</a> <a href="javascript:alert(1)">malo</a>'
            .'<script>alert("x")</script><img src=x onerror="alert(1)"><p style="position:fixed">Fin</p>';
        $this->ok(1, '/mensajes-generales', ['titulo' => 'Con formato', 'texto' => $enviado]);
        $guardado = $this->ultimoTexto();

        $this->assertSame(
            '<p><strong>Reunión</strong> el <em>lunes</em> a las <u>9</u></p>'
            .'<ul><li>Traed el chaleco</li><li><span class="mg-color-rojo">Puntuales</span></li></ul>'
            .'<ol><li><span class="mg-color-azul">Uno</span></li><li>sin color raro</li></ol>'
            .'<a href="https://ejemplo.com/orden" target="_blank" rel="noopener noreferrer">Orden</a> malo<p>Fin</p>',
            $guardado
        );

        $ventana = $this->puedeVer(self::AGENTE, '/inicio')->getContent();
        $this->assertStringContainsString('<strong>Reunión</strong>', $ventana);
        $this->assertStringContainsString('<span class="mg-color-rojo">Puntuales</span>', $ventana);
        $this->assertStringNotContainsString('alert("x")', $ventana);
        $this->assertStringNotContainsString('onerror', $ventana);
        $this->assertStringNotContainsString('mensaje-general-contador', $ventana, 'Sin la línea de arriba');
        $this->assertDoesNotMatchRegularExpression('#mensaje-general-modal.*Mensaje general\s*·#s', $ventana);
    }

    public function test_sin_formato_se_guarda_tal_cual_y_se_ve_con_sus_saltos_de_linea(): void
    {
        $this->ok(1, '/mensajes-generales', ['titulo' => 'Llano', 'texto' => "Primera línea\nSegunda <línea> & más"]);
        $this->assertSame("Primera línea\nSegunda <línea> & más", $this->ultimoTexto());
        DB::table('app_mensajes_generales')->where('titulo', '!=', 'Llano')->update(['activo' => false]);
        $html = $this->puedeVer(self::AGENTE, '/inicio')->getContent();
        $this->assertStringContainsString('Primera línea<br>', $html);
        $this->assertStringContainsString('Segunda &lt;línea&gt; &amp; más', $html);
    }

    public function test_un_mensaje_sin_texto_no_se_publica(): void
    {
        $antes = DB::table('app_mensajes_generales')->count();
        $this->assertStringContainsString('Escribe el mensaje.', $this->rechazado(1, '/mensajes-generales', ['titulo' => 'Vacío', 'texto' => '<p><br></p><div>&nbsp;</div>']));
        $this->assertSame($antes, DB::table('app_mensajes_generales')->count());
    }

    public function test_al_editar_se_ve_sin_fecha_de_edicion(): void
    {
        $this->ok(1, '/mensajes-generales', ['titulo' => 'Editable', 'texto' => 'Antes']);
        $id = (int) DB::table('app_mensajes_generales')->max('id');
        $this->ok(1, "/mensajes-generales/{$id}/editar", ['titulo' => 'Editable', 'texto' => '<b>Después</b>']);
        $this->assertSame('<strong>Después</strong>', $this->ultimoTexto());
        DB::table('app_mensajes_generales')->where('id', '!=', $id)->update(['activo' => false]);
        $ventana = $this->puedeVer(self::AGENTE, '/inicio')->getContent();
        $this->assertStringContainsString('<strong>Después</strong>', $ventana);
        $this->assertStringNotContainsString('editado el', $ventana, 'La ventana ya no dice cuándo se editó');
    }
}
