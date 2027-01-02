<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\CambioTurnoService;
use App\Services\TurnoExtraService;
use App\Support\Prioridad;
use Illuminate\Support\Facades\DB;

/**
 * Cambiar un turno extra por otro turno extra (Art. 20 ter.3): solo entre extras de Sa Pobla, sin tocar el turno normal que
 * cada uno tenga ese día, con las horas del turno que se acaba haciendo.
 */
class CambioDeTurnosExtraTest extends E2ETestCase
{
    private const ADMIN = 1;

    private const YO = 4;

    private const COMPANERO = 7;

    /** Del mismo grupo que YO: los dos tienen turno de día el mismo día. */
    private const DEL_GRUPO = 3;

    private const DOCE = 'noche';

    private const CINCO = 'extra@10:00-15:00';

    protected function preparar(): void
    {
        $this->guardarReglas(['cambiosTurno' => ['requiereAprobacionResponsable' => true]]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(self::ADMIN, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 1]);
    }

    /**
     * Da un turno extra a cada uno en días en que los dos pueden hacer los dos, dentro del mismo año y sin usar los días de otra prueba.
     *
     * @return array{object, object} plaza mía y plaza del compañero
     */
    private function extras(string $mio = self::DOCE, string $suyo = self::CINCO, int $desde = 10): array
    {
        $f1 = $this->diaPara($mio, $this->dia($desde));
        $f2 = $this->diaPara($suyo, date('Y-m-d', strtotime("{$f1} +3 days")));

        return [$this->darExtra(self::YO, $f1, $mio), $this->darExtra(self::COMPANERO, $f2, $suyo)];
    }

    private function diaPara(string $turno, string $desde): string
    {
        $te = app(TurnoExtraService::class);
        for ($i = 0; $i < 60; $i++) {
            $f = date('Y-m-d', strtotime("{$desde} +{$i} days"));
            $usado = DB::table('app_vacantes')->whereBetween('fecha', [date('Y-m-d', strtotime("{$f} -2 days")), date('Y-m-d', strtotime("{$f} +2 days"))])->exists();
            if (! $usado && collect([self::YO, self::COMPANERO])->every(fn (int $p) => $te->validar($f, $turno, Policia::find($p))['ok'])) {
                return $f;
            }
        }
        $this->fail("Sin día para {$turno} desde {$desde}");
    }

    private function darExtra(int $pid, string $fecha, string $turno): object
    {
        $te = app(TurnoExtraService::class);
        $admin = Policia::find(self::ADMIN);
        $id = $te->anadirHoras($admin, $pid, $fecha, $turno, 'Prueba');
        // Como una plaza de una convocatoria, no como horas puestas desde el cuadrante.
        $v = DB::table('app_vacantes')->find($id);
        $l = array_map(fn (array $i) => array_diff_key($i, ['via' => 1]), TurnoExtraService::inscripciones($v));
        DB::table('app_vacantes')->where('id', $id)->update(['inscripciones' => json_encode($l)]);

        return DB::table('app_vacantes')->find($id);
    }

    /** @return array<string, mixed> */
    private function datos(object $mia, object $suya): array
    {
        return ['destinatario_id' => (int) $suya->policia_asignado_id, 'fecha_solicitante' => substr($mia->fecha, 0, 10), 'turno_solicitante' => $mia->turno,
            'fecha_destinatario' => substr($suya->fecha, 0, 10), 'turno_destinatario' => $suya->turno, 'motivo' => ''];
    }

    private function dueno(object $plaza): int
    {
        return (int) DB::table('app_vacantes')->where('id', $plaza->id)->value('policia_asignado_id');
    }

    private function estadoEn(object $plaza, int $pid): ?string
    {
        return collect(TurnoExtraService::inscripciones(DB::table('app_vacantes')->find($plaza->id)))->firstWhere('policiaId', $pid)['estado'] ?? null;
    }

    private function horas(int $pid, string $fecha): float
    {
        $this->app->forgetScopedInstances();

        return (float) (((array) (Prioridad::stats((int) substr($fecha, 0, 4))[$pid] ?? []))['extra'] ?? 0);
    }

