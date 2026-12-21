<?php

namespace Tests\E2E;

use App\Support\Recurso;
use Illuminate\Support\Facades\Artisan;

/**
 * Las páginas piden el CSS y las imágenes con ?v= huella de su contenido: cambia solo cuando cambia el archivo,
 * así que tras un deploy el navegador descarga el nuevo aunque lo tuviera guardado, sin depender de la fecha.
 * En producción las huellas se calculan una vez al construir (recursos:huellas) y no en cada visita.
 */
class RecursoVersionTest extends E2ETestCase
{
    private static function huella(string $ruta): string
    {
        return substr(md5_file(public_path($ruta)), 0, 12);
    }

    public function test_el_css_y_las_imagenes_llevan_la_huella_de_su_contenido(): void
    {
        $html = $this->puedeVer(3, '/cuadrante?mine=1')->getContent();

        foreach (['app', 'extra', 'componentes'] as $nombre) {
            $this->assertStringContainsString("css/{$nombre}.css?v=".self::huella("css/{$nombre}.css").'"', $html);
        }
        $this->assertStringContainsString('images/logo-policia-sa-pobla-sm.png?v='.self::huella('images/logo-policia-sa-pobla-sm.png').'"', $html, 'La barra usa el escudo pequeño');
        $this->assertStringContainsString('favicon-32.png?v='.self::huella('favicon-32.png').'"', $html);

        $guia = $this->puedeVer(3, '/guias/cuadrante')->getContent();
        $this->assertStringContainsString('images/guias/q01-inicio.png?v='.self::huella('images/guias/q01-inicio.png').'"', $guia);
    }

    public function test_el_logo_pequeno_pesa_poco(): void
    {
        $this->assertLessThan(30_000, filesize(public_path('images/logo-policia-sa-pobla-sm.png')));
        $this->assertStringContainsString('logo-policia-sa-pobla-md.png', $this->get('/login')->getContent());
    }

    public function test_en_produccion_usa_las_huellas_calculadas_al_construir(): void
    {
        $archivo = Recurso::archivoHuellas();
        try {
            Artisan::call('recursos:huellas');
            $huellas = require $archivo;
            $this->assertSame(self::huella('css/app.css'), $huellas['css/app.css']);
            $this->assertArrayHasKey('images/guias/q01-inicio.png', $huellas);

            file_put_contents($archivo, '<?php return '.var_export(['css/app.css' => 'calculada'], true).';');
            $this->app->detectEnvironment(fn () => 'production');
            Recurso::olvidar();
            $this->assertStringEndsWith('css/app.css?v=calculada', Recurso::url('css/app.css'));
            $this->assertStringEndsWith('?v='.self::huella('css/extra.css'), Recurso::url('css/extra.css'), 'Lo que no está en la lista se calcula al vuelo');
        } finally {
            @unlink($archivo);
            $this->app->detectEnvironment(fn () => 'testing');
            Recurso::olvidar();
        }
    }

    public function test_html2pdf_solo_se_descarga_al_pedir_el_pdf(): void
    {
        $html = $this->puedeVer(3, '/cuadrante?mine=1')->getContent();
        $this->assertStringNotContainsString('<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js', $html);
        $this->assertStringContainsString('window.cargarHtml2pdf', $html);
        $this->assertSame(1, substr_count($html, 'window.cargarHtml2pdf = function'));
    }
}
