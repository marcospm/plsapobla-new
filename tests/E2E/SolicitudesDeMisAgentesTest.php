<?php

namespace Tests\E2E;

use App\Models\Policia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Cada responsable («Depende de» en la ficha del agente) ve, solo para leer, los AP, bajas, compensación, vacaciones, permisos,
 * prolongaciones y horas de servicios especiales de sus agentes, y de nadie más. Aprueban, como siempre, el administrador y los responsables del cuadrante.
 */
class SolicitudesDeMisAgentesTest extends E2ETestCase
{
    private const ADMIN = 1;

    private const RESPONSABLE = 2;

    private const AGENTE = 4;

    /** Supervisor y responsable de otro agente: no ve nada de AGENTE. */
    private const OTRO_RESPONSABLE = 3;

    private const OTRO_AGENTE = 6;

    private const APARTADOS = ['ap', 'bajas', 'compensacion', 'vacaciones', 'permisos', 'prolongacion', 'turnos-especificos'];

    /** Lo que dice el aviso a su responsable, detrás del número del agente. */
    private const DICE = ['ap' => 'solicita un AP el ', 'bajas' => 'ha comunicado una baja el ', 'compensacion' => 'solicita un día de compensación el ', 'vacaciones' => 'solicita vacaciones el ',
        'permisos' => 'solicita un permiso (', 'prolongacion' => 'ha comunicado una prolongación de jornada de 1 h ', 'turnos-especificos' => 'ha comunicado horas de Tutoría: 1 h '];