    private function sugerencias(object $mia): array
    {
        return $this->como(self::YO)->get('/cambios/sugerencias?fecha='.substr($mia->fecha, 0, 10).'&turno='.urlencode($mia->turno))->assertOk()->json();
    }

    public function test_01_de_principio_a_fin_y_deshacerlo(): void
    {
        [$mia, $suya] = $this->extras();
        [$fMia, $fSuya] = [substr($mia->fecha, 0, 10), substr($suya->fecha, 0, 10)];
        $antes = [$this->tiposDia(self::YO, $fMia), $this->tiposDia(self::YO, $fSuya), $this->tiposDia(self::COMPANERO, $fMia), $this->tiposDia(self::COMPANERO, $fSuya)];
        $inscripciones = fn () => DB::table('app_vacantes')->whereIn('id', [$mia->id, $suya->id])->orderBy('id')->get(['policia_asignado_id', 'asignado_en', 'periodo_id', 'inscripciones'])
            ->map(fn ($v) => [$v->policia_asignado_id, $v->asignado_en, $v->periodo_id, collect(json_decode($v->inscripciones, true))->map(function (array $i) {
                ksort($i);

                return $i;
            })->all()])->all();
        $plazas = $inscripciones();
        $horas = [$this->horas(self::YO, $fMia), $this->horas(self::COMPANERO, $fSuya)];

        // El formulario lo marca como extra y dice las horas que suma; del compañero, el que se puede cambiar por el mío.
        $op = $this->como(self::YO)->get("/cambios/asignaciones?fecha={$fMia}")->assertOk()->json('opciones');
        $mio = collect($op)->firstWhere('esExtra', true);
        $this->assertSame(['noche', 'Tarde (18:00–06:00) · Extra', '12 h'], [$mio['value'], $mio['label'], $mio['horas']]);
        $suyo = $this->como(self::YO)->get("/cambios/asignaciones?fecha={$fSuya}&policia=".self::COMPANERO.'&por=extra')->assertOk()->json('opciones');
        $this->assertSame([self::CINCO, '5 h'], [$suyo[0]['value'], $suyo[0]['horas']]);

        $this->ok(self::YO, '/cambios', $this->datos($mia, $suya));
        $c = $this->ultimo('app_solicitudes_cambio');
        $this->assertSame(CambioTurnoService::TIPO_EXTRA, $c->tipo);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::COMPANERO)->where('message', 'like', '%cambio de turno extra%')->exists());
        $this->puedeVer(self::COMPANERO, "/cambios/{$c->id}")->assertSee('Es un cambio de un turno extra por otro')->assertSee('Deja de sumar 5 h')->assertSee('Suma 12 h');
        $this->puedeVer(self::YO, '/cambios')->assertSee('Tarde extra');
        $this->ok(self::COMPANERO, "/cambios/{$c->id}/aceptar");
        $this->puedeVer(self::ADMIN, "/cambios/{$c->id}")->assertDontSee('Ahora mismo no se puede aprobar');
        $this->ok(self::ADMIN, "/cambios/{$c->id}/aprobar");

        $this->assertSame([self::COMPANERO, self::YO], [$this->dueno($mia), $this->dueno($suya)]);
        $this->assertContains('trabajo:'.$mia->turno, $this->tiposDia(self::COMPANERO, $fMia));
        $this->assertContains('trabajo:'.$suya->turno, $this->tiposDia(self::YO, $fSuya));
        $this->assertNotContains('trabajo:'.$mia->turno, $this->tiposDia(self::YO, $fMia));
        $this->assertSame(['asignado', 'cambiado'], [$this->estadoEn($mia, self::COMPANERO), $this->estadoEn($mia, self::YO)]);
        $this->assertSame([$horas[0] - 7, $horas[1] + 7], [$this->horas(self::YO, $fMia), $this->horas(self::COMPANERO, $fSuya)], 'Cada uno suma las horas del que acaba haciendo');

        $this->ok(self::ADMIN, "/cambios/{$c->id}/cancelar");
        $this->assertSame($antes, [$this->tiposDia(self::YO, $fMia), $this->tiposDia(self::YO, $fSuya), $this->tiposDia(self::COMPANERO, $fMia), $this->tiposDia(self::COMPANERO, $fSuya)]);
        $this->assertSame($plazas, $inscripciones(), 'Las plazas vuelven a como estaban');
        $this->assertSame($horas, [$this->horas(self::YO, $fMia), $this->horas(self::COMPANERO, $fSuya)]);
    }

    public function test_02_no_se_pierde_el_turno_normal_de_ese_dia(): void
    {
        // Mi extra va después de mi turno de día, y el compañero también trabaja ese día: cada uno tiene que seguir con el suyo.
        $te = app(TurnoExtraService::class);
        $mia = null;
        for ($i = 0; $i < 30 && ! $mia; $i++) {
            [$f, $t] = $this->diaTrabajo(self::YO, $this->dia(40), $i);
            if ($t === 'dia' && $te->validar($f, 'extra@18:00-20:00', Policia::find(self::YO))['ok'] && $te->validar($f, 'extra@18:00-20:00', Policia::find(self::DEL_GRUPO))['ok']) {
                $mia = $this->darExtra(self::YO, $f, 'extra@18:00-20:00');
            }
        }
        $this->assertNotNull($mia);
        $f = substr($mia->fecha, 0, 10);
        $suya = $this->darExtra(self::DEL_GRUPO, $this->diaPara(self::CINCO, date('Y-m-d', strtotime("{$f} +3 days"))), self::CINCO);
        $this->assertSame([false, true], array_column($this->como(self::YO)->get("/cambios/asignaciones?fecha={$f}")->json('opciones'), 'esExtra'), 'Salen los dos, el normal y el extra');
        $this->assertSame(['dia'], array_column($this->como(self::DEL_GRUPO)->get("/cambios/asignaciones?fecha={$f}&policia=".self::YO.'&por=normal')->json('opciones'), 'value'));
        $this->assertSame(['extra@18:00-20:00'], array_column($this->como(self::DEL_GRUPO)->get("/cambios/asignaciones?fecha={$f}&policia=".self::YO.'&por=extra')->json('opciones'), 'value'));

        $this->ok(self::YO, '/cambios', $this->datos($mia, $suya));
        $c = $this->ultimo('app_solicitudes_cambio');
        $this->ok(self::DEL_GRUPO, "/cambios/{$c->id}/aceptar");
        $this->ok(self::ADMIN, "/cambios/{$c->id}/aprobar");
        $this->assertSame(['trabajo:dia'], $this->tiposDia(self::YO, $f), 'El turno de día sigue siendo suyo');
        $this->assertEqualsCanonicalizing(['trabajo:dia', 'trabajo:extra@18:00-20:00'], $this->tiposDia(self::DEL_GRUPO, $f), 'El compañero lo hace además del suyo');
        $this->ok(self::ADMIN, "/cambios/{$c->id}/cancelar");
        $this->assertEqualsCanonicalizing(['trabajo:dia', 'trabajo:extra@18:00-20:00'], $this->tiposDia(self::YO, $f));
    }

    public function test_03_las_sugerencias_van_emparejadas(): void
    {
        [$mia, $suya] = $this->extras(desde: 70);
        $r = $this->sugerencias($mia);
        $this->assertTrue($r['ok']);
        $this->assertTrue($r['esExtra']);
        $this->assertTrue(collect($r['items'])->contains(fn ($i) => $i['fecha'] === substr($suya->fecha, 0, 10) && $i['turno'] === $suya->turno && $i['destinatarioId'] === self::COMPANERO));
        foreach ($r['items'] as $i) {
            $this->assertNotNull(TurnoExtraService::plazaDelAgente($i['destinatarioId'], $i['fecha'], $i['turno']), 'Solo turnos extra');
        }

        // Lo que se sugiere se puede enviar de verdad.
        $item = collect($r['items'])->firstWhere('fecha', substr($suya->fecha, 0, 10));
        app(CambioTurnoService::class)->comprobarManual(Policia::find(self::ADMIN), self::YO, $item['destinatarioId'], substr($mia->fecha, 0, 10), $mia->turno, $item['fecha'], $item['turno']);

        // Cediendo uno normal no sale ningún extra.
        [$f, $t] = $this->diaTrabajo(self::YO, $this->dia(70));
        $normal = $this->como(self::YO)->get("/cambios/sugerencias?fecha={$f}&turno={$t}")->json();
        $this->assertFalse($normal['esExtra']);
        $this->assertNotEmpty($normal['items']);
        foreach ($normal['items'] as $i) {
            $this->assertNull(TurnoExtraService::plazaDelAgente($i['destinatarioId'], $i['fecha'], $i['turno']), 'Solo turnos normales');
        }

        // Si el compañero no puede hacer el mío (ese día está de vacaciones), no sale.
        DB::table('app_solicitudes_vacaciones')->insert(['id' => 9001, 'solicitante_id' => self::COMPANERO, 'anio' => (int) substr($mia->fecha, 0, 4), 'mes' => (int) substr($mia->fecha, 5, 2), 'fecha_inicio' => $mia->fecha, 'fecha_fin' => $mia->fecha, 'estado' => 'aprobada', 'creado_en' => now()]);
        $this->assertFalse(collect($this->sugerencias($mia)['items'])->contains('destinatarioId', self::COMPANERO));
        DB::table('app_solicitudes_vacaciones')->where('id', 9001)->delete();
    }

    public function test_04_un_extra_por_uno_normal_no_se_puede(): void
    {
        [$mia] = $this->extras(desde: 95);
        [$f, $t] = $this->diaTrabajo(self::COMPANERO, $this->dia(95));
        $normal = (object) ['policia_asignado_id' => self::COMPANERO, 'fecha' => $f, 'turno' => $t];
        $this->assertStringContainsString('Un turno extra solo se puede cambiar por otro turno extra', $this->rechazado(self::YO, '/cambios', $this->datos($mia, $normal)));
        $r = $this->como(self::YO)->get("/cambios/asignaciones?fecha={$f}&policia=".self::COMPANERO.'&por=extra')->json();
        $this->assertSame([], $r['opciones']);
        $this->assertStringContainsString('el Nº 106 tiene un turno normal. Un turno extra solo se puede cambiar por otro turno extra.', $r['mensaje']);

        $libre = $this->diaLibre(self::COMPANERO, $this->dia(95));
        $this->assertStringContainsString('libra. Un turno extra solo', $this->como(self::YO)->get("/cambios/asignaciones?fecha={$libre}&policia=".self::COMPANERO.'&por=extra')->json('mensaje'));

        // Al revés: cedo uno normal y el compañero tiene un extra.
        $fMia = substr($mia->fecha, 0, 10);
        $this->assertStringContainsString('Un turno normal solo se puede cambiar por otro turno normal', $this->rechazado(self::COMPANERO, '/cambios',
            ['destinatario_id' => self::YO, 'fecha_solicitante' => $f, 'turno_solicitante' => $t, 'fecha_destinatario' => $fMia, 'turno_destinatario' => $mia->turno]));

        // A mano, igual.
        $this->assertStringContainsString('Un turno extra solo se puede cambiar por otro turno extra', $this->rechazado(self::ADMIN, '/cambios/manual/revisar',
            ['solicitante_id' => self::YO] + $this->datos($mia, $normal)));
    }

    public function test_05_los_de_otro_municipio_no_se_cambian(): void
    {
        $f = $this->diaPara(self::CINCO, $this->dia(110));
        $t = DB::table('turnos_municipales')->insertGetId(['municipio' => 'Muro', 'fecha_inicio' => $f, 'fecha_fin' => $f, 'hora_inicio' => '10:00', 'hora_fin' => '15:00', 'activo' => true]);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $t, 'policia_id' => self::YO, 'estado' => 'asignado', 'inscrito_en' => now(), 'asignado_en' => now()]);
        $r = $this->como(self::YO)->get("/cambios/asignaciones?fecha={$f}")->json();
        $this->assertSame([], $r['opciones']);
        $this->assertStringContainsString('es un turno extra en Muro. Los turnos extra de otro municipio no se pueden cambiar.', $r['mensaje']);

        // Y cuenta para el descanso: no puedo recibir otro extra a esas horas.
        $suya = $this->darExtra(self::COMPANERO, $f, 'extra@12:00-16:00');
        $mia = $this->darExtra(self::YO, $this->diaPara(self::CINCO, date('Y-m-d', strtotime("{$f} +3 days"))), self::CINCO);
        $this->assertStringContainsString('Muro', $this->rechazado(self::YO, '/cambios', $this->datos($mia, $suya)));
        $this->assertFalse(collect($this->sugerencias($mia)['items'])->contains('fecha', $f));
        DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $t)->delete();
        DB::table('turnos_municipales')->where('id', $t)->delete();
    }

    public function test_06_a_mano_y_si_se_le_quita_la_plaza_no_se_deshace(): void
    {
        [$mia, $suya] = $this->extras(desde: 130);
        $datos = ['solicitante_id' => self::YO] + $this->datos($mia, $suya);
        $this->como(self::ADMIN)->post('/cambios/manual/revisar', $datos)->assertOk()->assertSee('Es un cambio de un turno extra por otro')->assertSee('Deja de sumar 12 h');
        $this->ok(self::ADMIN, '/cambios/manual', $datos);
        $c = $this->ultimo('app_solicitudes_cambio');
        $this->assertSame([CambioTurnoService::TIPO_EXTRA, 'aprobada'], [$c->tipo, $c->estado]);
        $this->assertSame([self::COMPANERO, self::YO], [$this->dueno($mia), $this->dueno($suya)]);

        // Con la hoja de horas ya enviada no se deshace.
        $hoja = DB::table('app_hojas_horas_extra')->insertGetId(['id' => 9001, 'origen' => 'local', 'referencia_id' => $mia->id, 'policia_id' => self::COMPANERO, 'fecha' => $mia->fecha, 'estado' => 'enviada', 'datos' => '{}', 'creado_en' => now()]);
        $this->assertStringContainsString('ya ha enviado la hoja de horas', $this->rechazado(self::ADMIN, "/cambios/{$c->id}/cancelar"));
        DB::table('app_hojas_horas_extra')->where('id', $hoja ?: 9001)->delete();

        // Si al que lo recibió se le quita, tampoco, y no se toca nada.
        app(TurnoExtraService::class)->desasignar(Policia::find(self::ADMIN), (int) $mia->id);
        $this->assertStringContainsString('no se puede deshacer el cambio', $this->rechazado(self::ADMIN, "/cambios/{$c->id}/cancelar"));
        $this->assertSame(self::YO, $this->dueno($suya));
        $this->assertSame('aprobada', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'));
    }

    public function test_07_si_el_extra_cambia_antes_de_aprobarlo_no_se_aplica(): void
    {
        [$mia, $suya] = $this->extras(desde: 150);
        $this->ok(self::YO, '/cambios', $this->datos($mia, $suya));
        $c = $this->ultimo('app_solicitudes_cambio');
        $this->ok(self::COMPANERO, "/cambios/{$c->id}/aceptar");
        app(TurnoExtraService::class)->desasignar(Policia::find(self::ADMIN), (int) $suya->id);
        $this->assertStringContainsString('ya no coinciden', $this->rechazado(self::ADMIN, "/cambios/{$c->id}/aprobar"));
        $this->assertSame(self::YO, $this->dueno($mia));
        $this->assertSame('pendiente_aprobaciones', DB::table('app_solicitudes_cambio')->where('id', $c->id)->value('estado'));
    }

    public function test_08_de_baja_despues_del_cambio_el_extra_queda_libre_y_no_vuelve_al_otro(): void
    {
        [$mia, $suya] = $this->extras(desde: 165);
        $this->ok(self::ADMIN, '/cambios/manual', ['solicitante_id' => self::YO] + $this->datos($mia, $suya));
        $f = substr($mia->fecha, 0, 10);
        $antes = $this->tiposDia(self::YO, $f);
        $this->ok(self::ADMIN, '/bajas', ['policia_id' => self::COMPANERO, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Prueba']);
        $this->assertSame(0, $this->dueno($mia), 'La plaza queda libre');
        $this->assertSame($antes, $this->tiposDia(self::YO, $f), 'Ni vuelve a quien la cedió');
    }
}
