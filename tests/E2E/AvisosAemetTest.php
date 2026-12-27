<?php

namespace Tests\E2E;

use App\Services\AvisosAemetService;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Avisos de AEMET, como una notificación más: solo los que afectan a sa Pobla. Su web se imita. */
class AvisosAemetTest extends E2ETestCase
{
    private const ZONA = '645402';

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([AvisosAemetService::TABLA, 'app_notificaciones'] as $t) {
            DB::table($t)->delete();
        }
        $this->guardarReglas(['aemet' => ['niveles' => 'todos'], 'dashboard' => ['modulos' => ['otros' => true]]]);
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
        return DB::table('app_notificaciones')->where('hash', 'like', AvisosAemetService::HASH.'/%')->count();
    }

    /** @return list<string> lo que el agente 4 tiene sin leer de AEMET */
    private function sinLeer(int $id = 4): array
    {
        return DB::table('app_notificaciones')->where('user_id', $id)->where('hash', 'like', AvisosAemetService::HASH.'/%')->where('read', false)->orderBy('hash')->pluck('message')->all();
    }

    public function test_01_llega_como_una_notificacion_mas_y_una_sola_vez(): void
    {
        $this->aemet([self::cap('naranja')]);
        $this->artisan('avisos:aemet')->assertSuccessful();
        $n = $this->avisados();
        $this->assertGreaterThan(3, $n);
        $this->puedeVer(4, '/inicio')->assertSee('Ver mis notificaciones')->assertSee('Aviso AEMET naranja por vientos')->assertSee('rachas de 90 km/h')->assertDontSee('In English');
        $this->puedeVer(4, '/notificaciones')->assertSee('Aviso AEMET naranja por vientos')->assertSee('Avisos de AEMET');
        // Cambian las horas y el texto: se corrige la misma, sin repetirla.
        $this->aemet([self::cap('naranja', hasta: '+10 hours', texto: 'Rachas de 95 km/h.')]);
        $this->artisan('avisos:aemet')->assertSuccessful();
        $this->assertSame([1, $n], [DB::table(AvisosAemetService::TABLA)->count(), $this->avisados()]);
        $this->assertStringContainsString('Rachas de 95 km/h', $this->sinLeer()[0]);
        // Al tocarla lleva a la web de AEMET y queda leída.
        $id = DB::table('app_notificaciones')->where('user_id', 4)->value('id');
        $destino = $this->como(4)->get(route('notificaciones.abrir', $id))->assertRedirect()->headers->get('Location');
        $this->como(4)->get($destino)->assertRedirect(AvisosAemetService::WEB);
        $this->assertSame([], $this->sinLeer());
        $this->assertCount(1, $this->sinLeer(3));
    }

    public function test_02_solo_los_de_la_zona_de_sa_pobla_y_sin_los_de_la_costa(): void
    {
        $this->aemet([self::cap('rojo', zona: '645401'), self::cap('rojo', 'CO;Costeros', '645402C'), self::cap('verde'), self::cap('rojo', desde: '-9 hours', hasta: '-1 hour')]);
        $this->assertSame(['vigentes' => 0, 'nuevos' => 0], app(AvisosAemetService::class)->revisar());
        $this->assertSame(0, $this->avisados());
    }

    public function test_03_si_cambia_de_nivel_llega_otra_y_la_anterior_deja_de_estar_pendiente(): void
    {
        $svc = app(AvisosAemetService::class);
        $this->aemet([self::cap('naranja')]);
        $svc->revisar();
        $this->aemet([self::cap('rojo')]);
        $svc->revisar();
        $this->assertCount(1, $this->sinLeer());
        $this->assertStringContainsString('Aviso AEMET rojo por vientos', $this->sinLeer()[0]);
    }

    public function test_04_se_quita_al_caducar_o_si_aemet_lo_retira_pero_no_si_falla_la_consulta(): void
    {
        $svc = app(AvisosAemetService::class);
        $this->aemet([self::cap('naranja')]);
        $svc->revisar();
        $this->aemet([self::cap('naranja'), '']);
        $this->artisan('avisos:aemet')->assertFailed();
        $this->assertCount(1, $this->sinLeer());
        // Caducado: se quita aunque AEMET no responda.
        DB::table(AvisosAemetService::TABLA)->update(['hasta' => gmdate('Y-m-d H:i:s', time() - 60)]);
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('<html>mantenimiento</html>')]);
        $this->assertNull($svc->revisar());
        $this->assertSame([], $this->sinLeer());
        // Retirado por AEMET antes de tiempo.
        $this->aemet([self::cap('amarillo', 'NI;Nieblas')]);
        $svc->revisar();
        $this->assertCount(1, $this->sinLeer());
        $this->aemet([]);
        $svc->revisar();
        $this->assertSame([], $this->sinLeer());
    }

    public function test_05_en_configuraciones_se_elige_que_niveles_se_notifican(): void
    {
        $datos = $this->formulario($this->puedeVer(1, '/configuraciones')->assertSee('Avisos de AEMET')->getContent(), '/configuraciones');
        $this->assertSame('todos', $datos['aemet_niveles']);
        $this->rechazado(1, '/configuraciones', ['aemet_niveles' => 'x'] + $datos);
        $this->ok(1, '/configuraciones', ['aemet_niveles' => 'graves'] + $datos);
        $this->app->forgetScopedInstances();
        $this->aemet([self::cap('amarillo', 'NI;Nieblas'), self::cap('naranja')]);
        app(AvisosAemetService::class)->revisar();
        $this->assertCount(1, $this->sinLeer());
        $this->assertStringContainsString('naranja', $this->sinLeer()[0]);
    }

    public function test_06_dos_avisos_iguales_el_mismo_dia_llegan_los_dos(): void
    {
        $this->aemet([self::cap('naranja', desde: 'tomorrow 20:00', hasta: 'tomorrow 23:59', texto: 'Por la noche.'), self::cap('naranja', desde: 'tomorrow 06:00', hasta: 'tomorrow 11:59', texto: 'Por la mañana.')]);
        $this->assertSame(['vigentes' => 2, 'nuevos' => 2], app(AvisosAemetService::class)->revisar());
        $this->assertSame(['vigentes' => 2, 'nuevos' => 0], app(AvisosAemetService::class)->revisar());
        $this->assertCount(2, $this->sinLeer());
    }

    public function test_07_con_el_boton_otros_apagado_no_se_notifican(): void
    {
        $this->aemet([self::cap('naranja')]);
        app(AvisosAemetService::class)->revisar();
        $n = $this->avisados();
        $this->guardarReglas(['dashboard' => ['modulos' => ['otros' => false]]]);
        $this->puedeVer(4, '/notificaciones')->assertDontSee('name="movil[avisos-aemet]"', false);
        $this->puedeVer(1, '/configuraciones')->assertSee('ahora está apagado: no se notifican');
        $this->app->forgetScopedInstances();
        $this->aemet([self::cap('rojo')]);
        $this->artisan('avisos:aemet')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame([$n, []], [$this->avisados(), $this->sinLeer()]);
        // Al encenderlo, en la siguiente revisión llegan los que haya.
        $this->guardarReglas(['dashboard' => ['modulos' => ['otros' => true]]]);
        $this->puedeVer(4, '/notificaciones')->assertSee('name="movil[avisos-aemet]"', false);
        $this->app->forgetScopedInstances();
        $this->artisan('avisos:aemet')->assertSuccessful();
        $this->assertStringContainsString('rojo', $this->sinLeer()[0]);
    }
}
