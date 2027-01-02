<?php

namespace Tests\E2E;

use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * Guía de «Gestión» de turnos extra (/turnos-extra/guia): solo la ven el administrador y los responsables del cuadrante, se
 * abre desde la portada de Gestión, antes de los tres pasos, y lo que cita sigue en la app. Si cambias un texto o una regla de
 * esa pantalla, actualiza resources/views/guias/gestion-turnos-extra.blade.php y sus capturas (t01…).
 */
class GuiaGestionTurnosExtraTest extends E2ETestCase
{
    private const URL = '/turnos-extra/guia';

    private const BOTON = 'Leer la guía antes de empezar a usar la gestión de turnos extra';

    private const RESPONSABLE = 5;

    /** Autorizado en Configuraciones a publicar y repartir, pero no es responsable del cuadrante. */
    private const AUTORIZADO = 7;

    protected function preparar(): void
    {
        $this->ponerRoles(2, ['ROLE_SUPERVISOR']);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE]],
            'turnosExtra' => ['creadoresIds' => [self::AUTORIZADO], 'asignadoresIds' => [self::AUTORIZADO]]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-10), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-10), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    /** @param  list<string>  $textos */
    private function sigueEnLaApp(string $url, array $textos): void
    {
        $html = html_entity_decode(strip_tags((string) $this->puedeVer(self::RESPONSABLE, $url)->getContent()));
        foreach ($textos as $texto) {
            $this->assertStringContainsString($texto, $html, "La guía de gestión de turnos extra cita «{$texto}» en {$url}, pero la app ya no lo enseña. Actualiza la guía y sus capturas.");
        }
    }

    public function test_01_solo_la_ven_el_administrador_y_los_responsables_del_cuadrante(): void
    {
        foreach ([1, self::RESPONSABLE] as $pid) {
            $this->puedeVer($pid, self::URL)->assertSee('Cómo gestionar los turnos extra')->assertSee('✕ No puedes')
                ->assertSee(route('turnos-extra.index').'#te-inicio', false)->assertDontSee('Volver a las guías');
            $html = (string) $this->puedeVer($pid, '/turnos-extra')->getContent();
            $this->assertStringContainsString(self::BOTON, $html);
            $this->assertLessThan(strpos($html, 'class="tg-pasos"'), strpos($html, self::BOTON), 'El botón va antes de los tres pasos');
        }
        foreach ([2, 3, self::AUTORIZADO] as $pid) {
            $this->noPuedeVer($pid, self::URL);
            $this->puedeVer($pid, '/turnos-extra')->assertDontSee(self::BOTON)->assertDontSee(route('turnos-extra.guia'), false);
        }
    }

    public function test_02_no_sale_en_el_indice_de_guias_ni_se_abre_desde_alli(): void
    {
        foreach ([1, 3] as $pid) {
            $this->puedeVer($pid, '/guias')->assertDontSee('turnos-extra/guia', false)->assertDontSee('gestion-turnos-extra', false);
            $this->como($pid)->get('/guias/gestion-turnos-extra')->assertNotFound();
        }
    }

    public function test_03_sus_capturas_existen(): void
    {
        $vista = (string) file_get_contents(resource_path('views/guias/gestion-turnos-extra.blade.php'));
        preg_match_all('#img="([^"]+)"|images/guias/([^\'")]+)#', $vista, $m);
        $imagenes = array_filter([...$m[1], ...$m[2]]);
        $this->assertGreaterThanOrEqual(15, count($imagenes));
        foreach ($imagenes as $img) {
            $this->assertFileExists(public_path('images/guias/'.$img));
        }
    }

    public function test_04_los_botones_que_cita_siguen_en_la_app(): void
    {
        foreach ([3, 6] as $pid) {
            $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => $pid, 'fecha' => $this->diaTrabajo($pid, $this->dia(40))[0], 'modo' => 'vacaciones']);
        }
        $this->sigueEnLaApp('/turnos-extra', ['Mis turnos extra', 'Gestión', 'Empieza por aquí', 'Desglose', 'Por mes', 'Publicar turnos', 'Seleccionar todos los de', 'Continuar', 'Cambiar datos',
            '3 días', '1 semana', '10 días', 'O escribe los días', 'desde hoy', 'antes del turno', 'Apuntarse hasta', 'Unirse a un plazo ya abierto', 'O elige otro plazo', 'Vas a publicar', 'El turno', '¿Hasta cuándo se pueden apuntar?', 'Otras horas', 'el turno acaba al día siguiente', 'Cambiar los turnos marcados',
            'Consultar turnos', 'Crear un turno a mano', 'Hojas de horas por revisar', 'Cómputo actual horas extra', 'Cuadrar con las ausencias', 'Ver por agente', 'Todos los turnos convocados', 'Plazas']);
        $this->sigueEnLaApp('/hojas-horas-extra/enviadas', ['Procesadas']);
        $libre = $this->diaLibre(3, $this->dia(40));
        $this->sigueEnLaApp('/cuadrante?mes='.substr($libre, 0, 7), ['Añadir horas extra', 'Ponerle a trabajar', 'Dejarlo libre']);
        $this->sigueEnLaApp("/cuadrantes/ajuste/horas?policia=3&fecha={$libre}", ['Añadir horas extra', 'Empieza', 'Termina', 'Motivo', 'Asignar igualmente']);
        $this->sigueEnLaApp("/cuadrantes/ajuste?policia=3&fecha={$libre}&accion=trabajar", ['Ponerle a trabajar', 'Otras horas', 'Un turno suyo que se mueve de otro día', 'Qué día deja de trabajar', 'No suma horas extra']);

        $trabaja = $this->diaTrabajo(3, $this->dia(45))[0];
        $this->sigueEnLaApp("/cuadrantes/ajuste?policia=3&fecha={$trabaja}&accion=turno", ['Cambiar turno u horario', 'Otro horario', 'Empieza', 'Termina', 'Cuenta como']);

        // Publicar desde el paso 1, con el turno del 102 (grupo 1) y el del 105 (grupo 2).
        $filas = array_column(app(TurnoExtraService::class)->turnosPorCubrir(), 'valor');
        $this->assertGreaterThanOrEqual(2, count($filas));
        $this->ok(self::RESPONSABLE, '/turnos-extra/lote', ['turnos' => $filas, 'inscripcion_hasta' => $this->plazo()]);
        $this->sigueEnLaApp('/turnos-extra', ['Ver apuntados', 'Turnos abiertos', '✕ Falta 1 agente', 'Cambiar plazo', 'Cerrar este plazo', 'Historial de plazos', 'Guardar el plazo', 'Quién puede hacerlo', 'Ver y editar', 'Generar texto para WhatsApp',
            'Avisar de los turnos sin asignar desde estos días antes']);
        $turnos = DB::table('app_vacantes')->orderBy('fecha')->get();
        $this->sigueEnLaApp("/turnos-extra/local-{$turnos[0]->id}", ['Cerrar plazo (', 'Apuntar a un agente', 'Apuntar', 'Asignar por urgencia', 'Asignar igualmente', 'Editar', 'Eliminar']);

        // Se apuntan los que pueden al primero y se cierran todos: el reparto, con uno que no puede hacer nadie.
        $apuntados = array_filter([2, 3, 4, 6, 7], function (int $pid) use ($turnos): bool {
            $this->como($pid)->post("/turnos-extra/local-{$turnos[0]->id}/apuntarse");

            return app(TurnoExtraService::class)->estaInscrito(app(TurnoExtraService::class)->grupo((int) $turnos[0]->id), $pid);
        });
        $this->assertGreaterThanOrEqual(2, count($apuntados));
        // El que esté apuntado a dos sin decir cuántos quiere sale en el aviso y en cada turno.
        DB::table('app_vacantes')->where('id', $turnos[1]->id)->update(['inscripciones' => json_encode([['policiaId' => reset($apuntados), 'estado' => 'inscrito', 'inscritoEn' => date(DATE_ATOM)]])]);
        $this->sigueEnLaApp('/turnos-extra', ['1 agente no ha dicho cuántos turnos quiere', 'sin contestar', 'No ha dicho cuántos quiere']);
        DB::table('app_vacantes')->where('id', $turnos[1]->id)->update(['inscripciones' => $turnos[1]->inscripciones]);
        foreach ($turnos as $v) {
            $this->terminarPlazo("local-{$v->id}");
        }
        $mes = substr($turnos[0]->fecha, 0, 7);
        $this->sigueEnLaApp('/turnos-extra', ['Con el plazo ya terminado', 'Repartir']);
        DB::table(RepartoExtraService::PREFERENCIAS)->insert(['policia_id' => reset($apuntados), 'fecha' => substr($turnos[0]->fecha, 0, 10), 'turno' => $turnos[0]->turno, 'orden' => 1]);
        $this->puedeVer(self::RESPONSABLE, "/turnos-extra/local-{$turnos[0]->id}")->assertSee('Su único turno');
        $this->sigueEnLaApp('/turnos-extra/reparto?anio='.(int) $mes, ['Le toca ahora', 'Asignar', 'Ver sus horas', 'Asignar fuera de orden']);
        $ultimo = $turnos->last();
        $this->sigueEnLaApp('/turnos-extra/reparto?anio='.(int) substr($ultimo->fecha, 0, 7), ['Turnos que nadie puede hacer', 'Volver a abrir']);
        $this->sigueEnLaApp("/turnos-extra/local-{$ultimo->id}", ['Avisar de nuevo a la plantilla', 'Nuevo plazo para apuntarse']);

        // Al asignar sale «Deshacer» y, en la ficha, «Desasignar».
        $sig = app(RepartoExtraService::class)->estado((int) $mes)['siguiente'];
        $this->como(self::RESPONSABLE)->followingRedirects()->post('/turnos-extra/reparto', ['anio' => (int) $mes, 'vacante_id' => $sig['g']['rep'], 'policia_id' => $sig['policia']->id])->assertSee('Deshacer');
        $this->sigueEnLaApp("/turnos-extra/local-{$sig['g']['rep']}", ['Desasignar']);

        // Quien ya tiene los que quería sale aparte.
        $pid = (int) $sig['policia']->id;
        $f = $this->diaLibreHolgado($pid, date('Y-m-d', strtotime($sig['g']['fecha'].' +3 days')));
        DB::table('app_vacantes')->insert(['fecha' => $f, 'turno' => 'dia', 'creado_por_id' => 1, 'creado_en' => now(), 'inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() - 3 * 3600), 'periodo_id' => $this->periodoDe((int) $turnos[0]->id),
            'inscripciones' => json_encode([['policiaId' => $pid, 'estado' => 'inscrito', 'inscritoEn' => date(DATE_ATOM)]])]);
        DB::table('app_vacantes')->insert(['fecha' => $f, 'turno' => 'noche', 'policia_asignado_id' => $pid, 'periodo_id' => $this->periodoDe((int) $turnos[0]->id), 'asignado_en' => now(), 'creado_por_id' => 1, 'creado_en' => now()]);
        DB::table(RepartoExtraService::MAXIMOS)->insert(['policia_id' => $pid, 'periodo_id' => $this->periodoDe((int) $turnos[0]->id), 'maximo' => 1]);
        $this->sigueEnLaApp('/turnos-extra/reparto?anio='.(int) substr($f, 0, 7), ['que quiere', 'Ya tienen los turnos que querían', 'Turnos que solo pueden hacer agentes que ya tienen los que querían']);
    }

    public function test_05_los_avisos_que_promete_son_los_que_se_envian(): void
    {
        $avisos = fn (int $pid): int => DB::table('app_notificaciones')->where('user_id', $pid)->count();
        $fecha = $this->diaLibreHolgado(4, $this->dia(70));
        $antes = $avisos(4);
        $this->ok(self::RESPONSABLE, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $fecha, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $id = $this->ultimo('app_vacantes')->id;
        $this->assertSame($antes + 1, $avisos(4), 'Publicar avisa a la plantilla');

        $this->ok(self::RESPONSABLE, "/turnos-extra/local-{$id}/cerrarplazo");
        $this->ok(self::RESPONSABLE, '/turnos-extra/lote/plazo', ['plazo_turnos' => ["tur|{$fecha}|dia"], 'nuevo_plazo' => $this->plazo()]);
        $this->assertSame($antes + 1, $avisos(4), 'Sin nadie apuntado, cerrar o cambiar el plazo no avisa a nadie');

        $otro = $avisos(3);
        $this->ok(self::RESPONSABLE, "/turnos-extra/local-{$id}/apuntar", ['policia_id' => 4]);
        $this->assertSame([$antes + 2, $otro], [$avisos(4), $avisos(3)], 'Apuntar avisa solo a ese agente');

        $this->ok(self::RESPONSABLE, '/turnos-extra/lote/plazo', ['plazo_turnos' => ["tur|{$fecha}|dia"], 'nuevo_plazo' => $this->dia(12).'T10:00']);
        $this->assertSame([$antes + 3, $otro], [$avisos(4), $avisos(3)], 'Cambiar el plazo avisa solo a los apuntados');
        $this->ok(self::RESPONSABLE, "/turnos-extra/local-{$id}/cerrarplazo");
        $this->assertSame([$antes + 4, $otro], [$avisos(4), $avisos(3)], 'Cerrarlo antes de tiempo, también');

        $this->ok(self::RESPONSABLE, "/turnos-extra/local-{$id}/eliminar");
        $this->assertSame([$antes + 5, $otro], [$avisos(4), $avisos(3)], 'Eliminar avisa solo a los apuntados y asignados');
    }
}
