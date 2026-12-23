<?php

namespace Tests\E2E;

use App\Http\Controllers\CuadranteController;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * El selector de mes (desplegable, flechas y «?mes=») solo ofrece los años que tienen cuadrante creado, en
 * «Mi cuadrante», el cuadrante general, el link compartido y la consulta pública.
 */
class SelectorMesCuadranteTest extends E2ETestCase
{
    private const AGENTE = 4;

    private const SIN_CUADRANTE = 7;

    private const PANTALLAS = ['/cuadrante', '/cuadrante?mine=1', '/vista'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        DB::table('app_cuadrante_dias')->delete();
        DB::table('app_cuadrantes')->delete();
    }

    private function generar(string $desde, string $hasta): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $desde, 'hasta' => $hasta, 'fase' => 0]);
    }

    private function conMes(string $url, string $mes): string
    {
        return $url.(str_contains($url, '?') ? '&' : '?').'mes='.$mes;
    }

    /** @return list<string> años del desplegable; comprueba que cada uno sale con sus 12 meses */
    private function anios(TestResponse $r): array
    {
        $porAnio = collect(array_keys($r->viewData('opcionesMes')))->countBy(fn (string $mes) => substr($mes, 0, 4));
        $this->assertSame([12], $porAnio->unique()->values()->all(), 'Cada año, con sus 12 meses');

        return $porAnio->keys()->map(fn ($anio) => (string) $anio)->all();
    }

    private function assertFlecha(TestResponse $r, string $cual, bool $activa): void
    {
        $this->assertSame(1, preg_match('/<(a|button)\b[^>]*aria-label="'.$cual.'"[^>]*>/', $r->getContent(), $m), "Falta la flecha «{$cual}»");
        $this->assertSame($activa ? 'a' : 'button', $m[1], "Flecha «{$cual}»");
        $this->assertSame(! $activa, str_contains($m[0], ' disabled'), "Flecha «{$cual}»");
    }

    public function test_solo_sale_el_anio_con_cuadrante_y_las_flechas_se_paran_en_sus_extremos(): void
    {
        $this->generar('2027-01-01', '2027-12-31');
        foreach (self::PANTALLAS as $url) {
            $enero = $this->puedeVer(self::AGENTE, $this->conMes($url, '2027-01'));
            $this->assertSame(['2027'], $this->anios($enero), $url);
            $this->assertFlecha($enero, 'Mes anterior', false);
            $this->assertFlecha($enero, 'Mes siguiente', true);

            $diciembre = $this->puedeVer(self::AGENTE, $this->conMes($url, '2027-12'));
            $this->assertFlecha($diciembre, 'Mes anterior', true);
            $this->assertFlecha($diciembre, 'Mes siguiente', false);
        }
    }

    public function test_un_mes_de_un_anio_sin_cuadrante_abre_el_mes_por_defecto(): void
    {
        $this->generar('2027-01-01', '2027-12-31');
        foreach (self::PANTALLAS as $url) {
            foreach (['2026-12', '2028-01', '2030-05', '2027-13', 'hola'] as $mes) {
                $this->assertSame('2027-01', $this->puedeVer(self::AGENTE, $this->conMes($url, $mes))->viewData('vista')['mes'], "{$url} con {$mes}");
            }
        }
        $this->assertSame('2027-01', $this->puedeVer(self::AGENTE, '/cuadrante?mes[]=2027-05')->viewData('vista')['mes']);
    }

    public function test_un_agente_sin_cuadrante_propio_ve_los_mismos_anios(): void
    {
        $this->generar('2027-01-01', '2027-12-31');
        $r = $this->puedeVer(self::SIN_CUADRANTE, '/cuadrante?mine=1');
        $this->assertSame(['2027'], $this->anios($r));
        $this->assertSame('2027-01', $r->viewData('vista')['mes']);
    }

    public function test_al_crear_otro_anio_sale_y_se_pasa_de_uno_a_otro(): void
    {
        $this->generar('2027-12-01', '2028-01-31');
        foreach (self::PANTALLAS as $url) {
            $r = $this->puedeVer(self::AGENTE, $this->conMes($url, '2027-12'));
            $this->assertSame(['2027', '2028'], $this->anios($r), $url);
            $this->assertFlecha($r, 'Mes siguiente', true);
        }
    }

    public function test_sin_ningun_cuadrante_sale_solo_el_anio_actual(): void
    {
        foreach (self::PANTALLAS as $url) {
            $r = $this->puedeVer(self::AGENTE, $url);
            $this->assertSame(['2026'], $this->anios($r), $url);
            $this->assertSame('2026-12', $r->viewData('vista')['mes'], $url);
        }
    }

    public function test_el_link_compartido_tiene_los_mismos_limites(): void
    {
        $this->generar('2027-01-01', '2027-12-31');
        $this->ok(self::AGENTE, '/cuadrante/enlace', ['pin_enlace' => '4321']);
        $token = CuadranteController::enlaceDe(self::AGENTE)->token;
        $cookie = collect($this->post(route('compartido.pin', $token), ['pin' => '4321'])->headers->getCookies())
            ->first(fn ($c) => str_starts_with($c->getName(), 'cuadrante_compartido_'));

        $r = $this->withCredentials()->withUnencryptedCookie($cookie->getName(), $cookie->getValue())
            ->get(route('compartido', ['token' => $token, 'mes' => '2028-01']))->assertOk();
        $this->assertSame(['2027'], $this->anios($r));
        $this->assertSame('2027-01', $r->viewData('vista')['mes']);
        $this->assertFlecha($r, 'Mes anterior', false);
        $this->assertFlecha($r, 'Mes siguiente', true);
    }
}
