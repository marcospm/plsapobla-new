<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\CuadranteAdminService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * «Restablecer el cuadrante» (Configuraciones → Pruebas): con una suma sencilla, el cuadrante vuelve a como se generó
 * y se borra todo lo demás; solo se quedan la configuración, los cuadrantes y las fichas de policía.
 */
class RestablecerParaPruebasTest extends E2ETestCase
{
    /** @var array<string, string> 'policia|fecha' => días tal como se generaron */
    private static array $original = [];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        self::$original = $this->foto();
    }

    /** @return array<string, string> */
    private function foto(): array
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->orderBy('d.tipo')->get(['c.policia_id', 'd.fecha', 'd.tipo', 'd.turno'])
            ->groupBy(fn ($d) => $d->policia_id.'|'.substr($d->fecha, 0, 10))
            ->map(fn ($ds) => $ds->map(fn ($d) => $d->tipo.':'.$d->turno)->sort()->implode(','))->sortKeys()->all();
    }

    /** Abre Configuraciones (que enseña la suma) y devuelve el resultado que espera el servidor. */
    private function suma(): int
    {
        $html = $this->como(1)->get('/configuraciones')->assertOk()->getContent();
        $this->assertStringContainsString('Restablecer el cuadrante', $html);
        $this->assertMatchesRegularExpression('/¿Cuánto es \d \+ \d\?/u', $html);

        return (int) session('restablecer_suma');
    }

    public function test_01_con_la_suma_bien_el_cuadrante_vuelve_a_como_se_genero_y_se_borra_todo(): void
    {
        // Baja y vacaciones por la app; AP y compensación marcadas en el cuadrante; un cambio de turno aplicado;
        // un turno extra asignado en un día libre; otro de otro municipio; y un ajuste a mano.
        [$fBaja] = $this->diaTrabajo(5, $this->dia(20));
        $this->ok(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $fBaja, 'fecha_fin' => $fBaja, 'motivo' => 'Baja médica']);
        [$fVac] = $this->diaTrabajo(6, $this->dia(40));
        $this->ok(1, '/vacaciones/planificacion', ['policia_id' => 6, 'fecha_inicio' => $fVac, 'fecha_fin' => $fVac]);
        $cuad = fn (int $pid, string $f) => (int) DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->value('id');
        [$fAp, $tAp] = $this->diaTrabajo(3, $this->dia(25));
        DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad(3, $fAp))->where('fecha', $fAp)->update(['tipo' => 'ap', 'tipo_anterior' => 'trabajo']);
        DB::table('app_solicitudes_ap')->insert(['solicitante_id' => 3, 'fecha' => $fAp, 'turno' => $tAp, 'estado' => 'aprobada']);
        DB::table('app_solicitudes_compensacion')->insert(['solicitante_id' => 4, 'fecha' => $this->dia(30), 'turno' => 'dia', 'estado' => 'pendiente_aprobacion']);
        // Cambio de turno aplicado: el 7 le da su día al 4 (el 7 queda libre y el 4 trabaja).
        [$fCambio, $tCambio] = $this->diaTrabajo(7, $this->dia(50));
        DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad(7, $fCambio))->where('fecha', $fCambio)->update(['tipo' => 'libre', 'turno' => null]);
        DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad(4, $fCambio))->where('fecha', $fCambio)->delete();
        DB::table('app_cuadrante_dias')->insert(['cuadrante_id' => $cuad(4, $fCambio), 'fecha' => $fCambio, 'tipo' => 'trabajo', 'turno' => $tCambio]);
        DB::table('app_solicitudes_cambio')->insert(['solicitante_id' => 7, 'destinatario_id' => 4, 'fecha_solicitante' => $fCambio, 'turno_solicitante' => $tCambio,
            'fecha_destinatario' => $fCambio, 'turno_destinatario' => $tCambio, 'estado' => 'aprobada', 'creado_en' => now()]);
        $fExtra = $this->diaLibre(3, $this->dia(60));
        DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad(3, $fExtra))->where('fecha', $fExtra)->update(['tipo' => 'trabajo', 'turno' => 'dia']);
        DB::table('app_vacantes')->insert(['fecha' => $fExtra, 'turno' => 'dia', 'policia_asignado_id' => 3, 'creado_por_id' => 1, 'creado_en' => now()]);
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $this->dia(45), 'fecha_fin' => $this->dia(45), 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Concierto', 'inscripcion_hasta' => $this->plazo()]);
        DB::table('app_turnos_extra_preferencias')->insert(['policia_id' => 4, 'fecha' => $fExtra, 'turno' => 'dia', 'orden' => 1]);
        [$fAjuste] = $this->diaTrabajo(2, $this->dia(70));
        app(CuadranteAdminService::class)->aplicarAjuste(Policia::find(1), 2, $fAjuste, 'libre', 'Prueba');
        $this->assertNotEquals(self::$original, $this->foto(), 'El cuadrante tiene cambios');

        // Lo demás que también se borra: orden de servicio con su PDF, hoja de servicio, sugerencia y todas las notificaciones.
        Storage::fake('uploads');
        Storage::disk('uploads')->put('ordenes/'.$this->dia(10).'/orden.pdf', '%PDF-prueba');
        DB::table('ordenes_servicio')->insert(['titulo' => 'Orden de prueba', 'fecha' => $this->dia(10), 'archivo_nombre' => 'orden.pdf', 'storage_path' => $this->dia(10).'/orden.pdf']);
        DB::table('app_hojas_servicio')->insert(['fecha' => $this->dia(10), 'turno' => 'dia']);
        DB::table('app_sugerencias')->insert(['autor_id' => 3, 'mensaje' => 'Sugerencia de prueba']);
        DB::table('app_notificaciones')->insert(['id' => 900001, 'user_id' => 3, 'message' => 'Aviso de prueba']);
        DB::table('app_notificaciones')->insert(['id' => 900002, 'user_id' => 4, 'message' => 'Otro aviso', 'read' => true]);
        DB::table('app_solicitudes_leidas')->insert(['policia_id' => 3, 'tipo' => 'ap', 'solicitud_id' => 1, 'leido_en' => now()]);
        DB::table('app_avisos_turno')->insert(['fecha' => $this->dia(10), 'turno' => 'dia', 'tipo' => 'fin', 'destinatarios' => 2, 'enviado_en' => now()]);
        $mensaje = DB::table('app_mensajes_generales')->insertGetId(['titulo' => 'Mensaje de prueba', 'texto' => 'Hola', 'activo' => true, 'autor_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('app_mensajes_generales_leidos')->insert(['mensaje_id' => $mensaje, 'policia_id' => 3, 'leido_en' => now()]);

        // Lo que se queda: fichas (cuota y tutor) y configuración.
        DB::table('app_cuotas')->insert(['id' => 900001, 'policia_id' => 3, 'anio' => 2027, 'dias_ap' => 4]);
        DB::table('app_policia_tutor')->insert(['id' => 900001, 'policia_id' => 4, 'fecha_inicio' => $this->dia(1), 'fecha_fin' => $this->dia(30), 'hora_inicio' => '07:00', 'hora_fin' => '15:00']);
        $policias = DB::table('policias')->count();
        $reglas = json_decode((string) DB::table('cuadrante_app_state')->value('payload'), true)['meta']['rules'];

        // Con la suma mal no se toca nada.
        $this->suma();
        $this->assertStringContainsString('La suma no es correcta', $this->rechazado(1, '/configuraciones/restablecer', ['suma' => '999']));
        $this->assertSame(1, DB::table('app_solicitudes_baja')->count());

        // Un agente no puede.
        $this->como(4)->post('/configuraciones/restablecer', ['suma' => '1']);
        $this->assertSame(1, DB::table('app_solicitudes_baja')->count());

        // Con la suma bien: todo fuera y el cuadrante como se generó.
        $r = $this->ok(1, '/configuraciones/restablecer', ['suma' => (string) $this->suma()]);
        $this->assertStringEndsWith('#cfg-pruebas', (string) $r->headers->get('Location'));
        $this->assertStringContainsString('Cuadrante restablecido', $this->ultimoAviso);
        foreach (array_keys(CuadranteAdminService::TABLAS_RESTABLECER) as $tabla) {
            $this->assertSame(0, DB::table($tabla)->count(), "{$tabla} debía quedar vacía");
        }
        Storage::disk('uploads')->assertMissing('ordenes/'.$this->dia(10).'/orden.pdf');
        $this->assertSame(self::$original, $this->foto(), 'El cuadrante vuelve a ser exactamente el generado');
        $this->assertSame($policias, DB::table('policias')->count(), 'Las fichas de policía se quedan');
        $this->assertSame(1, DB::table('app_cuotas')->where('policia_id', 3)->count(), 'La cuota se queda');
        $this->assertSame(1, DB::table('app_policia_tutor')->where('policia_id', 4)->count(), 'El periodo de tutor se queda');
        $this->assertSame($reglas, json_decode((string) DB::table('cuadrante_app_state')->value('payload'), true)['meta']['rules'], 'La configuración no cambia');
        $this->assertNull(app(CuadranteAdminService::class)->ajuste(2, $fAjuste), 'Sin ajustes a mano');
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'restablecer_pruebas')->exists(), 'Queda en la auditoría');

        // La suma solo vale una vez.
        $this->rechazado(1, '/configuraciones/restablecer', ['suma' => '0']);

        // La app sigue funcionando.
        foreach (['/cuadrante', '/turnos-extra', '/bajas', '/vacaciones', '/cambios', '/ap'] as $url) {
            $this->puedeVer(1, $url);
        }
    }

    public function test_02_lo_marcado_en_no_borrar_se_queda_tambien_en_el_cuadrante(): void
    {
        $this->assertSame(self::$original, $this->foto(), 'Parte del cuadrante tal como se generó');
        $cuad = fn (int $pid, string $f) => (int) DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->value('id');
        $tipoDe = fn (int $pid, string $f) => DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad($pid, $f))->where('fecha', $f)->orderBy('tipo')->pluck('tipo')->implode(',');

        // Se conservan: vacaciones, AP, un cambio de turno aplicado y un ajuste a mano.
        [$fVac] = $this->diaTrabajo(6, $this->dia(40));
        $this->ok(1, '/vacaciones/planificacion', ['policia_id' => 6, 'fecha_inicio' => $fVac, 'fecha_fin' => $fVac]);
        [$fAp, $tAp] = $this->diaTrabajo(3, $this->dia(25));
        DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad(3, $fAp))->where('fecha', $fAp)->update(['tipo' => 'ap', 'tipo_anterior' => 'trabajo']);
        DB::table('app_solicitudes_ap')->insert(['solicitante_id' => 3, 'fecha' => $fAp, 'turno' => $tAp, 'estado' => 'aprobada']);
        [$fCambio, $tCambio] = $this->diaTrabajo(7, $this->dia(50));
        DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad(7, $fCambio))->where('fecha', $fCambio)->update(['tipo' => 'libre', 'turno' => null]);
        DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad(4, $fCambio))->where('fecha', $fCambio)->delete();
        DB::table('app_cuadrante_dias')->insert(['cuadrante_id' => $cuad(4, $fCambio), 'fecha' => $fCambio, 'tipo' => 'trabajo', 'turno' => $tCambio]);
        DB::table('app_solicitudes_cambio')->insert(['solicitante_id' => 7, 'destinatario_id' => 4, 'fecha_solicitante' => $fCambio, 'turno_solicitante' => $tCambio,
            'fecha_destinatario' => $fCambio, 'turno_destinatario' => $tCambio, 'estado' => 'aprobada', 'creado_en' => now()]);
        [$fAjuste] = $this->diaTrabajo(2, $this->dia(70));
        app(CuadranteAdminService::class)->aplicarAjuste(Policia::find(1), 2, $fAjuste, 'libre', 'Prueba');

        // Se borra: una baja y una sugerencia.
        [$fBaja] = $this->diaTrabajo(5, $this->dia(20));
        $this->ok(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $fBaja, 'fecha_fin' => $fBaja, 'motivo' => 'Baja médica']);
        DB::table('app_sugerencias')->insert(['autor_id' => 3, 'mensaje' => 'Sugerencia de prueba']);
        $this->assertSame('baja', $tipoDe(5, $fBaja));

        $despues = $this->foto();
        $this->ok(1, '/configuraciones/restablecer', ['suma' => (string) $this->suma(), 'conservar' => ['vacaciones', 'ap', 'cambios', 'ajustes', 'no-existe']]);
        $this->assertStringContainsString('Sin tocar: Cambios de turno, Vacaciones, AP, Ajustes a mano del cuadrante', $this->ultimoAviso);

        $this->assertSame(1, DB::table('app_solicitudes_vacaciones')->count(), 'Las vacaciones se quedan');
        $this->assertSame(1, DB::table('app_solicitudes_ap')->count(), 'Los AP se quedan');
        $this->assertSame(1, DB::table('app_solicitudes_cambio')->count(), 'Los cambios se quedan');
        $this->assertSame(0, DB::table('app_solicitudes_baja')->count(), 'Las bajas se borran');
        $this->assertSame(0, DB::table('app_sugerencias')->count(), 'Las sugerencias se borran');

        $this->assertSame('vacaciones', $tipoDe(6, $fVac), 'El día de vacaciones sigue en el cuadrante');
        $this->assertSame('ap', $tipoDe(3, $fAp), 'El día de AP sigue en el cuadrante');
        $this->assertSame('libre', $tipoDe(7, $fCambio), 'El cambio sigue aplicado para quien dio el día');
        $this->assertSame('trabajo', $tipoDe(4, $fCambio), 'El cambio sigue aplicado para quien lo recibió');
        $this->assertNotNull(app(CuadranteAdminService::class)->ajuste(2, $fAjuste), 'El ajuste a mano se queda');

        // Lo demás vuelve al ciclo, también el día de la baja.
        $conservados = ["6|{$fVac}", "3|{$fAp}", "7|{$fCambio}", "4|{$fCambio}", "2|{$fAjuste}"];
        $this->assertSame(array_diff_key(self::$original, array_flip($conservados)), array_diff_key($this->foto(), array_flip($conservados)));
        $this->assertSame(array_intersect_key($despues, array_flip($conservados)), array_intersect_key($this->foto(), array_flip($conservados)));
    }
}
