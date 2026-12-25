<?php

namespace Tests\E2E;

use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * El agente dice con cuántos turnos extra de un mes se conforma: al llegar a ese número deja de tocarle en el reparto, y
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

        return app(RepartoExtraService::class)->estado(self::$mes);
    }

    /** @return array<string, mixed>|null */
    private function agente(int $pid): ?array
    {
        return collect($this->estado()['agentes'])->first(fn ($a) => (int) $a['policia']->id === $pid);
    }

    private function maximo(int $pid): ?int
    {
        $n = DB::table(RepartoExtraService::MAXIMOS)->where('policia_id', $pid)->where('mes', self::$mes)->value('maximo');

        return $n === null ? null : (int) $n;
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
            ->assertSee('no hace falta ordenar nada')->assertSee('<span class="te-orden-num js-num" aria-hidden="true">1</span>', false);
        $this->assertSame(0, $this->numeroPestana());
        // Y a quien reparte le sale como su primero.
        $plazo = DB::table('app_vacantes')->where('id', $this->rep(0))->value('inscripcion_hasta');
        $this->terminarPlazo('local-'.$this->rep(0));
        $this->puedeVer(1, '/turnos-extra/reparto?mes='.self::$mes)->assertSee('1.º')->assertDontSee('No los ha ordenado')->assertDontSee('Sin ordenar');
        DB::table('app_vacantes')->where('id', $this->rep(0))->update(['inscripcion_hasta' => $plazo]);
        $this->puedeVer(self::CONFORME, '/inicio')->assertDontSee('sin ordenar por preferencia');

        $this->ok(self::CONFORME, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(1), $this->rep(2)]]);
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('Hay 1 turno extra al que te puedes apuntar.')
            ->assertSee('Tienes 3 turnos sin ordenar.')->assertSee('Ordenar mis turnos');
        $this->puedeVer(self::CONFORME, '/inicio')->assertSee('urnos extra apuntados sin ordenar por preferencia');
        $this->assertSame(4, $this->numeroPestana(), 'Tres sin ordenar y la pregunta sin contestar');

        // «Sí, guardar este orden» los numera tal como salen, y el aviso se va.
        $vacios = [$this->rep(0) => '', $this->rep(1) => '', $this->rep(2) => ''];
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => $vacios, 'tal_cual' => 1]);
        $this->assertSame([1, 2, 3], DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::CONFORME)->orderBy('fecha')->pluck('orden')->map(fn ($o) => (int) $o)->all());
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertDontSee('Ordenar mis turnos')->assertDontSee('Sí, guardar este orden');
        $this->puedeVer(self::CONFORME, '/inicio')->assertDontSee('sin ordenar por preferencia')->assertSee('en el que falta decir con cuántos turnos extra te conformas');
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('Te falta decir con cuántos turnos te conformas')->assertSee('Contestar ↓');

        // Se apunta a otro: solo falta ordenar ese.
        $this->ok(self::CONFORME, '/turnos-extra/apuntarme', ['turnos' => [$this->rep(3)]]);
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('Tienes 1 turno sin ordenar.');
    }

    public function test_02_el_agente_dice_con_cuantos_se_conforma_y_lo_puede_cambiar(): void
    {
        $quiere = fn ($n) => ['quiere' => [self::$mes => $n]];
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('¿Con cuántos turnos de '.RepartoExtraService::nombreMes(self::$mes).' te conformas?')->assertSee('Todos los que me toquen')
            ->assertSee('Elige una respuesta')->assertSee('Te falta contestar.');
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', $quiere(''));
        $this->assertNull($this->maximo(self::CONFORME), 'Sin contestar no se guarda nada');
        foreach (['0', '-1', 'dos', '100'] as $malo) {
            $this->rechazado(self::CONFORME, '/turnos-extra/mi-orden', $quiere($malo));
        }
        $this->assertNull($this->maximo(self::CONFORME));

        // Lo dice junto a la pregunta, sin un aviso flotante que la tape.
        $html = (string) $this->como(self::CONFORME)->followingRedirects()->post('/turnos-extra/mi-orden', $quiere('2'))->assertOk()->getContent();
        $this->assertStringContainsString('✓ '.ucfirst(RepartoExtraService::nombreMes(self::$mes)).': te conformas con 2 turnos', $html);
        $this->assertStringNotContainsString('alert-success', $html);
        $this->assertSame(2, $this->maximo(self::CONFORME));
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('<option value="2" selected>2 turnos</option>', false);

        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', $quiere('todos'));
        $this->assertSame(0, $this->maximo(self::CONFORME), 'Todos los que le toquen, elegido por él');
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('<option value="todos" selected>', false)->assertDontSee('Te falta contestar.')->assertDontSee('Elige una respuesta');
        $this->puedeVer(self::CONFORME, '/inicio')->assertDontSee('falta decir con cuántos');
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', $quiere('1'));

        // Ordenar sin decir nada de esto no lo cambia, y un mes que no es de su lista no se guarda.
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => [$this->rep(3) => '4'], 'quiere' => ['2000-01' => '3']]);
        $this->assertSame(1, $this->maximo(self::CONFORME));
        $this->assertSame(1, DB::table(RepartoExtraService::MAXIMOS)->count());
    }

    public function test_03_al_tener_los_que_queria_deja_de_tocarle_y_quien_reparte_lo_ve(): void
    {
        $this->ok(self::TODOS, '/turnos-extra/apuntarme', ['turnos' => array_map($this->rep(...), [0, 1, 2, 3])]);
        foreach ([0, 1, 2, 3] as $i) {
            $this->terminarPlazo('local-'.$this->rep($i));
        }
        $url = '/turnos-extra/reparto?mes='.self::$mes;
        $this->puedeVer(1, $url)->assertSee('sin turnos de 1 que quiere')->assertSee('No ha dicho cuántos quiere')->assertDontSee('Ya tienen los turnos que querían (');

        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => array_combine(array_map($this->rep(...), [0, 1, 2, 3]), ['1', '2', '3', '4'])]);
        // Con uno se conforma: darle cualquiera que no sea su primero le quita los que prefiere. A quien los quiere todos, no.
        $avisos = app(RepartoExtraService::class)->pierdeSiSeLeDa($this->estado());
        $this->assertCount(3, $avisos);
        $this->assertArrayNotHasKey(self::CONFORME.'|'.self::$fechas[0].'|dia', $avisos);
        $this->assertStringContainsString(Fechas::conDia(self::$fechas[0]), $avisos[self::CONFORME.'|'.self::$fechas[1].'|dia']['texto']);
        $this->assertStringContainsString(' ni 1 más, que prefiere.', $avisos[self::CONFORME.'|'.self::$fechas[3].'|dia']['texto']);
        // Al que todavía no le toca, el aviso le sale en «Asignar fuera de orden» (la guía de gestión cita estos textos).
        $this->ok(self::TODOS, '/turnos-extra/mi-orden', ['orden' => array_combine(array_map($this->rep(...), [0, 1, 2, 3]), ['1', '2', '3', '4']), 'quiere' => [self::$mes => '1']]);
        $this->puedeVer(1, $url)->assertSee('Ojo: si le das este (su 2.ª opción), ya no podrá tener')->assertSee('ojo: perdería el '.Fechas::corta(self::$fechas[0]).' (su 1.ª opción), que prefiere');
        $this->ok(self::TODOS, '/turnos-extra/mi-orden', ['quiere' => [self::$mes => 'todos']]);

        // Un turno a cada uno; a partir de ahí, solo le toca a quien no ha puesto límite.
        $dados = [];
        while ($sig = $this->estado()['siguiente']) {
            $dados[] = (int) $sig['policia']->id;
            $this->assertLessThanOrEqual(4, count($dados));
            $this->ok(1, '/turnos-extra/reparto', ['mes' => self::$mes, 'vacante_id' => $sig['g']['rep'], 'policia_id' => $sig['policia']->id]);
            if (count($dados) === 2) {
                break;
            }
        }
        $this->assertEqualsCanonicalizing([self::CONFORME, self::TODOS], $dados);
        $this->assertTrue($this->agente(self::CONFORME)['completo']);
        $this->assertSame(self::TODOS, (int) $this->estado()['siguiente']['policia']->id, 'Solo le toca al otro');
        $this->puedeVer(1, $url)->assertSee('Ya tienen los turnos que querían (1)')->assertSee('1 asignado de 1 que quiere')->assertSee('ya tiene los turnos que quería este mes');
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('Ya tienes los que querías (1)');

        // Si quiere uno más, le vuelve a contar; y si se vuelve a conformar, sale otra vez.
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['quiere' => [self::$mes => '2']]);
        $this->assertFalse($this->agente(self::CONFORME)['completo']);
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['quiere' => [self::$mes => '1']]);
        $this->assertTrue($this->agente(self::CONFORME)['completo'], 'Al cambiar el número siguen contando los que le han tocado');

        // Un turno que ya tenía antes de elegir el número no resta, pero se sigue viendo.
        $suyo = DB::table('app_vacantes')->where('policia_asignado_id', self::CONFORME);
        $asignado = $suyo->value('asignado_en');
        $suyo->update(['asignado_en' => now()->subDay()]);
        $this->assertFalse($this->agente(self::CONFORME)['completo']);
        $this->puedeVer(1, $url)->assertSee('sin turnos de 1 que quiere (y 1 de antes)')->assertDontSee('Ya tienen los turnos que querían (');
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('No cuenta el turno que ya tenías asignado')->assertDontSee('Ya tienes los que querías');
        $suyo->update(['asignado_en' => $asignado]);
    }

    public function test_04_solo_se_le_puede_dar_otro_fuera_de_orden_y_al_deshacer_vuelve_a_la_lista(): void
    {
        $opcion = collect($this->agente(self::CONFORME)['opciones'])->firstWhere('estado', 'posible');
        $this->assertNotNull($opcion);
        $datos = ['mes' => self::$mes, 'vacante_id' => $opcion['g']['rep'], 'policia_id' => self::CONFORME];
        $this->assertStringContainsString('ya tiene los turnos que quería', $this->rechazado(1, '/turnos-extra/reparto', $datos));

        // El otro se conforma también: los que quedan no se asignan solos y salen aparte.
        DB::table('app_vacantes')->where('policia_asignado_id', self::TODOS)->update(['asignado_en' => now()->subMinutes(30)]);
        $this->ok(self::TODOS, '/turnos-extra/mi-orden', ['quiere' => [self::$mes => '1']]);
        $this->assertSame(self::TODOS, (int) $this->estado()['siguiente']['policia']->id, 'El que ya tenía al elegir el número no cuenta');
        DB::table(RepartoExtraService::MAXIMOS)->where('policia_id', self::TODOS)->update(['actualizado_en' => now()->subHour()]);
        $this->assertNull($this->estado()['siguiente']);
        $this->puedeVer(1, '/turnos-extra/reparto?mes='.self::$mes)->assertSee('Reparto terminado')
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
        $completo = function () use ($mes): bool {
            $this->app->forgetScopedInstances();
            $svc = app(RepartoExtraService::class);

            return $svc->preferenciasEn($svc->abiertas($mes)->first(fn ($g) => app(TurnoExtraService::class)->estaInscrito($g, self::CONFORME)))[self::CONFORME]['completo'];
        };
        $asignar = fn (int $rep, int $minutos) => DB::table('app_vacantes')->where('id', $rep)->update(['policia_asignado_id' => self::CONFORME, 'asignado_en' => now()->subMinutes($minutos)]);
        $this->ok(self::CONFORME, '/turnos-extra/apuntarme', ['turnos' => [$reps[0], $reps[1]]]);
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['quiere' => [$mes => '2']]);
        DB::table(RepartoExtraService::MAXIMOS)->where('mes', $mes)->update(['actualizado_en' => now()->subHour()]);

        // Le ha tocado uno de los dos que quiere y le queda otro en la lista: apuntarse a más es la misma ronda.
        $asignar($reps[0], 30);
        $this->ok(self::CONFORME, '/turnos-extra/apuntarme', ['turnos' => [$reps[2]]]);
        $asignar($reps[1], 20);
        $this->assertTrue($completo());
        $this->puedeVer(self::CONFORME, '/turnos-extra')->assertSee('Si te apuntas a otro turno, tendrás que volver a decir cuántos quieres.');

        // Ya tiene los dos: al apuntarse a otro tiene que volver a contestar, pero su orden se queda.
        $apuntarse = fn () => (string) $this->como(self::CONFORME)->followingRedirects()->post('/turnos-extra/apuntarme', ['turnos' => [$reps[3]]])->assertOk()->getContent();
        $ordenados = fn () => DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::CONFORME)->where('fecha', 'like', "{$mes}%")->whereNotNull('orden')->count();
        $numero = fn () => DB::table(RepartoExtraService::MAXIMOS)->where('policia_id', self::CONFORME)->where('mes', $mes)->value('maximo');
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => [$reps[2] => '1']]);
        $html = $apuntarse();
        $this->assertStringContainsString('Ordenar mis turnos ↓</a>', $html);
        $this->assertStringContainsString('Vuelve a decir con cuántos turnos de '.RepartoExtraService::nombreMes($mes).' te conformas', $html);
        $this->assertFalse($completo());
        $this->assertSame([1, null], [$ordenados(), $numero()]);

        // Le queda uno por repartir: se queda el número, con el recordatorio, aunque el otro se haya publicado después.
        $this->ok(self::CONFORME, "/turnos-extra/local-{$reps[3]}/desapuntarse");
        DB::table(RepartoExtraService::MAXIMOS)->insert(['policia_id' => self::CONFORME, 'mes' => $mes, 'maximo' => 2, 'actualizado_en' => now()]);
        DB::table('app_vacantes')->where('id', $reps[3])->update(['creado_en' => now()->addSeconds(5)]);
        $html = $apuntarse();
        $this->assertSame([1, 2], [$ordenados(), (int) $numero()]);
        $this->assertStringContainsString('Tienes puesto que te conformas con 2 turnos en '.RepartoExtraService::nombreMes($mes).'. Ya tienes 2 asignados ese mes y, con ese número, te pueden tocar hasta 2 más. Quizá te interesa cambiarlo.', $html);

        // Todos los suyos ya se han repartido y no le ha tocado ninguno más: el número se borra. Lo apunta el responsable.
        $this->ok(self::CONFORME, "/turnos-extra/local-{$reps[3]}/desapuntarse");
        DB::table('app_vacantes')->where('id', $reps[2])->update(['policia_asignado_id' => 5, 'asignado_en' => now()]);
        $this->ok(1, "/turnos-extra/local-{$reps[3]}/apuntar", ['policia_id' => self::CONFORME]);
        $this->assertSame([1, null], [$ordenados(), $numero()]);
        $this->assertStringContainsString('te ha apuntado al turno extra', (string) DB::table('app_notificaciones')->where('user_id', self::CONFORME)->where('message', 'like', '%te ha apuntado%')->value('message'));
    }

    /** Tarde de un día y Día del siguiente: se puede apuntar a los dos y preferir uno, pero nunca le dan los dos. */
    public function test_05_se_puede_apuntar_a_dos_turnos_incompatibles_entre_si_pero_solo_le_dan_uno(): void
    {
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
        $this->ok(self::CONFORME, '/turnos-extra/mi-orden', ['orden' => [$reps[0] => '2', $reps[1] => '1']]);
        foreach ($reps as $rep) {
            $this->terminarPlazo("local-{$rep}");
        }
        $mes = substr($f1, 0, 7);
        $estado = function () use ($mes): array {
            $this->app->forgetScopedInstances();

            return app(RepartoExtraService::class)->estado($mes);
        };
        $sig = $estado()['siguiente'];
        $this->assertSame([self::CONFORME, $reps[1]], [(int) $sig['policia']->id, (int) $sig['g']['rep']], 'Le toca su preferido');

        // El menos preferido lleva un aviso, en el reparto y en su ficha; el preferido, no.
        $aviso = 'si le das este (su 2.ª opción), ya no podrá tener el '.Fechas::conDia($f2).' · '.CuadranteMensual::labelTurno('dia').' (su 1.ª opción), que prefiere.';
        $this->puedeVer(1, "/turnos-extra/reparto?mes={$mes}")->assertSee('Ojo: '.$aviso)->assertSee('¿Asignar igualmente el ')->assertSee('id="te-asignar-siguiente"', false);
        $this->assertSame([self::CONFORME."|{$f1}|noche"], array_keys(app(RepartoExtraService::class)->pierdeSiSeLeDa($estado())));
        $this->puedeVer(1, "/turnos-extra/local-{$reps[0]}")->assertSee('Ojo: '.$aviso)->assertSee('¿Asignar igualmente a Nº');
        $this->puedeVer(1, "/turnos-extra/local-{$reps[1]}")->assertDontSee('Ojo: si le das este');

        // También si el preferido sigue en plazo; no, si no ha dicho cuál prefiere.
        $plazo = DB::table('app_vacantes')->where('id', $reps[1])->value('inscripcion_hasta');
        DB::table('app_vacantes')->where('id', $reps[1])->update(['inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() + 86400)]);
        $this->puedeVer(1, "/turnos-extra/reparto?mes={$mes}")->assertSee('(su 1.ª opción, todavía en plazo), que prefiere.');
        DB::table('app_vacantes')->where('id', $reps[1])->update(['inscripcion_hasta' => $plazo]);
        $preferencias = fn () => DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::CONFORME)->whereIn('fecha', [$f1, $f2]);
        $antes = $preferencias()->get();
        $preferencias()->update(['orden' => null]);
        $this->assertSame([], app(RepartoExtraService::class)->pierdeSiSeLeDa($estado()));
        foreach ($antes as $x) {
            DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', $x->policia_id)->where('fecha', $x->fecha)->where('turno', $x->turno)->update(['orden' => $x->orden]);
        }
        $this->ok(1, '/turnos-extra/reparto', ['mes' => $mes, 'vacante_id' => $reps[1], 'policia_id' => self::CONFORME]);

        // El otro ya no se le puede dar: ni siguiendo el orden ni fuera de orden.
        $this->assertNull($estado()['siguiente']);
        $this->assertSame('salta', $estado()['agentes'][0]['opciones'][0]['estado']);
        $datos = ['mes' => $mes, 'vacante_id' => $reps[0], 'policia_id' => self::CONFORME];
        $this->rechazado(1, '/turnos-extra/reparto', $datos);
        $this->rechazado(1, '/turnos-extra/reparto', $datos + ['motivo' => 'No hay nadie más para cubrir ese día']);
        $this->assertNull(DB::table('app_vacantes')->where('id', $reps[0])->value('policia_asignado_id'));
    }
}
