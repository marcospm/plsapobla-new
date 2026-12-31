<?php

namespace Tests\E2E;

use App\Http\Controllers\TurnoExtraController;
use App\Services\BajaService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Bajas registradas por un mando: el admin o un responsable del cuadrante crea la baja de otro agente
 * y queda aprobada y aplicada al momento, sin aviso de «pendiente de aprobar». La que crea el propio
 * agente sigue pendiente. Un agente no puede crear bajas de otros.
 *
 * Grupo 2 = ids 5, 6, 7 (Nº 104, 105, 106), todos dependen de 2 (Nº 101), que no aprueba: aprueba el 1 (admin).
 */
class BajasRegistradasTest extends E2ETestCase
{
    private function ultimaBaja(int $agente): ?object
    {
        return DB::table(BajaService::TABLA)->where('solicitante_id', $agente)->orderByDesc('id')->first();
    }

    private function avisos(int $user, string $texto): int
    {
        return DB::table('app_notificaciones')->where('user_id', $user)->where('message', 'like', "%{$texto}%")->count();
    }

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    public function test_01_admin_y_responsable_registran_bajas_de_otros_aprobadas(): void
    {
        // El admin ve el desplegable de agentes; un agente normal, no.
        $this->puedeVer(1, '/bajas/nueva')->assertSee('name="policia_id"', false)->assertSee('Nº 104');
        $this->puedeVer(5, '/bajas/nueva')->assertDontSee('name="policia_id"', false);

        // El admin registra la baja de Nº 104: aprobada y aplicada, aviso al agente y ninguno a quien aprueba.
        [$f] = $this->diaTrabajo(5, $this->dia(30));
        $pendientesAntes = $this->avisos(1, 'Nueva solicitud de baja');
        $this->ok(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja médica']);
        $b = $this->ultimaBaja(5);
        $this->assertNotNull($b);
        $this->assertSame('aprobada', $b->estado);
        $this->assertSame(1, (int) $b->aprobada_por_id);
        $this->assertSame([], array_filter($this->tiposDia(5, $f), fn ($t) => str_starts_with($t, 'trabajo')), "El {$f} de Nº 104 debía quedar como baja");
        $this->assertContains('baja', array_map(fn ($t) => explode(':', $t)[0], $this->tiposDia(5, $f)));
        $this->assertSame(1, $this->avisos(5, 'Se te ha registrado una baja'));
        $this->assertSame(0, $this->avisos(5, 'ha sido aprobada'));
        $this->assertSame($pendientesAntes, $this->avisos(1, 'Nueva solicitud de baja'), 'No debía avisarse para aprobar');
        $this->puedeVer(5, "/bajas/{$b->id}")->assertSee('Baja médica');

        // Las comprobaciones de siempre: no puede solapar con otra (las fechas pasadas sí se aceptan: ver GestionSolicitudesTest).
        $this->assertStringContainsString('solapa', $this->rechazado(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Otra vez']));

        // Un responsable del cuadrante (Nº 103, id 4) también la registra aprobada, ve el listado y el detalle.
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [4]]]);
        $this->puedeVer(4, '/bajas/nueva')->assertSee('name="policia_id"', false);
        [$f6] = $this->diaTrabajo(6, $this->dia(30));
        $this->ok(4, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $f6, 'fecha_fin' => $f6, 'motivo' => 'Accidente']);
        $b6 = $this->ultimaBaja(6);
        $this->assertSame('aprobada', $b6->estado);
        $this->assertSame(4, (int) $b6->aprobada_por_id);
        $this->assertSame(1, $this->avisos(6, 'Se te ha registrado una baja'));
        $this->puedeVer(4, '/bajas?ver=otros')->assertSee("/bajas/{$b6->id}\"", false)->assertSee("/bajas/{$b->id}\"", false);
        $this->puedeVer(4, "/bajas/{$b6->id}")->assertSee('Accidente');
    }

    public function test_02_el_agente_crea_la_suya_y_queda_pendiente(): void
    {
        [$f] = $this->diaTrabajo(7, $this->dia(60));
        $antes = $this->avisos(1, 'Nueva solicitud de baja');
        // Con su propio id en policia_id es lo mismo que sin él: su baja, pendiente.
        $this->ok(7, '/bajas', ['policia_id' => 7, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe']);
        $b = $this->ultimaBaja(7);
        $this->assertSame('pendiente_aprobacion', $b->estado);
        $this->assertSame($antes + 1, $this->avisos(1, 'Nueva solicitud de baja'), 'Quien aprueba debía recibir el aviso');
        $this->assertSame(1, $this->avisos(2, 'Pendiente de aprobación.'), 'La persona de la que depende, solo el informativo');
        $this->assertSame(0, $this->avisos(7, 'Se te ha registrado una baja'));
    }

    /** Pone al agente un turno extra (con horario) en un día que libraba. */
    private function ponerExtra(int $pid, string $fecha, string $turno): void
    {
        $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->value('id');
        DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad)->where('fecha', $fecha)->delete();
        DB::table('app_cuadrante_dias')->insert(['id' => (int) DB::table('app_cuadrante_dias')->max('id') + 1, 'cuadrante_id' => $cuad,
            'fecha' => $fecha, 'tipo' => 'trabajo', 'turno' => $turno, 'actualizado_en' => now()]);
    }

    /** Caso real: una baja en un día de turno extra convocaba plazas «extra» sin horario y al agente le saltaba «Turno extra sin hora de inicio». */
    public function test_04_baja_en_un_turno_extra_no_rompe_turnos_extra(): void
    {
        $f = $this->diaLibre(5, $this->dia(50));
        $this->ponerExtra(5, $f, 'extra@08:00-14:00');
        $plaza = (int) DB::table('app_vacantes')->max('id') + 1;
        DB::table('app_vacantes')->insert(['id' => $plaza, 'fecha' => $f, 'turno' => 'extra@08:00-14:00', 'motivo' => 'Fiestas', 'creado_por_id' => 2,
            'policia_asignado_id' => 5, 'asignado_por_id' => 2, 'asignado_en' => now(), 'inscripcion_hasta' => $this->dia(40).' 10:00:00', 'creado_en' => now()]);
        $this->ok(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja en el extra']);
        $this->assertSame('aprobada', $this->ultimaBaja(5)->estado);

        // El turno extra que tenía asignado queda libre para otro y sale de su cuadrante.
        $this->assertNull(DB::table('app_vacantes')->where('id', $plaza)->value('policia_asignado_id'));
        $this->assertNotContains('trabajo:extra@08:00-14:00', $this->tiposDia(5, $f));
        $this->assertSame(1, $this->avisos(5, 'se te ha quitado el turno extra'));
        $this->assertSame(1, $this->avisos(2, 'está de baja'));
        $this->assertFalse(DB::table('app_vacantes')->whereRaw("trim(turno) = 'extra'")->exists(), 'No debía convocarse un extra sin horario');
        $this->puedeVer(3, '/turnos-extra')->assertDontSee('sin hora de inicio');

        // Y si ya hay uno mal guardado (de antes), el agente sigue pudiendo abrir la pantalla.
        $vacante = (int) DB::table('app_vacantes')->max('id') + 1;
        DB::table('app_vacantes')->insert(['id' => $vacante, 'fecha' => $f, 'turno' => 'extra', 'solicitud_baja_id' => $this->ultimaBaja(5)->id, 'creado_en' => now()]);
        $this->puedeVer(3, '/turnos-extra')->assertDontSee('sin hora de inicio');
        $this->puedeVer(6, '/turnos-extra')->assertDontSee('sin hora de inicio');

        // La migración de reparación quita la libre y devuelve el horario a la asignada (también en su cuadrante).
        $asignada = $vacante + 1;
        DB::table('app_vacantes')->insert(['id' => $asignada, 'fecha' => $f, 'turno' => 'extra', 'solicitud_baja_id' => $this->ultimaBaja(5)->id,
            'policia_asignado_id' => 7, 'creado_en' => now()]);
        $this->ponerExtra(7, $f, 'extra');
        (require database_path('migrations/2026_12_16_094653_reparar_turnos_extra_sin_horario.php'))->up();
        $this->assertFalse(DB::table('app_vacantes')->where('id', $vacante)->exists());
        $this->assertSame('extra@08:00-14:00', DB::table('app_vacantes')->where('id', $asignada)->value('turno'));
        $this->assertContains('trabajo:extra@08:00-14:00', $this->tiposDia(7, $f));
    }

    /** @return list<string> tipos del día (sin el turno) */
    private function tipos(int $pid, string $fecha): array
    {
        return array_map(fn ($t) => explode(':', $t)[0], $this->tiposDia($pid, $fecha));
    }

    /** El admin o un responsable del cuadrante edita cualquier baja: también las aprobadas, que se vuelven a aplicar en el cuadrante. */
    public function test_05_admin_y_responsable_editan_cualquier_baja(): void
    {
        [$f1] = $this->diaTrabajo(6, $this->dia(70));
        [$f2] = $this->diaTrabajo(6, $this->dia(70), 1);
        $this->ok(1, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $f1, 'fecha_fin' => $f1, 'motivo' => 'Baja médica']);
        $b = $this->ultimaBaja(6);
        $this->assertSame('aprobada', $b->estado);

        // El agente no edita su baja aprobada.
        $this->assertStringContainsString('No puedes editar', $this->rechazado(6, "/bajas/{$b->id}/editar", ['fecha_inicio' => $f2, 'fecha_fin' => $f2, 'motivo' => 'Baja médica']));

        // El admin la mueve: el día que sale vuelve a ser de trabajo, el nuevo queda de baja y se avisa al agente.
        $this->puedeVer(1, "/bajas/{$b->id}")->assertSee(route('bajas.edit', $b->id), false);
        $this->puedeVer(1, "/bajas/{$b->id}/editar")->assertSee('aviso-aprobada', false);
        $this->ok(1, "/bajas/{$b->id}/editar", ['fecha_inicio' => $f2, 'fecha_fin' => $f2, 'motivo' => 'Baja médica revisada']);
        $b = $this->ultimaBaja(6);
        $this->assertSame('aprobada', $b->estado);
        $this->assertSame([$f2, $f2, 'Baja médica revisada'], [substr($b->fecha_inicio, 0, 10), substr($b->fecha_fin, 0, 10), $b->motivo]);
        $this->assertContains('trabajo', $this->tipos(6, $f1));
        $this->assertNotContains('baja', $this->tipos(6, $f1));
        $this->assertContains('baja', $this->tipos(6, $f2));
        $this->assertSame(1, $this->avisos(6, 'Se ha modificado tu baja'));

        // Un responsable del cuadrante también: la amplía a los dos días.
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [4]]]);
        $this->puedeVer(4, "/bajas/{$b->id}")->assertSee(route('bajas.edit', $b->id), false);
        $this->ok(4, "/bajas/{$b->id}/editar", ['fecha_inicio' => $f1, 'fecha_fin' => $f2, 'motivo' => 'Baja médica revisada']);
        $this->assertContains('baja', $this->tipos(6, $f1));
        $this->assertContains('baja', $this->tipos(6, $f2));
        $this->assertSame(2, $this->avisos(6, 'Se ha modificado tu baja'));

        // La que pidió el propio agente (pendiente) también la edita el admin, y sigue pendiente.
        [$f7] = $this->diaTrabajo(7, $this->dia(80));
        $this->ok(7, '/bajas', ['fecha_inicio' => $f7, 'fecha_fin' => $f7, 'motivo' => 'Gripe']);
        $b7 = $this->ultimaBaja(7);
        $this->ok(1, "/bajas/{$b7->id}/editar", ['fecha_inicio' => $f7, 'fecha_fin' => $f7, 'motivo' => 'Gripe fuerte']);
        $b7 = $this->ultimaBaja(7);
        $this->assertSame(['pendiente_aprobacion', 'Gripe fuerte'], [$b7->estado, $b7->motivo]);
    }

    /**
     * Una baja no abre turnos extra por su cuenta: la plantilla no ve nada hasta que el admin o un responsable
     * del cuadrante lo publica desde «Publicar turnos».
     */
    public function test_06_la_baja_no_abre_turnos_extra_sola(): void
    {
        // Nº 103 (id 4) crea turnos extra: es quien ve los turnos por cubrir y los publica.
        $this->guardarReglas(['turnosExtra' => ['creadoresIds' => [4]]]);
        // Dentro de los tres meses que mira la dotación mínima.
        [$f, $t] = $this->diaTrabajo(5, $this->dia(45));
        // Grupo 2 = 5, 6 y 7 en el mismo turno: con 6 y 5 de baja solo queda 7 (menos de 2).
        $this->ok(1, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja médica']);
        $this->ok(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja médica']);

        $this->assertFalse(DB::table('app_vacantes')->where('fecha', $f)->exists(), 'La baja no debía abrir turnos extra');
        $this->assertSame(0, $this->avisos(7, 'turno(s) extra disponible(s)'));
        $this->assertSame(1, $this->avisos(4, 'Baja de Nº 104: quedan menos de 2 policías'));
        $this->puedeVer(7, '/turnos-extra')->assertDontSee('Cubrir baja (');

        // Quien gestiona la ve por cubrir y la publica con su plazo; entonces sí la ve la plantilla.
        $valor = "tur|{$f}|{$t}";
        $lista = (string) str($this->puedeVer(4, '/turnos-extra')->getContent())->after('id="card-por-cubrir"')->before('<!-- fin turnos por cubrir -->');
        $fila = (string) str($lista)->after('value="'.$valor.'"')->before('Cambiar datos');
        $this->assertSame(1, substr_count($lista, 'value="'.$valor.'"'), 'El día y turno sale una sola vez, no en dos listas');
        $this->assertStringContainsString('Nº 104 · Baja', $fila);
        $this->assertStringContainsString('Nº 105 · Baja', $fila);
        $this->assertStringContainsString('Hay 1 de 3 policías', $fila);
        $this->puedeVer(7, '/turnos-extra')->assertDontSee($valor, false);
        $this->ok(4, '/turnos-extra/lote', ['turnos' => [$valor], 'inscripcion_hasta' => $this->dia(40).'T10:00']);
        $this->assertTrue(DB::table('app_vacantes')->where('fecha', $f)->where('motivo', 'like', 'Cubrir baja%')->exists());
        $this->puedeVer(7, '/turnos-extra')->assertSee('Cubrir baja (');
        $lista = (string) str($this->puedeVer(4, '/turnos-extra')->getContent())->after('id="card-por-cubrir"')->before('<!-- fin turnos por cubrir -->');
        $this->assertStringNotContainsString('name="turnos[]" value="'.$valor.'"', $lista, 'Ya publicado: no se puede volver a publicar');
        $this->assertStringContainsString('Se cierra el', $lista);

        // Se equivocó de plazo: lo marca de nuevo (como convocado) y le pone otro, sin volver a publicarlo.
        $this->assertStringContainsString('class="js-plazo" form="te-plazo" name="plazo_turnos[]" value="'.$valor.'"', $lista);
        $this->assertStringContainsString('Seleccionar todos los de', $lista);
        $plazas = DB::table('app_vacantes')->where('fecha', $f)->count();
        $antes = (string) DB::table('app_vacantes')->where('fecha', $f)->value('inscripcion_hasta');
        $this->rechazado(7, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$valor], 'nuevo_plazo' => $this->dia(42).'T09:00']);
        $this->assertStringContainsString('después de que empiece', $this->rechazado(4, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$valor], 'nuevo_plazo' => $this->dia(60).'T09:00']));
        // Una fecha ya pasada no vale: para acabar ya, se cierra el plazo entero (luego se puede volver a abrir con otro).
        $this->assertStringContainsString('usa «Cerrar plazo»', $this->rechazado(4, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$valor], 'nuevo_plazo' => $this->dia(-1).'T09:00']));
        $this->ok(4, '/turnos-extra/lote/plazo', ['cerrar' => $this->periodoDe((int) DB::table('app_vacantes')->where('fecha', $f)->min('id'))]);
        $this->assertLessThanOrEqual(gmdate('Y-m-d H:i:s'), (string) DB::table('app_vacantes')->where('fecha', $f)->value('inscripcion_hasta'));
        $this->ok(4, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$valor], 'nuevo_plazo' => $this->dia(42).'T09:00']);
        $this->assertStringContainsString('Plazo para apuntarse cambiado en 1 turno', $this->ultimoAviso);
        $limites = DB::table('app_vacantes')->where('fecha', $f)->pluck('inscripcion_hasta')->unique();
        $this->assertCount(1, $limites);
        $nuevo = (string) $limites->first();
        $this->assertNotSame($antes, $nuevo);
        $this->assertStringStartsWith($this->dia(42), $nuevo);
        $this->puedeVer(4, '/turnos-extra')->assertSee('Se cierra el '.TurnoExtraController::plazoTexto($nuevo));
        $this->assertSame($plazas, DB::table('app_vacantes')->where('fecha', $f)->count(), 'No se publica nada nuevo');
        // Las que abrieron solas bajas de antes: se quitan las libres; las asignadas y las publicadas por alguien se quedan.
        $baja = (int) $this->ultimaBaja(5)->id;
        $id = (int) DB::table('app_vacantes')->max('id');
        $vieja = fn (int $i, array $extra = []) => DB::table('app_vacantes')->insert($extra + ['id' => $i, 'fecha' => $f, 'turno' => $t, 'solicitud_baja_id' => $baja, 'creado_en' => now()]);
        $vieja($id + 1);
        $vieja($id + 2, ['policia_asignado_id' => 7]);
        $vieja($id + 3, ['creado_por_id' => 1]);
        (require database_path('migrations/2026_12_16_102845_quitar_turnos_extra_abiertos_solos_por_bajas.php'))->up();
        $this->assertFalse(DB::table('app_vacantes')->where('id', $id + 1)->exists());
        $this->assertTrue(DB::table('app_vacantes')->where('id', $id + 2)->exists());
        $this->assertTrue(DB::table('app_vacantes')->where('id', $id + 3)->exists());
        $this->assertTrue(DB::table('app_vacantes')->where('motivo', 'like', 'Cubrir baja%')->exists(), 'La publicada por quien gestiona se queda');
    }

    public function test_03_un_agente_no_crea_bajas_de_otros(): void
    {
        [$f] = $this->diaTrabajo(6, $this->dia(90));
        $antes6 = DB::table(BajaService::TABLA)->where('solicitante_id', 6)->count();
        $antes5 = DB::table(BajaService::TABLA)->where('solicitante_id', 5)->count();

        $this->assertStringContainsString('responsable del cuadrante', $this->rechazado(5, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja de otro']));
        // Ni el supervisor, que no es responsable del cuadrante.
        $this->rechazado(2, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja de otro']);

        $this->assertSame($antes6, DB::table(BajaService::TABLA)->where('solicitante_id', 6)->count());
        $this->assertSame($antes5, DB::table(BajaService::TABLA)->where('solicitante_id', 5)->count());
    }
}
