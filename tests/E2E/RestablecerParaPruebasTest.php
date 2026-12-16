<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\CuadranteAdminService;
use Illuminate\Support\Facades\DB;

/**
 * «Restablecer el cuadrante» (Configuraciones → Pruebas): con una suma sencilla, el cuadrante vuelve a como se generó
 * y se borran cambios de turno, bajas, vacaciones, AP, compensaciones, turnos extra y ajustes a mano.
 */
class RestablecerParaPruebasTest extends E2ETestCase
{
    /** @var array<string, string> 'policia|fecha' => días tal como se generaron */
    private static array $original = [];

    private const TABLAS = ['app_solicitudes_cambio', 'app_solicitudes_baja', 'app_solicitudes_vacaciones', 'app_solicitudes_ap', 'app_solicitudes_compensacion',
        'app_vacantes', 'app_turnos_extra_preferencias', 'turnos_municipales', 'turnos_municipales_inscripciones'];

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
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $this->dia(45), 'fecha_fin' => $this->dia(45), 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Concierto']);
        DB::table('app_turnos_extra_preferencias')->insert(['policia_id' => 4, 'fecha' => $fExtra, 'turno' => 'dia', 'orden' => 1]);
        $fAjuste = $this->diaLibre(2, $this->dia(70));
        app(CuadranteAdminService::class)->aplicarAjuste(Policia::find(1), 2, $fAjuste, 'doble', 'Prueba', true);
        $this->assertNotEquals(self::$original, $this->foto(), 'El cuadrante tiene cambios');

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
        foreach (self::TABLAS as $tabla) {
            $this->assertSame(0, DB::table($tabla)->count(), "{$tabla} debía quedar vacía");
        }
        $this->assertSame(0, DB::table('app_hojas_horas_extra')->whereIn('origen', ['local', 'municipal'])->count());
        $this->assertSame(self::$original, $this->foto(), 'El cuadrante vuelve a ser exactamente el generado');
        $this->assertNull(app(CuadranteAdminService::class)->ajuste(2, $fAjuste), 'Sin ajustes a mano');
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'restablecer_pruebas')->exists(), 'Queda en la auditoría');

        // La suma solo vale una vez.
        $this->rechazado(1, '/configuraciones/restablecer', ['suma' => '0']);

        // La app sigue funcionando.
        foreach (['/cuadrante', '/turnos-extra', '/bajas', '/vacaciones', '/cambios', '/ap'] as $url) {
            $this->puedeVer(1, $url);
        }
    }
}
