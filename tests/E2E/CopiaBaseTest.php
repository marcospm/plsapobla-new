<?php

namespace Tests\E2E;

use App\Services\CopiaBaseService;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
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

    /** Lo mismo, del cuadrante en PDF. */
    private string $pdf = '';

    /** @var list<array<string, mixed>> lo que se ha pedido al empezar cada subida */
    private array $subidas = [];

    /** @var array<string, array<string, mixed>> carpetas creadas en el Drive de mentira, por id («2027/01/31») */
    private array $carpetas = [];

    /** @var array<string, string> archivo => carpeta a la que se ha movido */
    private array $movidos = [];

    /** @var list<string> */
    private array $papelera = [];

    /** @var list<string> */
    private array $borrados = [];

    private string $archivo = '';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 0]);
    }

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
    private function drive(array $copias = [], bool $corrompe = false, bool $corrompePdf = false): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) use ($copias, $corrompe, $corrompePdf) {
            $url = urldecode($r->url());
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'acceso']);
            }
            if ($r->method() === 'DELETE') {
                $this->borrados[] = basename($url);

                return Http::response('', 204);
            }
            if ($r->method() === 'PUT') {
                $esPdf = str_starts_with($r->body(), '%PDF');
                $esPdf ? $this->pdf = $r->body() : $this->subido = $r->body();

                return Http::response(['id' => $esPdf ? 'nuevo-pdf' : 'nueva', 'md5Checksum' => ($esPdf ? $corrompePdf : $corrompe) ? 'otro' : md5($r->body())]);
            }
            if ($r->method() === 'GET') {
                return Http::response(['files' => array_values(array_filter([...$copias, ...array_values($this->carpetas)], fn (array $c) => str_contains($url, "value='{$c['appProperties']['plsapobla']}'")))]);
            }
            if ($r->method() === 'PATCH') {
                $id = (string) preg_replace('~^.*/files/|\?.*$~', '', $url);
                if (! empty($r->data()['trashed'])) {
                    $this->papelera[] = $id;
                } else {
                    parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
                    $this->assertSame('raiz', $q['removeParents']);
                    $this->movidos[$id] = $q['addParents'];
                }

                return Http::response(['id' => $id]);
            }
            if (! str_contains($url, '/upload/')) {
                $id = $r->data()['appProperties']['ruta'] ?? 'raiz';
                $this->assertArrayNotHasKey($id, $this->carpetas, 'Carpeta repetida');
                $this->carpetas[$id] = ['id' => $id] + $r->data();

                return Http::response(['id' => $id]);
            }
            if (str_contains($url, '/upload/')) {
                $this->subidas[] = $r->data() + ['tipo' => $r->header('X-Upload-Content-Type')[0]];
            }

            return Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/sesion']);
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

    public function test_con_la_copia_va_el_cuadrante_en_pdf_con_una_hoja_por_mes(): void
    {
        $this->configurar();
        $vieja = fn (string $id, string $clase, string $fecha) => ['id' => $id, 'name' => $id, 'appProperties' => ['plsapobla' => $clase, 'fecha' => $fecha]];
        $this->drive([$vieja('base-vieja', 'copia', '2020-01-01'), $vieja('pdf-viejo', 'cuadrante', '2020-01-01'), $vieja('pdf-ayer', 'cuadrante', $this->dia(-1))]);
        $this->artisan('copia:base')->assertSuccessful();

        $this->assertSame(['copia', 'cuadrante'], array_column(array_column($this->subidas, 'appProperties'), 'plsapobla'));
        $this->assertSame('application/pdf', $this->subidas[1]['tipo']);
        $this->assertMatchesRegularExpression('/^cuadrante-\d{4}-\d{2}-\d{2}-\d{4}\.pdf$/', $this->subidas[1]['name']);
        $this->assertSame(['base-vieja', 'pdf-viejo'], $this->borrados);

        $meses = DB::table('app_cuadrante_dias')->selectRaw("distinct date_format(fecha, '%Y-%m') as mes")->orderBy('mes')->pluck('mes')->all();
        $this->assertNotEmpty($meses);
        $hojas = $this->hojas($this->pdf);
        $this->assertCount(count($meses), $hojas);
        foreach ($meses as $i => $mes) {
            $titulo = mb_strtoupper(CuadranteMensual::MESES[(int) substr($mes, 5)]).' '.substr($mes, 0, 4);
            $this->assertStringContainsString("({$titulo})", $hojas[$i]);
            foreach (['(101)', '(Grupo 1)', '(D de servicio)', '(Copia del '] as $texto) {
                $this->assertStringContainsString($texto, $hojas[$i]);
            }
        }
    }

    public function test_los_archivos_de_cada_dia_van_juntos_en_su_carpeta(): void
    {
        $this->configurar();
        $hoy = str_replace('-', '/', Fechas::hoy());
        $ayer = $this->dia(-1);
        $archivo = fn (string $id, string $clase, string $fecha, string $carpeta) => ['id' => $id, 'name' => $id, 'parents' => [$carpeta], 'appProperties' => ['plsapobla' => $clase, 'fecha' => $fecha]];
        $carpeta = fn (string $ruta) => ['id' => $ruta, 'name' => basename($ruta), 'appProperties' => ['plsapobla' => 'subcarpeta', 'ruta' => $ruta]];
        $this->carpetas = ['raiz' => ['id' => 'raiz', 'name' => 'Copias', 'appProperties' => ['plsapobla' => 'carpeta']]];
        foreach (['2020', '2020/01', '2020/01/01', '2020/01/02'] as $ruta) {
            $this->carpetas[$ruta] = $carpeta($ruta);
        }
        $this->drive([$archivo('suelta', 'copia', $ayer, 'raiz'), $archivo('apartada', 'copia', $ayer, 'otra-carpeta'), $archivo('rara', 'copia', '', 'raiz')]);

        $this->artisan('copia:base')->assertSuccessful();
        $this->artisan('copia:base')->assertSuccessful();

        // Dos copias el mismo día: los cuatro archivos, juntos.
        $this->assertSame(array_fill(0, 4, [$hoy]), array_column($this->subidas, 'parents'));
        $this->assertSame(['raiz'], $this->carpetas[substr($hoy, 0, 4)]['parents']);
        $this->assertSame([substr($hoy, 0, 4)], $this->carpetas[substr($hoy, 0, 7)]['parents']);
        $this->assertSame([substr($hoy, 0, 7)], $this->carpetas[$hoy]['parents']);
        $this->assertSame(substr($hoy, 8), $this->carpetas[$hoy]['name']);
        // La que estaba suelta se ordena; la que se ha movido a mano o no tiene fecha, no.
        $this->assertSame(['suelta' => str_replace('-', '/', $ayer)], $this->movidos);
        // De 2020 no queda nada: con quitar el año se va lo de dentro.
        $this->assertSame(['2020'], array_values(array_unique($this->papelera)));
        $this->assertCount(2, $this->papelera);
    }

    public function test_si_falla_el_pdf_la_copia_de_la_base_vale_y_se_avisa(): void
    {
        $this->configurar();
        $this->drive(corrompePdf: true);
        $this->artisan('copia:base')->expectsOutputToContain('El cuadrante en PDF no se ha podido guardar')->assertSuccessful();

        $this->assertSame(['nuevo-pdf'], $this->borrados);
        $this->assertSame(1, (int) DB::table(CopiaBaseService::TABLA)->value('ok'));
        $this->puedeVer(1, '/copias-base')->assertSee('Correcta')->assertSee('El cuadrante en PDF no se ha podido guardar');
        $this->puedeVer(1, '/pendientes')->assertSee('se ha quedado sin el cuadrante en PDF');

        $this->drive();
        $this->artisan('copia:base')->assertSuccessful();
        $this->puedeVer(1, '/pendientes')->assertDontSee('sin el cuadrante en PDF');
    }

    /**
     * Lo que se dibuja en cada hoja del PDF, comprobando de paso que su índice apunta a cada objeto.
     *
     * @return list<string>
     */
    private function hojas(string $pdf): array
    {
        $this->assertSame(1, preg_match('/startxref\n(\d+)\n%%EOF\n$/', $pdf, $m));
        $this->assertSame(1, preg_match('/^xref\n0 \d+\n0{10} 65535 f \n((?:\d{10} 00000 n \n)+)trailer/', substr($pdf, (int) $m[1]), $indice));
        foreach (array_filter(explode("\n", $indice[1])) as $i => $linea) {
            $this->assertStringStartsWith(($i + 1)." 0 obj\n", substr($pdf, (int) $linea, 20));
        }
        preg_match_all('/\/Length (\d+) \/Filter \/FlateDecode >>\nstream\n/', $pdf, $dibujos, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        return array_map(fn (array $d) => (string) gzuncompress(substr($pdf, $d[0][1] + strlen($d[0][0]), (int) $d[1][0])), $dibujos);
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
