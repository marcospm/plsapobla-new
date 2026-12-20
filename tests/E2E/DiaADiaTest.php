<?php

namespace Tests\E2E;

use App\Services\TurnoExtraService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lo que más se usa a diario, a fondo: AP, cambios de turno, turnos extra y sus hojas de horas.
 * La aprobación la hace el responsable («depende de»), un administrador o un responsable del cuadrante
 * (estos dos también la suya, que queda pendiente al enviarla). El supervisor, por su rol, solo aprueba
 * cambios de turno. Quien no depende de nadie se aprueba al enviar.
 *
 * Plantilla, parecida a la real (id · usuario):
 *  1 · admin       cuenta de administración, sin responsable, sin grupo
 *  8 · 107         jefe (Subinspector, administrador), sin responsable, grupo 1
 *  2 · 101         supervisor, grupo 1, depende del jefe
 *  3 · 102         agente con rol de administrador, grupo 1, depende del supervisor
 *  4 · 103         agente, grupo 1, depende del supervisor
 *  9 · 108         jefe de equipo sin ningún rol, grupo 2, depende del supervisor
 *  5 · 104         agente con rol de administrador, grupo 2, depende del jefe de equipo
 *  6 · 105         agente, grupo 2, depende del jefe de equipo
 *  7 · 106         agente, grupo 2, depende del supervisor
 */
class DiaADiaTest extends E2ETestCase
{
    private const ADMIN = 1;

    private const SUPERVISOR = 2;

    private const AGENTE_ADMIN = 3;

    private const AGENTE = 4;

    private const AGENTE_ADMIN_DE_JEFE_EQUIPO = 5;

    private const AGENTE_DE_JEFE_EQUIPO = 6;

    private const AGENTE_G2 = 7;

    private const JEFE = 8;

    private const JEFE_EQUIPO = 9;

