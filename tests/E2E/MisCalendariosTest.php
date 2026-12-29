<?php

namespace Tests\E2E;

use App\Services\CalendarioExternoService;
use App\Services\CuadranteEnCalendarioService;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Complemento «Mis calendarios»: con el interruptor de Configuraciones encendido, un agente conecta su Google Calendar
 * (dirección secreta iCal) o un calendario público de Apple (iCloud) y sus eventos salen en «Mi cuadrante», solo para él.
 * Agente de prueba: id 6 (Nº 105); otro: id 7.
 */
class MisCalendariosTest extends E2ETestCase
{
    private const GOOGLE = 'https://calendar.google.com/calendar/ical/agente%40gmail.com/private-abc123/basic.ics';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 0]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        DB::table(CalendarioExternoService::TABLA)->delete();
        DB::table(CuadranteEnCalendarioService::TABLA)->delete();
        $this->guardarReglas(['complementos' => ['calendarioGoogle' => true]]);
    }

    /** Un calendario con un evento de todo el día de dos días, uno con hora y uno semanal que se repite 3 veces. */
    private function ics(): string
    {
        $d = fn (int $n) => str_replace('-', '', $this->dia($n));

        return implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Google Inc//Google Calendar 70.9054//EN',
            'BEGIN:VEVENT', 'UID:a@x', 'DTSTART;VALUE=DATE:'.$d(3), 'DTEND;VALUE=DATE:'.$d(5), 'SUMMARY:Boda de mi prima', 'END:VEVENT',
            'BEGIN:VEVENT', 'UID:b@x', 'DTSTART;TZID=Europe/Madrid:'.$d(4).'T173000', 'DTEND;TZID=Europe/Madrid:'.$d(4).'T183000', 'SUMMARY:Dentista', 'END:VEVENT',
            'BEGIN:VEVENT', 'UID:c@x', 'DTSTART;TZID=Europe/Madrid:'.$d(1).'T090000', 'DTEND;TZID=Europe/Madrid:'.$d(1).'T100000', 'RRULE:FREQ=WEEKLY;COUNT=3', 'SUMMARY:Gimnasio', 'END:VEVENT',
            'BEGIN:VEVENT', 'UID:d@x', 'DTSTART;VALUE=DATE:'.$d(2), 'STATUS:CANCELLED', 'SUMMARY:Anulado', 'END:VEVENT',
            'END:VCALENDAR', '',
        ]);
    }

    public function test_apagado_no_sale_ni_se_puede_conectar(): void
    {
        $this->guardarReglas(['complementos' => ['calendarioGoogle' => false]]);
        $this->como(6)->get('/cuadrante?mine=1')->assertOk()->assertDontSee('Mis calendarios');
        $this->como(6)->post('/cuadrante/google', ['calendario_url' => self::GOOGLE])->assertNotFound();
        $this->assertSame(0, DB::table(CalendarioExternoService::TABLA)->count());
    }

    public function test_conectar_google_y_ver_los_eventos_en_mi_cuadrante(): void
    {
        Http::fake([self::GOOGLE => Http::response($this->ics(), 200, ['Content-Type' => 'text/calendar'])]);
        $this->como(6)->get('/cuadrante?mine=1')->assertOk()->assertSee('Mis calendarios')->assertSee('Dirección secreta en formato iCal');

        $this->ok(6, '/cuadrante/google', ['calendario_url' => self::GOOGLE, 'calendario_nombre' => 'Personal']);
        $this->assertStringContainsString('Conectado: 6 eventos', $this->ultimoAviso, 'Boda (2 días) + dentista + gimnasio ×3; el anulado no');

        $fila = DB::table(CalendarioExternoService::TABLA)->where('policia_id', 6)->first();
        $this->assertStringNotContainsString('private-abc123', (string) $fila->url_cifrada, 'La dirección se guarda cifrada');

        $eventos = collect(json_decode((string) $fila->eventos, true));
        $this->assertSame([$this->dia(3), $this->dia(4)], $eventos->where('titulo', 'Boda de mi prima')->pluck('fecha')->all());
        $this->assertSame([$this->dia(1), $this->dia(8), $this->dia(15)], $eventos->where('titulo', 'Gimnasio')->pluck('fecha')->all());
        $dentista = $eventos->firstWhere('titulo', 'Dentista');
        $this->assertSame(['17:30', '18:30'], [$dentista['hora'], $dentista['fin']], 'Con la hora de aquí');

        $mes = substr($this->dia(4), 0, 7);
        $html = $this->como(6)->get('/cuadrante?mine=1&mes='.$mes)->assertOk()->getContent();
        $this->assertStringContainsString('mi-cal-google', $html, 'Los días con eventos llevan la marca');
        $this->assertStringContainsString('Dentista', $html);
        $this->assertStringContainsString('Personal', $html);

        // Solo los ve él: ni otro agente…
        $this->assertStringNotContainsString('Dentista', $this->como(7)->get('/cuadrante?mine=1&mes='.$mes)->getContent());

        // …ni quien abre su link para familiares con el PIN.
        $this->ok(6, '/cuadrante/enlace', ['pin_enlace' => '4321']);
        $token = (string) DB::table('app_cuadrante_enlaces')->where('policia_id', 6)->value('token');
        auth()->logout();
        $pin = $this->post("/c/{$token}/pin", ['pin' => '4321']);
        $cookie = collect($pin->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'cuadrante_compartido_'));
        $compartido = $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get("/c/{$token}?mes={$mes}")->assertOk()->getContent();
        $this->assertStringContainsString('mi-cal-table', $compartido, 'El link enseña el calendario');
        foreach (['Dentista', 'Boda de mi prima', 'Gimnasio', 'mi-cal-google', 'Mis calendarios'] as $texto) {
            $this->assertStringNotContainsString($texto, $compartido, "El link para familiares no enseña «{$texto}»");
        }
    }

    public function test_solo_acepta_enlaces_de_google_o_de_icloud(): void
    {
        foreach (['https://evil.example.com/cal.ics', 'http://calendar.google.com/calendar/ical/x/basic.ics', 'https://calendar.google.com:8443/calendar/ical/x/basic.ics', 'https://127.0.0.1/published/x', 'file:///etc/passwd'] as $url) {
            $this->como(6)->post('/cuadrante/google', ['calendario_url' => $url])->assertSessionHasErrors('calendario_url');
        }
        Http::assertNothingSent();
        $this->assertSame(0, DB::table(CalendarioExternoService::TABLA)->count());
    }

    public function test_conectar_icloud_sigue_su_redireccion_pero_no_otra(): void
    {
        Http::fake([
            'https://p12-caldav.icloud.com/published/2/AAAA' => Http::response('', 301, ['Location' => 'https://p52-caldav.icloud.com/published/2/AAAA']),
            'https://p52-caldav.icloud.com/published/2/AAAA' => Http::response($this->ics(), 200),
            'https://p12-caldav.icloud.com/published/2/MALO' => Http::response('', 302, ['Location' => 'https://evil.example.com/x.ics']),
        ]);
        $this->ok(6, '/cuadrante/google', ['calendario_url' => 'webcal://p12-caldav.icloud.com/published/2/AAAA']);
        $this->assertSame('Calendario de Apple', DB::table(CalendarioExternoService::TABLA)->where('policia_id', 6)->value('nombre'));

        $this->como(6)->post('/cuadrante/google', ['calendario_url' => 'webcal://p12-caldav.icloud.com/published/2/MALO'])->assertSessionHasErrors('calendario_url');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'evil.example.com'));
        $this->assertSame(1, DB::table(CalendarioExternoService::TABLA)->count());
    }

    public function test_si_falla_al_actualizar_se_queda_la_copia_y_se_avisa(): void
    {
        Http::fake([self::GOOGLE => Http::sequence()->push($this->ics(), 200)->push('', 404)]);
        $this->ok(6, '/cuadrante/google', ['calendario_url' => self::GOOGLE]);
        $this->ok(6, '/cuadrante/google/actualizar', []);

        $fila = DB::table(CalendarioExternoService::TABLA)->where('policia_id', 6)->first();
        $this->assertCount(6, json_decode((string) $fila->eventos, true));
        $this->assertStringContainsString('No se puede leer ese calendario', (string) $fila->error);
        $this->como(6)->get('/cuadrante?mine=1&google=1')->assertSee('No se puede leer ese calendario');
    }

    public function test_mi_cuadrante_no_espera_al_calendario_y_la_copia_se_renueva_despues(): void
    {
        $nuevo = str_replace('Dentista', 'Oculista', $this->ics());
        Http::fake([self::GOOGLE => Http::sequence()->push($this->ics(), 200)->push($nuevo, 200)->push($nuevo, 200)]);
        $this->ok(6, '/cuadrante/google', ['calendario_url' => self::GOOGLE]);
        $url = '/cuadrante?mine=1&mes='.$this->mes(4);
        $caducar = fn () => DB::table(CalendarioExternoService::TABLA)->update(['leido_en' => now()->subMinutes(31)]);

        // Con la copia reciente no se pide nada.
        $this->puedeVer(6, $url)->assertDontSee('id="mi-google-nuevos"', false);
        $this->como(6)->postJson('/cuadrante/google/renovar')->assertOk()->assertExactJson(['cambios' => false]);
        Http::assertSentCount(1);

        // Caducada: la página sale con la copia, sin llamar a Google, y lleva lo necesario para renovarla.
        $caducar();
        $this->puedeVer(6, $url)->assertSee('Dentista')->assertSee('id="mi-google-nuevos"', false);
        Http::assertSentCount(1);

        // Otro agente no renueva los de este.
        $this->como(7)->postJson('/cuadrante/google/renovar')->assertExactJson(['cambios' => false]);
        Http::assertSentCount(1);

        $this->como(6)->postJson('/cuadrante/google/renovar')->assertOk()->assertExactJson(['cambios' => true]);
        $this->puedeVer(6, $url)->assertSee('Oculista')->assertDontSee('Dentista');

        $caducar();
        $this->como(6)->postJson('/cuadrante/google/renovar')->assertExactJson(['cambios' => false]);

        $this->guardarReglas(['complementos' => ['calendarioGoogle' => false]]);
        $this->como(6)->postJson('/cuadrante/google/renovar')->assertNotFound();
    }

    public function test_solo_lo_desconecta_su_dueno(): void
    {
        Http::fake([self::GOOGLE => Http::response($this->ics(), 200)]);
        $this->ok(6, '/cuadrante/google', ['calendario_url' => self::GOOGLE]);
        $id = (int) DB::table(CalendarioExternoService::TABLA)->value('id');

        $this->como(7)->post("/cuadrante/google/{$id}/borrar")->assertNotFound();
        $this->assertSame(1, DB::table(CalendarioExternoService::TABLA)->count());
        $this->ok(6, "/cuadrante/google/{$id}/borrar", []);
        $this->assertSame(0, DB::table(CalendarioExternoService::TABLA)->count());
    }

    public function test_configuraciones_enciende_y_apaga_el_complemento(): void
    {
        $this->guardarReglas(['complementos' => ['calendarioGoogle' => false]]);
        $this->como(1)->get('/configuraciones')->assertOk()->assertSee('Mis calendarios de Google y Apple');
        $this->app->forgetScopedInstances();
        $this->assertFalse(CalendarioExternoService::activo());
    }

    /** @return list<array{fecha:string, hora:?string, fin:?string, titulo:string}> lo que vería Google o el iPhone, sin sesión */
    private function calendarioDe(string $url): array
    {
        auth()->logout();
        $this->flushSession();
        $r = $this->get($url)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8');

        return CalendarioExternoService::eventos((string) $r->getContent());
    }

    public function test_mi_cuadrante_en_google_calendar_o_en_el_iphone(): void
    {
        $this->como(6)->get('/cuadrante?mine=1')->assertOk()->assertSee('Crear mi enlace')->assertDontSee('id="mi-propio-url"', false);
        $this->ok(6, '/cuadrante/calendario');
        $url = (string) CuadranteEnCalendarioService::enlaceDe(6);
        $this->ok(6, '/cuadrante/calendario');
        $this->assertSame($url, CuadranteEnCalendarioService::enlaceDe(6), 'Repetirlo no cambia el enlace que ya ha puesto en su calendario');
        $this->como(6)->get('/cuadrante?mine=1&google=1')->assertOk()->assertSee($url)->assertSee('Añadir al iPhone')->assertSee('href="webcal://', false)
            // Lo que cita la guía del cuadrante.
            ->assertSee('Ver mi cuadrante en Google Calendar o en el iPhone')->assertSee('Copiar enlace')->assertSee('Ponerlo en el iPhone')->assertSee('Borrar enlace');
        $this->como(6)->get('/guias/cuadrante')->assertOk()->assertSee('Crear mi enlace')->assertSee('q06-calendario.png', false);
        $this->assertStringNotContainsString($url, $this->como(7)->get('/cuadrante?mine=1&google=1')->getContent(), 'Cada uno ve solo el suyo');

        [$f, $turno] = $this->diaTrabajo(6, $this->dia(10));
        $libre = $this->diaLibre(6, $this->dia(10));
        $delDia = fn (string $fecha) => array_values(array_filter($this->calendarioDe($url), fn ($e) => $e['fecha'] === $fecha));
        $esperado = $turno === 'dia' ? ['06:00', '18:00', 'Turno de día 06:00–18:00'] : ['18:00', '00:00', 'Turno de tarde 18:00–06:00'];
        $this->assertSame([$esperado], array_map(fn ($e) => [$e['hora'], $e['fin'], $e['titulo']], $delDia($f)), 'Con la hora de aquí, también en verano; el que acaba al día siguiente, solo hasta las 00:00');
        $this->assertSame([], $delDia($libre), 'Los libres no salen');

        // Un cambio en el cuadrante sale la próxima vez que lo leen, sin tocar el enlace ni contar el motivo.
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 6, 'fecha' => $libre, 'modo' => 'dia', 'motivo' => 'Motivo privado']);
        $this->assertSame(['Turno extra de día 06:00–18:00'], array_column($delDia($libre), 'titulo'));
        $this->assertStringNotContainsString('Motivo privado', (string) $this->get($url)->getContent());

        // Una ausencia sale de todo el día, sin horas.
        DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->where('c.policia_id', 6)->where('d.fecha', $f)->update(['d.tipo' => 'ap']);
        $this->assertSame([[null, 'AP (asuntos propios)']], array_map(fn ($e) => [$e['hora'], $e['titulo']], $delDia($f)));

        // Un turno extra de noche en otro municipio, guardado con el día en que acaba, es uno solo.
        $id = DB::table('turnos_municipales')->insertGetId(['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => $this->dia(20), 'fecha_fin' => $this->dia(21), 'hora_inicio' => '22:00', 'hora_fin' => '04:00', 'activo' => true]);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $id, 'policia_id' => 6, 'estado' => 'asignado']);
        $muro = array_values(array_filter($this->calendarioDe($url), fn ($e) => $e['titulo'] === 'Turno extra en Muro 22:00–04:00'));
        $this->assertSame([[$this->dia(20), '22:00', '00:00']], array_map(fn ($e) => [$e['fecha'], $e['hora'], $e['fin']], $muro));
    }

    public function test_el_enlace_del_cuadrante_deja_de_valer(): void
    {
        $this->ok(6, '/cuadrante/calendario');
        $url = (string) CuadranteEnCalendarioService::enlaceDe(6);
        $this->get(route('cuadrante.calendario', str_repeat('a', 40)))->assertNotFound();

        DB::table('policias')->where('id', 6)->update(['activo' => false]);
        $this->get($url)->assertNotFound();
        DB::table('policias')->where('id', 6)->update(['activo' => true]);
        $this->get($url)->assertOk();

        $this->guardarReglas(['complementos' => ['calendarioGoogle' => false]]);
        $this->app->forgetScopedInstances();
        $this->get($url)->assertNotFound();
        $this->como(7)->post('/cuadrante/calendario')->assertNotFound();
        $this->guardarReglas(['complementos' => ['calendarioGoogle' => true]]);
        $this->app->forgetScopedInstances();

        $this->ok(6, '/cuadrante/calendario/borrar');
        $this->get($url)->assertNotFound();
    }
}
