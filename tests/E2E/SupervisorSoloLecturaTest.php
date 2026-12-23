<?php

namespace Tests\E2E;

use App\Services\CambioTurnoService;
use App\Support\PlantillasTelegram;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * El supervisor solo lee: ve los cambios de turno de cualquier grupo y su estado, recibe un aviso informativo sin botones
 * y conserva el «!» del cuadrante. No aprueba, ni crea ni asigna nada, y «depende de» no da ningún permiso.
 */
class SupervisorSoloLecturaTest extends E2ETestCase
{
    private const CLAVE = 'clave-de-prueba-del-webhook-123';

    private const ADMIN = 1;

    /** Supervisor del grupo 1; los dos agentes del cambio dependen de otro o de nadie. */
    private const SUPERVISOR = 2;

    /** Supervisor que además es responsable del cuadrante. */
    private const SUPERVISOR_GESTOR = 3;

    private const SOL = 5;

    private const DEST = 4;

    protected function preparar(): void
    {
        $this->ponerRoles(self::SUPERVISOR, ['ROLE_SUPERVISOR']);
        $this->ponerRoles(self::SUPERVISOR_GESTOR, ['ROLE_SUPERVISOR']);
        $this->guardarReglas([
            'cuadrante' => ['ajustadoresIds' => [self::SUPERVISOR_GESTOR], 'minPoliciasTurno' => 4],
            'cambiosTurno' => ['requiereAprobacionResponsable' => true],
            'telegram' => ['enabled' => true, 'redirectAll' => false, 'botToken' => '123456:'.str_repeat('A', 35), 'webhookSecret' => self::CLAVE],
        ]);
        foreach ([self::ADMIN, self::SUPERVISOR, self::SUPERVISOR_GESTOR] as $id) {
            DB::table('policias')->where('id', $id)->update(['telegram_chat_id' => (string) (9000 + $id)]);
        }
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(150), 'fase' => 0]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(150), 'fase' => 3]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => null, 'services.telegram.webhook_secret' => null]);
    }

    /** Pide un cambio entre los dos agentes y el compañero lo acepta: queda pendiente de aprobación. */
    private function cambioPendiente(int $desdeDias): int
    {
        for ($j = 0; $j < 15; $j++) {
            [$fSol, $tSol] = $this->diaTrabajo(self::SOL, $this->dia($desdeDias), $j);
            for ($i = 0; $i < 20 && $this->tiposDia(self::DEST, $fSol) === ['libre']; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo(self::DEST, $this->dia($desdeDias), $i);
                if ($this->tiposDia(self::SOL, $fDest) === ['libre'] && substr($fDest, 0, 4) === substr($fSol, 0, 4)) {
                    $this->ok(self::SOL, '/cambios', ['destinatario_id' => self::DEST, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                        'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest]);
                    $id = (int) $this->ultimo('app_solicitudes_cambio')->id;
                    $this->ok(self::DEST, "/cambios/{$id}/aceptar");
                    $this->assertSame('pendiente_aprobaciones', $this->estadoCambio($id));

                    return $id;
                }
            }
        }
        $this->fail('Sin días para el cambio');
    }

    private function numero(int $policia): string
    {
        return (string) DB::table('policias')->where('id', $policia)->value('numero_interno');
    }

    private function estadoCambio(int $id): string
    {
        return (string) DB::table('app_solicitudes_cambio')->where('id', $id)->value('estado');
    }

    /** @return list<string> avisos de la campana de ese cambio */
    private function campana(int $quien, int $id): array
    {
        return DB::table('app_notificaciones')->where('user_id', $quien)->where('hash', "/cambios/{$id}")->pluck('message')->all();
    }

    /** @return list<array<string, mixed>> mensajes de Telegram enviados a ese agente */
    private function telegram(int $quien): array
    {
        return collect(Http::recorded())->map(fn ($r) => $r[0])
            ->filter(fn (PeticionHttp $r) => str_contains($r->url(), 'sendMessage') && (string) $r->data()['chat_id'] === (string) (9000 + $quien))
            ->map(fn (PeticionHttp $r) => $r->data())->values()->all();
    }

    public function test_01_recibe_un_aviso_informativo_y_lo_lee_sin_poder_hacer_nada(): void
    {
        $id = $this->cambioPendiente(20);

        // Un solo aviso, informativo; en Telegram, sin botones. A quien aprueba le llega el suyo, con botones.
        $avisos = $this->campana(self::SUPERVISOR, $id);
        $this->assertCount(1, $avisos);
        $this->assertStringContainsString('Cambio de turno pendiente de aprobación', $avisos[0]);
        $mensajes = $this->telegram(self::SUPERVISOR);
        $this->assertCount(1, $mensajes);
        $this->assertArrayNotHasKey('reply_markup', $mensajes[0]);
        $this->assertStringContainsString('Falta que lo apruebe el administrador', $mensajes[0]['text']);
        $this->assertArrayHasKey('reply_markup', $this->telegram(self::ADMIN)[0]);

        // En Inicio le sale en el mismo recuadro que a quien aprueba, con el mismo resumen y el número en el botón, pero solo para leer.
        $s = DB::table('app_solicitudes_cambio')->find($id);
        $lados = view('cambios._lados', ['lados' => CambioTurnoService::lados($s, $this->numero(self::SOL), $this->numero(self::DEST))])->render();
        $inicio = $this->puedeVer(self::SUPERVISOR, '/inicio')->assertSee('id="inicio-para-leer"', false)->assertSee('Cambio de turno por aprobar')
            ->assertDontSee('Solo lectura')->assertSee('Marcar como leída')->assertSee("/cambios/{$id}\"", false)->assertDontSee('Resolver desde la bandeja')->getContent();
        $gestor = $this->puedeVer(self::ADMIN, '/inicio')->assertSee('Cambio de turno por aprobar')->assertDontSee('id="inicio-para-leer"', false)->getContent();
        $this->assertStringContainsString(trim($lados), $inicio);
        $this->assertStringContainsString(trim($lados), $gestor);
        $this->assertStringContainsString('acceso-num', $inicio, 'El número en «Cambios de turno», como a quien aprueba');
        $this->puedeVer(6, '/inicio')->assertDontSee('id="inicio-para-leer"', false);
        $this->puedeVer(self::SUPERVISOR, '/pendientes')->assertSee('No tienes nada pendiente');
        $this->puedeVer(self::SUPERVISOR, '/cambios')->assertSee('id="cambios-para-leer"', false);
        // Y la ficha enseña el mismo resumen que a quien aprueba.
        foreach ([self::SUPERVISOR, self::ADMIN] as $quien) {
            $this->puedeVer($quien, "/cambios/{$id}")->assertSee('Quedará')->assertSee('id="cambio-veredicto"', false)->assertSee('id="dotacion-cambio"', false);
        }
        $this->puedeVer(self::SUPERVISOR, "/cambios/{$id}")->assertDontSee('Solo lectura')->assertSee('falta que lo apruebe el administrador');

        // Lo ve en la lista y en su ficha, con el estado, aunque los agentes no son de su grupo; no como algo pendiente suyo.
        $this->puedeVer(self::SUPERVISOR, '/cambios')->assertSee("/cambios/{$id}\"", false)->assertDontSee('Pendiente de tu respuesta');
        $this->puedeVer(self::SUPERVISOR, "/cambios/{$id}")->assertSee('Estado:')
            ->assertDontSee('Aprobar y aplicar')->assertDontSee('Acción requerida')
            ->assertDontSee("/cambios/{$id}/aprobar", false)->assertDontSee("/cambios/{$id}/rechazar", false)->assertDontSee("/cambios/{$id}/cancelar", false);

        // Ni por la web, ni por la bandeja, ni con un botón de Telegram antiguo.
        foreach (['aprobar', 'rechazar', 'cancelar'] as $accion) {
            $this->rechazado(self::SUPERVISOR, "/cambios/{$id}/{$accion}", ['motivo' => 'No me toca']);
        }
        $this->rechazado(self::SUPERVISOR, "/pendientes/cambios/{$id}/aprobar");
        foreach (['cy', 'cr'] as $boton) {
            foreach (['R', 'S', 'A'] as $papel) {
                $this->postJson('/telegram/webhook', ['update_id' => 1, 'callback_query' => [
                    'id' => 'cq1', 'from' => ['id' => 9000 + self::SUPERVISOR], 'data' => "{$boton}|{$papel}|{$id}|".self::SUPERVISOR,
                    'message' => ['message_id' => 77, 'chat' => ['id' => 9000 + self::SUPERVISOR], 'text' => 'Cambio'],
                ]], ['X-Telegram-Bot-Api-Secret-Token' => self::CLAVE])->assertOk();
            }
        }
        $this->assertSame('pendiente_aprobaciones', $this->estadoCambio($id));

        // Un agente ajeno no lo ve; quien gestiona lo aprueba y el supervisor ve el nuevo estado.
        $this->noPuedeVer(6, "/cambios/{$id}");
        $this->ok(self::ADMIN, "/cambios/{$id}/aprobar");
        $this->assertSame('aprobada', $this->estadoCambio($id));
        $this->puedeVer(self::SUPERVISOR, "/cambios/{$id}")->assertSee('aprobado por Nº')->assertDontSee('Quedará');
        $this->puedeVer(self::SUPERVISOR, '/inicio')->assertDontSee('id="inicio-para-leer"', false);
        $this->rechazado(self::SUPERVISOR, "/cambios/{$id}/cancelar", ['motivo' => 'No me toca']);
    }

    public function test_02_si_ademas_es_responsable_del_cuadrante_aprueba_y_no_recibe_el_informativo(): void
    {
        $id = $this->cambioPendiente(50);
        $avisos = $this->campana(self::SUPERVISOR_GESTOR, $id);
        $this->assertCount(1, $avisos);
        $this->assertStringNotContainsString('Cambio de turno pendiente de aprobación:', $avisos[0]);
        $this->assertCount(1, $this->telegram(self::SUPERVISOR_GESTOR));
        $this->ok(self::SUPERVISOR_GESTOR, "/cambios/{$id}/aprobar");
        $this->assertSame('aprobada', $this->estadoCambio($id));
    }

    public function test_03_marca_un_cambio_como_leido_y_deja_de_salirle(): void
    {
        $id = $this->cambioPendiente(80);
        $otro = $this->cambioPendiente(110);
        $this->ok(self::SUPERVISOR, "/leidas/cambios/{$id}");
        $this->puedeVer(self::SUPERVISOR, '/inicio')->assertDontSee("/cambios/{$id}\"", false)->assertSee("/cambios/{$otro}\"", false);
        $this->assertSame(0, DB::table('app_notificaciones')->where('user_id', self::SUPERVISOR)->where('hash', "/cambios/{$id}")->where('read', false)->count());

        // Lo sigue viendo en la lista y en su ficha; a quien aprueba le sigue saliendo y el cambio no varía.
        $this->puedeVer(self::SUPERVISOR, '/cambios')->assertSee("/cambios/{$id}\"", false);
        $this->puedeVer(self::SUPERVISOR, "/cambios/{$id}")->assertSee('Quedará');
        $this->puedeVer(self::ADMIN, '/pendientes')->assertSee("/pendientes/cambios/{$id}/aprobar", false);
        $this->assertSame('pendiente_aprobaciones', $this->estadoCambio($id));

        $this->ok(self::SUPERVISOR, '/leidas/cambios');
        $this->puedeVer(self::SUPERVISOR, '/inicio')->assertDontSee('id="inicio-para-leer"', false);
        $this->puedeVer(self::SUPERVISOR, '/cambios')->assertDontSee('id="cambios-para-leer"', false);
        $this->ok(self::ADMIN, "/cambios/{$id}/rechazar", ['motivo' => 'Fin de la prueba']);
        $this->ok(self::ADMIN, "/cambios/{$otro}/rechazar", ['motivo' => 'Fin de la prueba']);
    }

    public function test_04_conserva_la_exclamacion_pero_no_crea_ni_asigna_nada(): void
    {
        $html = $this->puedeVer(self::SUPERVISOR, '/cuadrante?mes='.$this->mes(20))->getContent();
        $this->assertStringContainsString('dia-dotacion-', $html, 'Sigue viendo el «!»');
        foreach (['dia-dotacion-link', 'title="Crear turno extra', 'id="pc-extra"'] as $enlace) {
            $this->assertStringNotContainsString($enlace, $html, 'Pero no lleva a crear un turno extra');
        }

        foreach (['/reportes/permisos-ausencias-cambios', '/cuadrantes', '/configuraciones', '/turnos-especificos/asignar', '/prolongacion/asignar'] as $url) {
            $this->noPuedeVer(self::SUPERVISOR, $url);
        }
        $antes = DB::table('app_vacantes')->count();
        $this->rechazado(self::SUPERVISOR, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12',
            'fecha' => $this->dia(30), 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Mercado']);
        $this->assertSame($antes, DB::table('app_vacantes')->count());
    }

    public function test_04_un_agente_que_no_depende_de_nadie_no_se_aprueba_solo(): void
    {
        DB::table('policias')->where('id', 7)->update(['depende_de_id' => null]);
        [$f, $t] = $this->diaTrabajo(7, $this->dia(12));
        $this->ok(7, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto propio']);
        $this->assertSame('pendiente_aprobacion', $this->ultimo('app_solicitudes_ap')->estado);
    }

    public function test_05_la_migracion_enciende_el_telegram_informativo_solo_si_ya_lo_estaba_el_de_aprobar(): void
    {
        $migracion = require database_path('migrations/2026_12_23_084358_encender_aviso_telegram_cambios_a_supervisores.php');
        $activados = fn (): array => json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true)['meta']['rules']['telegram']['activados'];
        $this->assertArrayHasKey('cambio.pendiente.supervisor', PlantillasTelegram::CATALOGO);

        $this->mensajesTelegram(['cambio.pendiente.responsable']);
        $migracion->up();
        $migracion->up();
        $this->assertSame(['cambio.pendiente.responsable', 'cambio.pendiente.supervisor'], $activados());
        $migracion->down();
        $this->assertSame(['cambio.pendiente.responsable'], $activados());

        $this->mensajesTelegram(['cambio.solicitado.companero']);
        $migracion->up();
        $this->assertSame(['cambio.solicitado.companero'], $activados());
        $this->mensajesTelegram();
    }
}
