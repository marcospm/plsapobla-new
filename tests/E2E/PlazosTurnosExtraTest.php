<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\PeriodosExtraService;
use App\Services\PropuestaRepartoService;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Services\TurnoMunicipalService;
use App\Support\Prioridad;
use Illuminate\Support\Facades\DB;

/**
 * Cada plazo de turnos extra va por su cuenta: su lista de preferencia, su «con cuántos te conformas», su cierre y su reparto.
 * Aquí, tres plazos abiertos a la vez (uno con un turno de otro municipio) de principio a fin.
 */
class PlazosTurnosExtraTest extends E2ETestCase
{
    /** Va delante: mismas horas, más antigüedad. */
    private const A = 3;

    private const B = 4;

    /** @var list<string> dos turnos por plazo: 0 y 1, 2 y 3, 4 y 5 */
    private static array $f = [];

    /** @var list<int> */
    private static array $reps = [];

    private static int $mun = 0;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(150), 'fase' => 0]);
        DB::table('policias')->where('id', self::A)->update(['fecha_antiguedad' => '2005-01-01']);
        DB::table('policias')->where('id', self::B)->update(['fecha_antiguedad' => '2015-01-01']);
        $desde = $this->dia(30);
        // Del mismo año, para que sea un solo reparto por plazo.
        if (substr($this->dia(100), 0, 4) !== substr($desde, 0, 4)) {
            $desde = substr($this->dia(100), 0, 4).'-01-10';
        }
        foreach ([5, 5, 10, 10, 15, 15] as $plazo) {
            self::$f[] = $f = $this->diaLibreHolgado(self::A, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
            self::$reps[] = $this->publicar($f, $this->dia($plazo).'T14:00');
        }
    }

    private function publicar(string $fecha, string $plazo, int $plazas = 1): int
    {
        $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $fecha, 'turno' => 'dia', 'plazas' => $plazas, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $plazo]);

        return (int) $this->ultimo('app_vacantes')->id;
    }

    private function p(int $i): int
    {
        return $this->periodoDe(self::$reps[$i]);
    }

    private function reparto(): RepartoExtraService
    {
        $this->app->forgetScopedInstances();

        return app(RepartoExtraService::class);
    }

    /** @return array<int, array{orden: array<int, ?int>, quiere: string}> por periodo: el orden de cada turno y «—» (sin contestar), «todos» o el número */
    private function listas(int $pid): array
    {
        $svc = $this->reparto();
        $u = Policia::find($pid);

        return collect($svc->porPeriodo($u, $svc->miLista($u)))->mapWithKeys(fn ($p) => [$p['periodo'] => [
            'orden' => $p['lista']->mapWithKeys(fn ($x) => [(int) $x['g']['rep'] => $x['orden']])->all(),
            'quiere' => ! $p['cuantos']['contestado'] ? '—' : (string) ($p['cuantos']['quiere'] ?? 'todos'),
        ]])->all();
    }

    private function avisosDe(int $pid, string $texto): int
    {
        return DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', "%{$texto}%")->count();
    }

    /** @return array<int, ?int> turno => agente que propone */
    private function propuesta(int $periodo): array
    {
        $this->app->forgetScopedInstances();

        return collect(app(PropuestaRepartoService::class)->calcular((int) self::$f[0], [], $periodo)['plazas'])->mapWithKeys(fn ($x) => [(int) $x['g']['rep'] => $x['agente']])->all();
    }

    public function test_01_los_que_acaban_el_mismo_dia_son_un_plazo_y_los_demas_otro(): void
    {
        $this->assertSame([$this->p(0), $this->p(2), $this->p(4)], [$this->p(1), $this->p(3), $this->p(5)]);
        $this->assertCount(3, array_unique([$this->p(0), $this->p(2), $this->p(4)]));

        // Uno de otro municipio que acaba ese día, a otra hora, entra en el mismo plazo y con su hora.
        $f = date('Y-m-d', strtotime(self::$f[1].' +2 days'));
        $this->ok(1, '/turnos-extra', ['modalidad' => 'rango', 'municipio' => 'Muro', 'fecha' => $f, 'fecha_fin' => $f, 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira', 'inscripcion_hasta' => $this->dia(5).'T20:00']);
        $mun = $this->ultimo('turnos_municipales');
        self::$mun = (int) $mun->id;
        $this->assertSame($this->p(0), (int) $mun->periodo_id);
        $this->assertSame(DB::table('app_vacantes')->where('id', self::$reps[0])->value('inscripcion_hasta'), $mun->inscripcion_hasta);
    }

    public function test_02_cada_plazo_tiene_su_lista_y_su_numero(): void
    {
        // Los turnos para apuntarse, un recuadro por plazo, del que antes acaba al último y cada uno solo con los suyos.
        $html = (string) $this->puedeVer(self::A, '/turnos-extra')->getContent();
        $recuadros = array_slice(explode('<section class="card mb-4 te-plazo-abierto" id="te-plazo-', $html), 1);
        $this->assertSame([$this->p(0), $this->p(2), $this->p(4)], array_map('intval', $recuadros));
        foreach ([[self::$reps[0], self::$reps[1], -self::$mun], [self::$reps[2], self::$reps[3]], [self::$reps[4], self::$reps[5]]] as $i => $suyos) {
            preg_match_all('~id="te-turno-(-?\d+)"~', $recuadros[$i], $m);
            $this->assertEqualsCanonicalizing($suyos, array_map('intval', $m[1]));
        }
        // Con varios plazos, en Inicio la fecha es la del primero que acaba, no la de todos.
        $this->puedeVer(self::A, '/inicio')->assertSee('El primer plazo acaba el ')->assertSee('Es voluntario.');
        foreach ([self::A, self::B] as $pid) {
            $this->ok($pid, '/turnos-extra/apuntarme', ['turnos' => [...self::$reps, -self::$mun]]);
        }
        $html = (string) $this->puedeVer(self::A, '/turnos-extra')->assertSee('Cada plazo tiene su propia lista y su propio número')->getContent();
        $this->assertSame(3, substr_count($html, 'class="js-orden-form"'));
        $this->assertSame(3, substr_count($html, '¿Con cuántos te conformas?'));
        $this->assertStringContainsString('En este plazo estás apuntado a 3 turnos.', $html);
        $this->assertStringContainsString('Te falta ordenar 3 turnos y decir con cuántos te conformas.', $html);
        $this->assertSame(2, substr_count($html, 'Te falta ordenar 2 turnos y decir con cuántos te conformas.'));
        // Y en Inicio, un botón por plazo, cada uno al suyo.
        $this->puedeVer(self::A, '/inicio')->assertSeeInOrder(['#te-periodo-'.$this->p(0), '#te-periodo-'.$this->p(2), '#te-periodo-'.$this->p(4)]);

        // Debajo de los turnos de cada plazo va su orden, antes del plazo siguiente.
        preg_match_all('~id="te-(plazo|periodo)-(\d+)"~', $html, $m);
        $this->assertSame(collect([0, 2, 4])->flatMap(fn ($i) => ['plazo-'.$this->p($i), 'periodo-'.$this->p($i)])->all(), array_map(fn ($que, $id) => "{$que}-{$id}", $m[1], $m[2]));

        // Y su título dice el mismo día y la misma hora que el de los turnos.
        $titulo = PeriodosExtraService::paraApuntarse(DB::table('app_vacantes')->where('id', self::$reps[2])->value('inscripcion_hasta'));
        $this->assertStringContainsString('Tu orden de preferencia de los '.lcfirst($titulo), $html);
        $this->assertStringContainsString('</span> '.$titulo, $html);

        // Sin decir de qué plazo es el número no se guarda nada.
        $this->assertStringContainsString('varios plazos', $this->rechazado(self::A, '/turnos-extra/mi-orden', ['quiere' => '1']));

        // Ordena y contesta solo el segundo: los otros dos siguen igual.
        $this->ok(self::A, '/turnos-extra/mi-orden', ['periodo' => $this->p(2), 'orden' => [self::$reps[2] => '2', self::$reps[3] => '1'], 'quiere' => '1']);
        $l = $this->listas(self::A);
        $this->assertSame([$this->p(0), $this->p(2), $this->p(4)], array_keys($l), 'Del que antes acaba al último');
        $this->assertSame(['orden' => [self::$reps[3] => 1, self::$reps[2] => 2], 'quiere' => '1'], $l[$this->p(2)]);
        $this->assertSame(['—', [null, null]], [$l[$this->p(4)]['quiere'], array_values($l[$this->p(4)]['orden'])]);

        // En cada uno, su 1.º.
        $this->ok(self::A, '/turnos-extra/mi-orden', ['periodo' => $this->p(0), 'orden' => [self::$reps[0] => '3', self::$reps[1] => '1', -self::$mun => '2'], 'quiere' => '2']);
        $this->ok(self::A, '/turnos-extra/mi-orden', ['periodo' => $this->p(4), 'orden' => [self::$reps[4] => '1', self::$reps[5] => '2'], 'quiere' => 'todos']);
        $l = $this->listas(self::A);
        $this->assertSame([[self::$reps[1] => 1, -self::$mun => 2, self::$reps[0] => 3], [self::$reps[3] => 1, self::$reps[2] => 2], [self::$reps[4] => 1, self::$reps[5] => 2]], array_column($l, 'orden'));
        $this->assertSame(['2', '1', 'todos'], array_column($l, 'quiere'));
        $this->puedeVer(self::A, '/turnos-extra')->assertSee('Todo hecho')->assertDontSee('Te falta contestar.');

        // El otro deja uno sin contestar: se le dice de cuál, en Inicio y a quien gestiona.
        $this->ok(self::B, '/turnos-extra/mi-orden', ['periodo' => $this->p(0), 'orden' => [self::$reps[0] => '2', self::$reps[1] => '1', -self::$mun => '3'], 'quiere' => 'todos']);
        $this->ok(self::B, '/turnos-extra/mi-orden', ['periodo' => $this->p(2), 'orden' => [self::$reps[2] => '1', self::$reps[3] => '2'], 'quiere' => 'todos']);
        $this->puedeVer(self::B, '/inicio')->assertSee(PeriodosExtraService::paraApuntarse(DB::table('app_vacantes')->where('id', self::$reps[4])->value('inscripcion_hasta')))->assertDontSee('#te-quiere-'.$this->p(2));
        $this->assertSame([$this->p(4) => [self::B]], $this->reparto()->faltanPorContestar($this->reparto()->abiertas()));
        $this->puedeVer(1, '/turnos-extra')->assertSee('<li>Se cierra el '.PeriodosExtraService::dia($this->dia(15).'T14:00').': <strong>Nº ', false)
            ->assertDontSee('<li>Se cierra el '.PeriodosExtraService::dia($this->dia(10).'T14:00').':', false);
    }

    public function test_03_un_turno_nuevo_va_al_final_de_su_plazo_y_solo_se_repregunta_ese_numero(): void
    {
        $f = $this->diaLibreHolgado(self::A, date('Y-m-d', strtotime(self::$f[5].' +4 days')));
        self::$f[] = $f;
        self::$reps[] = $this->publicar($f, $this->dia(10).'T09:00');
        $this->assertSame($this->p(2), $this->p(6));
        $html = (string) $this->como(self::A)->followingRedirects()->post('/turnos-extra/apuntarme', ['turnos' => [self::$reps[6]]])->assertOk()->getContent();
        $this->assertStringContainsString('Vuelve a decir con cuántos turnos te conformas del plazo que acaba el '.PeriodosExtraService::dia($this->dia(10).'T14:00'), $html);
        $l = $this->listas(self::A);
        $this->assertSame([self::$reps[3] => 1, self::$reps[2] => 2, self::$reps[6] => null], $l[$this->p(2)]['orden']);
        $this->assertSame(['2', '—', 'todos'], array_column($l, 'quiere'));
        $this->ok(self::A, '/turnos-extra/mi-orden', ['periodo' => $this->p(2), 'orden' => [self::$reps[3] => '1', self::$reps[2] => '2', self::$reps[6] => ''], 'tal_cual' => 1, 'quiere' => '1']);
        $this->assertSame([self::$reps[3] => 1, self::$reps[2] => 2, self::$reps[6] => 3], $this->listas(self::A)[$this->p(2)]['orden']);

        // Al otro le falta contestar además otro plazo, al que no se acaba de apuntar: de ese no se le dice «vuelve a decir».
        $html = (string) $this->como(self::B)->followingRedirects()->post('/turnos-extra/apuntarme', ['turnos' => [self::$reps[6]]])->assertOk()->getContent();
        $vuelve = 'Vuelve a decir con cuántos turnos te conformas del plazo que acaba el ';
        $this->assertStringContainsString($vuelve.PeriodosExtraService::dia($this->dia(10).'T14:00'), $html);
        $this->assertStringNotContainsString($vuelve.PeriodosExtraService::dia($this->dia(15).'T14:00'), $html);
        // Y al quitarse vuelve a los turnos de ese plazo.
        $r = $this->ok(self::B, '/turnos-extra/local-'.self::$reps[6].'/desapuntarse', ['volver' => 'mis', 'periodo' => $this->p(2)]);
        $this->assertStringEndsWith('#te-plazo-'.$this->p(2), (string) $r->headers->get('Location'));
        $this->ok(self::B, '/turnos-extra/mi-orden', ['periodo' => $this->p(2), 'quiere' => 'todos']);
    }

    public function test_04_cambiar_un_turno_de_plazo_lo_deja_sin_ordenar_en_el_otro(): void
    {
        // El 6 pasa del segundo plazo al tercero.
        $segundo = $this->p(2);
        $html = (string) $this->como(1)->followingRedirects()->post('/turnos-extra/lote/plazo', ['plazo_turnos' => ['tur|'.self::$f[6].'|dia'], 'nuevo_plazo' => $this->dia(15).'T10:00'])->assertOk()->getContent();
        $this->assertSame($this->p(4), $this->p(6));
        // Un solo plazo a la vista: aquel al que ha ido el turno.
        preg_match_all('~data-te-mes="(\d+)"[^>]*aria-pressed="true"~', $html, $m);
        $this->assertSame([$this->p(4)], array_map('intval', $m[1]));
        $l = $this->listas(self::A);
        $this->assertSame([self::$reps[3] => 1, self::$reps[2] => 2], $l[$segundo]['orden']);
        $this->assertSame([self::$reps[4] => 1, self::$reps[5] => 2, self::$reps[6] => null], $l[$this->p(4)]['orden']);
        $this->assertSame(['2', '1', '—'], array_column($l, 'quiere'), 'Solo se repregunta el del plazo al que entra');
        $this->assertSame(1, $this->avisosDe(self::A, 'pasa al plazo que acaba el '));
        $this->assertSame(0, $this->avisosDe(self::B, 'pasa al plazo que acaba el '), 'No estaba apuntado');

        // Mover el plazo entero a un día libre lo conserva todo; a una fecha pasada no se puede.
        $this->ok(self::A, '/turnos-extra/mi-orden', ['periodo' => $this->p(4), 'orden' => [self::$reps[4] => '2', self::$reps[5] => '3', self::$reps[6] => '1'], 'quiere' => '2']);
        $antes = $this->listas(self::A);
        $valores = array_map(fn (int $i) => 'tur|'.self::$f[$i].'|dia', [4, 5, 6]);
        $this->rechazado(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => $valores, 'nuevo_plazo' => $this->dia(-1).'T10:00']);
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => $valores, 'nuevo_plazo' => $this->dia(16).'T10:00']);
        $this->assertSame($antes, $this->listas(self::A));
        $this->assertSame(1, $this->avisosDe(self::A, 'Tu orden y tu número siguen igual'));
        $this->assertSame($this->dia(16), TurnoExtraService::diaDelPlazo(DB::table('app_vacantes')->where('id', self::$reps[4])->value('inscripcion_hasta')));

        // Cambiar el plazo desde la ficha del turno hace lo mismo.
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => ['tur|'.self::$f[6].'|dia'], 'nuevo_plazo' => $this->dia(20).'T10:00']);
        $this->assertNotContains($this->p(6), [$this->p(0), $this->p(2), $this->p(4)], 'A un día libre, plazo nuevo');
        $this->assertSame([self::$reps[4] => 1, self::$reps[5] => 2], $this->listas(self::A)[$this->p(4)]['orden'], 'Sin huecos');
    }

    public function test_05_cerrar_un_plazo_lo_cierra_entero_avisa_y_guarda_como_estaba(): void
    {
        $this->rechazado(self::A, '/turnos-extra/lote/plazo', ['cerrar' => $this->p(0)]);
        // Desde la ficha de un turno también se cierra el plazo entero, y se dice.
        $this->puedeVer(1, '/turnos-extra/local-'.self::$reps[0])->assertSee('Cerrar plazo (3 turnos)')->assertSee('Se cierra entero, con sus 3 turnos.');
        $periodo = $this->p(0);
        $this->ok(1, '/turnos-extra/local-'.self::$reps[0].'/cerrarplazo');
        $limites = DB::table('app_vacantes')->whereIn('id', self::$reps)->orderBy('id')->pluck('inscripcion_hasta')->map(TurnoExtraService::plazoAbierto(...))->all();
        $this->assertSame([false, false, true, true, true, true, true], $limites);
        $this->assertFalse(TurnoExtraService::plazoAbierto(DB::table('turnos_municipales')->where('id', self::$mun)->value('inscripcion_hasta')));
        $this->assertSame([$periodo, $periodo], [$this->p(0), $this->p(1)]);
        foreach ([self::A, self::B] as $pid) {
            $this->assertSame(1, $this->avisosDe($pid, 'Se ha cerrado antes de tiempo el plazo de tus turnos extra que acababa el '.PeriodosExtraService::dia($this->dia(5).'T14:00')));
        }

        // Ya no se cambia ni el orden ni el número, ni se apunta nadie; los otros plazos, sí.
        $antes = $this->listas(self::A);
        $this->rechazado(self::A, '/turnos-extra/mi-orden', ['periodo' => $periodo, 'orden' => [self::$reps[0] => '1', self::$reps[1] => '2', -self::$mun => '3']]);
        $this->rechazado(self::A, '/turnos-extra/mi-orden', ['periodo' => $periodo, 'quiere' => '1']);
        $this->assertSame($antes, $this->listas(self::A));
        $this->rechazado(2, '/turnos-extra/apuntarme', ['turnos' => [self::$reps[0]]]);
        $this->puedeVer(self::A, '/turnos-extra')->assertSee('Plazo del '.PeriodosExtraService::dia($this->dia(5).'T14:00').', cerrado antes')->assertSee('ya no puedes cambiar el orden ni el número')->assertSee('Dijiste que te conformas con 2 turnos.');
        $this->ok(self::A, '/turnos-extra/mi-orden', ['periodo' => $this->p(2), 'orden' => [self::$reps[2] => '1', self::$reps[3] => '2'], 'quiere' => '1']);

        // Historial: quién lo cerró y cómo tenía la lista cada uno. Solo para quien gestiona.
        $num = fn (int $pid) => DB::table('policias')->where('id', $pid)->value('numero_interno');
        $this->puedeVer(1, '/turnos-extra/plazos')->assertSee('Cerrado antes de tiempo')->assertSee('Se conformaba con 2 turnos')->assertSee('Nº '.$num(self::A))->assertSee('Quería todos los que le tocaran');
        $this->noPuedeVer(self::A, '/turnos-extra/plazos');
        $copia = json_decode((string) DB::table(PeriodosExtraService::TABLA)->where('id', $periodo)->value('copia'), true);
        $this->assertSame([1, 2, 3], array_column(collect($copia['agentes'])->firstWhere('num', $num(self::A))['lista'], 'orden'));
        $this->assertSame(1, DB::table('app_auditoria')->where('accion', 'extra_plazo_cerrar')->count());
    }

    public function test_06_un_plazo_cerrado_no_admite_mas_turnos_aunque_acaben_ese_mismo_dia(): void
    {
        $f = $this->diaLibreHolgado(self::A, date('Y-m-d', strtotime(self::$f[6].' +4 days')));
        $rep = $this->publicar($f, $this->dia(5).'T14:00');
        $nuevo = $this->periodoDe($rep);
        $this->assertNotContains($nuevo, [$this->p(0), $this->p(2), $this->p(4), $this->p(6)]);
        // Y uno que acabe hoy mismo, tampoco va con el que se ha cerrado hoy.
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => ["tur|{$f}|dia"], 'nuevo_plazo' => now('Europe/Madrid')->addMinutes(3)->format('Y-m-d\TH:i')]);
        $this->assertNotSame($this->p(0), $this->periodoDe($rep));
        $this->assertCount(3, $this->reparto()->estado((int) self::$f[0], periodo: $this->p(0))['repartibles']);
        DB::table('app_vacantes')->where('id', $rep)->delete();
    }

    public function test_07_se_reparte_solo_ese_plazo_con_su_orden_y_su_numero(): void
    {
        $anio = (int) self::$f[0];
        $uno = $this->p(0);
        $this->assertSame([[$uno, 3]], array_map(fn ($r) => [$r['periodo'], $r['turnos']], $this->reparto()->repartos()));
        // A: el 1 (su 1.º). B, con menos horas: el 0. A: el de Muro, su 2.º, y con ese ya tiene los dos que quería.
        $esperado = [self::$reps[0] => self::B, self::$reps[1] => self::A, -self::$mun => self::A];
        $this->assertEquals($esperado, $this->propuesta($uno));
        // En la lista, uno a uno, sale lo mismo.
        $dados = [];
        while ($sig = $this->reparto()->estado($anio, periodo: $uno)['siguiente']) {
            $dados[(int) $sig['g']['rep']] = (int) $sig['policia']->id;
            $this->ok(1, '/turnos-extra/reparto', ['anio' => $anio, 'periodo' => $uno, 'vacante_id' => $sig['g']['rep'], 'policia_id' => $sig['policia']->id]);
            $this->assertLessThanOrEqual(3, count($dados));
        }
        $this->assertEquals($esperado, $dados);
        $this->assertSame($uno, (int) DB::table(TurnoMunicipalService::I)->where('turno_municipal_id', self::$mun)->where('policia_id', self::A)->value('periodo_id'));
        // De los otros plazos no se ha asignado nada, y no se puede asignar mientras siguen abiertos.
        $this->assertSame(0, DB::table('app_vacantes')->whereIn('id', array_slice(self::$reps, 2))->whereNotNull('policia_asignado_id')->count());
        $this->rechazado(1, '/turnos-extra/reparto', ['anio' => $anio, 'periodo' => $this->p(2), 'vacante_id' => self::$reps[2], 'policia_id' => self::B]);
        $this->puedeVer(1, '/turnos-extra/reparto')->assertSee('Ahora no hay ningún turno listo para repartir.');
    }

    public function test_08_con_dos_plazos_terminados_hay_dos_repartos_y_no_se_mezclan(): void
    {
        $anio = (int) self::$f[0];
        [$dos, $tres] = [$this->p(2), $this->p(4)];
        $this->ok(self::B, '/turnos-extra/mi-orden', ['periodo' => $tres, 'orden' => [self::$reps[4] => '1', self::$reps[5] => '2'], 'quiere' => '1']);
        foreach ([4, 5, 2, 3] as $i) { // acaban solos; el tercero, antes que el segundo
            $this->terminarPlazo('local-'.self::$reps[$i]);
        }
        foreach ([[$tres, -5], [$dos, -4]] as [$p, $horas]) {
            $limite = now()->addHours($horas)->format('Y-m-d H:i:s');
            DB::table('app_vacantes')->where('periodo_id', $p)->update(['inscripcion_hasta' => $limite]);
            DB::table(PeriodosExtraService::TABLA)->where('id', $p)->update(['limite' => $limite]);
        }
        $this->assertSame([$tres, $dos], array_column($this->reparto()->repartos(), 'periodo'), 'Primero el que antes acabó');
        $this->puedeVer(1, '/turnos-extra/reparto')->assertSee('Hay 2 repartos pendientes.')->assertSee('id="te-repartos"', false);

        // Los dos tenían dicho un número en el primer plazo y ya lo han cumplido: aquí no cuenta. Las horas, sí: B (12) va delante de A (16).
        $estado = $this->reparto()->estado($anio, periodo: $dos);
        $this->assertSame([self::B, self::A], array_map(fn ($a) => (int) $a['policia']->id, $estado['agentes']));
        $this->assertSame([false, false], array_column($estado['agentes'], 'completo'));
        $this->assertSame([0, 0], array_column($estado['agentes'], 'tiene'));
        $this->assertEqualsCanonicalizing([self::$reps[2], self::$reps[3]], $estado['repartibles']->pluck('rep')->map(fn ($r) => (int) $r)->all());

        // Los dos prefieren el 2: B se lo lleva por horas y A, su 2.º.
        $this->assertEquals([self::$reps[2] => self::B, self::$reps[3] => self::A], $this->propuesta($dos));
        $this->assertEquals([self::$reps[4] => self::B, self::$reps[5] => self::A], $this->propuesta($tres));

        // En cuanto se asigna uno, sus horas suman también en el reparto del otro plazo; al deshacerlo, se quitan.
        $horas = fn (int $periodo) => collect($this->reparto()->estado($anio, periodo: $periodo)['agentes'])->mapWithKeys(fn ($a) => [(int) $a['policia']->id => $a['stats']['total']])->all();
        $antes = $horas($tres);
        $datos = ['anio' => $anio, 'periodo' => $dos, 'vacante_id' => self::$reps[2], 'policia_id' => self::B];
        $this->ok(1, '/turnos-extra/reparto', $datos);
        $this->assertEquals([self::A => $antes[self::A], self::B => $antes[self::B] + 12], $horas($tres));
        $this->assertSame([self::A, self::B], array_map(fn ($a) => (int) $a['policia']->id, $this->reparto()->estado($anio, periodo: $tres)['agentes']), 'Y cambia a quién le toca antes');
        $this->puedeVer(1, "/turnos-extra/reparto?anio={$anio}&periodo={$tres}")->assertSee(Prioridad::formatoHoras($antes[self::B] + 12).' h · sin turnos');
        $this->ok(1, '/turnos-extra/local-'.self::$reps[2].'/desasignar', ['deshacer' => 1, 'vacante_id' => self::$reps[2], '_fecha' => self::$f[2], '_turno' => 'dia']);
        $this->assertEquals($antes, $horas($tres));

        // Confirmar una propuesta solo asigna los de su plazo.        $this->app->forgetScopedInstances();
        $p = app(PropuestaRepartoService::class)->calcular($anio, [], $dos);
        $agentes = array_map(fn ($x) => $x['agente'] ?? '', $p['plazas']);
        $this->ok(1, '/turnos-extra/reparto/propuesta', ['anio' => $anio, 'periodo' => $dos, 'hacer' => 'confirmar', 'huella' => $p['huella'], 'agente' => $agentes, 'propuesto' => $agentes]);
        $this->assertStringContainsString('Se han asignado 2 turnos', $this->ultimoAviso);
        $this->assertSame([self::B, self::A, null, null], array_map(fn (int $i) => ($v = DB::table('app_vacantes')->where('id', self::$reps[$i])->value('policia_asignado_id')) ? (int) $v : null, [2, 3, 4, 5]));
        $this->assertSame([$tres], array_column($this->reparto()->repartos(), 'periodo'));
        // La propuesta de un plazo ya repartido no enseña la de otro.
        $this->como(1)->get("/turnos-extra/reparto/propuesta?anio={$anio}&periodo={$dos}")->assertRedirect(route('turnos-extra.reparto'));
        // Al empezar a repartir se guardó cómo estaban las listas.
        $this->assertNotNull(DB::table(PeriodosExtraService::TABLA)->where('id', $dos)->value('copia'));
    }

    public function test_09_si_un_turno_ya_dado_se_queda_libre_se_reabre_en_otro_plazo_nunca_en_el_cerrado(): void
    {
        $dos = $this->p(2);
        $this->ok(1, '/turnos-extra/local-'.self::$reps[2].'/desasignar', ['vacante_id' => self::$reps[2], '_fecha' => self::$f[2], '_turno' => 'dia']);
        $this->assertSame($dos, $this->p(2), 'Sin plazo nuevo, sigue por repartir en el suyo');
        $this->rechazado(1, '/turnos-extra/local-'.self::$reps[2].'/reanunciar', []);
        $this->ok(1, '/turnos-extra/local-'.self::$reps[2].'/reanunciar', ['inscripcion_hasta' => $this->dia(20).'T18:00']);
        $this->assertSame($this->p(6), $this->p(2), 'Se une al que ya acaba ese día');
        $this->assertSame(DB::table('app_vacantes')->where('id', self::$reps[6])->value('inscripcion_hasta'), DB::table('app_vacantes')->where('id', self::$reps[2])->value('inscripcion_hasta'));
        $this->assertTrue($this->reparto()->abiertas()->firstWhere('rep', self::$reps[2]) !== null);
        // Los apuntados siguen, sin ordenar en la lista nueva.
        $this->assertNull($this->listas(self::B)[$this->p(2)]['orden'][self::$reps[2]]);
    }

    public function test_10_los_avisos_dicen_de_que_plazo_hablan(): void
    {
        // El último plazo acaba mañana: a quien le falta algo se le recuerda, una vez y solo de ese.
        $limite = now('Europe/Madrid')->addDay()->setTime(15, 0)->utc()->format('Y-m-d H:i:s');
        $periodo = $this->p(6);
        DB::table('app_vacantes')->where('periodo_id', $periodo)->update(['inscripcion_hasta' => $limite]);
        DB::table(PeriodosExtraService::TABLA)->where('id', $periodo)->update(['limite' => $limite]);
        $avisar = function (): void {
            $this->app->forgetScopedInstances();
            $this->artisan('turnos-extra:avisos')->assertSuccessful();
        };
        $avisar();
        $avisar();
        $this->assertSame(1, $this->avisosDe(self::A, 'a los que te puedes apuntar hasta mañana a las 15:00'));
        // Y a quien reparte, uno por cada plazo que ha acabado y sigue sin repartir.
        $this->assertSame(1, $this->avisosDe(1, 'Ha terminado el plazo de 2 turnos extra'));
        $this->assertSame('/turnos-extra/reparto', DB::table('app_notificaciones')->where('user_id', 1)->where('message', 'like', 'Ha terminado el plazo%')->value('hash'));
    }
}
