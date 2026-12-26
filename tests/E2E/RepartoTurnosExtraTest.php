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
 * los agentes se apuntan y los ordenan por preferencia, y cuando termina el plazo se reparten de uno en uno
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
        // Todos del mismo mes (el primero que tenga varios): el orden de preferencia y el reparto van por mes, y así la
        // prueba no depende del día en que se pase (a final de mes, los primeros caerían en dos meses).
        $porCubrir = collect($this->te()->turnosConPocosAgentes())->where('faltan', '>', 0)
            ->filter(fn ($t) => $t['fecha'] >= $this->dia(10))->groupBy(fn ($t) => substr($t['fecha'], 0, 7))
            ->first(fn ($delMes) => $delMes->count() >= 4, collect())->take(4)->values();
        $this->assertGreaterThanOrEqual(2, $porCubrir->count(), 'Hacen falta al menos dos turnos con menos policías del mínimo');
        $marcados = $porCubrir->map(fn ($t) => "dot|{$t['fecha']}|{$t['turno']}")->all();

        // El administrador ve la selección por meses.
        $this->puedeVer(1, '/turnos-extra')->assertSee('Publicar turnos')->assertSee('Seleccionar todos los de ');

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

    public function test_01b_el_agente_ve_en_su_inicio_los_turnos_extra_abiertos_para_el(): void
    {
        $this->app->forgetScopedInstances();
        $reparto = app(RepartoExtraService::class);
        $agente = Policia::whereIn('id', [2, 3, 4, 5, 6, 7, 8])->where('username', '!=', 'admin')->get()
            ->first(fn (Policia $p) => collect($reparto->misTurnos($p)['abiertos'])->contains(fn ($a) => ! $a['apuntado'] && $a['puede']));
        $this->assertNotNull($agente, 'Algún agente puede apuntarse a un turno publicado');
        $n = collect($reparto->misTurnos($agente)['abiertos'])->filter(fn ($a) => ! $a['apuntado'] && $a['puede'])->count();

        $this->puedeVer((int) $agente->id, '/inicio')->assertSee('Disponible para ti')
            ->assertSee('<span class="alerta-gestion-num">'.$n.'</span>', false)
            ->assertSee($n === 1 ? 'Turno extra abierto para apuntarte' : 'Turnos extra abiertos para apuntarte')
            ->assertSee('Apúntate hasta el')->assertSee('#te-abiertos', false);
        // La cuenta «admin» no es un agente.
        $this->puedeVer(1, '/inicio')->assertDontSee('Disponible para ti');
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
            $this->puedeVer($noPuede, '/turnos-extra')->assertSee('te-fila-no', false)->assertSee('No puedes:')->assertSee('Turnos que no puedes hacer (');
        }

        [$t1, $t2] = [$puede[$a][0], $puede[$a][1]];
        // Cada turno tiene su botón «Apuntarme». Apuntado a uno, vuelve a ese turno, que sale como «Estás apuntado».
        $this->puedeVer($a, '/turnos-extra')->assertSee('id="te-turno-'.$t1['rep'].'"', false)->assertSee('>Apuntarme</button>', false);
        $r = $this->ok($a, '/turnos-extra/apuntarme', ['turnos' => [$t1['rep']]]);
        $this->assertStringEndsWith('#te-turno-'.$t1['rep'], (string) $r->headers->get('Location'));
        $this->puedeVer($a, '/turnos-extra')->assertSee('✓ Estás apuntado');
        // «Quitarme» desde su pantalla le deja en ella.
        $r = $this->ok($a, '/turnos-extra/local-'.$t1['rep'].'/desapuntarse', ['volver' => 'mis']);
        $this->assertStringEndsWith('/turnos-extra#te-abiertos', (string) $r->headers->get('Location'));
        $this->assertFalse($this->te()->estaInscrito($this->te()->grupo($t1['rep']), $a));

        // A varios a la vez: la página va directa a «Mi orden de preferencia» con los nuevos resaltados.
        $r = $this->ok($a, '/turnos-extra/apuntarme', ['turnos' => [$t1['rep'], $t2['rep']]]);
        $this->assertStringEndsWith('#mi-orden', (string) $r->headers->get('Location'));
        $recien = [(int) $t1['rep'], (int) $t2['rep']];
        $html = $this->como($a)->withSession(['recienApuntados' => $recien])->get('/turnos-extra')->assertOk()->getContent();
        $this->assertStringContainsString('Te has apuntado a 2 turnos', $html);
        $this->assertSame(2, substr_count($html, 'te-orden-nuevo'));
        $this->puedeVer($a, '/turnos-extra')->assertSee('Tu orden de preferencia')->assertSee('Sin ordenar')->assertSee('te-orden-item', false)
            ->assertSee('▲ Subir')->assertSee('▼ Bajar')->assertSee('Sí, guardar este orden')->assertSee('Tienes 2 turnos sin ordenar');

        // «Subir» guarda al momento y resalta el turno movido.
        $this->ok($a, '/turnos-extra/mi-orden', ['orden' => [$t1['rep'] => '2', $t2['rep'] => '1'], 'movido' => $t2['rep'], 'quiere' => 'todos']);
        $this->como($a)->withSession(['movido' => (int) $t2['rep']])->get('/turnos-extra')->assertOk()->assertSee('te-orden-movido', false);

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

    public function test_03_cuando_termina_el_plazo_se_reparte_por_prioridad_y_sin_saltarse_el_orden(): void
    {
        [$a, $b] = self::$agentes;
        $reparto = app(RepartoExtraService::class);
        $mes = substr(self::$turnos[0]['fecha'], 0, 7);
        $alguno = collect(self::$turnos)->first(fn ($t) => $this->te()->estaInscrito($this->te()->grupo($t['rep']), $a));

        // Con el plazo abierto no se reparte.
        $this->rechazado(1, '/turnos-extra/reparto', ['anio' => (int) $mes, 'vacante_id' => $alguno['rep'], 'policia_id' => $a]);
        $this->rechazado(4, '/turnos-extra/reparto', ['anio' => (int) $mes, 'vacante_id' => $alguno['rep'], 'policia_id' => $a]);
        foreach (self::$turnos as $t) {
            $this->terminarPlazo('local-'.$t['rep']);
        }
        $this->app->forgetScopedInstances();

        // Va primero quien tiene prioridad, con su turno preferido.
        $estado = $reparto->estado((int) substr($alguno['fecha'], 0, 7));
        $this->assertNotNull($estado['siguiente']);
        $agentesMes = collect($estado['agentes'])->filter(fn ($x) => $x['primera'] !== null)->pluck('policia');
        $esperado = $agentesMes->sort(fn ($x, $y) => Prioridad::comparar($x, $y, $estado['stats']))->first();
        $sig = $estado['siguiente'];
        $this->assertSame((int) $esperado->id, (int) $sig['policia']->id, 'Empieza el agente con más prioridad');
        $primeraOpcion = collect($estado['agentes'])->firstWhere('policia.id', $sig['policia']->id)['opciones'][0];
        $this->assertSame($primeraOpcion['g']['fecha'], $sig['g']['fecha'], 'Le toca su turno preferido');

        $html = $this->puedeVer(1, '/turnos-extra/reparto?anio='.(int) substr($sig['g']['fecha'], 0, 7))->assertSee('Siguiente asignación')->assertSee('Nº '.$sig['policia']->numero_interno)->getContent();
        // Solo se pueden pulsar los turnos posibles del agente al que le toca; el resaltado es su preferido.
        $this->assertTrue(collect($sig['turnos'])->contains(fn ($t) => $t['rep'] === $sig['g']['rep']), 'Su preferido está entre los que se le pueden dar');
        $this->assertSame(count($sig['turnos']), substr_count($html, 'class="te-chip-form js-reparto-asignar"'), 'Solo se pueden pulsar los turnos de quien le toca');
        $this->assertSame(1, substr_count($html, 'id="te-asignar-siguiente"'), 'Solo se resalta su preferido');
        $resaltado = (string) str($html)->before('id="te-asignar-siguiente"')->afterLast('class="te-chip-form js-reparto-asignar"');
        $this->assertStringContainsString('name="vacante_id" value="'.$sig['g']['rep'].'"', $resaltado);
        $this->assertStringContainsString('name="policia_id" value="'.$sig['policia']->id.'"', $resaltado);
        $this->assertSame(1, substr_count($html, 'Siguiente asignación'), 'El siguiente no se repite en otra tarjeta');
        $this->assertStringNotContainsString('Todo de una vez', $html);
        $this->assertStringNotContainsString('Ver cómo quedaría', $html);
        $this->como(4)->get('/turnos-extra/reparto')->assertRedirect();

        // Saltarse el orden no vale: a otro agente no se le puede asignar.
        $otro = (int) $sig['policia']->id === $a ? $b : $a;
        $deOtro = collect(self::$turnos)->first(fn ($t) => substr($t['fecha'], 0, 7) === substr($sig['g']['fecha'], 0, 7) && $this->te()->estaInscrito($this->te()->grupo($t['rep']), $otro));
        if ($deOtro) {
            $this->rechazado(1, '/turnos-extra/reparto', ['anio' => (int) substr($sig['g']['fecha'], 0, 7), 'vacante_id' => $deOtro['rep'], 'policia_id' => $otro]);
        }

        // Se asigna la siguiente: entra en el cuadrante, se avisa al agente y suma las horas del turno.
        $horasAntes = $estado['stats'][(int) $sig['policia']->id]['total'] ?? 0;
        $this->ok(1, '/turnos-extra/reparto', ['anio' => (int) substr($sig['g']['fecha'], 0, 7), 'vacante_id' => $sig['g']['rep'], 'policia_id' => $sig['policia']->id]);
        $this->assertContains('trabajo:'.$sig['g']['turno'], $this->tiposDia((int) $sig['policia']->id, $sig['g']['fecha']));
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', $sig['policia']->id)->where('message', 'like', 'Te han asignado un turno extra%')->exists());
        $this->assertStringContainsString('suma ', $this->ultimoAviso);
        $horasDespues = Prioridad::stats((int) substr($sig['g']['fecha'], 0, 4))[(int) $sig['policia']->id]['total'];
        $this->assertEquals($horasAntes + Prioridad::horasExtraLocal($sig['g']['turno']), $horasDespues, 'Las horas del turno se suman al agente');

        // Se vuelve a ordenar con las horas nuevas.
        $this->app->forgetScopedInstances();
        $estado2 = $reparto->estado((int) substr($sig['g']['fecha'], 0, 7));
        $this->assertEquals($horasDespues, collect($estado2['agentes'])->firstWhere('policia.id', $sig['policia']->id)['stats']['total'] ?? $horasDespues, 'La lista del reparto ya muestra las horas nuevas');
        $deEse = collect($estado2['agentes'])->firstWhere('policia.id', $sig['policia']->id);
        if ($deEse) {
            $this->assertFalse(collect($deEse['opciones'])->contains(fn ($o) => $o['g']['fecha'] === $sig['g']['fecha'] && $o['g']['turno'] === $sig['g']['turno']), 'El turno asignado sale de su lista');
        }
        if ($estado2['siguiente']) {
            $primero = collect($estado2['agentes'])->filter(fn ($x) => $x['primera'] !== null)->pluck('policia')->sort(fn ($x, $y) => Prioridad::comparar($x, $y, $estado2['stats']))->first();
            $this->assertSame((int) $primero->id, (int) $estado2['siguiente']['policia']->id);
        }
        // Un turno con todas sus plazas cubiertas ya no sale en las listas de nadie.
        $g = $this->te()->grupoDe($sig['g']['fecha'], $sig['g']['turno']);
        if ($g['estado'] === 'cubierto') {
            foreach ($estado2['agentes'] as $x) {
                $this->assertFalse(collect($x['opciones'])->contains(fn ($o) => $o['g']['fecha'] === $g['fecha'] && $o['g']['turno'] === $g['turno']));
            }
        }
    }

    public function test_03b_a_quien_le_toca_se_le_puede_dar_cualquiera_de_sus_turnos_posibles_y_no_hay_reparto_de_una_vez(): void
    {
        $reparto = app(RepartoExtraService::class);
        $this->assertContains($this->como(1)->post('/turnos-extra/reparto/completo', ['mes' => '2000-01'])->status(), [404, 405], 'Ya no existe el reparto de una vez');

        // Se deshacen las asignaciones del uno a uno anterior: cada agente vuelve a tener todos sus turnos.
        foreach (self::$turnos as $t) {
            foreach (DB::table('app_vacantes')->where('fecha', $t['fecha'])->where('turno', $t['turno'])->whereNotNull('policia_asignado_id')->pluck('id') as $plaza) {
                $this->ok(1, "/turnos-extra/local-{$plaza}/desasignar", ['vacante_id' => $plaza, '_fecha' => $t['fecha'], '_turno' => $t['turno']]);
            }
        }
        $this->app->forgetScopedInstances();

        $mes = collect(self::$turnos)->map(fn ($t) => substr($t['fecha'], 0, 7))->unique()
            ->first(fn ($ym) => count($reparto->estado((int) $ym)['siguiente']['turnos'] ?? []) > 1);
        if ($mes === null) {
            $this->markTestSkipped('Nadie tiene ahora más de un turno posible.');
        }
        $sig = $reparto->estado((int) $mes)['siguiente'];
        $otroTurno = collect($sig['turnos'])->first(fn ($t) => $t['rep'] !== $sig['g']['rep']);

        // Un turno que no es su preferido también se le puede asignar.
        $this->ok(1, '/turnos-extra/reparto', ['anio' => (int) $mes, 'vacante_id' => $otroTurno['rep'], 'policia_id' => $sig['policia']->id]);
        $this->assertContains('trabajo:'.$otroTurno['turno'], $this->tiposDia((int) $sig['policia']->id, $otroTurno['fecha']));
        $this->assertNotContains('trabajo:'.$sig['g']['turno'], $this->tiposDia((int) $sig['policia']->id, $sig['g']['fecha']), 'Su preferido no se le asigna');

        // Un turno al que no está apuntado no se le puede dar aunque le toque.
        $this->app->forgetScopedInstances();
        $sig2 = $reparto->estado((int) $mes)['siguiente'];
        if ($sig2) {
            $ajeno = collect(self::$turnos)->first(fn ($t) => substr($t['fecha'], 0, 7) === $mes && ! collect($sig2['turnos'])->contains(fn ($x) => $x['rep'] === $t['rep']));
            if ($ajeno) {
                $this->rechazado(1, '/turnos-extra/reparto', ['anio' => (int) $mes, 'vacante_id' => $ajeno['rep'], 'policia_id' => $sig2['policia']->id]);
            }
        }
    }

    public function test_03c_con_motivo_se_puede_asignar_a_otro_apuntado_aunque_no_le_toque_y_queda_registrado(): void
    {
        $reparto = app(RepartoExtraService::class);
        foreach (self::$turnos as $t) {
            foreach (DB::table('app_vacantes')->where('fecha', $t['fecha'])->where('turno', $t['turno'])->whereNotNull('policia_asignado_id')->pluck('id') as $plaza) {
                $this->ok(1, "/turnos-extra/local-{$plaza}/desasignar", ['vacante_id' => $plaza, '_fecha' => $t['fecha'], '_turno' => $t['turno']]);
            }
        }
        $this->app->forgetScopedInstances();

        // Un mes con alguien a quien no le toca y que tiene algún turno que puede hacer.
        $caso = null;
        foreach (collect(self::$turnos)->map(fn ($t) => substr($t['fecha'], 0, 7))->unique() as $ym) {
            $estado = $reparto->estado((int) $ym);
            $sig = $estado['siguiente'];
            foreach ($estado['agentes'] as $a) {
                $o = collect($a['opciones'])->first(fn ($o) => $o['estado'] !== 'salta');
                if ($sig && $o && (int) $a['policia']->id !== (int) $sig['policia']->id) {
                    $caso = ['mes' => $ym, 'p' => $a['policia'], 'g' => $o['g'], 'tocaba' => $sig['policia']];
                    break 2;
                }
            }
        }
        $this->assertNotNull($caso, 'Hace falta un apuntado al que no le toque');
        $datos = ['anio' => (int) $caso['mes'], 'vacante_id' => $caso['g']['rep'], 'policia_id' => $caso['p']->id];

        // La fila de ese agente ofrece «Asignar fuera de orden».
        $this->puedeVer(1, '/turnos-extra/reparto?anio='.(int) $caso['mes'])->assertSee('Asignar fuera de orden');

        // Sin motivo, o con uno demasiado corto, no se puede; un agente tampoco puede.
        $this->assertStringContainsString('fuera de orden', $this->rechazado(1, '/turnos-extra/reparto', $datos));
        $this->rechazado(1, '/turnos-extra/reparto', $datos + ['motivo' => 'corto']);
        $this->rechazado(4, '/turnos-extra/reparto', $datos + ['motivo' => 'Cubre a un compañero de baja']);
        $this->assertNull(DB::table('app_vacantes')->where('fecha', $caso['g']['fecha'])->where('turno', $caso['g']['turno'])->where('policia_asignado_id', $caso['p']->id)->value('id'));

        // Con motivo se asigna, se avisa al agente y queda registrado en la plaza y en la auditoría.
        $motivo = 'Es el único con la especialidad de atestados ese día';
        $this->ok(1, '/turnos-extra/reparto', $datos + ['motivo' => $motivo]);
        $this->assertContains('trabajo:'.$caso['g']['turno'], $this->tiposDia((int) $caso['p']->id, $caso['g']['fecha']));
        $plaza = DB::table('app_vacantes')->where('fecha', $caso['g']['fecha'])->where('turno', $caso['g']['turno'])->where('policia_asignado_id', $caso['p']->id)->first();
        $fo = TurnoExtraService::fueraDeOrden($plaza);
        $this->assertSame($motivo, $fo['motivo']);
        $this->assertSame((int) $caso['tocaba']->id, $fo['tocabaId']);
        $audit = DB::table('app_auditoria')->where('accion', 'turno_extra_fuera_orden')->where('objetivo_id', $caso['p']->id)->orderByDesc('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString($motivo, $audit->detalle);
        $this->assertStringContainsString('le tocaba a Nº '.$caso['tocaba']->numero_interno, $audit->detalle);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', $caso['p']->id)->where('message', 'like', 'Te han asignado un turno extra%')->exists());

        // En la ficha del turno sale marcado, con el motivo y a quién le tocaba.
        $this->puedeVer(1, "/turnos-extra/local-{$plaza->id}")->assertSee('Fuera de orden')->assertSee($motivo)->assertSee('Le tocaba a Nº '.$caso['tocaba']->numero_interno);
        $this->puedeVer(1, '/turnos-extra?gestion=1')->assertSee('Fuera de orden');

        // Al desasignar se quita la marca de la plaza, pero la auditoría se conserva.
        $this->ok(1, "/turnos-extra/local-{$plaza->id}/desasignar", ['vacante_id' => $plaza->id, '_fecha' => $caso['g']['fecha'], '_turno' => $caso['g']['turno']]);
        $plazaDespues = DB::table('app_vacantes')->where('id', $plaza->id)->first();
        if ($plazaDespues) {
            $this->assertFalse(collect(TurnoExtraService::inscripciones($plazaDespues))->contains(fn ($i) => ($i['via'] ?? null) === 'fuera_orden'));
        }
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'turno_extra_fuera_orden')->where('objetivo_id', $caso['p']->id)->exists());
    }

    /** Quien reparte se asigna un turno a sí mismo y pulsa «Deshacer»: todo queda como antes (no es una renuncia). */
    public function test_03d_deshacer_un_turno_que_se_ha_asignado_uno_mismo_lo_deja_apuntado(): void
    {
        $reparto = app(RepartoExtraService::class);
        $mes = collect(self::$turnos)->map(fn ($t) => substr($t['fecha'], 0, 7))->unique()->first(fn ($ym) => $reparto->estado((int) $ym)['siguiente'] !== null);
        $this->assertNotNull($mes);
        $sig = $reparto->estado((int) $mes)['siguiente'];
        $pid = (int) $sig['policia']->id;
        $limite = $sig['g']['limite'];
        $this->guardarReglas(['turnosExtra' => ['asignadoresIds' => [$pid]]]);
        $this->app->forgetScopedInstances();
        $grupo = fn () => $this->te()->grupoDe($sig['g']['fecha'], $sig['g']['turno']);
        $asignar = function () use ($pid, $mes, $sig, $grupo): array {
            $r = $this->como($pid)->post('/turnos-extra/reparto', ['anio' => (int) $mes, 'vacante_id' => $grupo()['rep'], 'policia_id' => $pid]);
            $r->assertSessionHasNoErrors();
            $this->assertContains('trabajo:'.$sig['g']['turno'], $this->tiposDia($pid, $sig['g']['fecha']));

            return $r->baseResponse->getSession()->get('deshacer');
        };

        $deshacer = $asignar();
        $this->como($pid)->post($deshacer['url'], $deshacer['campos'])->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();
        $this->assertTrue($this->te()->estaInscrito($grupo(), $pid), 'Sigue apuntado');
        $this->assertSame($limite, $grupo()['limite'], 'El plazo sigue terminado');
        $this->assertSame($pid, (int) $reparto->estado((int) $mes)['siguiente']['policia']->id, 'Le vuelve a tocar a él');

        // Quitárselo desde la ficha sí es renunciar.
        $campos = $asignar()['campos'];
        unset($campos['deshacer'], $campos['volver_mes']);
        $this->como($pid)->post("/turnos-extra/local-{$campos['vacante_id']}/desasignar", $campos)->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();
        $this->assertFalse($this->te()->estaInscrito($grupo(), $pid));
        $this->guardarReglas(['turnosExtra' => ['asignadoresIds' => []]]);
        $this->app->forgetScopedInstances();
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
