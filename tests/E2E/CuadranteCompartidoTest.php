<?php

namespace Tests\E2E;

use App\Http\Controllers\CuadranteController;
use Illuminate\Support\Facades\DB;

/**
 * Link para compartir «Mi cuadrante» con un PIN: crearlo, abrirlo sin sesión, cambiar el PIN y borrarlo.
 */
class CuadranteCompartidoTest extends E2ETestCase
{
    private const AGENTE = 4;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(40), 'fase' => 0]);
    }

    private function enlace(): ?object
    {
        return CuadranteController::enlaceDe(self::AGENTE);
    }

    /** Vuelve a ser un visitante sin sesión ni cookies. */
    private function visitante(): static
    {
        auth()->forgetGuards();
        $this->flushSession();

        return $this->withCredentials()->withUnencryptedCookies([]);
    }

    public function test_el_agente_crea_el_link_y_quien_tiene_el_pin_ve_su_calendario(): void
    {
        $this->puedeVer(self::AGENTE, '/cuadrante?mine=1')->assertSee('Generar un link con PIN para compartir tu cuadrante');
        $this->como(self::AGENTE)->post('/cuadrante/enlace', ['pin_enlace' => '12'])->assertSessionHasErrors('pin_enlace');
        $this->assertNull($this->enlace());

        $this->ok(self::AGENTE, '/cuadrante/enlace', ['pin_enlace' => '4321']);
        $e = $this->enlace();
        $this->assertNotNull($e);
        $this->assertNotSame('4321', $e->pin_hash, 'El PIN no se guarda tal cual');
        $url = route('compartido', $e->token);
        $this->puedeVer(self::AGENTE, '/cuadrante?mine=1')->assertSee('Ver, cambiar el PIN o borrar el link para compartir')->assertSee($url, false);

        // Sin el PIN no se ve el calendario.
        $this->visitante()->get($url)->assertOk()->assertSee('Escribe el PIN que te ha dado el agente')->assertDontSee('mi-cal-table');
        $this->visitante()->post(route('compartido.pin', $e->token), ['pin' => '0000'])->assertSessionHasErrors('pin');

        $r = $this->visitante()->post(route('compartido.pin', $e->token), ['pin' => '4321']);
        $r->assertRedirect($url)->assertSessionHasNoErrors();
        $cookie = collect($r->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'cuadrante_compartido_'));
        $this->assertNotNull($cookie, 'Recuerda el PIN en el dispositivo');

        $html = $this->visitante()->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get($url)->assertOk()
            ->assertSee('Cuadrante de Nº 103')->assertSee('mi-cal-table', false)->getContent();
        $this->assertStringNotContainsString('Mis notas de este día', $html);
        $this->assertStringNotContainsString('mi-cal-tocable', $html, 'Solo para consultar');
    }

    public function test_cambiar_el_pin_vuelve_a_pedirlo_y_borrar_el_link_lo_anula(): void
    {
        $this->ok(self::AGENTE, '/cuadrante/enlace', ['pin_enlace' => '1111']);
        $e = $this->enlace();
        $url = route('compartido', $e->token);
        $cookie = collect($this->visitante()->post(route('compartido.pin', $e->token), ['pin' => '1111'])->headers->getCookies())
            ->first(fn ($c) => str_starts_with($c->getName(), 'cuadrante_compartido_'));

        $this->ok(self::AGENTE, '/cuadrante/enlace', ['pin_enlace' => '22223333']);
        $this->assertSame($e->token, $this->enlace()->token, 'Cambiar el PIN no cambia el link');
        $this->visitante()->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get($url)->assertOk()->assertSee('Escribe el PIN que te ha dado el agente');

        $this->ok(self::AGENTE, '/cuadrante/enlace/borrar');
        $this->assertNull($this->enlace());
        $this->visitante()->get($url)->assertNotFound();
    }

    public function test_un_agente_desactivado_no_se_ve_por_el_link(): void
    {
        $this->ok(self::AGENTE, '/cuadrante/enlace', ['pin_enlace' => '5555']);
        DB::table('policias')->where('id', self::AGENTE)->update(['activo' => false]);
        $this->visitante()->get(route('compartido', $this->enlace()->token))->assertNotFound();
        DB::table('policias')->where('id', self::AGENTE)->update(['activo' => true]);
    }

    /**
     * El botón «PDF» genera el PDF en el navegador (html2pdf) y lo descarga en una sola hoja, también en el móvil.
     * Antes creaba la hoja con `pdf.constructor`, que no es jsPDF: fallaba siempre y caía en window.print()
     * (en el ordenador salía el diálogo de imprimir y en el móvil no pasaba nada).
     */
    public function test_el_boton_pdf_descarga_el_mes_en_una_hoja_sin_depender_de_imprimir(): void
    {
        $mes = substr($this->dia(0), 0, 7);
        $html = $this->puedeVer(self::AGENTE, '/cuadrante?mine=1&mes='.$mes)
            ->assertSee('id="cuad-pdf"', false)
            ->assertSee('data-archivo="Cuadrante 103 '.$mes.'.pdf"', false)
            ->assertSee('html2pdf.bundle.min.js', false)
            ->getContent();

        $this->assertStringContainsString("doc.addPage('a4', orientacion)", $html, 'Una sola hoja A4 con la orientación del botón');
        $this->assertStringContainsString("doc.save(btn.getAttribute('data-archivo'))", $html, 'Descarga el PDF con el nombre del botón');
        $this->assertStringNotContainsString('pdf.constructor', $html, 'jsPDF no se puede crear así: el PDF fallaría y solo quedaría imprimir');
    }
}
