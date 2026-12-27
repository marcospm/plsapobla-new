<?php

namespace Tests\E2E;

use App\Services\AvisosAemetService;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Avisos de AEMET en Inicio y en la campana: solo los que afectan a sa Pobla. Su web se imita. */
class AvisosAemetTest extends E2ETestCase
{
    private const ZONA = '645402';

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([AvisosAemetService::TABLA, AvisosAemetService::LEIDOS, 'app_notificaciones'] as $t) {
            DB::table($t)->delete();
        }
        $this->guardarReglas(['aemet' => ['inicio' => 'todos', 'notificar' => 'graves'], 'dashboard' => ['modulos' => ['otros' => true]]]);
        $this->app->forgetScopedInstances();
    }

    /** Un aviso como los de AEMET (CAP 1.2), en castellano y en inglés. */
    private static function cap(string $nivel, string $fenomeno = 'VI;Vientos', string $zona = self::ZONA, string $desde = '+2 hours', string $hasta = '+9 hours', string $texto = 'Viento del norte con rachas de 90 km/h.'): string
    {
        $f = fn (string $cuando) => (new \DateTimeImmutable($cuando, new \DateTimeZone('Europe/Madrid')))->format('Y-m-d\TH:i:sP');
        $info = fn (string $idioma, string $t) => "<info><language>{$idioma}</language><event>Aviso</event><eventCode><valueName>AEMET-Meteoalerta fenomeno</valueName><value>{$fenomeno}</value></eventCode>"
            ."<onset>{$f($desde)}</onset><expires>{$f($hasta)}</expires><description>{$t}</description><parameter><valueName>AEMET-Meteoalerta nivel</valueName><value>{$nivel}</value></parameter>"
            ."<area><areaDesc>Zona</areaDesc><geocode><valueName>AEMET-Meteoalerta zona</valueName><value>{$zona}</value></geocode></area></info>";

        return '<?xml version="1.0" encoding="UTF-8"?><alert xmlns = "urn:oasis:names:tc:emergency:cap:1.2"><identifier>x</identifier><msgType>Alert</msgType>'.$info('en-GB', 'In English').$info('es-ES', $texto).'</alert>';
    }

    /**
     * AEMET responde con estos avisos.
     *
     * @param  list<string>  $caps
     */
    private function aemet(array $caps): void
    {
        $base = 'https://www.aemet.es/documentos_d/eltiempo/prediccion/avisos/cap/';
        $items = "<item><title>Estado completo de avisos</title><link>{$base}todo.tar.gz</link></item>";
        $respuestas = [];
        foreach ($caps as $i => $cap) {
            $items .= "<item><title>Aviso</title><link>{$base}{$i}.xml</link></item>";
            $respuestas["{$base}{$i}.xml"] = $cap === '' ? Http::response('', 500) : Http::response($cap);
        }
        $canal = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><link>https://www.aemet.es/es/eltiempo/prediccion/avisos?l='.self::ZONA."</link>{$items}</channel></rss>";
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([AvisosAemetService::CANAL => Http::response($canal)] + $respuestas);
    }

    private function avisados(): int
    {
        return DB::table('app_notificaciones')->where('hash', AvisosAemetService::HASH)->count();
    }

    public function test_01_sale_en_inicio_y_se_notifica_una_sola_vez(): void
    {
        $this->aemet([self::cap('naranja')]);
        $this->artisan('avisos:aemet')->assertSuccessful();
        $this->puedeVer(4, '/inicio')->assertSee('Aviso AEMET naranja: vientos')->assertSee('rachas de 90 km/h')->assertDontSee('In English')->assertSee(AvisosAemetService::WEB, false);
        $n = $this->avisados();
        $this->assertGreaterThan(3, $n);
        // Cambian las horas y el texto: es el mismo aviso, actualizado y sin volver a notificar.
        $this->aemet([self::cap('naranja', hasta: '+10 hours', texto: 'Rachas de 95 km/h.')]);
        $this->artisan('avisos:aemet')->assertSuccessful();
        $this->assertSame([1, $n], [DB::table(AvisosAemetService::TABLA)->count(), $this->avisados()]);
        $this->puedeVer(4, '/inicio')->assertSee('Rachas de 95 km/h');
        // La notificación lleva a la web de AEMET.
        $id = DB::table('app_notificaciones')->where('user_id', 4)->value('id');
        $this->como(4)->get(route('notificaciones.abrir', $id))->assertRedirect(url('/avisos-aemet'));
        $this->como(4)->get('/avisos-aemet')->assertRedirect(AvisosAemetService::WEB);
    }

    public function test_02_solo_los_de_la_zona_de_sa_pobla_y_sin_los_de_la_costa(): void
    {
        $this->aemet([self::cap('rojo', zona: '645401'), self::cap('rojo', 'CO;Costeros', '645402C'), self::cap('verde'), self::cap('rojo', desde: '-9 hours', hasta: '-1 hour')]);
        $this->assertSame(['vigentes' => 0, 'nuevos' => 0], app(AvisosAemetService::class)->revisar());
        $this->puedeVer(4, '/inicio')->assertDontSee('Aviso AEMET');
        $this->assertSame(0, $this->avisados());
    }

    public function test_03_marcarlo_como_leido_lo_quita_solo_a_quien_lo_marca_y_si_sube_de_nivel_vuelve(): void
    {
        $this->aemet([self::cap('naranja')]);
        app(AvisosAemetService::class)->revisar();
        $id = $this->ultimo(AvisosAemetService::TABLA)->id;
        $this->ok(4, "/avisos-aemet/{$id}/leido");
        $this->puedeVer(4, '/inicio')->assertDontSee('Aviso AEMET naranja: vientos');
        $this->assertSame(0, DB::table('app_notificaciones')->where('user_id', 4)->where('read', false)->count());
        $this->puedeVer(3, '/inicio')->assertSee('Aviso AEMET naranja: vientos');
        app(AvisosAemetService::class)->revisar();
        $this->puedeVer(4, '/inicio')->assertDontSee('Aviso AEMET naranja: vientos');
        $this->aemet([self::cap('rojo')]);
        app(AvisosAemetService::class)->revisar();
        $this->puedeVer(4, '/inicio')->assertSee('Aviso AEMET rojo: vientos')->assertDontSee('Aviso AEMET naranja: vientos');
    }

    public function test_04_se_quita_al_caducar_o_si_aemet_lo_retira_pero_no_si_falla_la_consulta(): void
    {
        $svc = app(AvisosAemetService::class);
        $this->aemet([self::cap('naranja')]);
        $svc->revisar();
        $this->aemet([self::cap('naranja'), '']);
        $this->artisan('avisos:aemet')->assertFailed();
        $this->puedeVer(4, '/inicio')->assertSee('Aviso AEMET naranja: vientos');
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('<html>mantenimiento</html>')]);
        $this->assertNull($svc->revisar());
        $this->puedeVer(4, '/inicio')->assertSee('Aviso AEMET naranja: vientos');
        $this->aemet([]);
        $svc->revisar();
        $this->puedeVer(4, '/inicio')->assertDontSee('Aviso AEMET naranja: vientos');
        $this->aemet([self::cap('naranja')]);
        $svc->revisar();
        DB::table(AvisosAemetService::TABLA)->update(['hasta' => gmdate('Y-m-d H:i:s', time() - 60)]);
        $this->puedeVer(4, '/inicio')->assertDontSee('Aviso AEMET naranja: vientos');
    }

    public function test_06_dos_avisos_iguales_el_mismo_dia_salen_los_dos(): void
    {
        $this->aemet([self::cap('naranja', desde: 'tomorrow 20:00', hasta: 'tomorrow 23:59', texto: 'Por la noche.'), self::cap('naranja', desde: 'tomorrow 06:00', hasta: 'tomorrow 11:59', texto: 'Por la mañana.')]);
        $this->assertSame(['vigentes' => 2, 'nuevos' => 2], app(AvisosAemetService::class)->revisar());
        $this->assertSame(['vigentes' => 2, 'nuevos' => 0], app(AvisosAemetService::class)->revisar());
        $this->puedeVer(4, '/inicio')->assertSee('Por la noche.')->assertSee('Por la mañana.');
    }

    public function test_07_con_el_boton_otros_apagado_ni_salen_ni_se_notifican(): void
    {
        $this->aemet([self::cap('naranja')]);
        app(AvisosAemetService::class)->revisar();
        $n = $this->avisados();
        $this->guardarReglas(['dashboard' => ['modulos' => ['otros' => false]]]);
        foreach ([1, 4] as $id) {
            $this->puedeVer($id, '/inicio')->assertDontSee('aria-label="Aviso AEMET"', false);
        }
        $this->puedeVer(4, '/notificaciones')->assertDontSee('name="movil[avisos-aemet]"', false);
        $this->puedeVer(1, '/configuraciones')->assertSee('ahora está apagado: ni salen ni se notifican');
        $this->aemet([self::cap('rojo')]);
        $this->artisan('avisos:aemet')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame($n, $this->avisados());
        // Al encenderlo, en la siguiente revisión salen y se notifican los que haya.
        $this->guardarReglas(['dashboard' => ['modulos' => ['otros' => true]]]);
        $this->puedeVer(4, '/inicio')->assertDontSee('aria-label="Aviso AEMET"', false);
        $this->puedeVer(4, '/notificaciones')->assertSee('name="movil[avisos-aemet]"', false);
        $this->artisan('avisos:aemet')->assertSuccessful();
        $this->puedeVer(4, '/inicio')->assertSee('Aviso AEMET rojo: vientos');
        $this->assertSame(2 * $n, $this->avisados());
    }

    public function test_05_los_amarillos_no_se_notifican_y_se_puede_cambiar_en_configuraciones(): void
    {
        $this->aemet([self::cap('amarillo', 'NI;Nieblas')]);
        app(AvisosAemetService::class)->revisar();
        $this->puedeVer(4, '/inicio')->assertSee('Aviso AEMET amarillo: nieblas');
        $this->assertSame(0, $this->avisados());
        $datos = $this->formulario($this->puedeVer(1, '/configuraciones')->assertSee('Avisos de AEMET')->getContent(), '/configuraciones');
        $this->assertSame(['inicio' => 'todos', 'notificar' => 'graves'], $datos['aemet']);
        $this->rechazado(1, '/configuraciones', ['aemet' => ['inicio' => 'x', 'notificar' => 'todos']] + $datos);
        $this->ok(1, '/configuraciones', ['aemet' => ['inicio' => 'graves', 'notificar' => 'todos']] + $datos);
        $this->puedeVer(4, '/inicio')->assertDontSee('Aviso AEMET amarillo: nieblas');
        DB::table(AvisosAemetService::TABLA)->delete();
        app()->forgetInstance(AvisosAemetService::class);
        app(AvisosAemetService::class)->revisar();
        $this->assertGreaterThan(3, $this->avisados());
    }
}