    protected function preparar(): void
    {
        $this->ponerRoles(self::RESPONSABLE, ['ROLE_SUPERVISOR']);
        $this->ponerRoles(self::OTRO_RESPONSABLE, ['ROLE_SUPERVISOR']);
        DB::table('policias')->update(['depende_de_id' => null, 'dias_compensacion' => 5]);
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::RESPONSABLE]);
        DB::table('policias')->where('id', self::OTRO_AGENTE)->update(['depende_de_id' => self::OTRO_RESPONSABLE]);
        $this->guardarReglas(['prolongacion' => ['maxHorasPlazoSolicitud' => 72], 'turnoEspecifico' => ['maxHorasPlazoSolicitud' => 72]]);
        $this->ok(self::ADMIN, '/especialidades', ['codigo' => 'TUT', 'nombre' => 'Tutoría']);
        foreach ([self::OTRO_RESPONSABLE, self::AGENTE, 5] as $id) {
            $this->ok(self::ADMIN, '/especialidades/'.$this->ultimo('app_especialidades')->id.'/asignar', ['policia_id' => $id]);
        }
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-10), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-10), 'hasta' => $this->dia(200), 'fase' => 3]);
    }

    /** El agente pide una de cada; devuelve apartado => id. @return array<string, int> */
    private function pedirTodo(int $agente, int $mas = 0): array
    {
        [$fAp, $tAp] = $this->diaTrabajo($agente, $this->dia(12 + $mas));
        $this->ok($agente, '/ap', ['fecha' => $fAp, 'turno' => $tAp, 'motivo' => 'Asunto propio']);
        [$fB] = $this->diaTrabajo($agente, $this->dia(30 + $mas));
        $this->ok($agente, '/bajas', ['fecha_inicio' => $fB, 'fecha_fin' => $fB, 'motivo' => 'Gripe fuerte']);
        // De día: una tarde en víspera o festivo no se puede compensar.
        for ($i = 0; ($tC ?? '') !== 'dia'; $i++) {
            [$fC, $tC] = $this->diaTrabajo($agente, $this->dia(45 + $mas), $i);
        }
        $this->ok($agente, '/compensacion', ['fecha' => $fC, 'turno' => $tC, 'motivo' => 'Compensar']);
        [$fV] = $this->diaTrabajo($agente, $this->dia(60 + $mas));
        $this->ok($agente, '/vacaciones', ['fecha_inicio' => $fV, 'fecha_fin' => $fV]);
        [$fP] = $this->diaTrabajo($agente, $this->dia(75 + $mas));
        $this->ok($agente, '/permisos', ['tipo_permiso_id' => DB::table('app_tipos_permiso')->value('id'), 'fecha_inicio' => $fP, 'fecha_fin' => $fP,
            'documento' => UploadedFile::fake()->createWithContent('justificante.pdf', "%PDF-1.4\n")]);
        // Ayer trabajó de día: todavía está en plazo para comunicarla, caiga donde caiga su ciclo.
        DB::table('app_cuadrante_dias')->where('fecha', $this->dia(-1))->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', $agente)->select('id'))
            ->update(['tipo' => 'trabajo', 'turno' => 'dia']);
        $this->ok($agente, '/prolongacion', ['fecha' => $this->dia(-1), 'turno' => 'dia', ...$this->trasTurno('dia', 60), 'motivo' => 'Atestado largo']);
        $this->ok($agente, '/turnos-especificos', ['fecha' => $this->dia(-1), 'especialidad_id' => $this->ultimo('app_especialidades')->id, ...$this->horasLibres($agente, $this->dia(-1), 60, 90), 'motivo' => '']);

        return array_combine(self::APARTADOS, array_map(fn ($t) => (int) $this->ultimo($t)->id, ['app_solicitudes_ap', 'app_solicitudes_baja',
            'app_solicitudes_compensacion', 'app_solicitudes_vacaciones', 'app_solicitudes_permiso', 'app_solicitudes_prolongacion', 'app_solicitudes_turno_especifico']));
    }

    /** @return list<string> */
    private function campana(int $quien, string $enlace): array
    {
        return DB::table('app_notificaciones')->where('user_id', $quien)->where('hash', $enlace)->pluck('message')->all();
    }

    public function test_01_ve_lo_de_sus_agentes_solo_para_leer_y_nada_de_los_demas(): void
    {
        $ids = $this->pedirTodo(self::AGENTE);
        $suyo = $this->puedeVer(self::RESPONSABLE, '/inicio')->assertSee('id="inicio-mis-agentes"', false)
            ->assertSee('Solicitudes de tus agentes pendientes de aprobación (7)')->assertDontSee('Resolver desde la bandeja')->getContent();
        $ajeno = $this->puedeVer(self::OTRO_RESPONSABLE, '/inicio')->assertDontSee('id="inicio-mis-agentes"', false)->getContent();
        $this->puedeVer(self::ADMIN, '/inicio')->assertDontSee('id="inicio-mis-agentes"', false);
        $this->puedeVer(self::RESPONSABLE, '/pendientes')->assertSee('No tienes nada pendiente');

        foreach ($ids as $ruta => $id) {
            $ficha = "/{$ruta}/{$id}";
            // En Inicio salen las seis primeras; de la séptima se dice que está en su apartado.
            $this->assertStringContainsString($ruta === 'turnos-especificos' ? 'Y 1 más: las tienes todas en su apartado' : $ficha.'"', $suyo, "Inicio: {$ruta}");
            $this->assertStringNotContainsString($ficha.'"', $ajeno);

            // Un aviso en la campana, solo a su responsable.
            $avisos = $this->campana(self::RESPONSABLE, $ficha);
            $this->assertCount(1, $avisos, "Campana: {$ruta}");
            $this->assertStringStartsWith('Un agente del que eres responsable, Nº '.Policia::find(self::AGENTE)->etiqueta().', '.self::DICE[$ruta], $avisos[0]);
            $this->assertStringEndsWith('. Pendiente de aprobación.', $avisos[0]);
            // Quien aprueba sigue recibiendo el suyo.
            $this->assertStringNotContainsString('eres responsable', implode(' ', $this->campana(self::ADMIN, $ficha)));
            $this->assertStringNotContainsString('Pendiente de aprobación.', implode(' ', $this->campana(self::OTRO_RESPONSABLE, $ficha)));

            // En el apartado y en la ficha, sin ningún botón.
            $this->puedeVer(self::RESPONSABLE, "/{$ruta}")->assertSee('id="solicitudes-para-leer"', false)->assertSee($ficha.'"', false);
            $this->puedeVer(self::OTRO_RESPONSABLE, "/{$ruta}")->assertDontSee('id="solicitudes-para-leer"', false);
            $html = $this->puedeVer(self::RESPONSABLE, $ficha)->assertDontSee('Solo lectura')->assertSee('Es de un agente a tu cargo')->getContent();
            foreach (['aprobar', 'rechazar', 'cancelar', 'editar', 'anio'] as $accion) {
                $this->assertStringNotContainsString("{$ficha}/{$accion}", $html, "{$ruta}: sin {$accion}");
            }
            foreach (['aprobar', 'rechazar', 'cancelar'] as $accion) {
                $this->rechazado(self::RESPONSABLE, "{$ficha}/{$accion}", ['motivo' => 'No me toca']);
            }
            $this->rechazado(self::RESPONSABLE, "/pendientes/{$ruta}/{$id}/aprobar");
            $this->noPuedeVer(self::RESPONSABLE, "{$ficha}/editar");
            $this->noPuedeVer(self::OTRO_RESPONSABLE, $ficha);
            $this->noPuedeVer(self::OTRO_AGENTE, $ficha);
        }

        // El documento del permiso (puede llevar datos médicos) sigue siendo del agente y de quien aprueba.
        $doc = "/permisos/{$ids['permisos']}/documento";
        $this->noPuedeVer(self::RESPONSABLE, $doc);
        $this->como(self::AGENTE)->get($doc)->assertOk();
        $this->como(self::ADMIN)->get($doc)->assertOk();

        // Resuelta, deja de estar pendiente en Inicio y la sigue viendo con su estado.
        $this->ok(self::ADMIN, "/ap/{$ids['ap']}/aprobar");
        $this->puedeVer(self::RESPONSABLE, '/inicio')->assertSee('pendientes de aprobación (6)');
        $this->puedeVer(self::RESPONSABLE, '/ap?ver=otros')->assertDontSee('id="solicitudes-para-leer"', false)->assertSee("/ap/{$ids['ap']}\"", false);
        $this->puedeVer(self::RESPONSABLE, "/ap/{$ids['ap']}")->assertSee('Aprobada')->assertDontSee('Deshacer');
    }

    public function test_02_si_cambia_de_responsable_lo_ve_el_nuevo(): void
    {
        $id = (int) $this->ultimo('app_solicitudes_baja')->id;
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::OTRO_RESPONSABLE]);
        $this->noPuedeVer(self::RESPONSABLE, "/bajas/{$id}");
        $this->puedeVer(self::RESPONSABLE, '/inicio')->assertDontSee('id="inicio-mis-agentes"', false);
        $this->puedeVer(self::OTRO_RESPONSABLE, "/bajas/{$id}")->assertSee('Es de un agente a tu cargo');
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::RESPONSABLE]);
    }

    public function test_03_marca_una_como_leida_y_deja_de_salirle_solo_a_quien_la_marca(): void
    {
        $id = (int) $this->ultimo('app_solicitudes_baja')->id;
        $ficha = "/bajas/{$id}";
        $this->puedeVer(self::RESPONSABLE, '/inicio')->assertSee('Marcar como leída')->assertSee($ficha.'"', false);

        // Quien no la tiene en su Inicio no marca nada, aunque escriba la dirección.
        foreach ([self::OTRO_RESPONSABLE, self::OTRO_AGENTE, self::AGENTE, self::ADMIN] as $quien) {
            $this->como($quien)->post("/leidas/bajas/{$id}");
        }
        $this->assertSame(0, DB::table('app_solicitudes_leidas')->count());

        $this->ok(self::RESPONSABLE, "/leidas/bajas/{$id}");
        $this->puedeVer(self::RESPONSABLE, '/inicio')->assertDontSee($ficha.'"', false)->assertSee('id="inicio-mis-agentes"', false);
        $this->assertSame(0, DB::table('app_notificaciones')->where('user_id', self::RESPONSABLE)->where('hash', $ficha)->where('read', false)->count(), 'Su aviso de la campana también queda leído');
        // En el apartado sigue estando, pero ya no arriba; la solicitud no cambia y a quien aprueba le sigue saliendo.
        $this->puedeVer(self::RESPONSABLE, '/bajas?ver=otros')->assertDontSee('id="solicitudes-para-leer"', false)->assertSee($ficha.'"', false);
        $this->puedeVer(self::RESPONSABLE, $ficha)->assertSee('Es de un agente a tu cargo');
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_baja')->where('id', $id)->value('estado'));
        $this->puedeVer(self::ADMIN, '/pendientes')->assertSee("/pendientes/bajas/{$id}/aprobar", false);

        // Si el agente pasa a otra persona, a ella le sale: lo leído es de cada uno.
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::OTRO_RESPONSABLE]);
        $this->puedeVer(self::OTRO_RESPONSABLE, '/inicio')->assertSee($ficha.'"', false);
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::RESPONSABLE]);

        // Todas de una vez.
        $this->ok(self::RESPONSABLE, '/leidas/agentes');
        $this->puedeVer(self::RESPONSABLE, '/inicio')->assertDontSee('id="inicio-mis-agentes"', false);

        // Una lectura más antigua que la solicitud es de otra con el mismo número: no la tapa.
        DB::table('app_solicitudes_leidas')->where('tipo', 'bajas')->update(['leido_en' => now()->subYear()]);
        $this->puedeVer(self::RESPONSABLE, '/inicio')->assertSee($ficha.'"', false);
    }

    public function test_04_varios_tramos_de_vacaciones_un_solo_aviso(): void
    {
        $antes = DB::table('app_notificaciones')->where('user_id', self::RESPONSABLE)->count();
        $a = $this->diaTrabajo(self::AGENTE, $this->dia(90))[0];
        $b = $this->diaTrabajo(self::AGENTE, $this->dia(110))[0];
        $this->ok(self::AGENTE, '/vacaciones', ['periodos' => [['inicio' => $a, 'fin' => $a], ['inicio' => $b, 'fin' => $b]]]);
        $this->assertSame($antes + 1, DB::table('app_notificaciones')->where('user_id', self::RESPONSABLE)->count());
        $this->ok(self::RESPONSABLE, '/leidas/agentes');
        $this->assertSame(0, DB::table('app_notificaciones')->where('user_id', self::RESPONSABLE)->where('hash', '/vacaciones')->where('read', false)->count(), 'Leídos todos los tramos, su aviso también');
    }

    public function test_05_si_gestiona_el_cuadrante_aprueba_y_no_recibe_el_informativo(): void
    {
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE]]]);
        $this->assertTrue(Policia::find(self::RESPONSABLE)->gestionaCuadrante());
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(16));
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto propio']);
        $id = (int) $this->ultimo('app_solicitudes_ap')->id;
        $avisos = $this->campana(self::RESPONSABLE, "/ap/{$id}");
        $this->assertCount(1, $avisos);
        $this->assertStringNotContainsString('Pendiente de aprobación.', $avisos[0]);
        $this->puedeVer(self::RESPONSABLE, '/inicio')->assertDontSee('id="inicio-mis-agentes"', false);
        $this->ok(self::RESPONSABLE, "/ap/{$id}/aprobar");
    }

    public function test_06_quien_ya_aprueba_no_recibe_nada_repetido_de_los_agentes_a_su_cargo(): void
    {
        $casos = [
            'responsable del cuadrante' => [5, ['ROLE_SUPERVISOR'], [self::RESPONSABLE]],
            'administrador' => [self::OTRO_RESPONSABLE, ['ROLE_ADMIN', 'ROLE_SUPERVISOR'], [0]],
        ];
        foreach ($casos as $caso => [$agente, $roles, $ajustadores]) {
            $this->ponerRoles(self::RESPONSABLE, $roles);
            $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => $ajustadores]]);
            DB::table('policias')->where('id', $agente)->update(['depende_de_id' => self::RESPONSABLE]);

            $ids = $this->pedirTodo($agente, 13); // otros días: en los de antes ya falta un compañero
            $inicio = $this->puedeVer(self::RESPONSABLE, '/inicio')->assertDontSee('id="inicio-mis-agentes"', false)->assertDontSee('id="inicio-para-leer"', false)
                ->assertDontSee(url('/leidas/'), false)->getContent();
            $this->assertStringContainsString('Resolver desde la bandeja', $inicio, $caso);
            foreach ($ids as $ruta => $id) {
                $avisos = $this->campana(self::RESPONSABLE, "/{$ruta}/{$id}");
                $this->assertCount(1, $avisos, "{$caso}: un solo aviso de {$ruta}");
                $this->assertStringNotContainsString('Pendiente de aprobación.', $avisos[0]);
                $this->puedeVer(self::RESPONSABLE, "/{$ruta}")->assertDontSee('id="solicitudes-para-leer"', false);
                $this->puedeVer(self::RESPONSABLE, "/{$ruta}/{$id}")->assertDontSee('Es de un agente a tu cargo')->assertSee("/{$ruta}/{$id}/aprobar", false);
                $this->puedeVer(self::RESPONSABLE, '/pendientes')->assertSee("/pendientes/{$ruta}/{$id}/aprobar", false);
            }
        }
    }
}
