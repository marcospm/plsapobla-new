<?php

namespace Tests\E2E;

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CuadranteController;
use App\Services\CuadranteEnCalendarioService;
use App\Services\InformeFdsService;
use App\Services\MaterialService;
use App\Services\PropuestaRepartoService;
use App\Services\PushMovilService;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Support\Avisos;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Herramienta para rehacer las capturas de las guías (no es una prueba: se salta salvo con CAPTURAS_GUIAS=1).
 * Prepara datos de ejemplo, abre cada pantalla como un agente y guarda en storage/app/capturas-guias:
 *  - {pantalla}.txt: el texto de la pantalla, para escribir o revisar la guía;
 *  - fotos/{captura}.html: solo el bloque de la captura, con lo que hay que tocar marcado en rojo.
 * Después, tests/E2E/capturas-guias.ps1 convierte cada HTML en PNG con Chrome sin ventana.
 * Pasos: $env:CAPTURAS_GUIAS=1; php artisan test tests/E2E/CapturasGuiasTest.php y luego
 * powershell -File tests/E2E/capturas-guias.ps1; revisa los PNG y cópialos a public/images/guias.
 */
class CapturasGuiasTest extends E2ETestCase
{
    private const AGENTE = 4;

    private static function salida(): string
    {
        return str_replace('\\', '/', storage_path('app/capturas-guias'));
    }

    protected function setUp(): void
    {
        if (! getenv('CAPTURAS_GUIAS')) {
            $this->markTestSkipped('Solo para rehacer las capturas de las guías: CAPTURAS_GUIAS=1.');
        }
        parent::setUp();
        // Las guías cuentan lo general: los dos años con cupo, sin los AP pendientes de 2026.
        $this->anioSinCupo(2024);
    }

