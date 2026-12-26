<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/**
 * Registro de errores (solo admin): los errores del registro de la aplicación con su referencia y su traza, filtrables por tipo de
 * excepción, y el registro se puede descargar y vaciar (queda en la auditoría).
 */
class VerLogsTest extends E2ETestCase
{
    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->archivo = tempnam(sys_get_temp_dir(), 'log');
        config(['logging.channels.single.path' => $this->archivo]);
        file_put_contents($this->archivo, implode("\n", [
            '[2026-12-21 09:00:00] production.INFO: Ajustes del cuadrante pasados a sus listas {"ap":0}',
            '[2026-12-21 09:10:00] production.ERROR: SQLSTATE[42S22]: Column not found: 1054 Unknown column \'s.motivo\' {"ref":"UI8DXFA6","usuario":1,"url":"GET https://app.test/vacaciones?texto=82","exception":"[object] (Illuminate\\\\Database\\\\QueryException(code: 42S22): SQLSTATE[42S22]: Column not found at /app/vendor/laravel/framework/src/Illuminate/Database/Connection.php:856)',
            '[stacktrace]',
            '#0 /app/app/Http/Controllers/AusenciaController.php(91): Illuminate\\Database\\Query\\Builder->get()',
            '#1 {main}',
            '"} ',
            '[2026-12-21 09:20:00] production.WARNING: No se pudo contactar con el correo {"error":"Correo caído"} ',
            '[2026-12-21 09:30:00] production.ERROR: Fallo raro {"ref":"ABCD1234","exception":"[object] (RuntimeException(code: 0): Fallo raro at /app/app/Services/X.php:10)',
            '[stacktrace]',
            '#0 {main}',
            '"} ',
            '',
        ]));
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        parent::tearDown();
    }

    public function test_el_admin_ve_los_errores_y_los_filtra_por_tipo_de_excepcion(): void
    {
        // Sale en Inicio y en Auditoría; a un agente no se le abre.
        $this->puedeVer(1, '/inicio')->assertSee('Registro de errores')->assertSee(route('logs.index'), false);
        $this->puedeVer(1, '/auditoria')->assertSee(route('logs.index'), false);
        $this->assertNotSame(200, $this->como(4)->get('/logs')->getStatusCode());
        $this->rechazado(4, '/logs/vaciar');
        $this->assertNotSame('', file_get_contents($this->archivo));

        // Por defecto, solo errores, el más reciente primero, con referencia, dirección, lugar y traza.
        $html = $this->puedeVer(1, '/logs')->assertSee('Referencia UI8DXFA6')->assertSee('Referencia ABCD1234')
            ->assertSee('GET https://app.test/vacaciones?texto=82')->assertSee('Connection.php:856')->assertSee('AusenciaController.php(91)')
            ->assertSee('QueryException (1)')->assertSee('RuntimeException (1)')
            ->assertDontSee('No se pudo contactar con el correo')->assertDontSee('Ajustes del cuadrante pasados')->getContent();
        $this->assertLessThan(strpos($html, 'UI8DXFA6'), strpos($html, 'ABCD1234'), 'El más reciente va primero');

        // Por tipo de excepción.
        $this->puedeVer(1, '/logs?tipo='.urlencode('Illuminate\Database\QueryException'))->assertSee('Referencia UI8DXFA6')->assertDontSee('Referencia ABCD1234');
        // Por texto (la referencia que da el agente) y con los avisos.
        $this->puedeVer(1, '/logs?texto=abcd1234')->assertSee('Referencia ABCD1234')->assertDontSee('Referencia UI8DXFA6');
        $this->puedeVer(1, '/logs?nivel=avisos')->assertSee('No se pudo contactar con el correo')->assertDontSee('Ajustes del cuadrante pasados');
        $this->puedeVer(1, '/logs?nivel=todos')->assertSee('Ajustes del cuadrante pasados');

        $this->como(1)->get('/logs/descargar')->assertOk()->assertDownload();
    }

    public function test_el_admin_vacia_el_registro_y_queda_en_la_auditoria(): void
    {
        $this->puedeVer(1, '/logs')->assertSee('Vaciar el registro');
        $this->ok(1, '/logs/vaciar');
        $this->assertSame('', file_get_contents($this->archivo));
        $this->assertStringContainsString('Registro vaciado', $this->ultimoAviso);
        $this->assertSame('2 errores · 1 KB', DB::table('app_auditoria')->where('accion', 'vaciar_logs')->where('actor_id', 1)->value('detalle'));
        $this->puedeVer(1, '/logs')->assertSee('El registro está vacío.')->assertDontSee('Vaciar el registro');
        $this->puedeVer(1, '/auditoria?accion=vaciar_logs')->assertSee('Vaciar el registro de errores');
    }
}
