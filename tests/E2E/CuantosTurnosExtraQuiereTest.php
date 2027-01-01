<?php

namespace Tests\E2E;

use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * El agente dice con cuántos turnos extra de un plazo se conforma: al llegar a ese número deja de tocarle en el reparto, y
 * quien reparte lo ve. Y se le avisa si tiene turnos sin ordenar, aunque queden otros a los que apuntarse.
 */
class CuantosTurnosExtraQuiereTest extends E2ETestCase
{
    private const CONFORME = 3;

    private const TODOS = 4;

    /** @var list<string> */
    private static array $fechas = [];

    private static string $mes = '';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        // Cuatro turnos de una plaza en el mismo mes, en días que los dos agentes (del mismo grupo) tienen libres.
        self::$mes = date('Y-m', strtotime(substr($this->dia(40), 0, 7).'-01 +1 month'));
        $desde = self::$mes.'-01';
        for ($i = 0; $i < 4; $i++) {
            self::$fechas[] = $f = $this->diaLibreHolgado(self::CONFORME, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        }
        $this->assertSame(self::$mes, substr(self::$fechas[3], 0, 7));
    }

    private function rep(int $i): int
    {
        return (int) DB::table('app_vacantes')->where('fecha', self::$fechas[$i])->value('id');
    }

    /** @return array<string, mixed> */
    private function estado(): array
    {
        $this->app->forgetScopedInstances();

        return app(RepartoExtraService::class)->estado((int) self::$mes);
    }

    /** @return array<string, mixed>|null */
    private function agente(int $pid): ?array
    {
        return collect($this->estado()['agentes'])->first(fn ($a) => (int) $a['policia']->id === $pid);
    }

    private function maximo(int $pid, ?int $periodo = null): ?int
    {
        $n = DB::table(RepartoExtraService::MAXIMOS)->where('policia_id', $pid)->where('periodo_id', $periodo ?? $this->periodoDe($this->rep(0)))->value('maximo');

        return $n === null ? null : (int) $n;
    }

    /** Guarda su orden o su número como si lo hubiera hecho antes de acabar el plazo: terminado, la app no lo deja. */
    private function antesDeAcabar(int $pid, array $datos): void
    {
        $pendientes = fn () => DB::table('app_vacantes')->whereIn('fecha', self::$fechas);
        $limites = $pendientes()->pluck('inscripcion_hasta', 'id');
        $pendientes()->update(['inscripcion_hasta' => now()->addDay()]);
        $this->ok($pid, '/turnos-extra/mi-orden', $datos);
        foreach ($limites as $id => $limite) {
            DB::table('app_vacantes')->where('id', $id)->update(['inscripcion_hasta' => $limite]);
        }
    }

    /** Número de la pestaña «Mis turnos extra», que solo ve quien además gestiona (0 = sin número). */
    private function numeroPestana(): int
    {
        $this->ponerRoles(self::CONFORME, ['ROLE_ADMIN']);
        $html = (string) $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('id="te-tab-agente"', false)->getContent();
        $this->ponerRoles(self::CONFORME, []);

        return preg_match('~Mis turnos extra\s*<span class="te-pestana-num"[^>]*>(\d+)</span>~', $html, $m) ? (int) $m[1] : 0;
    }

