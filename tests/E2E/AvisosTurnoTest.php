<?php

namespace Tests\E2E;

use App\Services\AvisosTurnoService;
use App\Services\HojaServicioService;
use App\Support\Fechas;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

/**
 * Avisos automáticos de Telegram de cada turno: órdenes e instrucciones previstas X minutos antes
 * de empezar (solo si hay alguna) y recordatorio del parte diario X minutos antes de acabar.
 * Cada uno sale una sola vez, se puede apagar en Configuraciones y los minutos se configuran.
 */
class AvisosTurnoTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 3]);
        foreach (DB::table('policias')->pluck('id') as $id) {
            DB::table('policias')->where('id', $id)->update(['telegram_chat_id' => (string) (9000 + $id)]);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => null]);
        $this->guardarReglas(['telegram' => ['enabled' => true, 'redirectAll' => false, 'botToken' => '123456:'.str_repeat('A', 35)],
            'avisosTurno' => ['minutosAntesInicio' => null, 'minutosAntesFin' => null]]);
        $this->apagados([]);
        Http::swap(new Factory);
        Http::fake();
    }

    /** Mensajes de Telegram apagados en Configuraciones (sustituye la lista entera). */
    private function apagados(array $claves): void
    {
        $pl = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true) ?: [];
        $pl['meta']['rules']['telegram']['desactivados'] = $claves;
        DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($pl)]);
    }

    /** Envía el formulario de Configuraciones tal cual sale, cambiando solo las cifras indicadas. */
    private function guardarMinutos(string $inicio, string $fin): TestResponse
    {
        $datos = $this->formulario($this->como(1)->get('/configuraciones')->assertOk()->getContent(), '/configuraciones');
        $this->assertArrayHasKey('avisosTurno_minutosAntesInicio', $datos['n']);
        $datos['n']['avisosTurno_minutosAntesInicio'] = $inicio;
        $datos['n']['avisosTurno_minutosAntesFin'] = $fin;

        return $this->como(1)->post('/configuraciones', $datos);
    }

    /** @return list<string> textos enviados a Telegram */
    private function enviados(): array
    {
        return collect(Http::recorded())->map(fn ($r) => $r[0])->filter(fn (PeticionHttp $r) => str_contains($r->url(), 'sendMessage'))
            ->map(fn (PeticionHttp $r) => (string) ($r->data()['text'] ?? ''))->values()->all();
    }

    private function enviar(string $momento): array
    {
        $this->app->forgetScopedInstances();

        return app(AvisosTurnoService::class)->enviarPendientes(new DateTimeImmutable($momento, Fechas::tz()));
    }

    /**
     * Primera fecha desde hoy + $desde en la que alguien trabaja ese turno.
     *
     * @return array{0: string, 1: list<int>}
     */
    private function turnoConAgentes(int $desde, string $turno): array
    {
        for ($i = $desde; $i < $desde + 8; $i++) {
            if ($ids = $this->deTurno($this->dia($i), $turno)) {
                return [$this->dia($i), $ids];
            }
        }
        $this->fail("Nadie trabaja de {$turno} desde el día {$desde}");
    }

    /** @return list<int> agentes de trabajo en ese turno */
    private function deTurno(string $f, string $turno): array
    {
        return app(HojaServicioService::class)->deTurno($f, $turno)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    public function test_01_recordatorio_del_parte_antes_de_acabar_una_sola_vez(): void
    {
        [$f, $agentes] = $this->turnoConAgentes(3, 'dia');
        $this->assertNotEmpty($agentes);

        // Antes de la hora configurada (60 min antes de las 18:00) no sale nada.
        $this->assertSame([], $this->enviar("{$f} 16:59"));
        $this->assertSame([], $this->enviados());

        $hecho = $this->enviar("{$f} 17:00");
        $this->assertSame([['tipo' => 'parte', 'fecha' => $f, 'turno' => 'dia', 'destinatarios' => count($agentes)]], $hecho);
        $textos = $this->enviados();
        $this->assertCount(count($agentes), $textos);
        $this->assertStringContainsString('Recuerda rellenar el parte diario de servicio', $textos[0]);
        $this->assertStringContainsString('acaba a las 18:00', $textos[0]);

        // No se repite en la siguiente ejecución.
        $this->assertSame([], $this->enviar("{$f} 17:01"));
        $this->assertCount(count($agentes), $this->enviados());

        // Sin órdenes ni instrucciones previstas, no hay aviso de inicio.
        $this->assertSame([], $this->enviar("{$f} 17:50"));
        $this->assertSame(0, DB::table(AvisosTurnoService::TABLA)->where('fecha', $f)->where('tipo', 'instrucciones')->count());
    }

    public function test_02_ordenes_e_instrucciones_antes_de_empezar(): void
    {
        [$f, $agentes] = $this->turnoConAgentes(12, 'noche');
        $this->assertNotEmpty($agentes);
        $ordenId = DB::table('ordenes_servicio')->insertGetId(['titulo' => 'Control de alcoholemia', 'fecha' => $f, 'archivo_nombre' => 'o.pdf', 'storage_path' => "{$f}/o.pdf", 'subido_por_id' => 1, 'creado_en' => now()]);
        $this->ok(1, '/hojas-servicio/planificar', ['turnos' => ["{$f}|noche"], 'orden_ids' => [$ordenId], 'instrucciones' => ['Vigilar la feria']]);
        $this->assertSame(2, DB::table(HojaServicioService::TABLA_PREVISTAS)->where('fecha', $f)->where('turno', 'noche')->count());

        $this->assertSame([], array_values(array_filter($this->enviar("{$f} 17:49"), fn ($a) => $a['tipo'] === 'instrucciones')));
        $hecho = array_values(array_filter($this->enviar("{$f} 17:50"), fn ($a) => $a['tipo'] === 'instrucciones'));
        $this->assertSame('instrucciones', $hecho[0]['tipo']);
        $this->assertSame(count($agentes), $hecho[0]['destinatarios']);
        $texto = $this->enviados()[0];
        $this->assertStringContainsString('Control de alcoholemia', $texto);
        $this->assertStringContainsString('Vigilar la feria', $texto);
        $this->assertStringContainsString('empieza a las 18:00', $texto);
        $boton = json_decode((string) (collect(Http::recorded())->first()[0]->data()['reply_markup'] ?? ''), true);
        $this->assertStringContainsString("/ordenes-servicio/{$ordenId}/pdf", $boton['inline_keyboard'][0][0]['url']);

        // El parte de la noche llega al día siguiente, una hora antes de las 06:00.
        $sig = date('Y-m-d', strtotime("{$f} +1 day"));
        $this->assertSame([], array_values(array_filter($this->enviar("{$sig} 04:59"), fn ($a) => $a['fecha'] === $f)));
        $this->assertContains(['tipo' => 'parte', 'fecha' => $f, 'turno' => 'noche', 'destinatarios' => count($agentes)], $this->enviar("{$sig} 05:00"));
    }

    public function test_03_minutos_configurables_mensajes_apagables_y_tarea(): void
    {
        [$f] = $this->turnoConAgentes(20, 'dia');
        $this->ok(1, '/hojas-servicio/planificar', ['turnos' => ["{$f}|dia"], 'instrucciones' => ['Reunión a las 7']]);

        // Minutos desde Configuraciones.
        $this->guardarReglas(['avisosTurno' => ['minutosAntesInicio' => 30, 'minutosAntesFin' => 15]]);
        $this->assertSame([], $this->enviar("{$f} 05:29"));
        $this->assertSame('instrucciones', $this->enviar("{$f} 05:30")[0]['tipo']);
        $this->assertSame([], $this->enviar("{$f} 17:44"));

        // Mensaje apagado: no sale, y si se vuelve a encender a tiempo, sí.
        $this->apagados(['turno.parte']);
        $this->assertSame([], $this->enviar("{$f} 17:45"));
        $this->apagados([]);
        $this->assertSame('parte', $this->enviar("{$f} 17:46")[0]['tipo']);

        // Con Telegram apagado no sale nada.
        [$g] = $this->turnoConAgentes(28, 'dia');
        $this->guardarReglas(['telegram' => ['enabled' => false]]);
        $this->assertSame([], $this->enviar("{$g} 17:50"));
        $this->guardarReglas(['telegram' => ['enabled' => true]]);

        // Si la tarea se retrasa, se envía hasta 5 minutos después de la hora; más tarde, ya no.
        $this->guardarReglas(['avisosTurno' => ['minutosAntesFin' => 0]]);
        $this->assertSame('parte', $this->enviar("{$g} 18:04")[0]['tipo']);
        [$h] = $this->turnoConAgentes(36, 'dia');
        $this->assertSame([], array_values(array_filter($this->enviar("{$h} 18:05"), fn ($a) => $a['tipo'] === 'parte' && $a['turno'] === 'dia')));

        // La tarea programada funciona.
        $this->assertSame(0, Artisan::call('avisos:turno'));
    }

    public function test_04_configuraciones_guarda_los_minutos(): void
    {
        $this->como(1)->get('/configuraciones')->assertOk()->assertSee('Avisos automáticos del turno')
            ->assertSee('Órdenes e instrucciones del turno')->assertSee('Recordatorio del parte diario');
        $this->guardarMinutos('20', '45');
        $this->app->forgetScopedInstances();
        $this->assertSame(['minutosAntesInicio' => 20, 'minutosAntesFin' => 45], app(Reglas::class)->avisosTurno());
        $this->guardarMinutos('721', '45');
        $this->app->forgetScopedInstances();
        $this->assertSame(20, app(Reglas::class)->avisosTurno()['minutosAntesInicio'], 'Fuera de rango no se guarda');
        $this->guardarMinutos('', '');
        $this->app->forgetScopedInstances();
        $this->assertSame(['minutosAntesInicio' => 10, 'minutosAntesFin' => 60], app(Reglas::class)->avisosTurno());
    }
}
