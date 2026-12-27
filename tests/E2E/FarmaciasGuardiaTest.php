<?php

namespace Tests\E2E;

use App\Services\FarmaciasGuardiaService;
use App\Support\AppState;
use App\Support\Fechas;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Farmacias de guardia: se leen de la web del Colegio de Farmacéuticos, que aquí se imita. */
class FarmaciasGuardiaTest extends E2ETestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    /** Página como la del COFIB, con sus espacios y entidades. */
    public static function pagina(string $fecha, string $dia = 'PERICAS TORRENS', string $noche = 'MESTRE MESTRE', string $zona = 'SA POBLA-B&#218;GER-CAMPANET'): string
    {
        $f = date('d/m/Y', strtotime($fecha));
        $farmacia = fn (string $n, string $tel, string $dir) => "<tr><td><a href='https://ejemplo.test' target='_blank'><img src='/x.jpg'></a><span class='lstgnom'>{$n}&nbsp;&nbsp;&nbsp;{$tel}   <br /></span>"
            ."<a class='lstgmapa' href='#'><img src='x.png' /></a><span class='lstgdir'>{$dir}          </span></td></tr>";

        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head><body><h2 id=\"ctl00_cphBody_titGuardies\">{$zona} ({$f})</h2><table id=\"tblLlistatGuardies\">"
            .($dia === '' ? '' : "<tr><td><p class='lstgtitol'>SERVEI D'URGÈNCIA DIURN de 09:00 a 22:00</p></td></tr>".$farmacia($dia, '971540360', 'PZ CONSTITUCIO, 10 - SA POBLA')
            ."<tr><td><p class='lstgtitol'>SERVEI D'URGÈNCIA NOCTURN de 22:00 a 09:00</p></td></tr>".$farmacia($noche, '971548558', "AV PRÍNCEPS D'ESPANYA, 5 A - ALCUDIA"))
            .'</table></body></html>';
    }

    /** Responde a cada fecha con la página que da $fn. */
    private function cofib(callable $fn): void
    {
        Http::fake(['www.cofib.es/*' => function ($r) use ($fn) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
            [$d, $m, $a] = explode('/', $q['data']);

            return $fn("{$a}-{$m}-{$d}", $q['z']);
        }]);
    }

    public function test_01_el_boton_esta_apagado_hasta_que_se_activa_en_configuraciones(): void
    {
        $pl = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true);
        unset($pl['meta']['rules']['dashboard']['modulos']['otros']);
        DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($pl)]);
        $this->assertFalse((new AppState)->moduloVisible('otros'));
        foreach ([1, 4] as $id) {
            $this->puedeVer($id, '/inicio')->assertDontSee('/otros"', false);
        }
        $this->noPuedeVer(4, '/otros');
        $this->noPuedeVer(4, '/farmacias-guardia');
        $datos = $this->formulario($this->puedeVer(1, '/configuraciones')->assertSee('Farmacias de guardia')->getContent(), '/configuraciones');
        $this->assertArrayNotHasKey('otros', $datos['mod']);
        $datos['mod']['otros'] = '1';
        $this->ok(1, '/configuraciones', $datos);
        $this->puedeVer(4, '/inicio')->assertSee('/otros"', false);
        $this->puedeVer(4, '/otros')->assertSee('/farmacias-guardia"', false)->assertSee('href="https://www.riacib.org/"', false);
    }

    public function test_02_sale_hoy_y_se_puede_cambiar_el_dia_y_el_municipio(): void
    {
        $this->cofib(fn (string $f, string $z) => Http::response(self::pagina($f, $z === 'Muro' ? 'FARMACIA DE MURO' : ($f === Fechas::hoy() ? 'PERICAS TORRENS' : 'RIERA MARCH'))));
        $this->puedeVer(4, '/farmacias-guardia')->assertSee('value="'.Fechas::hoy().'"', false)->assertSee('<option value="Sa Pobla" selected', false)
            ->assertSee('PERICAS TORRENS')->assertSee('tel:971540360', false)->assertSee('971 540 360')->assertSee("AV PRÍNCEPS D'ESPANYA, 5 A - ALCUDIA")
            ->assertSee('De día')->assertSee('de 22:00 a 09:00')->assertDontSee('RIERA MARCH</strong>', false);
        $this->puedeVer(4, '/farmacias-guardia?fecha='.$this->dia(5))->assertSee('RIERA MARCH')->assertDontSee('De guardia ahora');
        $this->puedeVer(4, '/farmacias-guardia?municipio=Muro')->assertSee('FARMACIA DE MURO');
        // Lo que no es una fecha o un municipio de la lista no se envía fuera.
        $this->puedeVer(4, '/farmacias-guardia?fecha=2027-02-31&municipio=Madrid')->assertSee('PERICAS TORRENS');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'Madrid') || str_contains($r->url(), '31'.rawurlencode('/').'02'));
        // Repetir una consulta no vuelve a preguntar.
        $antes = count(Http::recorded());
        $this->puedeVer(5, '/farmacias-guardia?fecha='.$this->dia(5));
        $this->assertCount($antes, Http::recorded());
    }

    public function test_03_de_madrugada_sigue_la_guardia_de_la_noche_anterior(): void
    {
        $ayer = $this->dia(-1);
        $this->cofib(fn (string $f) => Http::response(self::pagina($f, 'DE DIA', $f === $ayer ? 'NOCHE DE AYER' : 'NOCHE DE HOY')));
        $svc = app(FarmaciasGuardiaService::class);
        $nombres = fn (string $hora): array => array_map(fn (array $s) => $s['farmacias'][0]['nombre'], $svc->ahora('Sa Pobla', new \DateTimeImmutable(Fechas::hoy()." {$hora}", Fechas::tz())));
        $this->assertSame([['NOCHE DE AYER'], ['NOCHE DE AYER'], ['DE DIA'], ['NOCHE DE HOY']], [$nombres('02:00'), $nombres('08:59'), $nombres('09:00'), $nombres('23:30')]);
    }

    public function test_04_si_no_responde_o_cambia_de_formato_no_ensena_nada_equivocado(): void
    {
        $this->cofib(fn (string $f, string $z) => match ($z) {
            'Inca' => Http::response('', 503),
            'Muro' => Http::response('<html><body>Web nueva</body></html>'),
            'Selva' => Http::response(self::pagina('2020-01-01', 'DE OTRO DIA')),
            'Artà' => Http::failedConnection(),
            default => Http::response(self::pagina($f, '')),
        });
        foreach (['Inca', 'Muro', 'Selva', 'Artà'] as $z) {
            $this->puedeVer(4, '/farmacias-guardia?municipio='.rawurlencode($z))->assertSee('no se han podido consultar')->assertSee('Abrir la web del COFIB')->assertDontSee('DE OTRO DIA');
        }
        $this->puedeVer(4, '/farmacias-guardia')->assertSee('todavía no están publicadas');
    }

    public function test_06_el_municipio_por_defecto_se_elige_en_configuraciones(): void
    {
        $this->cofib(fn (string $f, string $z) => Http::response(self::pagina($f, "FARMACIA DE {$z}")));
        $datos = $this->formulario($this->puedeVer(1, '/configuraciones')->assertSee('Municipio que sale al entrar')->getContent(), '/configuraciones');
        $this->assertSame('Sa Pobla', $datos['farmacias_municipio']);
        $this->rechazado(1, '/configuraciones', ['farmacias_municipio' => 'Madrid'] + $datos);
        $this->ok(1, '/configuraciones', ['farmacias_municipio' => 'Pollença'] + $datos);
        $this->puedeVer(4, '/farmacias-guardia')->assertSee('FARMACIA DE Pollença')->assertSee('<option value="Pollença" selected', false);
        $this->puedeVer(4, '/farmacias-guardia?municipio=Sa%20Pobla')->assertSee('FARMACIA DE Sa Pobla');
        $this->ok(1, '/configuraciones', $datos);
    }

    public function test_05_guardia_de_24_horas(): void
    {
        $f = Fechas::hoy();
        $s = FarmaciasGuardiaService::leer(str_replace("SERVEI D'URGÈNCIA DIURN de 09:00 a 22:00", "SERVEI D'URGÈNCIA (09:00 - 09:00)", self::pagina($f)), $f);
        $this->assertSame(['Las 24 horas', 'de 09:00 a 09:00'], [$s[0]['titulo'], $s[0]['horario']]);
        $this->assertSame(['nombre' => 'PERICAS TORRENS', 'telefono' => '971540360', 'direccion' => 'PZ CONSTITUCIO, 10 - SA POBLA'], $s[0]['farmacias'][0]);
    }
}