    protected function preparar(): void
    {
        $base = (array) DB::table('policias')->find(7);
        DB::table('policias')->insert(['id' => 8, 'username' => '107', 'numero_interno' => '107', 'nombre' => 'Subinspector', 'categoria' => 'Subinspector', 'grupo' => 1, 'depende_de_id' => null] + $base);
        DB::table('policias')->insert(['id' => 9, 'username' => '108', 'numero_interno' => '108', 'nombre' => 'Agente 108', 'grupo' => 2, 'depende_de_id' => 2] + $base);
        $this->ponerRoles(self::JEFE, ['ROLE_ADMIN']);
        $this->ponerRoles(self::AGENTE_ADMIN, ['ROLE_ADMIN']);
        $this->ponerRoles(self::AGENTE_ADMIN_DE_JEFE_EQUIPO, ['ROLE_ADMIN']);
        DB::table('policias')->where('id', 2)->update(['depende_de_id' => self::JEFE]);
        DB::table('policias')->whereIn('id', [3, 4, 7])->update(['depende_de_id' => self::SUPERVISOR]);
        DB::table('policias')->whereIn('id', [5, 6])->update(['depende_de_id' => self::JEFE_EQUIPO]);
        // Las pruebas de cambios de turno recorren el flujo completo, con la aprobación del responsable activada.
        $this->guardarReglas(['cambiosTurno' => ['requiereAprobacionResponsable' => true]]);

        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 3]);
    }

    /** ¿Tiene el policía un aviso en la campana que contenga $texto? */
    private function tieneAviso(int $pid, string $texto): bool
    {
        return DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', '%'.$texto.'%')->exists();
    }

    private function estado(string $tabla, int $id): string
    {
        return (string) DB::table($tabla)->where('id', $id)->value('estado');
    }

    /**
     * Día de trabajo de $pid desde $desde en el que el resto de su grupo también trabaja (mismo turno).
     *
     * @return array{0: string, 1: string}
     */
    private function diaApLibreDeAp(int $pid, int $desdeDias): array
    {
        for ($i = 0; $i < 40; $i++) {
            [$f, $t] = $this->diaTrabajo($pid, $this->dia($desdeDias), $i);
            if (! DB::table('app_solicitudes_ap')->where('fecha', $f)->whereIn('estado', ['pendiente_aprobacion', 'aprobada'])->exists()) {
                return [$f, $t];
            }
        }
        $this->fail("Sin día libre de AP para {$pid}");
    }

    // ------------------------------------------------------------------ AP

    public function test_01_ap_lo_aprueba_su_responsable_y_se_aplica(): void
    {
        [$f, $t] = $this->diaApLibreDeAp(self::AGENTE, 5);
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto familiar']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame('pendiente_aprobacion', $ap->estado);
        $this->assertSame(['trabajo:'.$t], $this->tiposDia(self::AGENTE, $f), 'Mientras está pendiente el día sigue siendo de trabajo');

        // Se avisa a su responsable, y solo a él.
        $this->assertTrue($this->tieneAviso(self::SUPERVISOR, 'solicita un AP'), 'Su responsable debía recibir el aviso');
        foreach ([self::ADMIN, self::JEFE, self::JEFE_EQUIPO, self::AGENTE_ADMIN] as $otro) {
            $this->assertFalse($this->tieneAviso($otro, 'solicita un AP'), "No debía avisarse a {$otro}");
        }

        // El responsable ve el botón; quien la pide y un compañero no.
        $this->puedeVer(self::SUPERVISOR, "/ap/{$ap->id}")->assertSee('Aprobar y aplicar');
        $this->puedeVer(self::AGENTE, "/ap/{$ap->id}")->assertDontSee('Aprobar y aplicar');
        $this->noPuedeVer(self::AGENTE_G2, "/ap/{$ap->id}");

        // Nadie que no toque puede aprobarla.
        foreach ([self::AGENTE, self::AGENTE_G2, self::JEFE_EQUIPO, self::AGENTE_DE_JEFE_EQUIPO] as $quien) {
            $this->rechazado($quien, "/ap/{$ap->id}/aprobar");
        }
        $this->assertSame('pendiente_aprobacion', $this->estado('app_solicitudes_ap', $ap->id));

        $this->ok(self::SUPERVISOR, "/ap/{$ap->id}/aprobar");
        $this->assertSame('aprobada', $this->estado('app_solicitudes_ap', $ap->id));
        $this->assertSame(['ap:'.$t], $this->tiposDia(self::AGENTE, $f));
        $this->assertTrue($this->tieneAviso(self::AGENTE, 'ha sido aprobada'));
        $this->como(self::AGENTE)->get('/cuadrante?mes='.substr($f, 0, 7).'&mine=1')->assertOk()->assertSee('AP');

        // No se aprueba dos veces.
        $this->rechazado(self::SUPERVISOR, "/ap/{$ap->id}/aprobar");
        $this->rechazado(self::ADMIN, "/ap/{$ap->id}/aprobar");
    }

    public function test_02_un_administrador_deja_su_ap_pendiente_y_se_lo_puede_aprobar(): void
    {
        [$f, $t] = $this->diaApLibreDeAp(self::AGENTE_ADMIN, 5);
        $this->ok(self::AGENTE_ADMIN, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Gestiones']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame('pendiente_aprobacion', $ap->estado, 'El AP propio del administrador queda pendiente al enviarlo');
        $this->assertTrue($this->tieneAviso(self::SUPERVISOR, 'solicita un AP'));
        $this->puedeVer(self::AGENTE_ADMIN, "/ap/{$ap->id}")->assertSee('Aprobar y aplicar');
        $this->ok(self::AGENTE_ADMIN, "/ap/{$ap->id}/aprobar");
        $this->assertSame(['ap:'.$t], $this->tiposDia(self::AGENTE_ADMIN, $f));

        // Un administrador que depende de un jefe de equipo sin rol: lo puede aprobar ese jefe de equipo.
        [$f2, $t2] = $this->diaApLibreDeAp(self::AGENTE_ADMIN_DE_JEFE_EQUIPO, 5);
        $this->ok(self::AGENTE_ADMIN_DE_JEFE_EQUIPO, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Gestiones']);
        $ap2 = $this->ultimo('app_solicitudes_ap');
        $this->assertTrue($this->tieneAviso(self::JEFE_EQUIPO, 'solicita un AP'), 'El jefe de equipo debía recibir el aviso');
        $this->puedeVer(self::JEFE_EQUIPO, "/ap/{$ap2->id}")->assertSee('Aprobar y aplicar');
        $this->ok(self::JEFE_EQUIPO, "/ap/{$ap2->id}/aprobar");
        $this->assertSame('aprobada', $this->estado('app_solicitudes_ap', $ap2->id));
    }

    public function test_03_quien_no_depende_de_nadie_queda_aprobado_al_enviar(): void
    {
        [$f, $t] = $this->diaApLibreDeAp(self::JEFE, 5);
        $this->ok(self::JEFE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto propio']);
        $this->assertStringContainsString('aprobada', $this->ultimoAviso);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame('aprobada', $ap->estado);
        $this->assertSame(['ap:'.$t], $this->tiposDia(self::JEFE, $f));
        $this->assertSame(0, DB::table('app_notificaciones')->where('message', 'like', '%Nº 107 solicita un AP%')->count(), 'No hay nadie a quien pedirla');

        // También la compensación.
        [$fc, $tc] = $this->diaApLibreDeAp(self::JEFE, 40);
        $this->ok(self::JEFE, '/compensacion', ['fecha' => $fc, 'turno' => $tc, 'motivo' => 'Horas acumuladas']);
        $this->assertSame('aprobada', $this->ultimo('app_solicitudes_compensacion')->estado);
    }

    public function test_04_ap_rechazo_cancelacion_y_reglas(): void
    {
        // Rechazar exige motivo; una rechazada ya no se aprueba.
        [$f, $t] = $this->diaApLibreDeAp(self::AGENTE_DE_JEFE_EQUIPO, 5);
        $this->ok(self::AGENTE_DE_JEFE_EQUIPO, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Viaje corto']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->rechazado(self::JEFE_EQUIPO, "/ap/{$ap->id}/rechazar", ['motivo' => '  ']);
        $this->rechazado(self::AGENTE_G2, "/ap/{$ap->id}/rechazar", ['motivo' => 'No']);
        $this->ok(self::JEFE_EQUIPO, "/ap/{$ap->id}/rechazar", ['motivo' => 'Ese día hay evento']);
        $this->assertSame('rechazada', $this->estado('app_solicitudes_ap', $ap->id));
        $this->assertTrue($this->tieneAviso(self::AGENTE_DE_JEFE_EQUIPO, 'ha sido rechazada'));
        $this->rechazado(self::JEFE_EQUIPO, "/ap/{$ap->id}/aprobar");
        $this->assertSame(['trabajo:'.$t], $this->tiposDia(self::AGENTE_DE_JEFE_EQUIPO, $f));

        // Quien la pide puede retirarla mientras está pendiente; después no se aprueba.
        [$f2, $t2] = $this->diaApLibreDeAp(self::AGENTE_DE_JEFE_EQUIPO, 5);
        $this->ok(self::AGENTE_DE_JEFE_EQUIPO, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Médico']);
        $ap2 = $this->ultimo('app_solicitudes_ap');
        $this->ok(self::AGENTE_DE_JEFE_EQUIPO, "/ap/{$ap2->id}/cancelar", ['motivo' => 'Ya no hace falta']);
        $this->assertSame('cancelada', $this->estado('app_solicitudes_ap', $ap2->id));
        $this->rechazado(self::JEFE_EQUIPO, "/ap/{$ap2->id}/aprobar");

        // Una vez aprobada, el agente ya no la cancela; el administrador sí, y el día vuelve a trabajo.
        $this->ok(self::AGENTE_DE_JEFE_EQUIPO, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Médico (otra vez)']);
        $ap3 = $this->ultimo('app_solicitudes_ap');
        $this->ok(self::JEFE_EQUIPO, "/ap/{$ap3->id}/aprobar");
        $this->rechazado(self::AGENTE_DE_JEFE_EQUIPO, "/ap/{$ap3->id}/cancelar", ['motivo' => 'x']);
        $this->rechazado(self::JEFE_EQUIPO, "/ap/{$ap3->id}/cancelar", ['motivo' => 'x']);
        $this->ok(self::ADMIN, "/ap/{$ap3->id}/cancelar", ['motivo' => 'Error de fecha']);
        $this->assertSame(['trabajo:'.$t2], $this->tiposDia(self::AGENTE_DE_JEFE_EQUIPO, $f2));

        // Más de 30 días de antelación: no.
        [$lejos, $tl] = $this->diaTrabajo(self::AGENTE_DE_JEFE_EQUIPO, $this->dia(35));
        $this->assertStringContainsString('30 días', $this->rechazado(self::AGENTE_DE_JEFE_EQUIPO, '/ap', ['fecha' => $lejos, 'turno' => $tl, 'motivo' => 'Muy lejos']));
        // Motivo demasiado corto: no.
        $this->rechazado(self::AGENTE_DE_JEFE_EQUIPO, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'x']);
    }

    public function test_05_ap_minimo_de_agentes_en_el_turno_y_cupo(): void
    {
        // Grupo 2 trabaja con 4 agentes (5, 6, 7 y 9). Con mínimo 3, caben dos AP el mismo turno y la tercera no.
        [$f, $t] = $this->diaApLibreDeAp(self::AGENTE_G2, 10);
        $this->ok(self::AGENTE_G2, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Primera del día']);
        $this->ok(self::SUPERVISOR, '/ap/'.$this->ultimo('app_solicitudes_ap')->id.'/aprobar');
        $this->ok(self::AGENTE_DE_JEFE_EQUIPO, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Segunda del día']);
        $this->ok(self::JEFE_EQUIPO, '/ap/'.$this->ultimo('app_solicitudes_ap')->id.'/aprobar');
        $this->assertStringContainsString('Art. 20', $this->rechazado(self::JEFE_EQUIPO, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Tercera del día']));

        // Cupo de AP del año agotado.
        DB::table('policias')->where('id', self::AGENTE_G2)->update(['dias_ap_defecto' => DB::table('app_solicitudes_ap')->where('solicitante_id', self::AGENTE_G2)->whereIn('estado', ['aprobada', 'pendiente_aprobacion'])->whereYear('fecha', substr($f, 0, 4))->count()]);
        [$f2, $t2] = $this->diaApLibreDeAp(self::AGENTE_G2, 12);
        if (substr($f2, 0, 4) === substr($f, 0, 4)) {
            $this->assertStringContainsString('No te quedan días', $this->rechazado(self::AGENTE_G2, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Sin cupo']));
        }
        DB::table('policias')->where('id', self::AGENTE_G2)->update(['dias_ap_defecto' => null]);
    }

    /** Art. 42 bis.3 del Reglamento: como mucho dos AP unidos, entre sí o con los días de descanso. */
    public function test_05b_no_se_unen_mas_de_dos_ap(): void
    {
        $pid = self::AGENTE_DE_JEFE_EQUIPO;
        // Los AP que dejan las pruebas anteriores alargarían el tramo unido: se cancelan antes de empezar.
        foreach (DB::table('app_solicitudes_ap')->where('solicitante_id', $pid)->whereIn('estado', ['pendiente_aprobacion', 'aprobada'])->pluck('id') as $previo) {
            $this->ok(self::ADMIN, "/ap/{$previo}/cancelar", ['motivo' => 'Limpieza antes de la prueba de AP unidos']);
        }
        $fechas = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.tipo', 'trabajo')->whereBetween('d.fecha', [$this->dia(3), $this->dia(28)])
            ->orderBy('d.fecha')->get(['d.fecha', 'd.turno'])->map(fn ($d) => [substr($d->fecha, 0, 10), $d->turno])->values();
        $sig = fn (string $f) => date('Y-m-d', strtotime("{$f} +1 day"));
        $libre = fn (string $f) => ! DB::table('app_solicitudes_ap')->where('fecha', $f)->whereIn('estado', ['pendiente_aprobacion', 'aprobada'])->exists();
        $bloque = null;
        for ($i = 0; $i + 2 < $fechas->count(); $i++) {
            [$a, $b, $c] = [$fechas[$i], $fechas[$i + 1], $fechas[$i + 2]];
            if ($b[0] === $sig($a[0]) && $c[0] > $sig($b[0]) && $libre($a[0]) && $libre($b[0]) && $libre($c[0])) {
                $bloque = [$a, $b, $c];
                break;
            }
        }
        $this->assertNotNull($bloque, 'Sin dos servicios seguidos y el siguiente para probar');
        [[$f1, $t1], [$f2, $t2], [$f3, $t3]] = $bloque;
        DB::table('policias')->where('id', $pid)->update(['dias_ap_defecto' => 30]);

        // Los dos servicios seguidos se pueden pedir: son dos AP unidos.
        $this->ok($pid, '/ap', ['fecha' => $f1, 'turno' => $t1, 'motivo' => 'Primer servicio']);
        $ap1 = $this->ultimo('app_solicitudes_ap');
        $this->ok($pid, '/ap', ['fecha' => $f2, 'turno' => $t2, 'motivo' => 'Segundo servicio']);
        $ap2 = $this->ultimo('app_solicitudes_ap');

        // El siguiente servicio queda unido a los dos por los días de descanso: sería el tercero.
        $this->assertStringContainsString('Solo se pueden unir 2 días de AP', $this->rechazado($pid, '/ap', ['fecha' => $f3, 'turno' => $t3, 'motivo' => 'Tercero']));
        $this->assertNotTrue(session('pideJustificacion'), 'Al agente no se le ofrece saltarse la regla');

        // El administrador, en su nombre: sin justificación tampoco, pero el formulario le pide el porqué.
        $tercero = ['policia_id' => $pid, 'fecha' => $f3, 'turno' => $t3, 'motivo' => 'Tercero'];
        $this->assertStringContainsString('Solo se pueden unir 2 días de AP', $this->rechazado(self::ADMIN, '/ap', $tercero));
        $this->assertTrue(session('pideJustificacion'));
        $this->assertStringContainsString('mínimo', $this->rechazado(self::ADMIN, '/ap', $tercero + ['excepcion_union' => 'Corta']));

        // Con justificación lo registra igualmente: aprobado y con el porqué guardado y visible en la ficha.
        $this->ok(self::ADMIN, '/ap', $tercero + ['excepcion_union' => 'Juicio citado por el juzgado ese día']);
        $forzado = $this->ultimo('app_solicitudes_ap');
        $this->assertSame([$pid, 'aprobada', 'Juicio citado por el juzgado ese día'], [(int) $forzado->solicitante_id, $forzado->estado, $forzado->excepcion_union]);
        $this->assertStringContainsString('Juicio citado por el juzgado ese día', $this->puedeVer($pid, "/ap/{$forzado->id}")->getContent());
        $this->ok(self::ADMIN, "/ap/{$forzado->id}/cancelar", ['motivo' => 'Fin de la prueba de excepción']);

        // Si se retira uno, ya caben: hay un día de trabajo en medio.
        $this->ok($pid, "/ap/{$ap2->id}/cancelar", ['motivo' => 'Cambio de planes']);
        $this->ok($pid, '/ap', ['fecha' => $f3, 'turno' => $t3, 'motivo' => 'Tercero, separado']);
        $ap3 = $this->ultimo('app_solicitudes_ap');

        foreach ([$ap1, $ap3] as $ap) {
            $this->ok($pid, "/ap/{$ap->id}/cancelar", ['motivo' => 'Fin de la prueba']);
        }
        DB::table('policias')->where('id', $pid)->update(['dias_ap_defecto' => null]);
    }

    // ------------------------------------------------------------------ cambios de turno

    /**
     * Par de días para un cambio: $sol cede un turno suyo y recibe uno de $dest en un día que $sol libra.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function parCambio(int $sol, int $dest, int $desdeDias): array
    {
        for ($j = 0; $j < 15; $j++) {
            [$fSol, $tSol] = $this->diaTrabajo($sol, $this->dia($desdeDias), $j);
            if ($this->tiposDia($dest, $fSol) !== ['libre'] || DB::table('app_solicitudes_cambio')->whereIn('fecha_solicitante', [$fSol])->exists()) {
                continue;
            }
            for ($i = 0; $i < 20; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo($dest, $this->dia($desdeDias), $i);
                if ($this->tiposDia($sol, $fDest) === ['libre'] && $fDest !== $fSol) {
                    return [$fSol, $tSol, $fDest, $tDest];
                }
            }
        }
        $this->fail("Sin días para un cambio entre {$sol} y {$dest}");
    }

    private function pedirCambio(int $sol, int $dest, int $desdeDias): array
    {
        [$fSol, $tSol, $fDest, $tDest] = $this->parCambio($sol, $dest, $desdeDias);
        $this->ok($sol, '/cambios', ['destinatario_id' => $dest, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
            'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest, 'motivo' => 'Cambio de prueba']);

        return [$this->ultimo('app_solicitudes_cambio'), $fSol, $tSol, $fDest, $tDest];
    }

    public function test_06_cambio_de_turno_lo_acepta_el_companero_y_lo_aprueba_el_responsable(): void
    {
        [$c, $fSol, $tSol, $fDest, $tDest] = $this->pedirCambio(self::AGENTE_DE_JEFE_EQUIPO, self::AGENTE, 20);
        $this->assertSame('pendiente_destinatario', $c->estado);
        $this->assertTrue($this->tieneAviso(self::AGENTE, 'te solicita un cambio de turno'));

        // Antes de que acepte el compañero, nadie lo aprueba; solo el compañero lo acepta.
        foreach ([self::JEFE_EQUIPO, self::SUPERVISOR, self::ADMIN] as $quien) {
            $this->rechazado($quien, "/cambios/{$c->id}/aprobar");
        }
        foreach ([self::AGENTE_DE_JEFE_EQUIPO, self::AGENTE_G2, self::JEFE_EQUIPO] as $quien) {
            $this->rechazado($quien, "/cambios/{$c->id}/aceptar");
        }
        $this->ok(self::AGENTE, "/cambios/{$c->id}/aceptar");
        $this->assertSame('pendiente_aprobaciones', $this->estado('app_solicitudes_cambio', $c->id));
        $this->assertTrue($this->tieneAviso(self::AGENTE_DE_JEFE_EQUIPO, 'ha aceptado tu cambio'));
        $this->assertTrue($this->tieneAviso(self::JEFE_EQUIPO, 'pendiente de tu aprobación'), 'El responsable de quien lo pide debía recibir el aviso en la app');

        // Ni quien lo pide, ni el compañero, ni otro agente lo aprueban. El cuadrante no cambia aún.
        foreach ([self::AGENTE_DE_JEFE_EQUIPO, self::AGENTE, self::AGENTE_G2] as $quien) {
            $this->rechazado($quien, "/cambios/{$c->id}/aprobar");
        }
        $this->assertSame(['trabajo:'.$tSol], $this->tiposDia(self::AGENTE_DE_JEFE_EQUIPO, $fSol));

        $this->puedeVer(self::JEFE_EQUIPO, '/cambios')->assertSee((string) $c->id);
        $this->ok(self::JEFE_EQUIPO, "/cambios/{$c->id}/aprobar");
        $this->assertSame('aprobada', $this->estado('app_solicitudes_cambio', $c->id));
        $this->assertContains('trabajo:'.$tSol, $this->tiposDia(self::AGENTE, $fSol), 'Quien acepta trabaja el día que cede el otro');
        $this->assertContains('trabajo:'.$tDest, $this->tiposDia(self::AGENTE_DE_JEFE_EQUIPO, $fDest), 'Quien pide trabaja el día que recibe');
        $this->assertNotContains('trabajo:'.$tSol, $this->tiposDia(self::AGENTE_DE_JEFE_EQUIPO, $fSol));
        $this->assertNotContains('trabajo:'.$tDest, $this->tiposDia(self::AGENTE, $fDest));
        $this->assertTrue($this->tieneAviso(self::AGENTE, 'aprobado y aplicado'));
        $this->rechazado(self::JEFE_EQUIPO, "/cambios/{$c->id}/aprobar");

        // Ya aplicado: quien no es interesado ni administrador ni responsable del cuadrante no lo deshace.
        foreach ([self::AGENTE_G2, self::JEFE_EQUIPO] as $quien) {
            $this->rechazado($quien, "/cambios/{$c->id}/cancelar");
        }
        $this->ok(self::ADMIN, "/cambios/{$c->id}/cancelar", ['motivo' => 'Error']);
        $this->assertStringContainsString('deshecho', $this->ultimoAviso);
        $this->assertContains('trabajo:'.$tSol, $this->tiposDia(self::AGENTE_DE_JEFE_EQUIPO, $fSol));
        $this->assertNotContains('trabajo:'.$tSol, $this->tiposDia(self::AGENTE, $fSol));
        $this->puedeVer(self::AGENTE, "/cambios/{$c->id}")->assertSee('Deshecho por Nº admin', false)->assertSee('el cuadrante volvió a como estaba');
        $this->puedeVer(self::ADMIN, '/cambios/historial')->assertSee('Deshecho');
    }

    public function test_08c_antes_de_aprobarse_lo_deshacen_los_agentes_y_despues_solo_la_gestion(): void
    {
        // Aceptado por el compañero y sin aprobar todavía: cualquiera de los dos se echa atrás.
        [$c0] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 95);
        $this->ok(self::AGENTE, "/cambios/{$c0->id}/aceptar");
        $this->assertSame('pendiente_aprobaciones', $this->estado('app_solicitudes_cambio', $c0->id));
        $this->puedeVer(self::AGENTE, "/cambios/{$c0->id}")->assertSee('Cancelar solicitud');
        $this->ok(self::AGENTE, "/cambios/{$c0->id}/cancelar");
        $this->assertSame('cancelada', $this->estado('app_solicitudes_cambio', $c0->id));
        [$c1] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 97);
        $this->ok(self::AGENTE, "/cambios/{$c1->id}/aceptar");
        $this->ok(self::AGENTE_G2, "/cambios/{$c1->id}/cancelar");
        $this->assertSame('cancelada', $this->estado('app_solicitudes_cambio', $c1->id));

        // Aprobado del todo: ningún agente lo deshace, ni el supervisor que lo aprobó; se les dice a quién acudir.
        [$c, $fSol, $tSol] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 100);
        $this->ok(self::AGENTE, "/cambios/{$c->id}/aceptar");
        $this->ok(self::SUPERVISOR, "/cambios/{$c->id}/aprobar");
        foreach ([self::AGENTE, self::AGENTE_G2, self::SUPERVISOR] as $quien) {
            $this->rechazado($quien, "/cambios/{$c->id}/cancelar");
        }
        $this->puedeVer(self::AGENTE, "/cambios/{$c->id}")->assertDontSee('Deshacer cambio')->assertSee('id="aviso-deshacer"', false);
        $this->assertNotContains('trabajo:'.$tSol, $this->tiposDia(self::AGENTE_G2, $fSol));

        // Un responsable del cuadrante lo deshace y el cuadrante vuelve a como estaba.
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::JEFE_EQUIPO]]]);
        try {
            $this->puedeVer(self::JEFE_EQUIPO, "/cambios/{$c->id}")->assertSee('Deshacer cambio');
            $this->ok(self::JEFE_EQUIPO, "/cambios/{$c->id}/cancelar");
        } finally {
            $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [0]]]);
        }
        $fila = DB::table('app_solicitudes_cambio')->find($c->id);
        $this->assertSame('cancelada', $fila->estado);
        $this->assertSame(1, (int) $fila->deshecha);
        $this->assertSame(self::JEFE_EQUIPO, (int) $fila->cancelada_por_id);
        $this->assertSame(['trabajo:'.$tSol], $this->tiposDia(self::AGENTE_G2, $fSol), 'El cuadrante vuelve a como estaba');
        $this->assertTrue($this->tieneAviso(self::AGENTE_G2, 'ha deshecho el cambio'));
        $this->puedeVer(self::AGENTE_G2, "/cambios/{$c->id}")->assertSee('Deshecho por Nº', false)->assertDontSee('Deshacer cambio');

        // El administrador también, aunque ya haya llegado uno de los dos días.
        [$c3] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 140);
        $this->ok(self::AGENTE, "/cambios/{$c3->id}/aceptar");
        $this->ok(self::SUPERVISOR, "/cambios/{$c3->id}/aprobar");
        DB::table('app_solicitudes_cambio')->where('id', $c3->id)->update(['fecha_solicitante' => Fechas::hoy()]);
        $this->puedeVer(self::ADMIN, "/cambios/{$c3->id}")->assertSee('Deshacer cambio');

        // Retirada antes de aplicarse: los pasos no dados quedan tachados y consta quién la canceló.
        [$c4] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 160);
        $this->rechazado(self::AGENTE, "/cambios/{$c4->id}/cancelar"); // sin aceptar aún: el compañero lo rechaza, no lo cancela
        $this->ok(self::AGENTE_G2, "/cambios/{$c4->id}/cancelar");
        $this->puedeVer(self::AGENTE, "/cambios/{$c4->id}")->assertSee('Cancelado por Nº 106', false)->assertSee('no se llegó a aplicar')
            ->assertSee('class="paso-cancelado"', false)->assertDontSee('(en curso)');
    }

    public function test_08d_un_turno_extra_no_se_usa_para_un_cambio_de_turno(): void
    {
        [$fSol, $tSol, $fDest, $tDest] = $this->parCambio(self::AGENTE_G2, self::AGENTE, 110);
        $datos = ['destinatario_id' => self::AGENTE, 'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
            'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest, 'motivo' => 'Cambio de prueba'];
        $extra = fn (int $pid, string $f, string $t) => DB::table('app_vacantes')->insertGetId(['fecha' => $f, 'turno' => $t, 'policia_asignado_id' => $pid, 'creado_en' => now()]);

        // Mi turno ese día es un turno extra que me dieron: no sale para cambiar ni se puede pedir.
        $v = $extra(self::AGENTE_G2, $fSol, $tSol);
        $asig = $this->como(self::AGENTE_G2)->get('/cambios/asignaciones?fecha='.$fSol)->assertOk()->json();
        $this->assertSame([], $asig['opciones']);
        $this->assertStringContainsString('turno extra', $asig['mensaje']);
        $this->assertFalse($this->como(self::AGENTE_G2)->get('/cambios/sugerencias?fecha='.$fSol.'&turno='.$tSol)->assertOk()->json('ok'));
        $this->assertStringContainsString('turno extra', $this->rechazado(self::AGENTE_G2, '/cambios', $datos));
        DB::table('app_vacantes')->where('id', $v)->delete();

        // El del compañero es un turno extra: no se me ofrece y tampoco se puede pedir.
        $sug = fn () => collect($this->como(self::AGENTE_G2)->get('/cambios/sugerencias?fecha='.$fSol.'&turno='.$tSol)->assertOk()->json('items'))
            ->contains(fn ($i) => (int) $i['destinatarioId'] === self::AGENTE && $i['fecha'] === $fDest && $i['turno'] === $tDest);
        $this->assertTrue($sug(), 'Sin el extra, el día del compañero sí se propone');
        $extra(self::AGENTE, $fDest, $tDest);
        $this->assertFalse($sug(), 'Un turno extra del compañero no se propone');
        $this->assertStringContainsString('turno extra', $this->rechazado(self::AGENTE_G2, '/cambios', $datos));
    }

    public function test_07_cambio_pedido_por_un_administrador_y_por_el_jefe(): void
    {
        // Agente con rol de administrador: no se aprueba lo suyo; lo aprueba su responsable.
        [$c] = $this->pedirCambio(self::AGENTE_ADMIN, self::AGENTE_G2, 30);
        $this->ok(self::AGENTE_G2, "/cambios/{$c->id}/aceptar");
        $this->rechazado(self::AGENTE_ADMIN, "/cambios/{$c->id}/aprobar");
        $this->assertSame('pendiente_aprobaciones', $this->estado('app_solicitudes_cambio', $c->id));
        $this->ok(self::SUPERVISOR, "/cambios/{$c->id}/aprobar");
        $this->assertSame('aprobada', $this->estado('app_solicitudes_cambio', $c->id));

        // El jefe no depende de nadie: lo puede aprobar el responsable de quien lo recibe (aunque no sea el suyo).
        [$c2, $fSol, $tSol, $fDest, $tDest] = $this->pedirCambio(self::JEFE, self::AGENTE_ADMIN_DE_JEFE_EQUIPO, 45);
        $this->ok(self::AGENTE_ADMIN_DE_JEFE_EQUIPO, "/cambios/{$c2->id}/aceptar");
        $this->assertSame('pendiente_aprobaciones', $this->estado('app_solicitudes_cambio', $c2->id));
        $this->assertTrue($this->tieneAviso(self::JEFE_EQUIPO, 'pendiente de tu aprobación'), 'Avisado el responsable de quien lo recibe');
        $this->rechazado(self::JEFE, "/cambios/{$c2->id}/aprobar");
        $this->rechazado(self::AGENTE_ADMIN_DE_JEFE_EQUIPO, "/cambios/{$c2->id}/aprobar");
        $this->ok(self::JEFE_EQUIPO, "/cambios/{$c2->id}/aprobar");
        $this->assertSame('aprobada', $this->estado('app_solicitudes_cambio', $c2->id));
        $this->assertContains('trabajo:'.$tDest, $this->tiposDia(self::JEFE, $fDest));
        $this->assertContains('trabajo:'.$tSol, $this->tiposDia(self::AGENTE_ADMIN_DE_JEFE_EQUIPO, $fSol));

        // Un responsable del cuadrante (Configuraciones) puede aprobar cualquiera; un mando sin relación, no.
        [$c3] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 120);
        $this->ok(self::AGENTE, "/cambios/{$c3->id}/aceptar");
        $this->rechazado(self::JEFE_EQUIPO, "/cambios/{$c3->id}/aprobar");
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::JEFE_EQUIPO]]]);
        try {
            $this->puedeVer(self::JEFE_EQUIPO, "/cambios/{$c3->id}");
            $this->ok(self::JEFE_EQUIPO, "/cambios/{$c3->id}/aprobar");
            $this->assertSame('aprobada', $this->estado('app_solicitudes_cambio', $c3->id));
        } finally {
            $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [0]]]);
        }
    }

    public function test_07b_el_responsable_del_cuadrante_aprueba_como_mando_su_propio_cambio(): void
    {
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::AGENTE, self::AGENTE_G2]]]);
        try {
            // Se lo piden a él: acepta como agente y después aprueba como mando.
            [$c] = $this->pedirCambio(self::AGENTE_DE_JEFE_EQUIPO, self::AGENTE, 170);
            $this->rechazado(self::AGENTE, "/cambios/{$c->id}/aprobar"); // antes de aceptar, no
            $this->ok(self::AGENTE, "/cambios/{$c->id}/aceptar");
            $this->assertStringContainsString('ahora puedes aprobarlo', $this->ultimoAviso);
            $this->assertSame('pendiente_aprobaciones', $this->estado('app_solicitudes_cambio', $c->id));
            $this->puedeVer(self::AGENTE, "/cambios/{$c->id}")->assertSee('Aprobar y aplicar')->assertSee('falta tu aprobación como mando');
            $this->rechazado(self::AGENTE_DE_JEFE_EQUIPO, "/cambios/{$c->id}/aprobar"); // el otro agente, no
            $this->ok(self::AGENTE, "/cambios/{$c->id}/aprobar");
            $this->assertSame('aprobada', $this->estado('app_solicitudes_cambio', $c->id));

            // Lo pide él: cuando el compañero acepta, lo aprueba como mando.
            [$c2] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 130);
            $this->rechazado(self::AGENTE_G2, "/cambios/{$c2->id}/aprobar");
            $this->ok(self::AGENTE, "/cambios/{$c2->id}/aceptar");
            $this->assertTrue($this->tieneAviso(self::AGENTE_G2, 'ya puedes aprobarlo'));
            $this->ok(self::AGENTE_G2, "/cambios/{$c2->id}/aprobar");
            $this->assertSame('aprobada', $this->estado('app_solicitudes_cambio', $c2->id));
        } finally {
            // Dos posiciones: array_replace_recursive mezcla las listas por índice.
            $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [0, 0]]]);
        }
    }

    public function test_08_cambio_rechazado_o_retirado(): void
    {
        [$c, $fSol, $tSol] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 60);
        $this->rechazado(self::AGENTE, "/cambios/{$c->id}/rechazar", ['motivo' => '']);
        $this->ok(self::AGENTE, "/cambios/{$c->id}/rechazar", ['motivo' => 'Ese día no puedo']);
        $this->assertSame('rechazada', $this->estado('app_solicitudes_cambio', $c->id));
        $this->assertTrue($this->tieneAviso(self::AGENTE_G2, 'ha sido rechazado'));
        $this->rechazado(self::AGENTE, "/cambios/{$c->id}/aceptar");

        // Aceptado pero el responsable lo rechaza: el cuadrante no se toca.
        [$c2, $fSol2, $tSol2] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 75);
        $this->ok(self::AGENTE, "/cambios/{$c2->id}/aceptar");
        $this->ok(self::SUPERVISOR, "/cambios/{$c2->id}/rechazar", ['motivo' => 'Faltaría gente']);
        $this->assertSame('rechazada', $this->estado('app_solicitudes_cambio', $c2->id));
        $this->assertSame(['trabajo:'.$tSol2], $this->tiposDia(self::AGENTE_G2, $fSol2));

        // Quien lo pide lo retira antes de que lo acepten.
        [$c3] = $this->pedirCambio(self::AGENTE_G2, self::AGENTE, 90);
        $this->ok(self::AGENTE_G2, "/cambios/{$c3->id}/cancelar", ['motivo' => 'Ya no lo necesito']);
        $this->assertSame('cancelada', $this->estado('app_solicitudes_cambio', $c3->id));
        $this->rechazado(self::AGENTE, "/cambios/{$c3->id}/aceptar");
    }

    // ------------------------------------------------------------------ turnos extra y hojas

    /** Rellena la hoja tal como la envía el formulario y pulsa guardar o enviar. */
    private function hoja(int $pid, string $origen, int $ref, string $accion, array $cambios = []): void
    {
        $html = $this->puedeVer($pid, "/hojas-horas-extra/{$origen}/{$ref}")->getContent();
        $datos = array_replace_recursive($this->formulario($html, "/hojas-horas-extra/{$origen}/{$ref}"), ['d' => $cambios], ['accion' => $accion]);
        $this->ok($pid, "/hojas-horas-extra/{$origen}/{$ref}", $datos);
    }

    public function test_08b_sin_aprobacion_del_responsable_se_aplica_al_aceptar_el_companero(): void
    {
        $this->guardarReglas(['cambiosTurno' => ['requiereAprobacionResponsable' => false]]);
        try {
            [$c, $fSol, $tSol, $fDest, $tDest] = $this->pedirCambio(self::AGENTE_DE_JEFE_EQUIPO, self::AGENTE, 90);
            $this->puedeVer(self::AGENTE, "/cambios/{$c->id}")->assertSee('El compañero acepta y se aplica en el cuadrante')->assertDontSee('El responsable aprueba');

            $pendientesJefe = fn () => DB::table('app_notificaciones')->where('user_id', self::JEFE_EQUIPO)->where('message', 'like', '%pendiente de tu aprobación%')->count();
            $antes = $pendientesJefe();
            $this->ok(self::AGENTE, "/cambios/{$c->id}/aceptar");
            $this->assertStringContainsString('aprobado y aplicado', $this->ultimoAviso);
            $this->assertSame('aprobada', $this->estado('app_solicitudes_cambio', $c->id));
            $this->assertNull(DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('aprobacion_supervisor_solicitante_por_id'));
            $this->assertContains('trabajo:'.$tSol, $this->tiposDia(self::AGENTE, $fSol));
            $this->assertContains('trabajo:'.$tDest, $this->tiposDia(self::AGENTE_DE_JEFE_EQUIPO, $fDest));
            $this->assertTrue($this->tieneAviso(self::AGENTE_DE_JEFE_EQUIPO, 'ya está aplicado en el cuadrante'));
            $this->assertSame($antes, $pendientesJefe(), 'Sin aprobación del responsable no se le pide nada');
            $this->rechazado(self::JEFE_EQUIPO, "/cambios/{$c->id}/aprobar");

            // Se puede deshacer igual que uno aprobado por el responsable.
            $this->ok(self::ADMIN, "/cambios/{$c->id}/cancelar");
            $this->assertContains('trabajo:'.$tSol, $this->tiposDia(self::AGENTE_DE_JEFE_EQUIPO, $fSol));
        } finally {
            $this->guardarReglas(['cambiosTurno' => ['requiereAprobacionResponsable' => true]]);
        }
    }

    public function test_09_turno_extra_de_sa_pobla_con_su_hoja(): void
    {
        $f = null;
        for ($d = 15; $d < 60 && ! $f; $d++) {
            $x = $this->diaLibreHolgado(self::AGENTE_DE_JEFE_EQUIPO, $this->dia($d));
            if ($this->tiposDia(self::AGENTE_G2, $x) === ['libre'] && $this->tiposDia(self::AGENTE_G2, date('Y-m-d', strtotime($x.' -1 day'))) === ['libre']
                && $this->tiposDia(self::AGENTE_G2, date('Y-m-d', strtotime($x.' +1 day'))) === ['libre']) {
                $f = $x;
            }
        }
        $this->assertNotNull($f);
        $this->ok(self::ADMIN, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Mercado medieval']);
        $v = $this->ultimo('app_vacantes');
        $ref = "local-{$v->id}";

        // Dos se apuntan; el que ya trabaja ese día no puede.
        $this->ok(self::AGENTE_DE_JEFE_EQUIPO, "/turnos-extra/{$ref}/apuntarse");
        $this->ok(self::AGENTE_G2, "/turnos-extra/{$ref}/apuntarse");
        $this->rechazado(self::AGENTE_DE_JEFE_EQUIPO, "/turnos-extra/{$ref}/apuntarse");
        $this->puedeVer(self::ADMIN, "/turnos-extra/{$ref}")->assertSee('Agente 105')->assertSee('Agente 106');

        // Con el plazo abierto todavía no se reparte; al terminar, se asigna a uno: entra en su cuadrante y el turno queda cubierto.
        $this->rechazado(self::ADMIN, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::AGENTE_DE_JEFE_EQUIPO]);
        $this->terminarPlazo($ref);
        $this->ok(self::ADMIN, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::AGENTE_DE_JEFE_EQUIPO]);
        $this->assertSame(self::AGENTE_DE_JEFE_EQUIPO, (int) DB::table('app_vacantes')->where('id', $v->id)->value('policia_asignado_id'));
        $this->assertContains('trabajo:dia', $this->tiposDia(self::AGENTE_DE_JEFE_EQUIPO, $f));
        $this->assertTrue($this->tieneAviso(self::AGENTE_DE_JEFE_EQUIPO, ''), 'El asignado debía recibir algún aviso');
        $this->rechazado(self::ADMIN, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::AGENTE_G2]);
        $this->rechazado(self::AGENTE, "/turnos-extra/{$ref}/apuntarse");

        // La hoja: solo la rellena el asignado.
        $this->como(self::AGENTE_G2)->get("/hojas-horas-extra/local/{$v->id}")->assertRedirect();
        $this->assertNotEmpty(self::errores());
        $this->rechazado(self::AGENTE_G2, "/hojas-horas-extra/local/{$v->id}", ['accion' => 'enviar', 'd' => ['motivoTareas' => 'x']]);
        $this->puedeVer(self::AGENTE_DE_JEFE_EQUIPO, '/hojas-horas-extra')->assertSee(Fechas::corta($f));

        // Borrador, envío, revisión y procesado.
        $this->hoja(self::AGENTE_DE_JEFE_EQUIPO, 'local', $v->id, 'guardar', ['motivoTareas' => 'Vigilancia del mercado']);
        $h = $this->ultimo('app_hojas_horas_extra');
        $this->assertSame('borrador', $h->estado);
        $this->assertSame('12', json_decode($h->datos, true)['totalHores'], 'Un turno de 12 h propone 12 horas');
        $this->hoja(self::AGENTE_DE_JEFE_EQUIPO, 'local', $v->id, 'enviar');
        $this->assertSame('enviada', $this->estado('app_hojas_horas_extra', $h->id));
        $this->assertSame('Vigilancia del mercado', json_decode(DB::table('app_hojas_horas_extra')->where('id', $h->id)->value('datos'), true)['motivoTareas']);
        $this->assertStringContainsString('ya está enviada', $this->rechazado(self::AGENTE_DE_JEFE_EQUIPO, "/hojas-horas-extra/local/{$v->id}", ['accion' => 'guardar', 'd' => ['motivoTareas' => 'Cambio silencioso']]));

        $this->puedeVer(self::AGENTE_DE_JEFE_EQUIPO, "/hojas-horas-extra/{$h->id}");
        $this->noPuedeVer(self::AGENTE_G2, "/hojas-horas-extra/{$h->id}");
        $this->puedeVer(self::ADMIN, '/hojas-horas-extra/enviadas')->assertSee('<td data-label="Agente">105</td>', false)->assertSee("/hojas-horas-extra/{$h->id}/procesar", false);
        $this->puedeVer(self::ADMIN, "/hojas-horas-extra/{$h->id}");
        $this->rechazado(self::AGENTE_DE_JEFE_EQUIPO, "/hojas-horas-extra/{$h->id}/procesar");
        $this->rechazado(self::AGENTE_G2, "/hojas-horas-extra/{$h->id}/procesar");
        $this->ok(self::ADMIN, "/hojas-horas-extra/{$h->id}/procesar");
        $this->assertSame('procesada', $this->estado('app_hojas_horas_extra', $h->id));

        // Corregir una hoja procesada la devuelve a revisión.
        $this->hoja(self::AGENTE_DE_JEFE_EQUIPO, 'local', $v->id, 'enviar', ['totalHores' => '13']);
        $this->assertSame('enviada', $this->estado('app_hojas_horas_extra', $h->id));
        $this->assertSame(1, DB::table('app_hojas_horas_extra')->where('policia_id', self::AGENTE_DE_JEFE_EQUIPO)->count(), 'Una sola hoja por asignación');
        $this->ok(self::JEFE_EQUIPO, "/hojas-horas-extra/{$h->id}/procesar");
        $this->assertSame('procesada', $this->estado('app_hojas_horas_extra', $h->id));
    }

    /** Con el plazo abierto, el admin o un responsable del cuadrante apunta a un agente en su nombre, con las mismas reglas. */
    public function test_09b_apuntar_a_un_agente_a_un_turno_extra(): void
    {
        $f = null;
        for ($d = 62; $d < 100 && ! $f; $d++) {
            $x = $this->dia($d);
            if (collect([-1, 0, 1])->every(fn ($k) => $this->tiposDia(self::AGENTE_G2, date('Y-m-d', strtotime("{$x} {$k} day"))) === ['libre'])) {
                $f = $x;
            }
        }
        $this->assertNotNull($f);
        $trabaja = collect(range(3, 9))->first(fn ($pid) => in_array('trabajo:dia', $this->tiposDia($pid, $f), true));
        $this->ok(self::ADMIN, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Concierto']);
        $v = $this->ultimo('app_vacantes');
        $ref = "local-{$v->id}";

        // Un agente no puede apuntar a otro ni ve el formulario; el admin sí.
        $this->rechazado(self::AGENTE_DE_JEFE_EQUIPO, "/turnos-extra/{$ref}/apuntar", ['policia_id' => self::AGENTE_G2]);
        $this->puedeVer(self::AGENTE_DE_JEFE_EQUIPO, "/turnos-extra/{$ref}")->assertDontSee('Apuntar a un agente');
        $this->puedeVer(self::ADMIN, "/turnos-extra/{$ref}")->assertSee('Apuntar a un agente')->assertSee('id="apuntar-agente"', false);

        // Queda apuntado como si lo hubiera hecho él, con quién lo apuntó, y se le avisa.
        $this->ok(self::ADMIN, "/turnos-extra/{$ref}/apuntar", ['policia_id' => self::AGENTE_G2]);
        $this->assertStringContainsString('Agente apuntado', $this->ultimoAviso);
        $insc = collect(json_decode(DB::table('app_vacantes')->where('id', $v->id)->value('inscripciones'), true))->firstWhere('policiaId', self::AGENTE_G2);
        $this->assertSame(['inscrito', self::ADMIN], [$insc['estado'], $insc['apuntadoPorId']]);
        $this->assertTrue($this->tieneAviso(self::AGENTE_G2, 'te ha apuntado al turno extra'));
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'extra_apuntar_otro')->where('objetivo_id', self::AGENTE_G2)->exists());

        // Mismas reglas que si se apuntara él, dichas del agente.
        $this->assertStringContainsString('ya está apuntado', $this->rechazado(self::ADMIN, "/turnos-extra/{$ref}/apuntar", ['policia_id' => self::AGENTE_G2]));
        if ($trabaja) {
            $this->assertStringContainsString('no se puede apuntar', $this->rechazado(self::ADMIN, "/turnos-extra/{$ref}/apuntar", ['policia_id' => $trabaja]));
        }
        // Él se puede desapuntar.
        $this->ok(self::AGENTE_G2, "/turnos-extra/{$ref}/desapuntarse");

        // Terminado el plazo, ya no.
        $this->terminarPlazo($ref);
        $this->assertStringContainsString('plazo', $this->rechazado(self::ADMIN, "/turnos-extra/{$ref}/apuntar", ['policia_id' => self::AGENTE_G2]));
        $this->puedeVer(self::ADMIN, "/turnos-extra/{$ref}")->assertDontSee('Apuntar a un agente');
        $this->ok(self::ADMIN, "/turnos-extra/{$ref}/eliminar");

        // También en un turno de otro municipio.
        $this->ok(self::ADMIN, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $f, 'fecha_fin' => $f, 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira']);
        $m = $this->ultimo('turnos_municipales');
        $this->puedeVer(self::ADMIN, "/turnos-extra/mun-{$m->id}")->assertSee('Apuntar a un agente');
        $this->ok(self::ADMIN, "/turnos-extra/mun-{$m->id}/apuntar", ['policia_id' => self::AGENTE_G2]);
        $this->assertSame('inscrito', DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $m->id)->where('policia_id', self::AGENTE_G2)->value('estado'));
        $this->assertStringContainsString('ya está apuntado', $this->rechazado(self::ADMIN, "/turnos-extra/mun-{$m->id}/apuntar", ['policia_id' => self::AGENTE_G2]));
        $this->ok(self::AGENTE_G2, "/turnos-extra/mun-{$m->id}/desapuntarse");
    }

    public function test_10_turno_extra_en_otro_municipio_con_su_hoja(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE_G2, $this->dia(70));
        $this->ok(self::ADMIN, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $f, 'fecha_fin' => $f, 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira']);
        $m = $this->ultimo('turnos_municipales');
        $this->ok(self::AGENTE_G2, "/turnos-extra/mun-{$m->id}/apuntarse");
        $insc = DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $m->id)->where('policia_id', self::AGENTE_G2)->value('id');
        $this->rechazado(self::AGENTE_G2, "/turnos-extra/mun-{$m->id}/asignar", ['inscripcion_id' => $insc]);
        $this->ok(self::ADMIN, "/turnos-extra/mun-{$m->id}/asignar", ['inscripcion_id' => $insc]);
        $this->assertSame('asignado', DB::table('turnos_municipales_inscripciones')->where('id', $insc)->value('estado'));

        $this->hoja(self::AGENTE_G2, 'municipal', $m->id, 'enviar', ['motivoTareas' => 'Apoyo en Muro']);
        $h = $this->ultimo('app_hojas_horas_extra');
        $this->assertSame('enviada', $h->estado);
        $this->assertSame('4', json_decode($h->datos, true)['totalHores'], 'De 10 a 14 son 4 horas');
        $this->ok(self::ADMIN, "/hojas-horas-extra/{$h->id}/procesar");
        $this->assertSame('procesada', $this->estado('app_hojas_horas_extra', $h->id));
    }

    public function test_10b_turnos_extra_avisa_de_los_turnos_con_menos_de_3_policias(): void
    {
        $this->guardarReglas(['turnosExtra' => ['creadoresIds' => [self::JEFE_EQUIPO]]]);
        // Un día de trabajo de Día del grupo 2 (5, 6, 7 y 9) en que el agente 4 (grupo 1) libra holgado y puede cubrir.
        // Dentro de los tres meses que mira el aviso, con exactamente 4 de Día y sin nada ya publicado.
        $deDia = fn (string $x) => collect(range(2, 9))->filter(fn ($p) => in_array('trabajo:dia', $this->tiposDia($p, $x), true))->values()->all();
        $f = null;
        for ($i = 0; $i < 40 && ! $f; $i++) {
            [$x, $t] = $this->diaTrabajo(self::AGENTE_G2, $this->dia(50), $i);
            $antes = date('Y-m-d', strtotime($x.' -1 day'));
            $despues = date('Y-m-d', strtotime($x.' +1 day'));
            if ($t === 'dia' && $x < date('Y-m-01', strtotime($this->dia(0).' +3 months')) && $deDia($x) === [5, 6, 7, 9]
                && ! DB::table('app_vacantes')->where('fecha', $x)->exists()
                && $this->tiposDia(self::AGENTE, $x) === ['libre'] && $this->tiposDia(self::AGENTE, $antes) === ['libre'] && $this->tiposDia(self::AGENTE, $despues) === ['libre']) {
                $f = $x;
            }
        }
        $this->assertNotNull($f, 'No se encontró un día adecuado');
        $fila = '<td data-label="Fecha">'.Fechas::conDia($f).'</td>';

        // Con los 4 de servicio, el día no sale.
        $this->assertStringNotContainsString($fila, $this->cajaPocosAgentes(self::ADMIN));

        // Dos de ellos de policía tutor ese día: quedan 2.
        foreach ([self::AGENTE_DE_JEFE_EQUIPO, self::AGENTE_G2] as $pid) {
            $this->rolTutor($pid);
            $this->ok(self::ADMIN, "/policias/{$pid}/tutor", ['fecha_inicio' => $f, 'fecha_fin' => $f, 'hora_inicio' => '08:00', 'hora_fin' => '15:00']);
        }
        $crear = 'crearFecha='.$f.'&amp;crearTurno=dia&amp;crearPlazas=1';
        foreach ([self::ADMIN, self::JEFE, self::JEFE_EQUIPO] as $quien) {
            $html = $this->puedeVer($quien, '/turnos-extra')->getContent();
            $caja = (string) Str::of($html)->after('id="card-por-cubrir"')->before('<!-- fin turnos por cubrir -->');
            $this->assertStringContainsString($fila, $caja, "Como {$quien}: falta el día en el aviso. Caja: ".mb_substr(strip_tags($caja), 0, 600));
            $this->assertStringContainsString('<strong>2</strong> de 3', $caja);
            $this->assertStringContainsString($crear, $caja);
        }
        // El motivo viene con lo que se cubre y de quién.
        $nums = DB::table('policias')->whereIn('id', [self::AGENTE_DE_JEFE_EQUIPO, self::AGENTE_G2])->orderBy('id')->pluck('numero_interno', 'id');
        $motivo = 'Cubrir policía tutor (Nº '.$nums[self::AGENTE_DE_JEFE_EQUIPO].', Nº '.$nums[self::AGENTE_G2].')';
        $nums = collect([self::AGENTE_DE_JEFE_EQUIPO, self::AGENTE_G2])->map(fn ($id) => 'Nº '.$nums[$id]);
        $this->assertStringContainsString('Cubrir policía tutor (', $this->cajaPocosAgentes(self::ADMIN));
        foreach ($nums as $n) {
            $this->assertStringContainsString($n, Str::of($this->cajaPocosAgentes(self::ADMIN))->after('Cubrir policía tutor (')->before(')'));
        }
        $this->puedeVer(self::ADMIN, "/turnos-extra?crearFecha={$f}&crearTurno=dia&crearPlazas=1&crearMotivo=".urlencode($motivo))
            ->assertSee('name="motivo" rows="2" required maxlength="500">'.e($motivo).'</textarea>', false);
        $this->assertSame('Cubrir dotación mínima (2 de 3 policías)', TurnoExtraService::motivoCobertura([], 2, 3), 'Si nadie falta, la dotación mínima');
        $this->assertSame("Cubrir baja ({$nums[0]}) · Cubrir AP ({$nums[1]})", TurnoExtraService::motivoCobertura(
            [['policiaId' => self::AGENTE_G2, 'tipo' => 'ap'], ['policiaId' => self::AGENTE_DE_JEFE_EQUIPO, 'tipo' => 'baja']], 2, 3), 'Baja antes que AP');
        // Un agente sin permiso para crear turnos extra no ve el aviso.
        $this->puedeVer(self::AGENTE, '/turnos-extra')->assertDontSee('id="card-por-cubrir"', false);

        // El enlace deja el formulario con fecha, turno y plazas puestos.
        $this->puedeVer(self::ADMIN, "/turnos-extra?crearFecha={$f}&crearTurno=dia&crearPlazas=1")
            ->assertSee('value="'.$f.'"', false)->assertSee('id="te-plazas" name="plazas" value="1"', false);

        // Se publica la plaza: el turno sigue con 2, pero ya está convocado.
        $this->ok(self::JEFE_EQUIPO, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Cobertura policía tutor']);
        $v = $this->ultimo('app_vacantes');
        $caja = $this->cajaPocosAgentes(self::ADMIN);
        $this->assertStringContainsString($fila, $caja);
        $this->assertStringContainsString('Convocado, falta asignar', $caja);
        // Desde la lista: su ficha y, a quien gestiona el cuadrante, ir directo a apuntar a un agente.
        $ficha = route('turnos-extra.show', "local-{$v->id}");
        $this->assertStringContainsString('href="'.$ficha.'">Ver ficha', $caja);
        $this->assertStringContainsString('href="'.$ficha.'#apuntar-agente">Apuntar agente', $caja);
        $cajaCreador = $this->cajaPocosAgentes(self::JEFE_EQUIPO);
        $this->assertStringContainsString('href="'.$ficha.'">Ver ficha', $cajaCreador);
        $this->assertStringNotContainsString('Apuntar agente', $cajaCreador, 'Quien solo puede crear turnos no apunta a otros');

        // Se asigna: ya son 3 y el día desaparece del aviso.
        $this->ok(self::AGENTE, "/turnos-extra/local-{$v->id}/apuntarse");
        $this->terminarPlazo("local-{$v->id}");
        $this->ok(self::ADMIN, "/turnos-extra/local-{$v->id}/asignar", ['policia_id' => self::AGENTE]);
        $this->assertStringNotContainsString($fila, $this->cajaPocosAgentes(self::ADMIN), 'Con el extra asignado ya son 3');
    }

    private function cajaPocosAgentes(int $pid): string
    {
        return (string) Str::of($this->puedeVer($pid, '/turnos-extra')->getContent())->after('id="card-por-cubrir"')->before('<!-- fin turnos por cubrir -->');
    }

    public function test_11_ningun_error_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
