<?php

namespace Tests\E2E;

use App\Services\CopiaBaseService;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** Copia diaria de la base en Google Drive (con un Drive de mentira). El dump se carga en otra base del MySQL local para ver que sirve. */
class CopiaBaseTest extends E2ETestCase
{
    private const RECUPERADA = 'plsapobla_copia_recuperada_pruebas';

    /** Lo último que se ha subido al Drive de mentira. */
    private string $subido = '';

    /** @var list<string> */
    private array $borrados = [];

    private string $archivo = '';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table(CopiaBaseService::TABLA)->delete();
        $this->archivo = (string) tempnam(sys_get_temp_dir(), 'prueba');
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        DB::statement('DROP DATABASE IF EXISTS '.self::RECUPERADA);
        Schema::dropIfExists('prueba_tipos');
        parent::tearDown();
    }

    private function configurar(): void
    {
        config(['services.google_drive' => ['client_id' => 'id', 'client_secret' => 'secreto', 'refresh_token' => 'permiso']]);
    }

    /** @param  list<array{id: string, name: string, appProperties: array<string, string>}>  $copias */
    private function drive(array $copias = [], bool $corrompe = false): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) use ($copias, $corrompe) {
            $url = urldecode($r->url());
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'acceso']);
            }
            if ($r->method() === 'DELETE') {
                $this->borrados[] = basename($url);

                return Http::response('', 204);
            }
            if ($r->method() === 'PUT') {
                $this->subido = $r->body();

                return Http::response(['id' => 'nueva', 'md5Checksum' => $corrompe ? 'otro' : md5($this->subido)]);
            }
            if ($r->method() === 'GET') {
                return Http::response(['files' => str_contains($url, "value='copia'") ? $copias : []]);
            }

            return str_contains($url, '/upload/') ? Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/sesion']) : Http::response(['id' => 'carpeta']);
        });
    }

    public function test_la_copia_subida_se_recupera_identica_en_otra_base(): void
    {
        DB::statement('CREATE TABLE prueba_tipos (id INT PRIMARY KEY, texto MEDIUMTEXT, crudo VARBINARY(20), num DECIMAL(12,4), flo FLOAT, dob DOUBLE, bits BIT(6), js JSON COMMENT "no es GENERATED ALWAYS AS (no)", cuando TIMESTAMP NULL, doble INT GENERATED ALWAYS AS (id * 2) STORED)');
        $insertar = 'INSERT INTO prueba_tipos (id, texto, crudo, num, flo, dob, bits, js, cuando) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)';
        DB::insert($insertar, [0, "Línea 1\nLínea 2\r\n'comillas' \"dobles\" \\ barra; -- 🚓", "\x00\xff\n'", '1234.5678', 0.1, 0.1234567890123456, 5, '{"a": "ñ\\n"}', '2026-07-01 10:00:00']);
        DB::insert($insertar, [1, '', '', null, null, null, null, null, null]);
        DB::insert($insertar, [2, str_repeat('ñandú ', 300000), null, '-1', -2.5, 1e100, 1, '[]', '2026-12-24 04:00:00']);
        $this->configurar();
        $this->drive();

        $this->artisan('copia:base')->assertSuccessful();

        // Un .sql.gz normal, con una sentencia por línea: se carga tal cual en una base nueva.
        $sql = (string) gzdecode($this->subido);
        DB::statement('CREATE DATABASE '.self::RECUPERADA.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo = DB::connectUsing('copia_prueba', ['database' => self::RECUPERADA] + config('database.connections.mysql'), true)->getPdo();
        foreach (explode("\n", $sql) as $linea) {
            if ($linea !== '' && ! str_starts_with($linea, '--')) {
                $pdo->exec($linea);
            }
        }
        unset($pdo);
        DB::purge('copia_prueba');
        $tablas = array_column(Schema::getTables(DB::getDatabaseName()), 'name');
        $this->assertGreaterThan(20, count($tablas));
        foreach (array_diff($tablas, ['cache', 'cache_locks', 'sessions', CopiaBaseService::TABLA]) as $tabla) {
            $suma = fn (string $base) => (array) DB::selectOne("CHECKSUM TABLE `{$base}`.`{$tabla}`");
            $this->assertSame($suma(DB::getDatabaseName())['Checksum'], $suma(self::RECUPERADA)['Checksum'], "La tabla {$tabla} no se ha recuperado igual");
        }
        $this->assertSame(4, (int) DB::table(self::RECUPERADA.'.prueba_tipos')->where('id', 2)->value('doble'));
    }

    public function test_una_copia_cortada_no_se_da_por_buena(): void
    {
        $copias = app(CopiaBaseService::class);
        $copias->exportar($this->archivo);
        $this->assertGreaterThan(20, $copias->comprobar($this->archivo)['tablas']);

        file_put_contents($this->archivo, substr((string) file_get_contents($this->archivo), 0, -500));
        $this->expectException(RuntimeException::class);
        $copias->comprobar($this->archivo);
    }

    public function test_se_guardan_treinta_dias_y_la_primera_de_cada_mes_durante_un_ano(): void
    {
        $copias = [];
        for ($i = 0; $i < 500; $i++) {
            $fecha = date('Y-m-d', strtotime("2026-12-24 -{$i} days"));
            $copias[] = ['id' => $fecha, 'nombre' => $fecha, 'fecha' => $fecha];
        }
        $copias[] = ['id' => 'rara', 'nombre' => 'rara', 'fecha' => ''];
        $quedan = array_values(array_diff(array_column($copias, 'id'), array_column(CopiaBaseService::sobrantes($copias, '2026-12-24'), 'id')));

        $this->assertSame('2026-12-24', $quedan[0]);
        $this->assertContains('2026-11-24', $quedan);
        $this->assertNotContains('2026-11-23', $quedan);
        $this->assertContains('2026-11-01', $quedan);
        $this->assertContains('2025-12-01', $quedan);
        $this->assertNotContains('2025-11-01', $quedan);
        $this->assertContains('rara', $quedan);
        $this->assertCount(31 + 12 + 1, $quedan);
    }

    public function test_solo_borra_las_antiguas_si_la_nueva_ha_llegado_bien(): void
    {
        $this->configurar();
        $vieja = fn (string $id, string $fecha) => ['id' => $id, 'name' => $id, 'appProperties' => ['plsapobla' => 'copia', 'fecha' => $fecha]];
        $copias = [$vieja('primera', '2020-01-01'), $vieja('ayer', $this->dia(-1))];

        $this->drive($copias, corrompe: true);
        $this->artisan('copia:base')->assertFailed();
        $this->assertSame(['nueva'], $this->borrados);

        $this->borrados = [];
        $this->drive($copias);
        $this->artisan('copia:base')->assertSuccessful();
        $this->assertSame(['primera'], $this->borrados);
        $this->assertSame([0, 1], DB::table(CopiaBaseService::TABLA)->orderBy('id')->pluck('ok')->map(fn ($v) => (int) $v)->all());
    }

    public function test_el_admin_ve_las_copias_hace_una_y_se_le_avisa_si_faltan(): void
    {
        foreach ([2, 3] as $agente) {
            $this->noPuedeVer($agente, '/copias-base');
            $this->rechazado($agente, '/copias-base');
            $this->puedeVer($agente, '/inicio')->assertDontSee(route('copias-base'), false);
        }
        // Sin configurar no molesta en Inicio; la página dice qué falta.
        $this->puedeVer(1, '/inicio')->assertSee('Copias de la base')->assertDontSee('sin copia de la base');
        $this->puedeVer(1, '/copias-base')->assertSee('GOOGLE_DRIVE_REFRESH_TOKEN')->assertDontSee('Hacer copia ahora');

        $this->configurar();
        $this->puedeVer(1, '/inicio')->assertSee('aún no se ha hecho ninguna copia');
        $this->drive();
        $this->ok(1, '/copias-base');
        $this->puedeVer(1, '/copias-base')->assertSee('Correcta')->assertSee(' MB')->assertSee('Hacer copia ahora');
        $this->puedeVer(1, '/inicio')->assertDontSee('sin copia de la base')->assertDontSee('ninguna copia');

        DB::table(CopiaBaseService::TABLA)->update(['hecha_en' => gmdate('Y-m-d H:i:s', time() - 3 * 86400 - 60)]);
        $this->puedeVer(1, '/inicio')->assertSee('días sin copia de la base de datos');
        $this->puedeVer(1, '/pendientes')->assertSee('días sin copia de la base de datos')->assertSee('Ver copias');
        $this->puedeVer(2, '/inicio')->assertDontSee('sin copia de la base');
    }

    public function test_si_google_retira_el_permiso_queda_anotado_sin_ensenar_claves(): void
    {
        $this->configurar();
        Http::swap(new Factory);
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->assertStringContainsString('volver a autorizar', $this->rechazado(1, '/copias-base'));
        $this->puedeVer(1, '/copias-base')->assertSee('Falló')->assertSee('volver a autorizar')->assertDontSee('secreto');
    }
}