    public function test_01_se_avisa_de_los_turnos_sin_ordenar_aunque_queden_otros_a_los_que_apuntarse(): void
    {
        // Con uno solo no hay nada que ordenar.
        $this->ok(self::CONFORME, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(0)]]);
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertDontSee('Ordenar mis turnos')->assertDontSee('Sin ordenar')->assertDontSee('▲ Subir')
            ->assertSee('no hace falta ordenar nada ni decir con cuántos te conformas. Si te apuntas a más, te lo pediremos.')->assertDontSee('js-quiere" id', false)->assertSee('Estás apuntado a 1 de los ')->assertDontSee('Tu orden de preferencia de los')->assertSee('Ver mi turno ↓')->assertSee('<span class="te-orden-num js-num" aria-hidden="true">1</span>', false);
        $this->assertSame(0, $this->numeroPestana());
        // Y a quien reparte le sale como su primero.
        $plazo = DB::table('app_vacantes')->where('id', $this->rep(0))->value('inscripcion_hasta');
        $this->terminarPlazo('local-'.$this->rep(0));
        $this->puedeVer(1, '/turnos-extra/reparto?anio='.(int) self::$mes)->assertSee('1.º')->assertDontSee('No los ha ordenado')->assertDontSee('Sin ordenar');
        DB::table('app_vacantes')->where('id', $this->rep(0))->update(['inscripcion_hasta' => $plazo]);
        $this->puedeVer(self::CONFORME, '/inicio')->assertDontSee('Te falta terminar tus turnos extra');

        $this->ok(self::CONFORME, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(1), $this->rep(2)]]);
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSeeText('1 turno al que te puedes apuntar')
            ->assertSeeText('3 turnos sin ordenar')->assertSee('Ordenar mis turnos')->assertDontSee('Dejarlo el último');
        $this->puedeVer(self::CONFORME, '/inicio')->assertSeeInOrder(['Hola, ', 'Te falta terminar tus turnos extra', 'Turnos a los que te puedes apuntar hasta ', 'Ordenar 3 turnos', 'Decir con cuántos te conformas', '#te-periodo-', 'Terminar ahora', 'inicio-notificaciones']);
        $this->assertSame(4, $this->numeroPestana(), 'Tres sin ordenar y la pregunta sin contestar');

        // «Sí, guardar este orden» los numera tal como salen, y el aviso se va.
        $vacios = [$this->rep(0) => '', $this->rep(1) => '', $this->rep(2) => ''];
        // Antes tiene que decir con cuántos se conforma: sin eso no se guarda el orden.
        $this->assertStringContainsString('Antes de guardar el orden, di con cuántos turnos te conformas', $this->rechazado(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => $vacios, 'tal_cual' => 1]));
        $this->assertSame(0, DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::CONFORME)->whereNotNull('orden')->count());
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => $vacios, 'tal_cual' => 1, 'quiere' => 'todos']);
        $this->assertSame([1, 2, 3], DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::CONFORME)->orderBy('fecha')->pluck('orden')->map(fn ($o) => (int) $o)->all());
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertDontSee('Ordenar mis turnos')->assertDontSee('Sí, guardar este orden');
        // Quien ordenó sus turnos antes de que fuera obligatorio contestar sigue viendo el aviso.
        DB::table(RepartoExtraService::MAXIMOS)->where('policia_id', self::CONFORME)->delete();
        $this->puedeVer(self::CONFORME, '/inicio')->assertSee('Te falta terminar tus turnos extra')->assertDontSee('<li>Ordenar ', false)->assertSee('Decir con cuántos te conformas')->assertSee('#te-quiere-');
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('¿Con cuántos turnos te conformas?')->assertSee('Contestar ↓');

        // Se apunta a otro: solo falta ordenar ese.
        $this->ok(self::CONFORME, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(3)]]);
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSeeText('1 turno sin ordenar')->assertSee('Dejarlo el último');

        // «Dejarlo el último» (lo cita la guía) le pone el último número, sin mover los demás.
        $orden = [$this->rep(0) => '1', $this->rep(1) => '2', $this->rep(2) => '3', $this->rep(3) => ''];
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => $orden, 'tal_cual' => 1, 'quiere' => 'todos']);
        $this->assertSame([1, 2, 3, 4], DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::CONFORME)->orderBy('fecha')->pluck('orden')->map(fn ($o) => (int) $o)->all());
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertDontSee('Dejarlo el último')->assertDontSee('Sin ordenar');
        DB::table(RepartoExtraService::MAXIMOS)->where('policia_id', self::CONFORME)->delete();
    }

    /** El plazo empieza con un turno solo; al añadirle otro, solo se le pide algo a quien se apunta a los dos. */
    public function test_01b_un_plazo_con_un_solo_turno_no_pide_nada_hasta_que_se_apunta_a_otro(): void
    {
        $nadaQueHacer = function (): void {
            $this->puedeVer(self::TODOS, '/turnos-extra')->assertDontSee('te-cuantos-falta', false)->assertDontSee('Te falta ')->assertDontSee('▲ Subir')->assertSee('Todo hecho');
            $this->puedeVer(self::TODOS, '/inicio')->assertDontSee('Te falta terminar tus turnos extra');
        };
        $otros = DB::table('app_vacantes')->get();
        DB::table('app_vacantes')->whereIn('id', [$this->rep(1), $this->rep(2), $this->rep(3)])->delete();
        $this->puedeVer(self::TODOS, '/turnos-extra')->assertDontSee('▼ Bajar')->assertDontSee('<strong>«Subir»', false)->assertDontSee('Tu orden de preferencia');
        $this->ok(self::TODOS, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(0)]]);
        $nadaQueHacer();

        // Se añade otro turno al plazo: sin apuntarse a él, sigue sin tener que hacer nada.
        $otro = $otros->firstWhere('fecha', self::$fechas[1]);
        DB::table('app_vacantes')->insert((array) $otro);
        DB::table('app_vacantes')->where('id', $otro->id)->update(['inscripciones' => '[]']);
        $nadaQueHacer();
        $this->ok(self::TODOS, '/turnos-extra/apuntarme', ['turnos' => [$otro->id]]);
        $this->puedeVer(self::TODOS, '/turnos-extra')->assertSee('Te falta ordenar 2 turnos y decir con cuántos te conformas.')->assertSee('▲ Subir');
        $this->puedeVer(self::TODOS, '/inicio')->assertSee('Te falta terminar tus turnos extra');

        // Si se quita de uno, se deja de pedir.
        $this->ok(self::TODOS, "/turnos-extra/local-{$otro->id}/desapuntarse", ['volver' => 'mis']);
        $nadaQueHacer();
        $this->ok(self::TODOS, '/turnos-extra/local-'.$this->rep(0).'/desapuntarse', ['volver' => 'mis']);
        DB::table('app_vacantes')->delete();
        DB::table('app_vacantes')->insert($otros->map(fn ($v) => (array) $v)->all());
    }

    public function test_02_el_agente_dice_con_cuantos_se_conforma_y_lo_puede_cambiar(): void
    {
        $quiere = fn ($n) => ['quiere' => $n];
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertDontSee('Solo te puede tocar uno')->assertDontSee('Ya no te puede tocar')->assertSee('En este plazo estás apuntado a 4 turnos. ¿Con cuántos te conformas?')->assertSee('Todos los que me toquen')
            ->assertSee('Elige una respuesta')->assertSee('Te falta contestar.');
        // Quien gestiona ve arriba quién falta y, en cada turno, la marca en su número. A quien solo tiene uno no se le pregunta.
        $this->ok(self::TODOS, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(0)]]);
        $abiertos = fn () => (string) str($this->puedeVer(1, '/turnos-extra')->getContent())->after('id="card-plazo"')->before('</section>');
        $num = DB::table('policias')->where('id', self::CONFORME)->value('numero_interno');
        $html = $abiertos();
        $this->assertStringContainsString('1 agente no ha dicho cuántos turnos quiere', $html);
        $this->assertStringContainsString("<strong>Nº {$num}.</strong>", $html);
        $this->assertSame(4, substr_count($html, '1 sin contestar</span>'));
        $this->assertSame(4, substr_count($html, "Nº {$num} <span class=\"badge badge-warning\">No ha dicho cuántos quiere</span>"));
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertDontSee('no ha dicho cuántos turnos quiere');
        $this->ok(self::TODOS, '/turnos-extra/local-'.$this->rep(0).'/desapuntarse', ['volver' => 'mis']);
        $this->rechazado(self::CONFORME, '/turnos-extra/mi-orden', $quiere(''));
        $this->assertNull($this->maximo(self::CONFORME), 'Sin contestar no se guarda nada');
        foreach (['0', '-1', 'dos', '100'] as $malo) {
            $this->rechazado(self::CONFORME, '/turnos-extra/mi-orden', $quiere($malo));
        }
        $this->assertNull($this->maximo(self::CONFORME));

        // Lo dice junto a la pregunta, sin un aviso flotante que la tape.
        $html = (string) $this->como(self::CONFORME)->followingRedirects()->post('/turnos-extra/mi-orden', $quiere('2'))->assertOk()->getContent();
        $this->assertStringContainsString('✓ Te conformas con 2 turnos', $html);
        $this->assertStringNotContainsString('alert-success', $html);
        $this->assertSame(2, $this->maximo(self::CONFORME));
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('<option value="2" selected>2 turnos</option>', false);

        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', $quiere('todos'));
        $this->assertStringNotContainsString('sin contestar', $abiertos());
        $this->assertStringNotContainsString('ha dicho cuántos', $abiertos());
        $this->assertSame(0, $this->maximo(self::CONFORME), 'Todos los que le toquen, elegido por él');
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('<option value="todos" selected>', false)->assertDontSee('Te falta contestar.')->assertDontSee('Elige una respuesta');
        $this->puedeVer(self::CONFORME, '/inicio')->assertDontSee('Te falta terminar tus turnos extra');
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', $quiere('1'));

        // Ordenar sin decir nada de esto no lo cambia.
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => [$this->rep(3) => '4']]);
        $this->assertSame(1, $this->maximo(self::CONFORME));
        $this->assertSame(1, DB::table(RepartoExtraService::MAXIMOS)->count());
    }

    public function test_03_al_tener_los_que_queria_deja_de_tocarle_y_quien_reparte_lo_ve(): void
    {
        $this->ok(self::TODOS, '/turnos-extra/apuntarme', ['turnos' => array_map($this->rep(...), [0, 1, 2, 3])]);
        foreach ([0, 1, 2, 3] as $i) {
            $this->terminarPlazo('local-'.$this->rep($i));
        }
        $url = '/turnos-extra/reparto?anio='.(int) self::$mes;
        $this->puedeVer(1, $url)->assertSee('sin turnos de 1 que quiere')->assertSee('No ha dicho cuántos quiere')->assertSee('1 agente no ha dicho cuántos turnos quiere')
            ->assertSee('<strong>Nº '.DB::table('policias')->where('id', self::TODOS)->value('numero_interno').'.</strong>', false)->assertDontSee('Ya tienen los turnos que querían (');

        $this->assertStringContainsString('ya ha terminado', $this->rechazado(self::TODOS, '/turnos-extra/mi-orden', ['quiere' => '1']), 'Con el plazo terminado no se cambia el número');
        $this->assertStringContainsString('ya ha terminado', $this->rechazado(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => [$this->rep(0) => '4', $this->rep(1) => '1']]), 'Ni el orden');
        $this->antesDeAcabar(self::CONFORME, ['orden' => array_combine(array_map($this->rep(...), [0, 1, 2, 3]), ['1', '2', '3', '4'])]);
        // Con uno se conforma: darle cualquiera que no sea su primero le quita los que prefiere. A quien los quiere todos, no.
        $avisos = app(RepartoExtraService::class)->pierdeSiSeLeDa($this->estado());
        $this->assertCount(3, $avisos);
        $this->assertArrayNotHasKey(self::CONFORME.'|'.self::$fechas[0].'|dia', $avisos);
        $this->assertStringContainsString(Fechas::conDia(self::$fechas[0]), $avisos[self::CONFORME.'|'.self::$fechas[1].'|dia']['texto']);
        $this->assertStringContainsString(' ni 1 más, que prefiere.', $avisos[self::CONFORME.'|'.self::$fechas[3].'|dia']['texto']);
        // Al que todavía no le toca, el aviso le sale en «Asignar fuera de orden» (la guía de gestión cita estos textos).
        $this->antesDeAcabar(self::TODOS, ['orden' => array_combine(array_map($this->rep(...), [0, 1, 2, 3]), ['1', '2', '3', '4']), 'quiere' => '1']);
        $this->puedeVer(1, $url)->assertSee('Ojo si le das este turno')->assertSee('Con este ya tendría los que quiere: se quedaría sin el ')->assertSee('ojo: perdería el '.Fechas::corta(self::$fechas[0]).' (su 1.ª opción), que prefiere');
        $this->antesDeAcabar(self::TODOS, ['quiere' => 'todos']);
        $this->puedeVer(1, $url)->assertDontSee('ha dicho cuántos');

        // Un turno a cada uno; a partir de ahí, solo le toca a quien no ha puesto límite.
        $dados = [];
        while ($sig = $this->estado()['siguiente']) {
            $dados[] = (int) $sig['policia']->id;
            $this->assertLessThanOrEqual(4, count($dados));
            $this->ok(1, '/turnos-extra/reparto', ['anio' => (int) self::$mes, 'vacante_id' => $sig['g']['rep'], 'policia_id' => $sig['policia']->id]);
            if (count($dados) === 2) {
                break;
            }
        }
        $this->assertEqualsCanonicalizing([self::CONFORME, self::TODOS], $dados);
        $this->assertTrue($this->agente(self::CONFORME)['completo']);
        $this->assertSame(self::TODOS, (int) $this->estado()['siguiente']['policia']->id, 'Solo le toca al otro');
        $this->puedeVer(1, $url)->assertSee('Ya tienen los turnos que querían (1)')->assertSee('1 asignado de 1 que quiere')->assertSee('En este reparto ya tiene: ')->assertSee('1 asignado en este reparto')->assertSee('ya tiene los turnos que quería');
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('Dijiste que te conformas con 1 turno. Ya te ha tocado 1.')->assertDontSee('▲ Subir')->assertDontSee('js-quiere" id', false);

        // Si quiere uno más, le vuelve a contar; y si se vuelve a conformar, sale otra vez.
        $this->antesDeAcabar(self::CONFORME, ['quiere' => '2']);
        $this->assertFalse($this->agente(self::CONFORME)['completo']);
        $this->antesDeAcabar(self::CONFORME, ['quiere' => '1']);
        $this->assertTrue($this->agente(self::CONFORME)['completo'], 'Al cambiar el número siguen contando los que le han tocado');

        // Un turno que ya tenía antes de elegir el número no resta, pero se sigue viendo.
        $suyo = DB::table('app_vacantes')->where('policia_asignado_id', self::CONFORME);
        $asignado = $suyo->value('asignado_en');
        $suyo->update(['asignado_en' => now()->subDay()]);
        $this->assertFalse($this->agente(self::CONFORME)['completo']);
        $this->puedeVer(1, $url)->assertSee('sin turnos de 1 que quiere')->assertDontSee('de antes)')->assertDontSee('Ya tienen los turnos que querían (');
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('Dijiste que te conformas con 1 turno.')->assertDontSee('Ya te ha tocado');
        $suyo->update(['asignado_en' => $asignado]);
    }

    public function test_04_solo_se_le_puede_dar_otro_fuera_de_orden_y_al_deshacer_vuelve_a_la_lista(): void
    {
        $opcion = collect($this->agente(self::CONFORME)['opciones'])->firstWhere('estado', 'posible');
        $this->assertNotNull($opcion);
        $datos = ['anio' => (int) self::$mes, 'vacante_id' => $opcion['g']['rep'], 'policia_id' => self::CONFORME];
        $this->assertStringContainsString('ya tiene los turnos que quería', $this->rechazado(1, '/turnos-extra/reparto', $datos));

        // El otro se conforma también: los que quedan no se asignan solos y salen aparte.
        DB::table('app_vacantes')->where('policia_asignado_id', self::TODOS)->update(['asignado_en' => now()->subMinutes(30)]);
        $this->antesDeAcabar(self::TODOS, ['quiere' => '1']);
        $this->assertSame(self::TODOS, (int) $this->estado()['siguiente']['policia']->id, 'El que ya tenía al elegir el número no cuenta');
        DB::table(RepartoExtraService::MAXIMOS)->where('policia_id', self::TODOS)->update(['actualizado_en' => now()->subHour()]);
        $this->assertNull($this->estado()['siguiente']);
        $this->puedeVer(1, '/turnos-extra/reparto?anio='.(int) self::$mes)->assertSee('Reparto terminado')
            ->assertSee('Turnos que solo pueden hacer agentes que ya tienen los que querían')->assertDontSee('Turnos que nadie puede hacer');

        // Con motivo sí se le puede dar.
        $this->ok(1, '/turnos-extra/reparto', $datos + ['motivo' => 'No hay nadie más para cubrir ese día']);
        $this->assertContains('trabajo:dia', $this->tiposDia(self::CONFORME, $opcion['g']['fecha']));

        // Al quitarle los dos, le vuelve a tocar.
        foreach (DB::table('app_vacantes')->where('policia_asignado_id', self::CONFORME)->get() as $v) {
            $this->ok(1, "/turnos-extra/local-{$v->id}/desasignar", ['vacante_id' => $v->id, '_fecha' => $v->fecha, '_turno' => $v->turno]);
        }
        $this->assertFalse($this->agente(self::CONFORME)['completo']);
        $this->assertSame(self::CONFORME, (int) $this->estado()['siguiente']['policia']->id);
    }

    public function test_04b_en_la_siguiente_ronda_se_vuelve_a_empezar(): void
    {
        $mes = substr($f = $this->diaLibreHolgado(self::CONFORME, date('Y-m-01', strtotime(self::$mes.'-01 +1 month'))), 0, 7);
        $reps = [];
        for ($i = 0; $i < 4; $i++) {
            $this->assertSame($mes, substr($f, 0, 7));
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
            $reps[] = (int) $this->ultimo('app_vacantes')->id;
            $f = $i === 3 ? $f : $this->diaLibreHolgado(self::CONFORME, date('Y-m-d', strtotime("{$f} +4 days")));
        }
        $completo = function () use ($mes): bool { // en el plazo nuevo
            $this->app->forgetScopedInstances();
            $svc = app(RepartoExtraService::class);

            return $svc->preferenciasEn($svc->abiertas()->first(fn ($g) => str_starts_with($g['fecha'], $mes) && app(TurnoExtraService::class)->estaInscrito($g, self::CONFORME)))[self::CONFORME]['completo'];
        };
        $asignar = fn (int $rep, int $minutos) => DB::table('app_vacantes')->where('id', $rep)->update(['policia_asignado_id' => self::CONFORME, 'asignado_en' => now()->subMinutes($minutos)]);
        $apuntarse = fn (int ...$ids) => (string) $this->como(self::CONFORME)->followingRedirects()->post('/turnos-extra/apuntarme', ['turnos' => $ids])->assertOk()->getContent();
        $ordenados = fn () => DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::CONFORME)->where('fecha', 'like', "{$mes}%")->whereNotNull('orden')->count();

        // El plazo anterior ya se está repartiendo: estos son de otro, con su propio número, y el de antes no se toca.
        $nuevo = $this->periodoDe($reps[0]);
        $this->assertNotSame($nuevo, $this->periodoDe($this->rep(0)));
        $html = $apuntarse($reps[0], $reps[1]);
        $this->assertStringNotContainsString('Vuelve a decir', $html);
        $this->assertStringContainsString('Te falta contestar.', $html);
        $this->assertSame([1, null], [$this->maximo(self::CONFORME), $this->maximo(self::CONFORME, $nuevo)]);

        // Le toca uno de los dos que quiere y se apunta a otro: el que ya tiene no cuenta para lo que diga ahora.
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => [$reps[1] => '1'], 'quiere' => '2', 'periodo' => $nuevo]);
        DB::table(RepartoExtraService::MAXIMOS)->update(['actualizado_en' => now()->subHour()]);
        $asignar($reps[0], 30);
        $this->assertFalse($completo());
        $this->assertStringContainsString('Vuelve a decir con cuántos turnos te conformas del plazo que acaba el ', $apuntarse($reps[2]));
        $this->assertSame([1, null], [$ordenados(), $this->maximo(self::CONFORME, $nuevo)], 'El orden se queda');
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['quiere' => '1', 'periodo' => $nuevo]);
        $this->assertFalse($completo());
        $asignar($reps[1], -1);
        $this->assertTrue($completo());
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('Si te apuntas a más turnos de este plazo, te lo volveremos a preguntar.');

        // Si lo apunta el responsable, igual; y el aviso se lo pide.
        $this->ok(1, "/turnos-extra/local-{$reps[3]}/apuntar", ['policia_id' => self::CONFORME]);
        $this->assertNull($this->maximo(self::CONFORME, $nuevo));
        $this->assertStringContainsString('Vuelve a decir con cuántos turnos te conformas', (string) DB::table('app_notificaciones')->where('user_id', self::CONFORME)->where('message', 'like', '%te ha apuntado al turno extra%')->value('message'));
    }

    /** Tarde de un día y Día del siguiente: se puede apuntar a los dos y preferir uno, pero nunca le dan los dos. */
    public function test_05_se_puede_apuntar_a_dos_turnos_incompatibles_entre_si_pero_solo_le_dan_uno(): void
    {
        // Todo lo pendiente se reparte junto: aquí solo estos dos.
        DB::table('app_vacantes')->delete();
        DB::table(RepartoExtraService::MAXIMOS)->delete();
        $f1 = $this->diaLibreHolgado(self::CONFORME, $this->dia(8));
        for ($i = 0; substr($f1, 0, 7) !== substr($f2 = date('Y-m-d', strtotime("{$f1} +1 day")), 0, 7) || $this->tiposDia(self::CONFORME, date('Y-m-d', strtotime("{$f2} +1 day"))) !== ['libre']; $i++) {
            $this->assertLessThan(10, $i);
            $f1 = $this->diaLibreHolgado(self::CONFORME, date('Y-m-d', strtotime("{$f1} +1 day")));
        }
        $reps = [];
        foreach ([[$f1, 'noche'], [$f2, 'dia']] as [$f, $turno]) {
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => $turno, 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->dia(2).'T12:00']);
            $reps[] = (int) $this->ultimo('app_vacantes')->id;
        }

        // Apuntado al primero, el segundo sigue disponible; y prefiere el segundo.
        $this->ok(self::CONFORME, '/turnos-extra/apuntarme', ['turnos' => [$reps[0]]]);
        $this->ok(self::CONFORME, '/turnos-extra/apuntarme', ['turnos' => [$reps[1]]]);
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => [$reps[0] => '2', $reps[1] => '1'], 'quiere' => 'todos']);
        // Se le avisa en los dos, en la tarjeta y en su lista, diciendo cuál es el otro.
        $avisos = fn () => html_entity_decode((string) $this->puedeVer(self::CONFORME, '/turnos-extra')->getContent());
        $html = $avisos();
        $this->assertSame(4, substr_count($html, 'Solo te puede tocar uno de los dos'));
        foreach ([[$f1, 'noche'], [$f2, 'dia']] as [$f, $turno]) {
            $this->assertSame(2, substr_count($html, 'No puedes hacer este turno y el del '.Fechas::conDia($f).', '.CuadranteMensual::labelTurno($turno).': serían 24 h seguidas. Pon delante el que prefieras.'));
        }
        $this->assertStringNotContainsString('Ya no te puede tocar', $html);
        foreach ($reps as $rep) {
            $this->terminarPlazo("local-{$rep}");
        }
        $mes = substr($f1, 0, 7);
        $estado = function () use ($mes): array {
            $this->app->forgetScopedInstances();

            return app(RepartoExtraService::class)->estado((int) $mes);
        };
        $sig = $estado()['siguiente'];
        $this->assertSame([self::CONFORME, $reps[1]], [(int) $sig['policia']->id, (int) $sig['g']['rep']], 'Le toca su preferido');

        // El menos preferido lleva un aviso, en el reparto y en su ficha; el preferido, no.
        $aviso = 'si le das este (su 2.ª opción), ya no podrá tener el '.Fechas::conDia($f2).' · '.CuadranteMensual::labelTurno('dia').' (su 1.ª opción), que prefiere.';
        $this->puedeVer(1, '/turnos-extra/reparto?anio='.(int) $mes)->assertSee('S'.substr($aviso, 1).' ¿Asignar igualmente el ')->assertSee('Su preferencia')->assertSee('No puede hacer los dos: se quedaría sin el ')->assertSee('id="te-asignar-siguiente"', false);
        $this->assertSame([self::CONFORME."|{$f1}|noche"], array_keys(app(RepartoExtraService::class)->pierdeSiSeLeDa($estado())));
        $this->puedeVer(1, "/turnos-extra/local-{$reps[0]}")->assertSee('S'.substr($aviso, 1).' ¿Asignar igualmente a Nº')->assertSee('Ojo si le das este turno');
        $this->puedeVer(1, "/turnos-extra/local-{$reps[1]}")->assertDontSee('Ojo si le das este');

        // Si no ha dicho cuál prefiere, no.
        $preferencias = fn () => DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::CONFORME)->whereIn('fecha', [$f1, $f2]);
        $antes = $preferencias()->get();
        $preferencias()->update(['orden' => null]);
        $this->assertSame([], app(RepartoExtraService::class)->pierdeSiSeLeDa($estado()));
        foreach ($antes as $x) {
            DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', $x->policia_id)->where('fecha', $x->fecha)->where('turno', $x->turno)->update(['orden' => $x->orden]);
        }
        $this->ok(1, '/turnos-extra/reparto', ['anio' => (int) $mes, 'vacante_id' => $reps[1], 'policia_id' => self::CONFORME]);

        // Y a él se lo dice en el que le queda, con el que tiene ya asignado.
        $html = $avisos();
        $this->assertStringNotContainsString('Solo te puede tocar uno', $html);
        $this->assertSame(1, substr_count($html, 'Ya no te puede tocar</strong> Serían 24 h seguidas con el '.CuadranteMensual::labelTurno('dia').' del '.Fechas::conDia($f2)));
        $this->assertStringContainsString('No hace falta que te quites.', $html);

        // El otro ya no se le puede dar: ni siguiendo el orden ni fuera de orden.
        $this->assertNull($estado()['siguiente']);
        $this->assertSame('salta', $estado()['agentes'][0]['opciones'][0]['estado']);
        $datos = ['anio' => (int) $mes, 'vacante_id' => $reps[0], 'policia_id' => self::CONFORME];
        $this->rechazado(1, '/turnos-extra/reparto', $datos);
        $this->rechazado(1, '/turnos-extra/reparto', $datos + ['motivo' => 'No hay nadie más para cubrir ese día']);
        $this->assertNull(DB::table('app_vacantes')->where('id', $reps[0])->value('policia_asignado_id'));
    }
}
