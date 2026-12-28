<?php

namespace Tests\E2E;

use App\Services\PropuestaRepartoService;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Services\TurnoMunicipalService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Los turnos extra de otros municipios se tratan igual que los de Sa Pobla: misma lista, mismo orden de preferencia, mismo
 * reparto y misma propuesta. Solo cambia que llevan el nombre del municipio.
 */
class OtrosMunicipiosIgualTest extends E2ETestCase
{
    /** A es más antiguo que B; los dos a cero horas. */
    private const A = 3;

    private const B = 4;

    /** @var array{pobla: string, muro: string} */
    private static array $f = [];

    private static int $local = 0;

    private static int $muro = 0;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(150), 'fase' => 0]);
        DB::table('policias')->where('id', self::A)->update(['fecha_antiguedad' => '2005-01-01']);
        DB::table('policias')->where('id', self::B)->update(['fecha_antiguedad' => '2015-01-01']);
        // Los dos del mismo año, para que entren en el mismo reparto.
        $desde = substr($this->dia(20), 0, 4) === substr($this->dia(70), 0, 4) ? $this->dia(20) : substr($this->dia(70), 0, 4).'-01-02';
        $pobla = $this->diaLibreHolgado(self::A, $desde);
        self::$f = ['pobla' => $pobla, 'muro' => $this->diaLibreHolgado(self::A, date('Y-m-d', strtotime("{$pobla} +4 days")))];
    }

    private function publicarMuro(array $mas = []): array
    {
        return $mas + ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => self::$f['muro'], 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira', 'inscripcion_hasta' => $this->plazo()];
    }

    private function anio(): int
    {
        return (int) substr(self::$f['muro'], 0, 4);
    }

    private function inscripcion(int $pid): ?object
    {
        return DB::table(TurnoMunicipalService::I)->where('turno_municipal_id', self::$muro)->where('policia_id', $pid)->first();
    }

    private function siguiente(): ?array
    {
        $this->app->forgetScopedInstances();

        return app(RepartoExtraService::class)->estado($this->anio())['siguiente'];
    }

    public function test_01_el_plazo_es_obligatorio(): void
    {
        $this->rechazado(1, '/turnos-extra', $this->publicarMuro(['inscripcion_hasta' => '']));
        $this->ok(1, '/turnos-extra', $this->publicarMuro());
        self::$muro = (int) $this->ultimo('turnos_municipales')->id;
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => self::$f['pobla'], 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        self::$local = (int) $this->ultimo('app_vacantes')->id;
        $this->rechazado(1, '/turnos-extra/mun-'.self::$muro.'/editar', $this->publicarMuro(['inscripcion_hasta' => '']));
    }

    public function test_02_misma_lista_y_mismo_orden_de_preferencia(): void
    {
        $this->puedeVer(self::A, '/turnos-extra')->assertSee('Apuntarme a todos')->assertSee('<span class="te-tarjeta-municipio">En Muro</span>', false)
            ->assertDontSee('Turnos extra en otros municipios');
        foreach ([self::A, self::B] as $pid) {
            $this->ok($pid, '/turnos-extra/apuntarme', ['turnos' => [self::$local, -self::$muro]]);
            // Los dos prefieren Muro.
            $this->ok($pid, '/turnos-extra/mi-orden', ['orden' => [-self::$muro => '1', self::$local => '2'], 'quiere' => 'todos']);
        }
        $this->puedeVer(self::A, '/turnos-extra')->assertSeeText('Por horas y antigüedad vas el 1.º de 2.')->assertSee('name="orden[-'.self::$muro.']"', false);
        $this->puedeVer(self::B, '/turnos-extra')->assertSeeText('Por horas y antigüedad vas el 2.º de 2.');
        $this->assertSame(['mun-'.self::$muro => 1, 'dia' => 2], DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::A)->orderBy('orden')->pluck('orden', 'turno')->map(fn ($n) => (int) $n)->all());

        // Al quitarse, sale también de su orden.
        $this->ok(self::A, '/turnos-extra/mun-'.self::$muro.'/desapuntarse', ['volver' => 'mis']);
        $this->assertFalse(DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', self::A)->where('turno', 'mun-'.self::$muro)->exists());
        $this->ok(self::A, '/turnos-extra/apuntarme', ['turnos' => [-self::$muro]]);
        // Al apuntarse de nuevo, como en Sa Pobla, vuelve a decir con cuántos se conforma.
        $this->ok(self::A, '/turnos-extra/mi-orden', ['orden' => [-self::$muro => '1', self::$local => '2'], 'quiere' => 'todos']);
    }

    public function test_03_en_turnos_abiertos_se_cambia_y_se_cierra_el_plazo_junto_con_los_demas(): void
    {
        $marcados = ['tur|'.self::$f['pobla'].'|dia', 'mun|'.self::$muro];
        $html = $this->puedeVer(1, '/turnos-extra')->getContent();
        foreach ($marcados as $m) {
            $this->assertStringContainsString('value="'.$m.'"', $html);
        }
        $nuevo = (new \DateTimeImmutable('+2 days', Fechas::tz()))->format('Y-m-d\TH:i');
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => $marcados, 'nuevo_plazo' => $nuevo]);
        $de = fn () => [substr((string) DB::table('app_vacantes')->where('id', self::$local)->value('inscripcion_hasta'), 0, 16), substr((string) DB::table('turnos_municipales')->where('id', self::$muro)->value('inscripcion_hasta'), 0, 16)];
        [$pobla, $muro] = $de();
        $this->assertSame($pobla, $muro);

        // Con el plazo abierto todavía no se asigna.
        $this->assertStringContainsString('plazo', $this->rechazado(1, '/turnos-extra/mun-'.self::$muro.'/asignar', ['policia_id' => self::A]));
        $this->ok(1, '/turnos-extra/mun-'.self::$muro.'/cerrarplazo');
        $this->assertFalse(TurnoExtraService::plazoAbierto((string) DB::table('turnos_municipales')->where('id', self::$muro)->value('inscripcion_hasta')));
        $this->terminarPlazo('local-'.self::$local);
        $this->terminarPlazo('mun-'.self::$muro);
    }

    public function test_04_mismo_reparto_y_sus_horas_mueven_el_orden(): void
    {
        $sig = $this->siguiente();
        $this->assertSame([self::A, -self::$muro], [(int) $sig['policia']->id, $sig['g']['rep']], 'A es más antiguo y prefiere Muro');
        $this->puedeVer(1, '/turnos-extra/reparto')->assertSee('En Muro')->assertDontSee('Turnos de otros municipios');
        $dar = fn (int $rep, int $pid) => ['anio' => $this->anio(), 'vacante_id' => $rep, 'policia_id' => $pid];

        // Saltarse el orden pide un motivo, y queda anotado.
        $this->assertStringContainsString('motivo', $this->rechazado(1, '/turnos-extra/mun-'.self::$muro.'/asignar', ['policia_id' => self::B]));
        $this->ok(1, '/turnos-extra/mun-'.self::$muro.'/asignar', ['policia_id' => self::B, 'motivo' => 'Conoce la fira']);
        $b = $this->inscripcion(self::B);
        $this->assertSame(['asignado', 'Conoce la fira', self::A], [$b->estado, $b->motivo_fuera_orden, (int) $b->tocaba_id]);
        $this->puedeVer(1, '/turnos-extra/mun-'.self::$muro)->assertSee('Fuera de orden');
        $this->ok(1, '/turnos-extra/mun-'.self::$muro.'/desasignar', ['deshacer' => 1, 'inscripcion_id' => $b->id]);
        $this->assertSame('inscrito', $this->inscripcion(self::B)->estado);
        $this->assertNull($this->inscripcion(self::B)->motivo_fuera_orden);

        // Por su orden: Muro a A. Sus 4 horas cuentan, y el de Sa Pobla le toca a B.
        $this->ok(1, '/turnos-extra/reparto', $dar(-self::$muro, self::A));
        $this->assertSame('asignado', $this->inscripcion(self::A)->estado);
        $this->assertStringContainsString('suma 4 h', $this->ultimoAviso);
        $this->assertSame(['libre'], $this->tiposDia(self::A, self::$f['muro']), 'No entra en el cuadrante');
        $sig = $this->siguiente();
        $this->assertSame([self::B, self::$local], [(int) $sig['policia']->id, $sig['g']['rep']]);

        // «Deshacer» lo deja apuntado, en su orden.
        $this->ok(1, '/turnos-extra/mun-'.self::$muro.'/desasignar', ['deshacer' => 1, 'inscripcion_id' => $this->inscripcion(self::A)->id]);
        $this->assertSame(-self::$muro, $this->siguiente()['g']['rep']);
    }

    public function test_05_misma_propuesta(): void
    {
        $this->app->forgetScopedInstances();
        $p = app(PropuestaRepartoService::class)->calcular($this->anio());
        $this->assertSame([self::$f['muro'].'|mun-'.self::$muro.'|1' => self::A, self::$f['pobla'].'|dia|1' => self::B],
            collect($p['plazas'])->map(fn ($x) => $x['agente'])->sortKeysDesc()->all());
        $url = '/turnos-extra/reparto/propuesta';
        $this->puedeVer(1, "{$url}?anio=".$this->anio())->assertSee('En Muro');
        $agentes = array_map(fn ($x) => $x['agente'] ?? '', $p['plazas']);
        $this->ok(1, $url, ['anio' => $this->anio(), 'hacer' => 'confirmar', 'huella' => $p['huella'], 'agente' => $agentes, 'propuesto' => $agentes]);
        $this->assertSame('asignado', $this->inscripcion(self::A)->estado);
        $this->assertSame(self::B, (int) DB::table('app_vacantes')->where('id', self::$local)->value('policia_asignado_id'));
    }
}
