<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\HojaServicioService;
use App\Support\AgendaAgentes;
use App\Support\AppState;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Base de las pruebas de punta a punta contra MySQL: rutas, validación, permisos y servicios.
 *
 * Se lanzan con el resto: php artisan test (o solo estas: php artisan test --testsuite=E2E).
 * Antes, una sola vez, crea la base vacía plsapobla_pruebas en el MySQL local. Cada clase la borra
 * y la rehace entera al empezar, y se niega a usar una base cuyo nombre no acabe en «_pruebas».
 * Las pruebas de una clase comparten la base y se ejecutan en orden; las fechas son relativas a hoy.
 *
 * Usuarios del DesarrolloSeeder: 1 admin · 2 = 101 supervisor grupo 1 · 3, 4 = 102, 103 (grupo 1)
 * · 5, 6, 7 = 104, 105, 106 (grupo 2). Contraseña de todos: desarrollo123.
 */
abstract class E2ETestCase extends TestCase
{
    /** @var array<class-string, true> */
    private static array $preparadas = [];

    /** Tamaño del log al empezar: solo cuentan los errores escritos durante estas pruebas. */
    protected static int $tamanoLog = 0;

    /** Mensaje de estado («status») que dejó el último POST de ok(). */
    protected string $ultimoAviso = '';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        // Las pruebas van con la fecha de hoy: su año lleva cupo. Las del año sin cupo lo cambian con anioSinCupo().
        config(['app.primer_anio_con_cupo' => (int) substr(Fechas::hoy(), 0, 4), 'app.ap_arrastrados_hasta' => $this->dia(60)]);
        if (! str_ends_with((string) DB::connection()->getDatabaseName(), '_pruebas')) {
            $this->markTestSkipped('Estas pruebas borran la base: solo se ejecutan con una base cuyo nombre acabe en «_pruebas» (la de phpunit.xml es plsapobla_pruebas).');
        }
        if (! isset(self::$preparadas[static::class])) {
            $log = storage_path('logs/laravel.log');
            static::$tamanoLog = is_file($log) ? (int) filesize($log) : 0;
            Artisan::call('migrate:fresh', ['--force' => true]);
            Artisan::call('db:seed', ['--class' => 'DesarrolloSeeder', '--force' => true]);
            DB::table('policias')->whereIn('id', [5, 6, 7])->update(['depende_de_id' => 2]);
            // Con la hoja de horas extra encendida, para que siga probada; apagada (como está por defecto), en HojaHorasExtraSuspendidaTest.
            $this->guardarReglas(['dashboard' => ['modulos' => array_fill_keys(array_keys(AppState::MODULOS), true)], 'complementos' => ['hojaHorasExtra' => true]]);
            $this->preparar();
            self::$preparadas = [static::class => true];
        }
    }

    /** Deja $anio (y los anteriores) sin cupo de vacaciones y con los AP pendientes de cada ficha, como 2026 en la app. */
    protected function anioSinCupo(int $anio): void
    {
        config(['app.primer_anio_con_cupo' => $anio + 1]);
    }

    /** Datos propios de cada clase, tras rehacer la base. */
    protected function preparar(): void {}

    // ------------------------------------------------------------------ datos

    /** Mezcla $reglas en meta.rules del estado de la app. */
    protected function guardarReglas(array $reglas): void
    {
        $pl = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true) ?: [];
        $pl['meta']['rules'] = array_replace_recursive($pl['meta']['rules'] ?? [], $reglas);
        DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($pl)]);
    }

    /** @param  list<string>  $roles */
    protected function ponerRoles(int $id, array $roles): void
    {
        DB::table('policias')->where('id', $id)->update(['roles' => Policia::rolesParaBd(['ROLE_POLICIA', ...$roles])]);
    }

    /** Pone o quita el rol de policía tutor sin tocar los demás roles. */
    protected function rolTutor(int $id, bool $tiene = true): void
    {
        $roles = array_values(array_diff(Policia::find($id)->roles(), ['ROLE_POLICIA_TUTOR']));
        DB::table('policias')->where('id', $id)->update(['roles' => Policia::rolesParaBd($tiene ? [...$roles, 'ROLE_POLICIA_TUTOR'] : $roles)]);
    }

    /** Fecha Y-m-d a $dias de hoy. */
    protected function dia(int $dias): string
    {
        return date('Y-m-d', strtotime(Fechas::hoy()." {$dias} days"));
    }

    /** @var array<class-string, string> Por clase, el mismo en todas sus pruebas, que comparten la base: si cambiara el minuto entre crear un turno y editarlo, sería otro plazo. */
    private static array $plazos = [];

    /** Plazo para apuntarse a un turno extra (obligatorio): mañana a esta hora. */
    protected function plazo(): string
    {
        return self::$plazos[static::class] ??= (new DateTimeImmutable('+1 day', Fechas::tz()))->format('Y-m-d\TH:i');
    }

    /** Da por terminado el plazo para apuntarse a un turno extra («local-ID» o, de otro municipio, «mun-ID»), para poder repartirlo. */
    protected function terminarPlazo(string $ref): void
    {
        $limite = gmdate('Y-m-d H:i:s', time() - 3 * 3600);
        if (str_starts_with($ref, 'mun-')) {
            $v = DB::table('turnos_municipales')->where('id', (int) Str::after($ref, 'mun-'))->first();
            DB::table('turnos_municipales')->where('id', $v->id)->update(['inscripcion_hasta' => $limite]);
        } else {
            $v = DB::table('app_vacantes')->where('id', (int) Str::after($ref, 'local-'))->first();
            DB::table('app_vacantes')->where('fecha', $v->fecha)->where('turno', $v->turno)->update(['inscripcion_hasta' => $limite]);
        }
        // El periodo acaba con el último de sus turnos.
        $sigue = fn (string $tabla) => DB::table($tabla)->where('periodo_id', $v->periodo_id)->where('inscripcion_hasta', '>', gmdate('Y-m-d H:i:s'))->exists();
        if ($v->periodo_id && ! $sigue('app_vacantes') && ! $sigue('turnos_municipales')) {
            DB::table('app_turnos_extra_periodos')->where('id', $v->periodo_id)->update(['limite' => $limite]);
        }
    }

    /** Periodo de inscripción (plazo) de una plaza de turno extra de Sa Pobla. */
    protected function periodoDe(int $vacanteId): int
    {
        return (int) DB::table('app_vacantes')->where('id', $vacanteId)->value('periodo_id');
    }

    /** Pasa un turno extra asignado al pasado (la hoja de horas se rellena desde que empieza). Devuelve la fecha que tenía. */
    protected function darPorHecho(string $origen, int $id): string
    {
        if ($origen === 'local') {
            $fecha = DB::table('app_vacantes')->where('id', $id)->value('fecha');
            DB::table('app_vacantes')->where('id', $id)->update(['fecha' => $this->dia(-3)]);
        } else {
            $fecha = DB::table('turnos_municipales')->where('id', $id)->value('fecha_inicio');
            DB::table('turnos_municipales')->where('id', $id)->update(['fecha_inicio' => $this->dia(-3), 'fecha_fin' => $this->dia(-3)]);
        }

        return substr((string) $fecha, 0, 10);
    }

    /** Mes Y-m de la fecha a $dias de hoy. */
    protected function mes(int $dias): string
    {
        return substr($this->dia($dias), 0, 7);
    }

    protected function ultimo(string $tabla): object
    {
        return DB::table($tabla)->orderByDesc('id')->first();
    }

    /**
     * Primer día de trabajo del agente desde $desde.
     *
     * @return array{0: string, 1: string} fecha y turno
     */
    protected function diaTrabajo(int $pid, string $desde, int $saltar = 0): array
    {
        $d = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', '>=', $desde)->where('d.tipo', 'trabajo')
            ->orderBy('d.fecha')->skip($saltar)->first(['d.fecha', 'd.turno']);
        $this->assertNotNull($d, "El agente {$pid} no tiene días de trabajo desde {$desde}");

        return [substr($d->fecha, 0, 10), $d->turno];
    }

    /** Primer domingo desde $desde en que el agente trabaja por la tarde: puede hacer el informe de ese fin de semana. */
    protected function domingoTarde(int $pid, string $desde): string
    {
        for ($i = 0; $i < 90; $i++) {
            $f = date('Y-m-d', strtotime("{$desde} +{$i} days"));
            if (Fechas::diaSemana($f) === 0 && app(HojaServicioService::class)->deTurno($f, 'noche')->contains('id', $pid)) {
                return $f;
            }
        }
        $this->fail("El agente {$pid} no trabaja ningún domingo por la tarde desde {$desde}");
    }

    /**
     * Día de trabajo que se puede compensar: una noche no vale en viernes, sábado, festivo ni evento de alta asistencia.
     *
     * @return array{0: string, 1: string}
     */
    protected function diaCompensable(int $pid, string $desde): array
    {
        $reglas = app(Reglas::class);
        for ($saltar = 0; $saltar < 60; $saltar++) {
            [$f, $t] = $this->diaTrabajo($pid, $desde, $saltar);
            $noche = CuadranteMensual::normalizar((string) $t) === 'noche';
            if (! $noche || (! in_array(Fechas::diaSemana($f), [5, 6], true) && ! $reglas->esFestivoOAltaAsistencia($f))) {
                return [$f, $t];
            }
        }
        $this->fail("El agente {$pid} no tiene días compensables desde {$desde}");
    }

    protected function diaLibre(int $pid, string $desde): string
    {
        return substr(DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', '>=', $desde)->where('d.tipo', 'libre')->orderBy('d.fecha')->value('d.fecha'), 0, 10);
    }

    /** Día libre con el anterior y el siguiente también libres (para extras sin superar 16 h seguidas). */
    protected function diaLibreHolgado(int $pid, string $desde): string
    {
        $f = $desde;
        for ($i = 0; $i < 30; $i++, $f = date('Y-m-d', strtotime($f.' +1 day'))) {
            if ($this->tiposDia($pid, $f) === ['libre'] && $this->tiposDia($pid, date('Y-m-d', strtotime($f.' -1 day'))) === ['libre']
                && $this->tiposDia($pid, date('Y-m-d', strtotime($f.' +1 day'))) === ['libre']) {
                return $f;
            }
        }
        $this->fail("Sin día libre holgado para {$pid} desde {$desde}");
    }

    /** @return list<string> p. ej. ['trabajo:dia'] o ['libre'] */
    protected function tiposDia(int $pid, string $fecha): array
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $fecha)->orderBy('d.id')->get(['d.tipo', 'd.turno'])
            ->map(fn ($r) => $r->tipo.($r->turno ? ":{$r->turno}" : ''))->all();
    }

    // ------------------------------------------------------------------ peticiones

    /** @return list<string> */
    protected static function errores(): array
    {
        $e = session('errors');
        if ($e instanceof ViewErrorBag || $e instanceof MessageBag) {
            return $e->all();
        }
        $out = [];
        $recorrer = function ($x) use (&$recorrer, &$out) {
            if ($x instanceof MessageBag) {
                array_push($out, ...$x->all());
            } elseif (is_array($x)) {
                array_map($recorrer, $x);
            } elseif ($x !== null && $x !== ':message') {
                $out[] = (string) $x;
            }
        };
        $recorrer($e);

        return $out;
    }

    protected function como(int $id): static
    {
        $this->app->forgetScopedInstances();
        auth()->forgetGuards();

        return $this->actingAs(Policia::findOrFail($id));
    }

    /** POST que debe ir bien: redirección sin errores, y la página de destino se abre. */
    protected function ok(int $id, string $url, array $datos = []): TestResponse
    {
        $r = $this->como($id)->post($url, $datos);
        $errores = self::errores();
        $this->ultimoAviso = (string) session('status');
        $this->assertSame([], $errores, "POST {$url} como {$id} devolvió errores: ".implode(' | ', $errores));
        $this->assertTrue($r->isRedirect() || $r->isOk(), "POST {$url} como {$id}: HTTP {$r->getStatusCode()}");
        if ($r->isRedirect()) {
            $dest = $this->como($id)->get($r->headers->get('Location'));
            $this->assertTrue($dest->isOk() || $dest->isRedirect(), "GET {$r->headers->get('Location')} tras POST {$url}: HTTP {$dest->getStatusCode()}");
            $errDest = self::errores();
            $this->assertSame([], $errDest, "La página tras POST {$url} enseña errores: ".implode(' | ', $errDest));
        }

        return $r;
    }

    /** POST que la app debe rechazar con un mensaje (regla de negocio o permiso). */
    protected function rechazado(int $id, string $url, array $datos = []): string
    {
        $r = $this->como($id)->post($url, $datos);
        $errores = self::errores();
        $this->assertTrue($errores !== [] || in_array($r->getStatusCode(), [403, 404], true), "POST {$url} como {$id} debía rechazarse y no lo hizo (HTTP {$r->getStatusCode()}).");

        return implode(' | ', $errores);
    }

    /** La página se abre para este usuario. */
    protected function puedeVer(int $id, string $url): TestResponse
    {
        $r = $this->como($id)->get($url);
        $this->assertSame(200, $r->getStatusCode(), "GET {$url} como {$id} debía abrirse: HTTP {$r->getStatusCode()} ".implode(' | ', self::errores()));

        return $r;
    }

    /** La página no se abre para este usuario: 403/404, o vuelta al inicio con aviso de permiso. */
    protected function noPuedeVer(int $id, string $url): void
    {
        $r = $this->como($id)->get($url);
        $bloqueado = in_array($r->getStatusCode(), [403, 404], true) || ($r->isRedirect() && self::errores() !== []);
        $this->assertTrue($bloqueado, "GET {$url} como {$id} no debía abrirse (HTTP {$r->getStatusCode()}).");
    }

    /** Campos de un formulario tal como los enviaría el navegador sin tocar nada. */
    protected function formulario(string $html, string $accion): array
    {
        $doc = new \DOMDocument;
        @$doc->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $xp = new \DOMXPath($doc);
        $form = null;
        foreach ($xp->query('//form') as $f) {
            if (str_ends_with(rtrim((string) $f->getAttribute('action'), '/'), $accion)) {
                $form = $f;
            }
        }
        $this->assertNotNull($form, "No hay formulario que envíe a {$accion}");
        $pares = [];
        foreach ($xp->query('.//input|.//select|.//textarea', $form) as $el) {
            $n = $el->getAttribute('name');
            if ($n === '' || $el->hasAttribute('disabled')) {
                continue;
            }
            $tipo = strtolower($el->getAttribute('type'));
            if ($el->nodeName === 'input' && in_array($tipo, ['checkbox', 'radio'], true)) {
                if ($el->hasAttribute('checked')) {
                    $pares[] = urlencode($n).'='.urlencode($el->getAttribute('value') ?: 'on');
                }
            } elseif ($el->nodeName === 'input' && in_array($tipo, ['submit', 'button', 'file'], true)) {
                continue;
            } elseif ($el->nodeName === 'select') {
                $sel = null;
                foreach ($xp->query('.//option', $el) as $o) {
                    if ($sel === null || $o->hasAttribute('selected')) {
                        $sel = $o->hasAttribute('selected') ? $o : ($sel ?? $o);
                    }
                }
                if ($el->hasAttribute('multiple')) {
                    foreach ($xp->query('.//option[@selected]', $el) as $o) {
                        $pares[] = urlencode($n).'='.urlencode($o->getAttribute('value'));
                    }
                } elseif ($sel) {
                    $pares[] = urlencode($n).'='.urlencode($sel->getAttribute('value'));
                }
            } else {
                $pares[] = urlencode($n).'='.urlencode($el->nodeName === 'textarea' ? $el->textContent : $el->getAttribute('value'));
            }
        }
        parse_str(implode('&', $pares), $datos);

        return $datos;
    }

    /** Errores escritos en el log desde que empezó esta clase. */
    protected function erroresDelLog(): array
    {
        $log = storage_path('logs/laravel.log');
        clearstatcache();
        $nuevo = is_file($log) ? (string) file_get_contents($log, false, null, static::$tamanoLog) : '';

        return array_values(array_map(fn ($l) => mb_substr($l, 0, 400), array_filter(preg_split('/\R/', $nuevo), fn ($l) => preg_match('/\.(ERROR|CRITICAL|ALERT|EMERGENCY):/', $l))));
    }

    /** @return array{hora_inicio: string, hora_fin: string} una prolongación de esos minutos al acabar el turno (día o tarde) */
    protected function trasTurno(string $turno, int $minutos): array
    {
        $inicio = CuadranteMensual::normalizar($turno) === 'dia' ? '18:00' : '06:00';

        return ['hora_inicio' => $inicio, 'hora_fin' => date('H:i', strtotime("2027-01-01 {$inicio} +{$minutos} minutes"))];
    }

    /**
     * @param  int  $despues  minutos que pasan antes de empezar (p. ej. los de una prolongación de ese día)
     * @return array{hora_inicio: string, hora_fin: string} unas horas sueltas que no se pisan con el turno que tenga ese día
     */
    protected function horasLibres(int $pid, string $fecha, int $minutos, int $despues = 0): array
    {
        $noches = collect(Jornada::turnosTrabajo($pid, $fecha))->contains(fn ($t) => CuadranteMensual::normalizar($t) !== 'dia');
        // Si a esa hora no caben (jornada máxima y descanso), la primera del día en que sí.
        $agenda = new AgendaAgentes([$pid], [$fecha]);
        foreach ([$noches ? '10:00' : '18:00', ...array_map(fn (int $h) => sprintf('%02d:00', $h), range(0, 23))] as $hora) {
            $inicio = date('H:i', strtotime("2027-01-01 {$hora} +{$despues} minutes"));
            $horas = ['hora_inicio' => $inicio, 'hora_fin' => date('H:i', strtotime("2027-01-01 {$inicio} +{$minutos} minutes"))];
            $primeras ??= $horas;
            if (! $agenda->choque($pid, $fecha, "extra@{$horas['hora_inicio']}-{$horas['hora_fin']}", null, true)) {
                return $horas;
            }
        }

        return $primeras;
    }
}