    protected function preparar(): void
    {
        DB::table('policias')->update(['email' => 'x@ejemplo.com']);
        DB::table('policias')->whereIn('id', [self::AGENTE, 5])->update(['depende_de_id' => 2, 'fecha_antiguedad' => '2012-05-01']);
        $this->guardarReglas([
            'prolongacion' => ['maxHorasPlazoSolicitud' => 72],
            'vestuario' => ['responsablesIds' => [2]],
            'armamento' => ['responsablesIds' => [2]],
            // Como en la app: la hoja de horas extra está apagada. Se enciende solo para sus propias capturas.
            'complementos' => ['hojaHorasExtra' => false],
        ]);
        $this->ponerRoles(2, ['ROLE_SUPERVISOR', 'ROLE_RESPONSABLE_VESTUARIO', 'ROLE_RESPONSABLE_ARMAMENTO']);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-40), 'hasta' => $this->dia(300), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-40), 'hasta' => $this->dia(300), 'fase' => 3]);
    }

    private function volcar(string $nombre, string $url, int $quien = self::AGENTE): string
    {
        $html = $this->como($quien)->get($url)->getContent();
        $this->ultimoHtml = $html;
        @mkdir(self::salida(), 0777, true);
        file_put_contents(self::salida()."/{$nombre}.html", $html);
        $main = preg_match('#<main[^>]*>(.*)</main>#s', $html, $m) ? $m[1] : $html;
        $main = preg_replace('#<(script|style)[^>]*>.*?</\1>#s', '', $main);
        $main = preg_replace('#<(a|button)\b[^>]*>#', '[$1:', $main);
        $main = preg_replace('#</(a|button)>#', ']', $main);
        $txt = html_entity_decode(strip_tags(preg_replace('#<(br|/p|/div|/li|/tr|/h\d|/label|/option|/summary)[^>]*>#', "\n", $main)));
        $txt = preg_replace("/[ \t]+/", ' ', $txt);
        $txt = preg_replace("/\n\s*\n+/", "\n", $txt);
        file_put_contents(self::salida()."/{$nombre}.txt", "URL {$url}\n".trim($txt));

        return $html;
    }

    private string $ultimoHtml = '';

    /** Pide un cambio de $sol a $dest en los primeros días en que cada uno libra el turno del otro. */
    private function pedirCambio(int $sol, int $dest): int
    {
        for ($j = 0; $j < 30; $j++) {
            [$fSol, $tSol] = $this->diaTrabajo($sol, $this->dia(35), $j);
            for ($i = 0; $i < 30 && $this->tiposDia($dest, $fSol) === ['libre']; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo($dest, $this->dia(35), $i);
                if ($this->tiposDia($sol, $fDest) === ['libre'] && substr($fDest, 0, 4) === substr($fSol, 0, 4)) {
                    $this->ok($sol, '/cambios', ['destinatario_id' => $dest, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                        'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest, 'motivo' => 'Tengo una cita médica.']);

                    return (int) $this->ultimo('app_solicitudes_cambio')->id;
                }
            }
        }
        $this->fail('Sin días para la captura del cambio de turno');
    }

    /** Guarda la pantalla para la captura: solo el bloque $centrar, con $marcar en rojo. $antes: JavaScript que la prepara (abrir, marcar…). */
    private function foto(string $nombre, string $marcar, string $centrar, ?string $html = null, int $ancho = 400, int $separacion = 3, string $antes = '', int $alto = 1600): void
    {
        $html ??= $this->ultimoHtml;
        $html = str_replace(['http://localhost:8000/', 'http://localhost/'], 'file:///'.str_replace('\\', '/', public_path()).'/', $html);
        $html = preg_replace('#<link href="https://fonts[^>]+>#', '', $html);
        $extra = '<style>/* alto-foto:'.$alto.' */ .marca-guia{outline:4px solid #d32f2f !important;outline-offset:'.$separacion.'px;border-radius:8px} html{scroll-behavior:auto !important}</style>'
            .'<script>window.addEventListener("load",function(){'.$antes
            .'document.querySelectorAll('.json_encode($marcar).').forEach(function(e){e.classList.add("marca-guia")});'
            .'var c=document.querySelector('.json_encode($centrar).'); if(c){var w=document.createElement("div"); w.className="container"; w.style.cssText="padding:16px 14px 20px;max-width:'.$ancho.'px;width:'.$ancho.'px;margin:0;box-sizing:border-box"; w.appendChild(c.cloneNode(true)); document.body.innerHTML=""; document.body.appendChild(w); document.body.style.background="#fff";}'
            .'});</script>';
        @mkdir(self::salida().'/fotos', 0777, true);
        file_put_contents(self::salida()."/fotos/{$nombre}.html", str_replace('</head>', $extra.'</head>', $html));
    }

    /** Pasos 1 a 3 de «Nuevo cambio»: la pantalla pide los turnos y los cambios posibles, y aquí se le dan ya contestados. */
    private function fotosNuevoCambio(int $a): void
    {
        for ($i = 0; $i < 20; $i++) {
            [$f, $t] = $this->diaTrabajo($a, $this->dia(7), $i);
            $sug = $this->como($a)->getJson('/cambios/sugerencias?fecha='.$f.'&turno='.$t)->json();
            if ($sug['items'] ?? []) {
                break;
            }
        }
        $item = $sug['items'][0];
        $resp = ['sugerencias' => $sug, 'mio' => $this->como($a)->getJson('/cambios/asignaciones?fecha='.$f)->json(),
            'suyo' => $this->como($a)->getJson('/cambios/asignaciones?fecha='.$item['fecha'].'&policia='.$item['destinatarioId'])->json()];
        $html = str_replace('</head>', '<script>(function(){var r='.json_encode($resp).';window.fetch=function(u){return Promise.resolve({json:function(){return Promise.resolve(u.indexOf("sugerencias")>=0?r.sugerencias:(u.indexOf("policia=")>=0?r.suyo:r.mio));}});};})();</script></head>', $this->volcar('cambio-nuevo', '/cambios/nueva?fecha='.$f));
        // foto() copia el bloque al cargar la página: se espera a que estén los datos y se vuelve a lanzar.
        $espera = fn (string $antes): string => 'if(!window.lista){window.lista=1;setTimeout(function(){'.$antes.'setTimeout(function(){window.dispatchEvent(new Event("load"));},300);},300);return;}';
        $this->foto('c03-cedes', '[data-fecha="'.$f.'"]', '[aria-labelledby="cm-paso-1"]', $html, antes: $espera(''));
        $this->foto('c04-sugerencias', '.cm-sug-chip[data-sug="0"]', '[aria-labelledby="cm-paso-2"]', $html, antes: $espera('document.getElementById("cm-ver").click();'), alto: 1500);
        $this->foto('c05-recibes', '#c-enviar', '#c-paso-3', $html, antes: $espera('document.querySelector("[data-sug=\"0\"]").click();'));
    }

    public function test_paginas(): void
    {
        $a = self::AGENTE;
        $main = 'main > .container';

        // Cuadrante
        $this->volcar('inicio', '/inicio');
        $this->foto('q01-inicio', 'nav.inicio-principales a[href$="/cuadrante"], nav.inicio-principales a[href*="mio"], nav.inicio-principales a[href*="mi-cuadrante"]', 'nav.inicio-principales');
        $this->foto('c01-inicio', 'nav.inicio-principales a[href$="/cambios"]', 'nav.inicio-principales');
        $this->foto('e01-inicio', 'nav.inicio-principales a[href$="/turnos-extra"]', 'nav.inicio-principales');
        $this->foto('v01-inicio', 'a[href$="/vacaciones"]', 'section[aria-label="Permisos y cambios"]');
        $this->foto('k01-inicio', 'a[href$="/bajas"]', 'section[aria-label="Permisos y cambios"]');
        $this->foto('d01-inicio', 'a[href$="/compensacion"]', 'section[aria-label="Permisos y cambios"]');
        $this->foto('g01-inicio', 'a[href$="/permisos"]', 'section[aria-label="Permisos y cambios"]');
        $this->foto('p01-inicio', 'a[href$="/prolongacion"]', 'section[aria-label="Refuerzos y horas"]');
        $this->foto('x01-inicio', 'a[href$="/turnos-especificos"]', 'section[aria-label="Refuerzos y horas"]');
        $this->foto('r01-inicio', 'a[href$="/prioridad"]', 'section[aria-label="Refuerzos y horas"]');
        $this->foto('h01-inicio', 'a[href$="/hojas-servicio"]', 'section[aria-label="Documentación e informes"]');
        $this->foto('o01-inicio', 'a[href$="/ordenes-servicio"]', 'section[aria-label="Documentación e informes"]');
        $this->foto('i01-inicio', 'a[href$="/informes-fin-de-semana"]', 'section[aria-label="Documentación e informes"]');
        $this->foto('u01-inicio', 'a[href$="/normativa"]', 'section[aria-label="Documentación e informes"]');
        $this->foto('m01-inicio', 'a[href$="/vestuario"], a[href$="/armamento"]', 'section[aria-label="Material y buzón"]');
        $this->foto('f01-inicio', 'a[href$="/otros"]', 'section[aria-label="Ayuda"]');
        $this->foto('n01-inicio', 'a[href$="/notificaciones"]', 'section[aria-label="Mi cuenta"]');
        $this->volcar('cuadrante', '/cuadrante');
        $this->foto('q03-mensual', '.selector-mes, form[action$="/cuadrante"] select', $main, null, 520);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $codigo = (string) $this->withSession([LoginController::PENDIENTE => ['id' => $a, 'hasta' => time() + 600, 'codigo' => 'x', 'correo' => 'ag•••@gmail.com']])->get('/login')->assertOk()->getContent();
        $this->foto('b02-codigo', '#codigo, form[action$="/login/verificar"] button', '.login-page', $codigo, 520);
        $this->flushSession();
        $this->foto('b07-vista', '.nada', $main, (string) $this->get('/vista')->assertOk()->getContent(), 900);
        $this->volcar('mi-cuadrante', '/cuadrante?mine=1');
        $this->foto('q02-mio', '.selector-mes, form[action$="/cuadrante"] select', $main, null, 520);
        $fNota = $this->diaTrabajo($a, $this->dia(3))[0];
        $this->ok($a, '/cuadrante/notas', ['fecha' => $fNota, 'texto' => 'Portar l\'uniforme de gala per a la processó.']);
        $this->volcar('mi-cuadrante-notas', '/cuadrante?mine=1&mes='.substr($fNota, 0, 7).'&dia='.$fNota);
        $this->foto('q04-notas', '#mi-dia-nota-form button[type="submit"], .mi-dia-nota', '#mi-dia', alto: 2000);
        $this->ok($a, '/cuadrante/enlace', ['pin_enlace' => '2468']);
        $this->volcar('mi-cuadrante-compartir', '/cuadrante?mine=1&compartir=1');
        $urlEnlace = route('compartido', CuadranteController::enlaceDe($a)->token);
        $this->foto('q05-compartir', '#mi-compartir-copiar, #mi-compartir-url', '#mi-compartir', str_replace($urlEnlace, 'https://policia-sapobla/c/k3Jd9sQ2xV7…', $this->ultimoHtml));
        // Con el complemento «Mis calendarios» encendido: el enlace privado para Google Calendar y el iPhone.
        $this->guardarReglas(['complementos' => ['calendarioGoogle' => true]]);
        $this->app->forgetScopedInstances();
        $this->ok($a, '/cuadrante/calendario');
        $this->volcar('mi-cuadrante-calendario', '/cuadrante?mine=1&google=1');
        $this->foto('q06-calendario', '#mi-propio-copiar, #mi-propio details > summary', '#mi-propio',
            str_replace((string) CuadranteEnCalendarioService::enlaceDe($a), 'https://policia-sapobla/calendario/k3Jd9sQ2…', $this->ultimoHtml));
        $this->guardarReglas(['complementos' => ['calendarioGoogle' => false]]);
        $this->app->forgetScopedInstances();
        $this->volcar('perfil', '/perfil');
        $this->volcar('reportes', '/reportes');

        // Vacaciones
        $ini = $this->diaTrabajo($a, $this->dia(60))[0];
        $this->volcar('vacaciones', '/vacaciones');
        $this->foto('v02-lista', 'a[href$="/vacaciones/nueva"]', $main);
        $this->volcar('vacaciones-nueva', '/vacaciones/nueva?fecha='.$ini);
        $this->foto('v03-formulario', 'button[type="submit"]', $main, antes: 'document.querySelector("[data-periodos-total]").textContent="";', alto: 2000);
        $this->ok($a, '/vacaciones', ['fecha_inicio' => $ini, 'fecha_fin' => date('Y-m-d', strtotime("{$ini} +6 days"))]);
        $v = $this->ultimo('app_solicitudes_vacaciones');
        $this->volcar('vacaciones-ver', "/vacaciones/{$v->id}");
        $this->foto('v04-pendiente', '.estado', $main);
        $this->volcar('vacaciones-aprobar', "/vacaciones/{$v->id}", 1);
        $this->foto('v05-aprobar', 'form[action$="/aprobar"] button', $main, alto: 1900);
        $this->ok(1, "/vacaciones/{$v->id}/aprobar");
        $this->volcar('vacaciones-aprobada', "/vacaciones/{$v->id}");
        $this->foto('v06-aprobada', '.estado', $main);

        // Bajas
        [$fb] = $this->diaTrabajo($a, $this->dia(20));
        $this->volcar('bajas', '/bajas');
        $this->foto('k02-lista', 'a[href$="/bajas/nueva"]', $main);
        $this->volcar('bajas-nueva', '/bajas/nueva');
        $this->foto('k03-formulario', 'button[type="submit"]', $main);
        $this->ok($a, '/bajas', ['fecha_inicio' => $fb, 'fecha_fin' => $fb, 'motivo' => 'Gripe']);
        $b = $this->ultimo('app_solicitudes_baja');
        $this->volcar('bajas-ver', "/bajas/{$b->id}");
        $this->foto('k04-pendiente', '.estado, a[href$="/editar"]', $main);

        // Permisos: con un documento adjunto.
        [$fpe] = $this->diaTrabajo($a, $this->dia(25));
        $this->volcar('permisos', '/permisos');
        $this->foto('g02-lista', 'a[href$="/permisos/nueva"]', $main);
        $this->volcar('permisos-nueva', '/permisos/nueva');
        $this->foto('g03-formulario', '#f-tipo, #f-documento, button[type="submit"]', $main);
        $tipo = DB::table('app_tipos_permiso')->where('nombre', 'Traslado de domicilio (mudanza)')->value('id');
        $this->ok($a, '/permisos', ['tipo_permiso_id' => $tipo, 'fecha_inicio' => $fpe, 'fecha_fin' => $fpe,
            'documento' => UploadedFile::fake()->createWithContent('certificat-empadronament.pdf', "%PDF-1.4\n%prueba\n")]);
        $pe = $this->ultimo('app_solicitudes_permiso');
        $this->volcar('permisos-ver', "/permisos/{$pe->id}");
        $this->foto('g04-pendiente', '.estado, #permiso-documento', $main);

        // AP: la lista y el formulario, con el año de los AP.
        $this->volcar('ap', '/ap');
        $this->foto('a02-lista', 'a[href$="/ap/nueva"]', $main);
        $this->volcar('ap-nueva', '/ap/nueva?fecha='.$this->diaTrabajo($a, $this->dia(12))[0]);
        $this->foto('a03-formulario', '.dias-con-turno, #saldo-anios, button[type="submit"]', $main, alto: 2500);
        // Un día que no sea festivo, para que el botón de aprobar quepa en la captura.
        for ($i = 0; ! isset($fap) || app(Reglas::class)->etiquetaDiaEspecial($fap); $i++) {
            [$fap, $tap] = $this->diaTrabajo($a, $this->dia(12), $i);
        }
        $this->ok($a, '/ap', ['fecha' => $fap, 'turno' => $tap, 'motivo' => 'Asuntos familiares.']);
        $ap = $this->ultimo('app_solicitudes_ap')->id;
        $this->volcar('ap-ver', "/ap/{$ap}");
        $this->foto('a04-pendiente', '.estado', $main);
        $this->volcar('ap-aprobar', "/ap/{$ap}", 1);
        $this->foto('a05-aprobar', 'form[action$="/aprobar"] button', $main, alto: 1900);
        $this->ok(1, "/ap/{$ap}/aprobar");
        $this->volcar('ap-aprobada', "/ap/{$ap}");
        $this->foto('a06-aprobada', '.estado', $main);

        $this->fotosNuevoCambio($a);
        // Cambio de turno: enviado, aceptado por el compañero, aprobado por quien gestiona.
        $cambio = $this->pedirCambio($a, 5);
        $this->withSession(['status' => 'Solicitud de cambio enviada a tu compañero.']);
        $this->volcar('cambio-enviado', "/cambios/{$cambio}");
        $this->foto('c06-enviada', '.estado', 'main#app');
        $this->volcar('cambio-inicio-companero', '/inicio', 5);
        $this->foto('c07-inicio-companero', '.inicio-pendiente', '.inicio-pendientes');
        $this->volcar('cambio-lista-companero', '/cambios', 5);
        $this->volcar('cambio-bandeja-companero', '/pendientes', 5);
        $this->volcar('cambio-responder', "/cambios/{$cambio}", 5);
        $this->ok(5, "/cambios/{$cambio}/aceptar");
        $this->volcar('cambio-aceptado', "/cambios/{$cambio}");
        $this->foto('c10-aceptada', '.sin-marca', '.cambio-pasos');
        $this->volcar('cambio-aprobar', "/cambios/{$cambio}", 1);
        $this->foto('c11b-resumen', '.sin-marca', '.cambio-agente');
        $this->foto('c11-aprobar', 'form[action$="/aprobar"] button', '.acciones-gestion');
        $this->ok(1, "/cambios/{$cambio}/aprobar");
        $this->volcar('cambio-aprobado', "/cambios/{$cambio}");
        $this->foto('c12-aprobada', '.estado', $main, alto: 2350);

        // Compensación
        [$fc, $tc] = $this->diaCompensable($a, $this->dia(30));
        $this->volcar('compensacion', '/compensacion');
        $this->foto('d02-lista', 'a[href$="/compensacion/nueva"]', $main);
        $this->volcar('compensacion-nueva', '/compensacion/nueva');
        $this->foto('d03-formulario', '.dias-con-turno, button[type="submit"]', $main);
        $this->ok($a, '/compensacion', ['fecha' => $fc, 'turno' => $tc, 'motivo' => '']);
        $c = $this->ultimo('app_solicitudes_compensacion');
        $this->volcar('compensacion-ver', "/compensacion/{$c->id}");
        $this->foto('d04-pendiente', '.estado', $main);

        // Prolongación de un turno ya hecho.
        $a = 5;
        [$fp, $tp] = $this->diaTrabajo($a, $this->dia(-1));
        $this->volcar('prolongacion', '/prolongacion', $a);
        $this->foto('p02-lista', 'a[href$="/prolongacion/nueva"]', $main);
        $this->volcar('prolongacion-nueva', '/prolongacion/nueva', $a);
        $this->foto('p03-formulario', 'button[type="submit"]', $main, alto: 2000);
        $this->ok($a, '/prolongacion', ['fecha' => $fp, 'turno' => $tp, ...$this->trasTurno($tp, 90), 'motivo' => 'Detenido al final del turno']);
        $p = $this->ultimo('app_solicitudes_prolongacion');
        $this->volcar('prolongacion-ver', "/prolongacion/{$p->id}", $a);
        $this->foto('p04-pendiente', '.estado', $main);
        $this->ok(1, "/prolongacion/{$p->id}/aprobar");
        $this->guardarReglas(['complementos' => ['hojaHorasExtra' => true]]);
        $this->app->forgetScopedInstances();
        $this->volcar('prolongacion-aprobada', "/prolongacion/{$p->id}", $a);
        $this->foto('p05-hoja', 'a[href*="/hojas-horas-extra/prolongacion/"]', $main, alto: 1900);
        // Su hoja, ya enviada: el recuadro de las que faltan es de otras capturas.
        $this->ok($a, "/hojas-horas-extra/prolongacion/{$p->id}", ['accion' => 'enviar', 'd' => ['motivoTareas' => 'Detenido']]);
        $this->guardarReglas(['complementos' => ['hojaHorasExtra' => false]]);
        $this->app->forgetScopedInstances();

        // Buzón de sugerencias: le llega al subinspector, que ya la ha leído.
        DB::table('policias')->where('id', 2)->update(['categoria' => 'Subinspector']);
        $this->guardarReglas(['sugerencias' => ['destinatariosIds' => [2]]]);
        $this->app->forgetScopedInstances();
        $this->volcar('sugerencia-nueva', '/sugerencias?vista=nueva', 7);
        $this->foto('s03-formulario', 'form fieldset', $main, alto: 2000);
        $this->ok(7, '/sugerencias', ['mensaje' => 'Propongo poner un segundo cargador de radio en la sala, porque al empezar el turno siempre falta uno.', 'firma' => 'anonimo']);
        $s = $this->ultimo('app_sugerencias');
        $this->como(2)->get("/sugerencias/{$s->id}");
        $this->volcar('sugerencias-enviadas', '/sugerencias?vista=enviadas', 7);
        $this->foto('s05-enviadas', '[data-label="Estado"] .badge', $main);
        $this->volcar('sugerencia-ver', "/sugerencias/{$s->id}", 7);
        $this->foto('s06-ver', '.actions summary, .actions button.btn-danger', $main);

        // Turno específico con una especialidad.
        $this->ok(1, '/especialidades', ['codigo' => 'VIOGEN', 'nombre' => 'VioGén', 'descripcion' => 'Seguimiento de víctimas']);
        $e = $this->ultimo('app_especialidades');
        $this->ok(1, "/especialidades/{$e->id}/asignar", ['policia_id' => $a]);
        $this->volcar('especificos', '/turnos-especificos', $a);
        $this->foto('x02-lista', 'a[href$="/turnos-especificos/nuevo"]', $main);
        $this->volcar('especificos-nuevo', '/turnos-especificos/nuevo', $a);
        $this->foto('x03-formulario', 'button[type="submit"]', $main, alto: 2000);
        $this->ok($a, '/turnos-especificos', ['fecha' => $fp, 'especialidad_id' => $e->id, ...$this->horasLibres($a, $fp, 120, 90), 'motivo' => 'Seguimiento de dos casos']);
        $x = $this->ultimo('app_solicitudes_turno_especifico');
        $this->volcar('especificos-ver', "/turnos-especificos/{$x->id}", $a);
        $this->foto('x04-pendiente', '.estado', $main);
        $this->ok(1, "/turnos-especificos/{$x->id}/aprobar");
        $this->guardarReglas(['complementos' => ['hojaHorasExtra' => true]]);
        $this->app->forgetScopedInstances();
        $this->volcar('especificos-aprobado', "/turnos-especificos/{$x->id}", $a);
        $this->foto('x05-hoja', 'a[href*="/hojas-horas-extra/especifico/"]', $main);
        $this->guardarReglas(['complementos' => ['hojaHorasExtra' => false]]);
        $this->app->forgetScopedInstances();

        $a = self::AGENTE;

        // Hojas de servicio e informe de fin de semana.
        $this->volcar('hojas-servicio', '/hojas-servicio');
        $this->foto('h02-nueva', 'form[action$="/hojas-servicio"] button[type="submit"]', $main);
        $this->ok($a, '/hojas-servicio', ['fecha' => $this->dia(0), 'turno' => 'dia']);
        $h = $this->ultimo('app_hojas_servicio');
        $this->volcar('hoja-editar', "/hojas-servicio/{$h->id}/editar");
        $this->foto('h03-editar', 'button[type="submit"]', $main, null, 520);
        $this->volcar('hoja-ver', "/hojas-servicio/{$h->id}");
        // Como en la app: las hojas de servicio están apagadas y el informe no las nombra.
        $this->guardarReglas(['dashboard' => ['modulos' => ['hojasServicio' => false]]]);
        $this->app->forgetScopedInstances();
        $this->volcar('informes-nuevo', '/informes-fin-de-semana/nuevo');
        $this->foto('i03-nuevo', 'button[type="submit"]', $main);
        $this->ok($a, '/informes-fin-de-semana', ['fecha_ref' => $this->domingoTarde($a, $this->dia(7)), 'idioma' => 'ca']);
        $informe = $this->ultimo('app_informes_fin_de_semana');
        $this->volcar('informes', '/informes-fin-de-semana');
        $this->foto('i02-lista', 'a[href$="/informes-fin-de-semana/nuevo"]', $main, alto: 2000);
        $this->volcar('informes-editar', "/informes-fin-de-semana/{$informe->id}");
        $turno = '[data-fds-turno="'.collect(InformeFdsService::turnosDe($informe))->search(fn ($x) => count($x['agentes']) > 1).'"]';
        $this->foto('i04-turnos', "{$turno} .fds-cambiar > summary, {$turno} .mg-editor-area", $turno,
            antes: 'document.querySelector('.json_encode("{$turno} .mg-editor-area").').innerHTML="<div>10:30 <b>Accident de trànsit</b> a la carretera de Muro, sense ferits.</div><div>12:00 Control de vehicles a la plaça.</div>";');
        $this->guardarReglas(['dashboard' => ['modulos' => ['hojasServicio' => true]]]);
        $this->app->forgetScopedInstances();

        // Orden de servicio.
        $pdf = UploadedFile::fake()->createWithContent('orden.pdf', "%PDF-1.4\n%prueba\n");
        $this->ok(1, '/ordenes-servicio', ['titulo' => 'Dispositivo de Sant Antoni', 'fecha' => $this->dia(20), 'pdf' => $pdf]);
        $this->volcar('ordenes', '/ordenes-servicio');
        $this->foto('o02-lista', 'a[href*="/pdf"]', $main);

        // Otros: farmacias de guardia
        $this->volcar('otros', '/otros');
        $this->foto('f02-otros', 'a[href$="/farmacias-guardia"]', $main);
        Http::swap(new Factory);
        Http::fake(['www.cofib.es/*' => fn ($r) => Http::response(FarmaciasGuardiaTest::pagina(Fechas::hoy(), 'FARMACIA DE EJEMPLO', 'FARMACIA DE NOCHE'))]);
        Cache::flush();
        $this->volcar('farmacias', '/farmacias-guardia');
        $this->foto('f03-hoy', '#de-guardia-ahora', $main, null, 400, 1, '', 2400);

        // Normativa
        $this->volcar('normativa', '/normativa');
        $this->foto('u02-lista', 'a[href$="/normativa/bon-govern"]', $main);
        $this->volcar('normativa-buscar', '/normativa/bon-govern?q=perro');
        $this->foto('u03-buscar', '#normativa-veredicto', '.normativa-buscador', null, 400, 1);

        // Vestuario y armamento.
        $this->volcar('vestuario', '/vestuario');
        $this->foto('m02-lista', 'a[href$="/vestuario/nueva"]', $main);
        $this->volcar('vestuario-nueva', '/vestuario/nueva');
        $this->foto('m03-formulario', 'button[type="submit"]', $main);
        $this->volcar('armamento-nueva', '/armamento/nueva');
        $art = array_key_first(app(MaterialService::class)->catalogo('vestuario'));
        $this->ok($a, '/vestuario', ['fecha' => $this->dia(0), 'lineas' => [['articulo' => $art, 'cantidad' => 2, 'talla' => 'L', 'detalle' => '']], 'firma' => 1]);
        $m = $this->ultimo('app_solicitudes_vestuario');
        $this->volcar('vestuario-ver', "/vestuario/{$m->id}");
        $this->foto('m04-pendiente', '.estado', $main);

        // Prioridad.
        $this->volcar('prioridad', '/prioridad');
        $this->foto('r02-posicion', '.prioridad-mia, [class*="posicion"]', $main, null, 520);

        // Hoja de horas extra de un turno extra ya hecho.
        $fe = $this->diaLibre($a, $this->dia(-8));
        DB::table('app_vacantes')->insert(['fecha' => $fe, 'turno' => 'dia', 'policia_asignado_id' => $a, 'creado_por_id' => 1, 'creado_en' => now()]);
        $this->guardarReglas(['complementos' => ['hojaHorasExtra' => true]]);
        $this->app->forgetScopedInstances();
        $this->volcar('hojas-extra', '/hojas-horas-extra');
        $this->volcar('inicio-hoja', '/inicio');
        $this->foto('e10-hoja', '#hojas-por-rellenar .btn', '#hojas-por-rellenar');
        $this->guardarReglas(['complementos' => ['hojaHorasExtra' => false]]);
        $this->app->forgetScopedInstances();

        // Notificaciones y mensaje general.
        app(Avisos::class)->campana($a, 'info', 'Vacaciones aprobadas: del 18/02/2027 al 24/02/2027.', '/vacaciones', 'vacaciones');
        app(Avisos::class)->campana($a, 'info', 'Hay un turno extra nuevo disponible.', '/turnos-extra', 'turnosExtra');
        $this->ok(1, '/mensajes-generales', ['titulo' => 'Reunió del dilluns', 'texto' => 'A les 9 a la sala de reunions.']);
        app(Avisos::class)->campana($a, 'info', 'Aviso AEMET naranja por vientos, el '.Fechas::conDia($this->dia(1)).' de 09:00 a 17:59. Viento del norte con rachas de 90 km/h.', '/avisos-aemet/1', 'avisos-aemet');
        $this->volcar('inicio-aemet', '/inicio');
        $this->ultimoHtml = str_replace('id="inicio-notificaciones"', 'id="inicio-notificaciones" open', $this->ultimoHtml);
        $this->foto('f04-aemet', '#inicio-notificaciones summary + a', '#inicio-notificaciones');
        DB::table('app_notificaciones')->where('hash', '/avisos-aemet/1')->delete();
        $this->volcar('inicio-con-avisos', '/inicio');
        $this->foto('n02-campana', 'a[href$="/notificaciones"].nav-link', 'nav.navbar', null, 520, -4);
        $this->ultimoHtml = str_replace('id="inicio-notificaciones"', 'id="inicio-notificaciones" open', $this->ultimoHtml);
        $this->foto('n06-panel', '#inicio-notificaciones summary', '#inicio-notificaciones');
        $this->foto('n05-mensaje-general', '.mensaje-general button', '.mensaje-general');
        $this->volcar('notificaciones', '/notificaciones');
        $this->foto('n03-lista', 'a[href*="ver=nuevas"], form[action*="leer-todas"] button', '#lista-notificaciones');
        $this->ultimoHtml = str_replace(['id="ajustes-avisos"', 'id="preferencias"'], ['id="ajustes-avisos" open', 'id="preferencias" open'], $this->ultimoHtml);
        $this->foto('n04-preferencias', 'button[type="submit"]', '#preferencias, details.notif-preferencias, form[action$="/preferencias"]');
        $estado = fn (string $e) => 'document.querySelectorAll("#movil [data-estado]").forEach(function(d){d.hidden=d.dataset.estado!=="'.$e.'"});';
        $this->foto('n07-activar-movil', '.js-movil-activar', '#movil', null, 400, 3, $estado('inactivo'));
        $movil = DB::table(PushMovilService::MOVILES)->insertGetId(['policia_id' => $a, 'huella' => str_repeat('a', 64), 'endpoint' => 'https://fcm.googleapis.com/a', 'p256dh' => 'a', 'auth' => 'a', 'nombre' => 'Chrome en Android', 'creado_en' => now()]);
        $this->volcar('notificaciones-movil', '/notificaciones');
        $this->ultimoHtml = str_replace('id="ajustes-avisos"', 'id="ajustes-avisos" open', $this->ultimoHtml);
        $this->foto('n08-probar-movil', '.js-movil-probar', '#movil', null, 400, 3, $estado('activo').'document.querySelector(".js-movil-este").hidden=false;');
        DB::table(PushMovilService::MOVILES)->where('id', $movil)->delete();
        $this->ok(1, '/mensajes-generales/'.DB::table('app_mensajes_generales')->max('id').'/leer');

        // Cambio manual entre dos agentes (administrador o responsable del cuadrante).
        $this->volcar('cambio-manual', '/cambios/manual', 1);
        $this->foto('c13-manual', '#m-revisar', '#form-cambio-manual', null, 640);
        $html = null;
        for ($j = 0; $j < 15 && $html === null; $j++) {
            [$fSol, $tSol] = $this->diaTrabajo($a, $this->dia(10), $j);
            for ($i = 0; $i < 20 && $html === null; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo(5, $this->dia(10), $i);
                if ($this->tiposDia($a, $fDest) !== ['libre'] || $this->tiposDia(5, $fSol) !== ['libre'] || substr($fDest, 0, 4) !== substr($fSol, 0, 4)) {
                    continue;
                }
                $r = $this->como(1)->post('/cambios/manual/revisar', ['solicitante_id' => $a, 'destinatario_id' => 5, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                    'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest, 'motivo' => 'Ajust de plantilla']);
                $html = $r->isOk() ? $r->getContent() : null;
            }
        }
        $this->assertNotNull($html, 'Sin días para la captura del cambio manual');
        $this->foto('c14-confirmar-manual', '#form-confirmar-manual button', $main, $html, 520);
        $this->assertTrue(true);
    }

    /** Guía «Cómo apuntarse a un turno extra»: ordenar los turnos de un mes y decir con cuántos se conforma. */
    public function test_orden_de_turnos_extra(): void
    {
        $desde = date('Y-m-01', strtotime(date('Y-m-01').' +3 months'));
        $ids = [];
        for ($i = 0; $i < 4; $i++) {
            $f = $this->diaLibreHolgado(self::AGENTE, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => $i % 2 ? 'noche' : 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->dia(7).'T15:00']);
            $ids[] = $this->ultimo('app_vacantes')->id;
        }
        // El bloque se recorta fuera de su pantalla: se lleva consigo la clase que le da el estilo.
        $estilo = fn (string $bloque) => 'document.querySelector("'.$bloque.'").classList.add("te-sencillo");';

        // Las tarjetas: con otro agente ya apuntado, al apuntarse él y un turno que no puede hacer.
        $this->ok(3, '/turnos-extra/apuntarme', ['turnos' => [$ids[0]]]);
        [$fNo, $tNo] = $this->diaTrabajo(self::AGENTE, substr($f, 0, 7).'-01');
        $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $fNo, 'turno' => $tNo === 'dia' ? 'noche' : 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo de tráfico', 'inscripcion_hasta' => $this->dia(7).'T15:00']);
        $no = $this->ultimo('app_vacantes')->id;
        $this->volcar('extra-tarjetas', '/turnos-extra');
        $this->foto('e02-que-hacer', '.te-que-hacer a[href="#te-abiertos"] .te-parte-ir', '.te-que-hacer', separacion: 0, antes: $estilo('.te-que-hacer'));
        $this->foto('e03-tarjeta', "#te-turno-{$ids[0]} button", "#te-turno-{$ids[0]}", antes: $estilo("#te-turno-{$ids[0]}"));
        $sinPuede = $this->ultimoHtml;
        $this->volcar('extra-semana', "/turnos-extra/local-{$ids[0]}?semana=1");
        $this->foto('e03d-semana', '.te-semana-este', '#mi-semana', alto: 2000);
        $this->ultimoHtml = $sinPuede;
        $this->foto('e03c-no-puedes', "#te-turno-{$no} .te-motivo-no", "#te-turno-{$no}", antes: $estilo("#te-turno-{$no}"));

        $this->ok(self::AGENTE, '/turnos-extra/apuntarme', ['turnos' => array_slice($ids, 0, 3)]);
        $this->volcar('extra-orden', '/turnos-extra');
        $this->foto('e04-apuntado', "#te-turno-{$ids[0]} .te-ok", "#te-turno-{$ids[0]}", antes: $estilo("#te-turno-{$ids[0]}"));
        $this->foto('e05-orden', '.js-orden-item:last-child .js-subir', '.te-periodo', antes: $estilo('.te-periodo'), alto: 2800);
        $this->foto('e05b-aviso', '.te-parte-aviso .te-parte-ir', '.te-que-hacer', separacion: 0, antes: $estilo('.te-que-hacer'));
        $this->volcar('extra-por-terminar', '/inicio');
        $this->foto('e05d-inicio', '#extra-por-terminar .btn', '#extra-por-terminar', separacion: 0);
        $this->ok(self::AGENTE, '/turnos-extra/mi-orden', ['quiere' => '2']);
        $this->volcar('extra-cuantos', '/turnos-extra');
        $this->foto('e09-cuantos', '.te-cuantos select', '.te-cuantos', antes: $estilo('.te-cuantos'));
        // Los tres ordenados y uno nuevo: el botón para dejarlo el último.
        $this->ok(self::AGENTE, '/turnos-extra/mi-orden', ['orden' => array_fill_keys(array_slice($ids, 0, 3), ''), 'tal_cual' => 1]);
        $this->ok(self::AGENTE, '/turnos-extra/apuntarme', ['turnos' => [$ids[3]]]);
        $this->volcar('extra-ultimo', '/turnos-extra');
        $this->foto('e06b-ultimo', '.js-ultimo', '.te-orden-lista', antes: $estilo('.te-orden-lista').'document.querySelectorAll(".js-orden-item:nth-child(-n+2)").forEach(function(li){li.remove()});');
        // Dos plazos a la vez: un recuadro por cada uno.
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => array_map(fn ($id) => 'tur|'.substr((string) DB::table('app_vacantes')->where('id', $id)->value('fecha'), 0, 10).'|'.DB::table('app_vacantes')->where('id', $id)->value('turno'), array_slice($ids, 2)), 'nuevo_plazo' => $this->dia(12).'T15:00']);
        $this->volcar('extra-plazos', '/turnos-extra');
        $this->foto('e05c-plazos', '.te-periodo h3', '.te-dos-plazos', antes: 'var c=document.createElement("div");c.className="te-dos-plazos te-sencillo";var s=[].slice.call(document.querySelectorAll(".te-plazo-abierto")).filter(function(x){return x.querySelector(".te-periodo")});s[0].parentNode.insertBefore(c,s[0]);s.forEach(function(x){x.querySelectorAll(".te-tarjetas li:nth-child(n+2), .te-no-puedes").forEach(function(l){l.remove()});c.appendChild(x)});', alto: 3600);
        // Dos turnos que no puede hacer juntos: la Tarde del día antes del primero.
        $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => date('Y-m-d', strtotime(DB::table('app_vacantes')->where('id', $ids[0])->value('fecha').' -1 day')), 'turno' => 'noche', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->dia(7).'T15:00']);
        $tarde = $this->ultimo('app_vacantes')->id;
        $this->ok(self::AGENTE, '/turnos-extra/apuntarme', ['turnos' => [$tarde]]);
        $this->volcar('extra-chocan', '/turnos-extra');
        $this->foto('e04b-chocan', "#te-turno-{$tarde} .te-motivo-no", "#te-turno-{$tarde}", antes: $estilo("#te-turno-{$tarde}").'document.querySelectorAll(".te-siguiente").forEach(function(x){x.remove()});');
        $this->assertTrue(true);
    }

    /** Guía de gestión de turnos extra: capturas de ordenador (anchas), vistas por un responsable del cuadrante que hace turnos. */
    public function test_gestion_de_turnos_extra(): void
    {
        $resp = 5;
        $ancho = 980;
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [$resp]]]);
        $url = '/turnos-extra';
        $pagina = '.turnos-extra-page';
        $gestion = 'document.querySelector("[data-te-pestana=gestion]").click();';
        $vista = fn (string $id) => $gestion.'document.querySelectorAll("[data-te-vista]").forEach(function(v){v.hidden=v.id!=="'.$id.'"});';

        // Vacaciones de dos grupos: en cada turno queda uno menos del mínimo y lo puede cubrir el otro grupo.
        $mes = date('Y-m-01', strtotime($this->dia(100)));
        foreach ([[3, 0], [6, 1], [3, 3], [6, 4], [4, 7], [7, 8]] as [$pid, $salto]) {
            $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => $pid, 'fecha' => $this->diaTrabajo($pid, $mes, $salto)[0], 'modo' => 'vacaciones']);
        }
        $delMes = fn () => array_values(array_filter(app(TurnoExtraService::class)->turnosPorCubrir(), fn ($t) => $t['mes'] === substr($mes, 0, 7) && $t['pendientes'] > 0));
        $abrirMes = 'var b=document.querySelector("#card-por-cubrir [data-te-mes=\''.substr($mes, 0, 7).'\']"); if(b)b.click();';

        $this->volcar('gestion-extra', $url, $resp);
        $this->foto('t01-gestion', '#te-tab-gestion', $pagina, null, $ancho, 3, $gestion);
        $this->foto('t02-pasos', '.tg-paso-toca', '#te-inicio', null, $ancho, 3, $gestion);
        $this->foto('t03-desglose', '.sin-marca', '#te-desglose .app-modal-panel', null, 720, 3,
            $gestion.'document.getElementById("te-desglose-abrir").click();document.querySelectorAll("#te-desglose [data-desglose-vista=motivo] > details:first-of-type, #te-desglose [data-desglose-vista=motivo] > details:first-of-type > details:last-of-type").forEach(function(d){d.open=true});');
        $this->foto('t04-marcar', '#card-por-cubrir .js-todos, #te-lote-continuar', '#card-por-cubrir', null, $ancho, 3,
            $vista('card-por-cubrir').$abrirMes.'document.querySelector("[data-te-mes-lista=\''.substr($mes, 0, 7).'\'] .js-todos").click();');
        $this->foto('t05-plazo', '[data-dias="7"], #te-lote-boton', '#card-por-cubrir', null, $ancho, 3,
            $vista('card-por-cubrir').$abrirMes.'document.querySelector("[data-te-mes-lista=\''.substr($mes, 0, 7).'\'] .js-todos").click();document.getElementById("te-lote-continuar").click();document.querySelector("#te-lote [data-dias=\'7\']").click();');

        // Publicados: se apuntan los que libran ese día.
        $this->ok($resp, '/turnos-extra/lote', ['turnos' => array_column($delMes(), 'valor'), 'inscripcion_hasta' => $this->dia(7).'T14:00']);
        $turnos = DB::table('app_vacantes')->where('fecha', 'like', substr($mes, 0, 7).'%')->orderBy('fecha')->get();
        $this->assertGreaterThan(4, $turnos->count());
        $sinNadie = $turnos->last();
        foreach ($turnos->slice(0, -1) as $v) {
            foreach ([2, 3, 4, 6, 7] as $pid) {
                if ($this->tiposDia($pid, substr($v->fecha, 0, 10)) === ['libre']) {
                    $this->como($pid)->post("/turnos-extra/local-{$v->id}/apuntarse");
                }
            }
        }
        $turnos = DB::table('app_vacantes')->whereIn('id', $turnos->pluck('id'))->orderBy('fecha')->get();
        // Todos han dicho con cuántos se conforman menos uno.
        $periodo = $this->periodoDe((int) $turnos[0]->id);
        foreach ([2 => 2, 3 => 1, 6 => 0, 7 => 2] as $pid => $maximo) {
            DB::table(RepartoExtraService::MAXIMOS)->updateOrInsert(['policia_id' => $pid, 'periodo_id' => $periodo], ['maximo' => $maximo, 'actualizado_en' => now()]);
        }
        $this->volcar('gestion-extra-abiertos', $url, $resp);
        $this->foto('t06-abiertos', '#card-plazo .tg-turno:nth-of-type(1) .js-plazo-uno, #card-plazo form[data-confirmar-boton="Cerrar plazo"] button', '#card-plazo', null, $ancho, 3, $vista('card-plazo'));
        $this->foto('t07-cambiar-plazo', '#te-plazo-boton', '#te-plazo', null, $ancho, 3, $vista('card-plazo').'document.querySelector("#card-plazo .js-plazo-uno").click();document.querySelector("#te-plazo [data-dias=\'10\']").click();');
        $this->volcar('gestion-extra-ficha', "/turnos-extra/local-{$sinNadie->id}", $resp);
        // «Quién puede hacerlo» se pide al abrirla: en la foto va ya puesta en su fila.
        $lista = $this->como($resp)->get("/turnos-extra/local-{$sinNadie->id}/quien-puede", ['X-Requested-With' => 'XMLHttpRequest'])->getContent();
        $this->volcar('gestion-extra-quien', $url, $resp);
        $this->foto('t08-apuntar', '.te-quien li:first-child form button', '.tg-turno:has(#foto-quien)', null, $ancho, 3, $vista('card-plazo')
            .'var c=document.querySelector(".js-quien-puede[href$=\'local-'.$sinNadie->id.'/quien-puede\']").closest(".tg-turno").querySelector(".te-quien");c.id="foto-quien";c.closest("[data-te-mes-lista]").hidden=false;c.hidden=false;c.innerHTML='.json_encode($lista, JSON_HEX_TAG).';');

        // Plazo terminado: el reparto, con la antigüedad y el orden de preferencia de cada uno.
        foreach ([2, 3, 4, 6, 7] as $i => $pid) {
            DB::table('policias')->where('id', $pid)->update(['fecha_antiguedad' => (2008 + $i * 2).'-05-01']);
            foreach ($turnos->filter(fn ($v) => str_contains((string) $v->inscripciones, '"policiaId":'.$pid.',') || str_contains((string) $v->inscripciones, '"policiaId": '.$pid.','))->sortBy('fecha', SORT_REGULAR, $i % 2 === 0)->values() as $n => $v) {
                DB::table(RepartoExtraService::PREFERENCIAS)->updateOrInsert(['policia_id' => $pid, 'fecha' => substr($v->fecha, 0, 10), 'turno' => $v->turno], ['orden' => $n + 1, 'actualizado_en' => now()]);
            }
        }
        // Dos de los turnos acabaron antes, en otro plazo: dos repartos, con un botón para cada uno.
        $dos = $turnos->take(2);
        $this->ok($resp, '/turnos-extra/lote/plazo', ['plazo_turnos' => $dos->map(fn ($v) => 'tur|'.substr($v->fecha, 0, 10)."|{$v->turno}")->values()->all(), 'nuevo_plazo' => $this->dia(4).'T14:00']);
        foreach ($turnos as $v) {
            $this->terminarPlazo("local-{$v->id}");
        }
        $otro = $this->periodoDe((int) $turnos[0]->id);
        $antes = now()->subDays(3)->format('Y-m-d H:i:s');
        DB::table('app_vacantes')->where('periodo_id', $otro)->update(['inscripcion_hasta' => $antes]);
        DB::table('app_turnos_extra_periodos')->where('id', $otro)->update(['limite' => $antes]);
        $this->volcar('gestion-extra-reparto-dos', '/turnos-extra/reparto', $resp);
        $this->foto('t09b-repartos', '#te-repartos .btn', '#te-repartos', null, $ancho);
        // El resto de la guía, con todos en el mismo plazo.
        $limite = DB::table('app_turnos_extra_periodos')->where('id', $periodo)->value('limite');
        DB::table('app_vacantes')->where('periodo_id', $otro)->update(['periodo_id' => $periodo, 'inscripcion_hasta' => $limite]);
        $reparto = '/turnos-extra/reparto?anio='.(int) substr($mes, 0, 7);
        $this->volcar('gestion-extra-reparto', $reparto, $resp);
        $this->foto('t09-repartir', '#te-asignar-siguiente', $pagina, null, $ancho);
        $this->foto('t11-fuera-orden', '.te-fuera-orden[open] button', '.tg-agente:not(.tg-agente-toca)', null, $ancho, 3,
            'var o=document.querySelector(".tg-agente:not(.tg-agente-toca)");o.open=true;o.querySelectorAll("details").forEach(function(d){d.open=/fuera de orden/.test(d.querySelector("summary").textContent)});o.querySelector("textarea").value="Lo pide el servicio: conoce el dispositivo.";');
        // La propuesta de todo el mes, con un turno cambiado por quien reparte.
        $propuesta = $this->app->make(PropuestaRepartoService::class)->calcular((int) substr($mes, 0, 7));
        $cambio = collect($propuesta['plazas'])->map(fn ($x) => collect($x['apuntados'])->filter(fn ($a, $pid) => ! $a['no'] && $pid !== $x['agente'])->keys()->first())->filter();
        $k = (string) $cambio->keys()->first();
        $r = $this->como($resp)->followingRedirects()->post('/turnos-extra/reparto/propuesta', ['anio' => (int) substr($mes, 0, 7), 'hacer' => 'recalcular', 'agente' => [$k => $cambio[$k]],
            'propuesto' => [$k => $propuesta['plazas'][$k]['agente']], 'motivos' => [$k => 'Conoce el dispositivo de ese día']]);
        $this->foto('t17-propuesta', '#te-confirmar-reparto', $pagina, $r->getContent(), $ancho);
        // Un turno en el que el que va delante por horas prefiere otros.
        $conAviso = $turnos->first(fn ($v) => str_contains((string) $this->como($resp)->get("/turnos-extra/local-{$v->id}")->getContent(), 'te-aviso-preferencias'));
        $this->assertNotNull($conAviso);
        $this->volcar('gestion-extra-preferencias', "/turnos-extra/local-{$conAviso->id}", $resp);
        $this->foto('t13b-preferencias', '#te-aviso-preferencias', '.card:has(> .card-body > #te-aviso-preferencias)', null, $ancho);
        $sig = app(RepartoExtraService::class)->estado((int) substr($mes, 0, 7))['siguiente'];
        $asignado = "/turnos-extra/local-{$sig['g']['rep']}";
        $r = $this->como($resp)->followingRedirects()->post('/turnos-extra/reparto', ['anio' => (int) substr($mes, 0, 7), 'vacante_id' => $sig['g']['rep'], 'policia_id' => $sig['policia']->id]);
        $this->foto('t10-deshacer', '.alert form button, .alert button[type="submit"]', '.alert-success', $r->getContent(), $ancho);
        $this->volcar('gestion-extra-reabrir', "/turnos-extra/local-{$sinNadie->id}", $resp);
        $this->foto('t12-reabrir', 'form[action$="/reanunciar"] button', '.alert-warning', null, $ancho);
        $this->volcar('gestion-extra-asignado', $asignado, $resp);
        $this->foto('t13-ficha', 'form[action$="/desasignar"] button', 'main > .container', null, $ancho, 3, '', 1230);
        $this->foto('t16-ficha-botones', '.container > .card-gestion .actions summary, .container > .card-gestion .actions > a, .container > .card-gestion .actions > form > button', '.container > .card-gestion:last-child', null, $ancho);
        $this->volcar('gestion-extra-consultar', $url, $resp);
        // Quedan turnos abiertos, para que se vea el plazo al que unirse.
        $this->ok($resp, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $this->dia(25), 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->dia(7).'T14:00']);
        $this->volcar('gestion-extra-a-mano', $url, $resp);
        $this->foto('t14-a-mano', '#te-form [data-plazo], #te-mano-boton', '#card-publicar-extra', null, $ancho, 3, $vista('card-publicar-extra')
            .'var f=document.getElementById("te-form");f.elements.fecha.value="'.$this->dia(20).'";f.elements.motivo.value="Refuerzo por la feria";f.elements.fecha.dispatchEvent(new Event("input",{bubbles:true}));f.querySelector("[data-plazo]").click();', 3400);
        $this->foto('t15-consultar', '#te-ver-agente-texto, #te-whatsapp summary', '#te-consultar', null, $ancho, 3, $vista('te-consultar'));
        $this->assertTrue(true);
    }
}
