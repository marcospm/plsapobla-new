<?php

namespace Tests\E2E;

use App\Http\Middleware\HojaHorasExtraActiva;
use App\Models\Policia;
use App\Services\HojaHorasExtraService;
use App\Services\PendientesService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** La hoja de horas extra apagada en Configuraciones, como está por defecto: sin botones, listas ni pantallas; solo el recordatorio de hacerla en papel. */
class HojaHorasExtraSuspendidaTest extends E2ETestCase
{
    private const AGENTE = 4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardarReglas(['complementos' => ['hojaHorasExtra' => false]]);
        $this->app->forgetScopedInstances();
    }

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(30), 'fase' => 0]);
        $this->ok(1, '/especialidades', ['codigo' => 'VIOGEN', 'nombre' => 'VioGén']);
        $this->ok(1, '/especialidades/'.$this->ultimo('app_especialidades')->id.'/asignar', ['policia_id' => self::AGENTE]);
    }

    private function encender(bool $si): void
    {
        $this->guardarReglas(['complementos' => ['hojaHorasExtra' => $si]]);
        $this->app->forgetScopedInstances();
    }

    private function hecho(int $dias): int
    {
        return (int) DB::table('app_vacantes')->insertGetId(['fecha' => $this->dia($dias), 'turno' => 'dia', 'motivo' => 'Fira', 'policia_asignado_id' => self::AGENTE, 'creado_por_id' => 1, 'creado_en' => now()]);
    }

    /** @return list<array{string, string}> texto y enlace de los avisos del agente que hablan de la hoja, del último al primero */
    private function avisos(): array
    {
        return DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', 'like', '%hoja de horas extra%')->orderByDesc('id')->get()
            ->map(fn (object $n) => [$n->message, $n->hash])->all();
    }

    public function test_apagada_por_defecto_y_no_sale_ningun_boton_ni_lista(): void
    {
        $pl = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true);
        unset($pl['meta']['rules']['complementos']['hojaHorasExtra']);
        DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($pl)]);
        $this->app->forgetScopedInstances();
        $this->assertFalse(HojaHorasExtraService::activa());

        // Un turno hecho sin hoja, una hoja enviada y otra procesada con los días por decidir.
        $sin = $this->hecho(-3);
        $hoja = ['origen' => 'local', 'policia_id' => self::AGENTE, 'turno' => 'dia', 'municipio' => 'Sa Pobla', 'motivo_turno' => 'Fira', 'datos' => '{}', 'creado_en' => now()];
        DB::table('app_hojas_horas_extra')->insert($hoja + ['id' => 901, 'referencia_id' => $this->hecho(-4), 'fecha' => $this->dia(-4), 'fecha_fin' => $this->dia(-4), 'estado' => 'enviada', 'compensacion' => null]);
        DB::table('app_hojas_horas_extra')->insert($hoja + ['id' => 902, 'referencia_id' => $this->hecho(-5), 'fecha' => $this->dia(-5), 'fecha_fin' => $this->dia(-5), 'estado' => 'procesada', 'compensacion' => 'pendiente']);
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(-8));
        $this->ok(1, '/prolongacion/asignar', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, ...$this->trasTurno($t, 90), 'motivo' => 'Detenido']);
        $prolongacion = '/prolongacion/'.$this->ultimo('app_solicitudes_prolongacion')->id;
        $this->ok(1, '/turnos-especificos/asignar', ['policia_id' => self::AGENTE, 'fecha' => $this->dia(-2), 'especialidad_id' => $this->ultimo('app_especialidades')->id, ...$this->horasLibres(self::AGENTE, $this->dia(-2), 120), 'motivo' => '']);
        $especifico = '/turnos-especificos/'.$this->ultimo('app_solicitudes_turno_especifico')->id;

        foreach ([self::AGENTE => ['/inicio', '/pendientes', '/cuadrante?mine=1', '/turnos-extra', "/turnos-extra/local-{$sin}", '/prolongacion', $prolongacion, '/turnos-especificos', $especifico, '/compensacion', '/compensacion/dias'],
            1 => ['/inicio', '/pendientes', '/turnos-extra', '/prolongacion', $prolongacion, '/turnos-especificos', $especifico, '/compensacion', '/compensacion/dias', '/compensacion/dias?policia='.self::AGENTE, '/compensacion/tipos']] as $quien => $urls) {
            foreach ($urls as $url) {
                $html = (string) $this->puedeVer($quien, $url)->getContent();
                $main = preg_match('#<main[^>]*>(.*)</main>#s', $html, $m) ? $m[1] : $html;
                foreach (['href="'.url('/hojas-horas-extra'), 'Rellenar hoja', 'Mis hojas de horas extra', 'Hojas de horas por revisar', 'Pendientes de horas extra', 'lo usan las hojas', 'repartir y las hojas', 'procesa las hojas', 'por procesar', 'por decidir', 'id="hoja-horas"', 'id="hojas-por-rellenar"'] as $texto) {
                    $this->assertStringNotContainsString($texto, $main, "{$url} (usuario {$quien}) todavía enseña «{$texto}»");
                }
            }
        }
        $this->assertSame(0, collect(app(PendientesService::class)->visibles(Policia::find(1)))->whereIn('tipo', ['hojasHorasExtra', 'diasCompensacion'])->count());

        // Tampoco se abren escribiendo la dirección, ni el administrador, y lo guardado sigue ahí.
        foreach ([self::AGENTE, 1] as $quien) {
            foreach (['/hojas-horas-extra', '/hojas-horas-extra/enviadas', "/hojas-horas-extra/local/{$sin}", '/hojas-horas-extra/901'] as $url) {
                $this->como($quien)->get($url)->assertRedirect(route('dashboard'))->assertSessionHasErrors(['hoja' => HojaHorasExtraActiva::MENSAJE]);
            }
        }
        $this->como(self::AGENTE)->post("/hojas-horas-extra/local/{$sin}", ['accion' => 'enviar', 'd' => ['motivoTareas' => 'x']])->assertRedirect(route('dashboard'));
        $this->como(1)->post('/hojas-horas-extra/901/procesar')->assertRedirect(route('dashboard'));
        $this->como(1)->post('/compensacion/dias/hoja/902', ['dias' => 1])->assertRedirect(route('dashboard'));
        $this->assertSame(['901' => 'enviada', '902' => 'procesada'], DB::table('app_hojas_horas_extra')->orderBy('id')->pluck('estado', 'id')->all());
        $this->assertSame('pendiente', DB::table('app_hojas_horas_extra')->where('id', 902)->value('compensacion'));

        // Al encenderla vuelve todo como estaba.
        $this->encender(true);
        $this->puedeVer(self::AGENTE, '/inicio')->assertSee('Rellenar hoja');
        $this->puedeVer(1, '/hojas-horas-extra/enviadas')->assertSee('/hojas-horas-extra/901', false);
        $this->puedeVer(1, '/compensacion/dias')->assertSee('Pendientes de horas extra (1)');
    }

    public function test_al_terminar_el_turno_se_recuerda_una_vez_y_abre_el_turno(): void
    {
        DB::table('app_notificaciones')->delete();
        DB::table('app_vacantes')->delete();
        DB::table('app_solicitudes_prolongacion')->delete();
        DB::table('app_solicitudes_turno_especifico')->delete();
        $id = $this->hecho(-1);
        $m = DB::table('turnos_municipales')->insertGetId(['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => $this->dia(-2), 'fecha_fin' => $this->dia(-2), 'hora_inicio' => '09:00', 'hora_fin' => '14:00',
            'activo' => true, 'inscripcion_hasta' => now(), 'creado_por_id' => 1, 'creado_en' => now()]);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $m, 'policia_id' => self::AGENTE, 'estado' => 'asignado', 'inscrito_en' => now(), 'asignado_por_id' => 1, 'asignado_en' => now()]);
        $this->hecho(5);
        $this->assertSame(2, app(HojaHorasExtraService::class)->avisarQueFaltan());
        $this->assertSame([
            ['Recuerda rellenar la hoja de horas extra del '.Fechas::corta($this->dia(-1)).', como siempre.', "/turnos-extra/local-{$id}"],
            ['Recuerda rellenar la hoja de horas extra del '.Fechas::corta($this->dia(-2)).', como siempre.', "/turnos-extra/mun-{$m}"],
        ], $this->avisos());
        foreach ($this->avisos() as [, $enlace]) {
            $this->puedeVer(self::AGENTE, $enlace);
        }
        $this->assertSame(0, app(HojaHorasExtraService::class)->avisarQueFaltan(), 'No se repite');
    }

    public function test_al_aprobar_o_asignar_el_aviso_solo_recuerda_que_se_haga(): void
    {
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(-15));
        DB::table('app_solicitudes_prolongacion')->insert(['id' => 950, 'solicitante_id' => self::AGENTE, 'creado_por_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, ...$this->trasTurno($t, 60), 'minutos' => 60, 'motivo' => 'Relevo', 'origen' => 'solicitud', 'estado' => 'pendiente_aprobacion', 'creado_en' => now()]);
        $this->ok(1, '/prolongacion/950/aprobar');
        $this->assertStringEndsWith('ha sido aprobada. Recuerda rellenar la hoja de horas extra, como siempre.', $this->avisos()[0][0]);
        $this->ok(1, '/turnos-especificos/asignar', ['policia_id' => self::AGENTE, 'fecha' => $this->dia(-6), 'especialidad_id' => $this->ultimo('app_especialidades')->id, ...$this->horasLibres(self::AGENTE, $this->dia(-6), 120), 'motivo' => '']);
        $this->assertStringEndsWith('. Recuerda rellenar la hoja de horas extra, como siempre.', $this->avisos()[0][0]);
        $this->assertStringContainsString('Se te han asignado', $this->avisos()[0][0]);
    }

    public function test_se_enciende_y_se_apaga_en_configuraciones(): void
    {
        $campos = fn () => $this->formulario((string) $this->puedeVer(1, '/configuraciones')->assertSee('Hoja de horas extra en la app')->getContent(), '/configuraciones');
        $this->ok(1, '/configuraciones', ['complemento_hoja_extra' => 1] + $campos());
        $this->app->forgetScopedInstances();
        $this->assertTrue(HojaHorasExtraService::activa());
        $sin = $campos();
        unset($sin['complemento_hoja_extra']);
        $this->ok(1, '/configuraciones', $sin);
        $this->app->forgetScopedInstances();
        $this->assertFalse(HojaHorasExtraService::activa());
    }

    public function test_las_guias_explican_la_hoja_en_papel(): void
    {
        foreach (['turnos-extra' => 'Cuando acaba el turno', 'prolongacion' => 'Cuando te aprueban la prolongación', 'turnos-especificos' => 'Cuando te aprueban las horas'] as $guia => $cuando) {
            $this->puedeVer(self::AGENTE, "/guias/{$guia}")->assertSee('no se hace en la app')->assertSee($cuando)->assertDontSee('Rellenar hoja')->assertDontSee('Mis hojas de horas extra')->assertDontSee('Cancelar envío');
        }
        $this->puedeVer(self::AGENTE, '/guias/cuadrante')->assertDontSee('hoja de horas extra por enviar');
        $this->puedeVer(1, '/guias/compensacion')->assertSee('se hacen')->assertDontSee('Pendientes de horas extra');
        foreach (['Añadir o quitar días u horas', 'Horas extra'] as $texto) {
            $this->puedeVer(1, '/compensacion/dias')->assertSee($texto);
        }
    }
}
