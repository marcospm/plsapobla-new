<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Support\Prioridad;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Turnos extra publicados con antelación: el responsable publica varios a la vez con el mismo plazo (un solo aviso),
 * los agentes se apuntan y los ordenan por preferencia, y cuando termina el plazo se reparten por vueltas
 * respetando la prioridad (horas, antigüedad, número, prácticas) y el orden de cada agente.
 */
class RepartoTurnosExtraTest extends E2ETestCase
{
    /** @var list<array{fecha: string, turno: string, rep: int}> */
    private static array $turnos = [];

    /** @var list<int> */
    private static array $agentes = [];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        DB::table('policias')->where('id', 3)->update(['telegram_chat_id' => '3003']);
        // Con 4 policías por turno como mínimo, a todos los turnos les falta alguien: hay turnos por cubrir.
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 4],
            'telegram' => ['enabled' => true, 'redirectAll' => false, 'botToken' => '123456:'.str_repeat('A', 35), 'chatGrupo' => '-100999']]);
    }

    private function te(): TurnoExtraService
    {
        return app(TurnoExtraService::class);
    }

    /** @return list<string> textos enviados por Telegram */
    private function textosTelegram(): array
    {
        return collect(Http::recorded())->map(fn ($r) => $r[0])->filter(fn (PeticionHttp $r) => str_ends_with($r->url(), '/sendMessage'))
            ->map(fn (PeticionHttp $r) => (string) ($r->data()['text'] ?? ''))->values()->all();
    }

    public function test_01_se_publican_varios_a_la_vez_con_el_mismo_plazo_y_un_solo_aviso(): void
    {
        $this->app->forgetScopedInstances();
        $porCubrir = collect($this->te()->turnosConPocosAgentes())->where('faltan', '>', 0)
            ->filter(fn ($t) => $t['fecha'] >= $this->dia(10))->take(4)->values();
        $this->assertGreaterThanOrEqual(2, $porCubrir->count(), 'Hacen falta al menos dos turnos con menos policías del mínimo');
        $marcados = $porCubrir->map(fn ($t) => "dot|{$t['fecha']}|{$t['turno']}")->all();

        // El administrador ve la selección por meses.
        $this->puedeVer(1, '/turnos-extra')->assertSee('Publicar los turnos marcados')->assertSee('Marcar todo ');

        // Sin plazo no se publica; un agente no puede publicar.
        $this->rechazado(1, '/turnos-extra/lote', ['turnos' => $marcados]);
        $this->rechazado(4, '/turnos-extra/lote', ['turnos' => $marcados, 'inscripcion_hasta' => $this->plazo()]);
        $this->assertSame(0, DB::table('app_vacantes')->count());

        $idsAntes = DB::table('app_notificaciones')->pluck('id')->all();
        $this->ok(1, '/turnos-extra/lote', ['turnos' => $marcados, 'inscripcion_hasta' => $this->plazo()]);
        foreach ($porCubrir as $t) {
            $g = $this->te()->grupoDe($t['fecha'], $t['turno']);
            $this->assertNotNull($g, "Se publica el {$t['fecha']} {$t['turno']}");
            self::$turnos[] = ['fecha' => $t['fecha'], 'turno' => $t['turno'], 'rep' => (int) $g['rep']];
        }
        $this->assertSame(1, DB::table('app_vacantes')->distinct()->count('inscripcion_hasta'), 'Todos llevan el mismo plazo');

        // Un único aviso por agente (no uno por turno), en la app y por Telegram.
        $nuevos = DB::table('app_notificaciones')->whereNotIn('id', $idsAntes)->get();
        $this->assertSame(1, $nuevos->where('user_id', 3)->count(), 'Al agente le llega un solo aviso');
        $this->assertStringContainsString('Se han publicado '.$porCubrir->count().' turnos extra', $nuevos->firstWhere('user_id', 3)->message);
        $this->assertFalse($nuevos->contains(fn ($n) => str_contains($n->message, 'Nuevo turno extra')), 'No sale el aviso de cada turno');
        $tg = collect($this->textosTelegram());
        $this->assertTrue($tg->contains(fn ($t) => str_contains($t, 'Se han publicado')), 'También por Telegram');
        $this->assertFalse($tg->contains(fn ($t) => str_contains($t, 'Nuevo turno extra')));
    }

    public function test_02_los_agentes_se_apuntan_a_varios_y_los_ordenan(): void
    {
        // Dos agentes que pueden hacer al menos dos de los turnos publicados.
        $puede = [];
        foreach ([3, 4, 5, 6, 7] as $pid) {
            $puede[$pid] = collect(self::$turnos)->filter(fn ($t) => $this->te()->validar($t['fecha'], $t['turno'], Policia::find($pid))['ok'])->values()->all();
        }
        $validos = collect($puede)->filter(fn ($ts) => count($ts) >= 2)->keys()->take(2)->all();
        $this->assertCount(2, $validos, 'Hacen falta dos agentes que puedan hacer dos turnos');
        self::$agentes = $validos;
        [$a, $b] = $validos;

        // Los turnos que no puede coger salen en gris, con el motivo.
        $noPuede = collect([3, 4, 5, 6, 7])->first(fn ($pid) => count($puede[$pid]) < count(self::$turnos));
        if ($noPuede) {
            $this->puedeVer($noPuede, '/turnos-extra')->assertSee('te-fila-no', false)->assertSee('No puedes:');
        }

        [$t1, $t2] = [$puede[$a][0], $puede[$a][1]];
        // Al apuntarse, la página va directa a «Mi orden de preferencia» con los nuevos resaltados.
        $r = $this->ok($a, '/turnos-extra/apuntarme', ['turnos' => [$t1['rep'], $t2['rep']]]);
        $this->assertStringEndsWith('#mi-orden', (string) $r->headers->get('Location'));
        $recien = [(int) $t1['rep'], (int) $t2['rep']];
        $html = $this->como($a)->withSession(['recienApuntados' => $recien])->get('/turnos-extra')->assertOk()->getContent();
        $this->assertStringContainsString('Te has apuntado a 2 turnos', $html);
        $this->assertSame(2, substr_count($html, 'te-orden-nuevo'));
        $this->assertStringContainsString('te-destacar', $html);
        $this->puedeVer($a, '/turnos-extra')->assertSee('Tu orden de preferencia')->assertSee('Sin ordenar')->assertSee('te-orden-item', false)->assertSee('Guardar orden');

        // A prefiere el segundo; el orden se guarda como 1, 2.
        $this->ok($a, '/turnos-extra/mi-orden', ['orden' => [$t1['rep'] => '5', $t2['rep'] => '2']]);
        $orden = DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', $a)->pluck('orden', 'fecha');
        $this->assertSame(1, (int) $orden[$t2['fecha']]);
        $this->assertSame(2, (int) $orden[$t1['fecha']]);
        $this->rechazado($a, '/turnos-extra/mi-orden', ['orden' => [$t1['rep'] => 'primero']]);

        // Se puede rehacer: cambia de idea y vuelve a guardar al revés; y también dejarlos sin ordenar.
        $this->ok($a, '/turnos-extra/mi-orden', ['orden' => [$t1['rep'] => '1', $t2['rep'] => '2']]);
        $orden = DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', $a)->pluck('orden', 'fecha');
        $this->assertSame([1, 2], [(int) $orden[$t1['fecha']], (int) $orden[$t2['fecha']]]);
        $this->ok($a, '/turnos-extra/mi-orden', ['orden' => [$t1['rep'] => '', $t2['rep'] => '']]);
        $this->assertSame(0, DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', $a)->whereNotNull('orden')->count());
        $this->ok($a, '/turnos-extra/mi-orden', ['orden' => [$t1['rep'] => '2', $t2['rep'] => '1']]);

        // B se apunta a sus dos turnos y deja el orden sin tocar (van por fecha).
        $this->ok($b, '/turnos-extra/apuntarme', ['turnos' => [$puede[$b][0]['rep'], $puede[$b][1]['rep']]]);
        $this->assertSame(0, DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', $b)->whereNotNull('orden')->count());
    }

    public function test_03_cuando_termina_el_plazo_se_reparte_por_vueltas_y_sin_saltarse_el_orden(): void
    {
        [$a, $b] = self::$agentes;
        $reparto = app(RepartoExtraService::class);
        $mes = substr(self::$turnos[0]['fecha'], 0, 7);
        $alguno = collect(self::$turnos)->first(fn ($t) => $this->te()->estaInscrito($this->te()->grupo($t['rep']), $a));

        // Con el plazo abierto no se reparte.
        $this->rechazado(1, '/turnos-extra/reparto', ['mes' => $mes, 'vacante_id' => $alguno['rep'], 'policia_id' => $a]);
        $this->rechazado(4, '/turnos-extra/reparto', ['mes' => $mes, 'vacante_id' => $alguno['rep'], 'policia_id' => $a]);
        foreach (self::$turnos as $t) {
            $this->terminarPlazo('local-'.$t['rep']);
        }
        $this->app->forgetScopedInstances();

        // Va primero quien tiene prioridad, con su turno preferido.
        $estado = $reparto->estado(substr($alguno['fecha'], 0, 7));
        $this->assertNotNull($estado['siguiente']);
        $agentesMes = collect($estado['agentes'])->filter(fn ($x) => $x['primera'] !== null)->pluck('policia');
        $esperado = $agentesMes->sort(fn ($x, $y) => Prioridad::comparar($x, $y, $estado['stats']))->first();
        $sig = $estado['siguiente'];
        $this->assertSame((int) $esperado->id, (int) $sig['policia']->id, 'Empieza el agente con más prioridad');
        $primeraOpcion = collect($estado['agentes'])->firstWhere('policia.id', $sig['policia']->id)['opciones'][0];
        $this->assertSame($primeraOpcion['g']['fecha'], $sig['g']['fecha'], 'Le toca su turno preferido');

        $html = $this->puedeVer(1, '/turnos-extra/reparto?mes='.substr($sig['g']['fecha'], 0, 7))->assertSee('Siguiente asignación')->assertSee('Nº '.$sig['policia']->numero_interno)->getContent();
        // La fecha que toca, en la fila del agente, es el botón que la asigna; es la única que se puede pulsar.
        $this->assertSame(1, substr_count($html, 'class="te-chip-form js-reparto-asignar"'), 'Solo se puede pulsar la fecha que toca');
        $boton = (string) str($html)->after('class="te-chip-form js-reparto-asignar"')->before('</form>');
        $this->assertStringContainsString('name="vacante_id" value="'.$sig['g']['rep'].'"', $boton);
        $this->assertStringContainsString('name="policia_id" value="'.$sig['policia']->id.'"', $boton);
        $this->assertStringContainsString('id="te-asignar-siguiente"', $boton);
        $this->assertSame(1, substr_count($html, 'Siguiente asignación'), 'El siguiente no se repite en otra tarjeta');
        $this->como(4)->get('/turnos-extra/reparto')->assertRedirect();

        // Saltarse el orden no vale: ni a otro agente, ni otro turno del mismo agente.
        $otro = (int) $sig['policia']->id === $a ? $b : $a;
        $deOtro = collect(self::$turnos)->first(fn ($t) => substr($t['fecha'], 0, 7) === substr($sig['g']['fecha'], 0, 7) && $this->te()->estaInscrito($this->te()->grupo($t['rep']), $otro));
        if ($deOtro) {
            $this->rechazado(1, '/turnos-extra/reparto', ['mes' => substr($sig['g']['fecha'], 0, 7), 'vacante_id' => $deOtro['rep'], 'policia_id' => $otro]);
        }

        // Se asigna la siguiente: entra en el cuadrante, se avisa al agente y suma las horas del turno.
        $horasAntes = $estado['stats'][(int) $sig['policia']->id]['total'] ?? 0;
        $this->ok(1, '/turnos-extra/reparto', ['mes' => substr($sig['g']['fecha'], 0, 7), 'vacante_id' => $sig['g']['rep'], 'policia_id' => $sig['policia']->id]);
        $this->assertContains('trabajo:'.$sig['g']['turno'], $this->tiposDia((int) $sig['policia']->id, $sig['g']['fecha']));
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', $sig['policia']->id)->where('message', 'like', 'Te han asignado un turno extra%')->exists());
        $this->assertStringContainsString('suma ', $this->ultimoAviso);
        $horasDespues = Prioridad::stats((int) substr($sig['g']['fecha'], 0, 4))[(int) $sig['policia']->id]['total'];
        $this->assertEquals($horasAntes + Prioridad::horasExtraLocal($sig['g']['turno']), $horasDespues, 'Las horas del turno se suman al agente');

        // 1.ª vuelta: el siguiente no puede ser quien ya tiene un turno este mes si el otro aún puede recibir el primero.
        $this->app->forgetScopedInstances();
        $estado2 = $reparto->estado(substr($sig['g']['fecha'], 0, 7));
        $this->assertEquals($horasDespues, collect($estado2['agentes'])->firstWhere('policia.id', $sig['policia']->id)['stats']['total'] ?? $horasDespues, 'La lista del reparto ya muestra las horas nuevas');
        $deEse = collect($estado2['agentes'])->firstWhere('policia.id', $sig['policia']->id);
        if ($deEse) {
            $this->assertFalse(collect($deEse['opciones'])->contains(fn ($o) => $o['g']['fecha'] === $sig['g']['fecha'] && $o['g']['turno'] === $sig['g']['turno']), 'El turno asignado sale de su lista');
        }
        $sinTurno = collect($estado2['agentes'])->first(fn ($x) => $x['primera'] !== null && count($x['asignados']) === 0);
        if ($sinTurno && $estado2['siguiente']) {
            $this->assertSame(0, $estado2['siguiente']['vuelta'] - 1, 'Sigue la primera vuelta');
            $this->assertNotSame((int) $sig['policia']->id, (int) $estado2['siguiente']['policia']->id);
        }
        // Un turno con todas sus plazas cubiertas ya no sale en las listas de nadie.
        $g = $this->te()->grupoDe($sig['g']['fecha'], $sig['g']['turno']);
        if ($g['estado'] === 'cubierto') {
            foreach ($estado2['agentes'] as $x) {
                $this->assertFalse(collect($x['opciones'])->contains(fn ($o) => $o['g']['fecha'] === $g['fecha'] && $o['g']['turno'] === $g['turno']));
            }
        }
    }

    public function test_03b_el_reparto_completo_enseña_antes_como_quedaria_y_luego_asigna_lo_mismo(): void
    {
        $reparto = app(RepartoExtraService::class);
        $mes = collect(self::$turnos)->map(fn ($t) => substr($t['fecha'], 0, 7))
            ->first(fn ($ym) => $reparto->estado($ym)['siguiente'] !== null);
        if ($mes === null) {
            $this->markTestSkipped('No queda nada por repartir tras el uno a uno.');
        }
        $asignadasAntes = DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->count();
        $avisosAntes = DB::table('app_notificaciones')->count();

        // La vista previa no asigna ni avisa, y la opción de ir uno a uno sigue ahí.
        $html = $this->puedeVer(1, "/turnos-extra/reparto?mes={$mes}&previa=1")->assertSee('Vista previa del reparto completo')
            ->assertSee('Asignar todo')->assertSee('Seguir uno a uno')->getContent();
        $this->assertSame(1, substr_count($html, 'class="te-chip-form js-reparto-asignar"'), 'Sigue el botón del uno a uno');
        $this->assertSame($asignadasAntes, DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->count(), 'La vista previa no asigna nada');
        $this->assertSame($avisosAntes, DB::table('app_notificaciones')->count(), 'La vista previa no avisa a nadie');
        $previa = $reparto->repartoCompleto(Policia::find(1), $mes, false);
        $this->assertNotEmpty($previa['pasos']);
        $this->assertSame($asignadasAntes, DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->count());

        // Un agente no puede repartir.
        $this->rechazado(4, '/turnos-extra/reparto/completo', ['mes' => $mes]);

        // Al confirmar se asigna exactamente lo de la vista previa, se avisa y queda en la auditoría.
        $this->ok(1, '/turnos-extra/reparto/completo', ['mes' => $mes]);
        foreach ($previa['pasos'] as $x) {
            $this->assertContains('trabajo:'.$x['turno'], $this->tiposDia($x['policiaId'], $x['fecha']), "Nº {$x['numero']} tiene su turno del {$x['fecha']}");
        }
        $this->assertSame($asignadasAntes + count($previa['pasos']), DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->count());
        $this->assertGreaterThan($avisosAntes, DB::table('app_notificaciones')->count(), 'Se avisa a los agentes');
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'reparto_completo')->exists());
        $this->app->forgetScopedInstances();
        $this->assertNull($reparto->estado($mes)['siguiente'], 'No queda nada por repartir');
    }

    public function test_04_la_prioridad_desempata_por_numero_antes_que_por_practicas(): void
    {
        $stats = [];
        $a = (object) ['id' => 1, 'fecha_antiguedad' => '2010-01-01', 'numero_interno' => '5', 'en_practicas' => true];
        $b = (object) ['id' => 2, 'fecha_antiguedad' => '2010-01-01', 'numero_interno' => '7', 'en_practicas' => false];
        $this->assertSame(-1, Prioridad::comparar($a, $b, $stats), 'Misma fecha: número más bajo primero, aunque esté en prácticas');
        $c = (object) ['id' => 3, 'fecha_antiguedad' => '2009-06-01', 'numero_interno' => '9', 'en_practicas' => false];
        $this->assertSame(1, Prioridad::comparar($a, $c, $stats), 'La fecha de antigüedad va antes que el número');
        $this->assertSame(-1, Prioridad::comparar($c, $a, [1 => ['total' => 12]]), 'Las horas van antes que todo');
    }

    public function test_05_un_turno_suelto_exige_plazo_y_volver_a_publicarlo_pide_uno_nuevo(): void
    {
        $f = $this->diaLibreHolgado(3, $this->dia(60));
        $datos = ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'noche', 'plazas' => 1, 'motivo' => 'Refuerzo'];
        $this->rechazado(1, '/turnos-extra', $datos);
        $this->ok(1, '/turnos-extra', $datos + ['inscripcion_hasta' => $this->plazo(), 'urgente' => 1]);
        $v = $this->ultimo('app_vacantes');
        $this->assertSame(0, (int) $v->urgente, 'En Sa Pobla ya no hay «urgente»: basta un plazo corto');
        $this->terminarPlazo("local-{$v->id}");
        $this->rechazado(1, "/turnos-extra/local-{$v->id}/reanunciar");
        $this->ok(1, "/turnos-extra/local-{$v->id}/reanunciar", ['inscripcion_hasta' => $this->plazo()]);
        $this->assertTrue(TurnoExtraService::plazoAbierto(DB::table('app_vacantes')->where('id', $v->id)->value('inscripcion_hasta')));
    }
}
