<?php

namespace Tests\E2E;

use App\Support\AppState;
use App\Support\DestinatariosAvisos;
use Illuminate\Support\Facades\DB;

/**
 * El administrador elige, en Configuraciones y para cada apartado, quién recibe el aviso «pendiente de tu aprobación»
 * en la app. Por defecto lo reciben todos los que pueden aprobar. Si en una solicitud no queda
 * nadie de los marcados, se avisa a todos los que pueden aprobarla.
 */
class DestinatariosAvisosTest extends E2ETestCase
{
    private const SOL = 4;

    private const DEST = 6;

    /** Administrador extra (además del 1). */
    private const ADMIN2 = 8;

    protected function preparar(): void
    {
        $base = (array) DB::table('policias')->find(7);
        DB::table('policias')->insert(['id' => self::ADMIN2, 'username' => '107', 'numero_interno' => '107', 'nombre' => 'Admin dos', 'grupo' => null, 'depende_de_id' => null] + $base);
        $this->ponerRoles(self::ADMIN2, ['ROLE_ADMIN']);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        $this->guardarReglas(['cambiosTurno' => ['requiereAprobacionResponsable' => true]]);
    }

    /** @return list<int> pide un cambio de SOL a DEST, el compañero lo acepta y dice quién recibe el aviso para aprobar */
    private function cambioAceptado(int $desdeDias): array
    {
        for ($j = 0; $j < 15; $j++) {
            [$fSol, $tSol] = $this->diaTrabajo(self::SOL, $this->dia($desdeDias), $j);
            if ($this->tiposDia(self::DEST, $fSol) !== ['libre'] || DB::table('app_solicitudes_cambio')->where('fecha_solicitante', $fSol)->exists()) {
                continue;
            }
            for ($i = 0; $i < 20; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo(self::DEST, $this->dia($desdeDias), $i);
                if ($this->tiposDia(self::SOL, $fDest) === ['libre'] && substr($fDest, 0, 4) === substr($fSol, 0, 4)) {
                    $this->ok(self::SOL, '/cambios', ['destinatario_id' => self::DEST, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                        'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest]);
                    $id = $this->ultimo('app_solicitudes_cambio')->id;
                    $this->ok(self::DEST, "/cambios/{$id}/aceptar");
                    $app = DB::table('app_notificaciones')->where('message', 'like', 'Cambio de turno pendiente de tu aprobación%')->where('hash', "/cambios/{$id}")
                        ->pluck('user_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
                    $this->ok(1, "/cambios/{$id}/cancelar", ['motivo' => 'Fin de la prueba']);

                    return $app;
                }
            }
        }
        $this->fail('Sin días para el cambio');
    }

    public function test_01_por_defecto_todos_y_el_administrador_elige_en_la_pantalla(): void
    {
        // Por defecto: los dos administradores. El supervisor no, aunque los dos agentes dependan de él.
        $this->assertSame([1, self::ADMIN2], $this->cambioAceptado(10));

        // La tarjeta solo la ve el administrador, con todo marcado.
        $html = $this->como(1)->get('/configuraciones')->assertOk()->assertSee('Quién recibe el aviso para aprobar')->getContent();
        $this->assertStringContainsString('name="app[]" form="form-destinatarios-cambios" value="'.self::ADMIN2.'" aria-label="Recibe el aviso: Nº 107" checked', $html);
        $this->assertStringNotContainsString('aria-label="Recibe el aviso: Nº 101"', $html, 'El supervisor no sale en la lista: no aprueba');
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::SOL]]]);
        $this->como(self::SOL)->get('/configuraciones')->assertDontSee('Quién recibe el aviso para aprobar');
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [0]]]);
        $this->assertStringContainsString('No tienes permiso', $this->rechazado(2, '/destinatarios-avisos/cambios', ['app' => [2]]));
        $this->app->forgetScopedInstances();
        $this->assertArrayNotHasKey('destinatariosAvisos', app(AppState::class)->rules());

        // Solo uno de los dos administradores.
        $this->ok(1, '/destinatarios-avisos/cambios', ['app' => [self::ADMIN2]]);
        $this->assertSame([self::ADMIN2], $this->cambioAceptado(25));
        $html = $this->como(1)->get('/configuraciones')->getContent();
        $this->assertStringContainsString('name="app[]" form="form-destinatarios-cambios" value="'.self::ADMIN2.'" aria-label="Recibe el aviso: Nº 107" checked', $html);
        $this->assertStringNotContainsString('name="app[]" form="form-destinatarios-cambios" value="1" aria-label="Recibe el aviso: Nº admin" checked', $html);

        // Nadie marcado: no se avisa a nadie.
        $this->ok(1, '/destinatarios-avisos/cambios', []);
        $this->assertSame([], $this->cambioAceptado(55));

        // Todos marcados otra vez = «todos» (así entra también quien llegue después).
        $this->ok(1, '/destinatarios-avisos/cambios', ['app' => [1, self::ADMIN2]]);
        $this->app->forgetScopedInstances();
        $this->assertSame([], (array) (app(AppState::class)->rules()['destinatariosAvisos']['cambios'] ?? []));
        $this->assertSame([1, self::ADMIN2], $this->cambioAceptado(40));
    }

    public function test_02_si_no_queda_nadie_marcado_se_avisa_a_quien_puede(): void
    {
        // El único marcado es un responsable del cuadrante que pide un AP suyo: se avisa a los demás que lo pueden aprobar.
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [3]]]);
        $this->ok(1, '/destinatarios-avisos/ap', ['app' => [3]]);
        [$f, $t] = $this->diaTrabajo(3, $this->dia(6));
        $this->ok(3, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Prueba de avisos']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $avisados = DB::table('app_notificaciones')->where('hash', "/ap/{$ap->id}")->where('message', 'like', '%solicita un AP%')->where('message', 'not like', '%Pendiente de aprobación.')->pluck('user_id')->map(fn ($v) => (int) $v)->sort()->values()->all();
        $this->assertSame([1, self::ADMIN2], $avisados, 'Los dos administradores reciben el aviso aunque no estén marcados; a su responsable solo le llega el informativo');
        $this->ok(3, "/ap/{$ap->id}/cancelar", ['motivo' => 'Fin de la prueba']);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [0]]]);

        // Está todo en Configuraciones: una lista por apartado, con su formulario, y ya no al final de cada pantalla.
        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        foreach (array_keys(DestinatariosAvisos::APARTADOS) as $apartado) {
            $this->assertStringContainsString('id="destinatarios-'.$apartado.'"', $html);
            $this->assertMatchesRegularExpression('#<form[^>]*id="form-destinatarios-'.$apartado.'"#', $html);
        }
        foreach (['/cambios', '/ap', '/vacaciones', '/bajas', '/compensacion', '/prolongacion', '/turnos-especificos'] as $url) {
            $this->como(1)->get($url)->assertOk()->assertDontSee('Quién recibe el aviso para aprobar');
        }
        $this->como(1)->post('/destinatarios-avisos/inventado', ['app' => [1]])->assertNotFound();
    }
}
