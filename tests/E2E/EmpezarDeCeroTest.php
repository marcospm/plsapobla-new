<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;

/** La migración que borra todos los turnos extra, bajas y vacaciones deja el cuadrante como estaba sin ellos. */
class EmpezarDeCeroTest extends E2ETestCase
{
    public function test_borra_turnos_extra_bajas_y_vacaciones_y_el_cuadrante_vuelve_a_como_estaba(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);

        // Baja aprobada, vacaciones aprobadas y unas vacaciones pendientes.
        [$fBaja, $tBaja] = $this->diaTrabajo(5, $this->dia(20));
        $this->ok(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $fBaja, 'fecha_fin' => $fBaja, 'motivo' => 'Baja médica']);
        [$fVac, $tVac] = $this->diaTrabajo(6, $this->dia(70));
        $this->ok(1, '/vacaciones/planificacion', ['policia_id' => 6, 'fecha_inicio' => $fVac, 'fecha_fin' => $fVac]);
        [$fPend] = $this->diaTrabajo(7, $this->dia(80));
        $this->ok(7, '/vacaciones', ['fecha_inicio' => $fPend, 'fecha_fin' => $fPend]);
        $this->assertSame(['baja:'.$tBaja], $this->tiposDia(5, $fBaja));
        $this->assertSame(['vacaciones:'.$tVac], $this->tiposDia(6, $fVac));

        // Turno extra de Sa Pobla asignado en un día libre del agente (como lo deja la app), uno abierto y uno de otro municipio.
        $fExtra = $this->diaLibre(3, $this->dia(30));
        $cuad = (int) DB::table('app_cuadrantes')->where('policia_id', 3)->where('fecha_inicio', '<=', $fExtra)->where('fecha_fin', '>=', $fExtra)->value('id');
        DB::table('app_cuadrante_dias')->where('cuadrante_id', $cuad)->where('fecha', $fExtra)->update(['tipo' => 'trabajo', 'turno' => 'dia']);
        $vid = DB::table('app_vacantes')->insertGetId(['fecha' => $fExtra, 'turno' => 'dia', 'policia_asignado_id' => 3, 'creado_por_id' => 1, 'creado_en' => now()]);
        DB::table('app_hojas_horas_extra')->insert(['origen' => 'local', 'referencia_id' => $vid, 'policia_id' => 3, 'fecha' => $fExtra, 'estado' => 'borrador', 'creado_en' => now()]);
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->dia(10).'T10:00', 'modalidad' => 'turno12', 'fecha' => $this->dia(40), 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Feria']);
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $this->dia(45), 'fecha_fin' => $this->dia(45), 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Concierto', 'inscripcion_hasta' => $this->plazo()]);
        DB::table('app_turnos_extra_preferencias')->insert(['policia_id' => 4, 'fecha' => $this->dia(40), 'turno' => 'dia', 'orden' => 1]);
        $this->assertSame(['trabajo:dia'], $this->tiposDia(3, $fExtra));

        (require database_path('migrations/2026_12_16_111953_borrar_turnos_extra_bajas_y_vacaciones_para_empezar_de_cero.php'))->up();

        foreach (['app_vacantes', 'turnos_municipales', 'turnos_municipales_inscripciones', 'app_turnos_extra_preferencias', 'app_hojas_horas_extra', 'app_solicitudes_baja', 'app_solicitudes_vacaciones'] as $tabla) {
            $this->assertSame(0, DB::table($tabla)->count(), "{$tabla} debía quedar vacía");
        }
        $this->assertSame(['trabajo:'.$tBaja], $this->tiposDia(5, $fBaja), 'El día de baja vuelve a su turno');
        $this->assertSame(['trabajo:'.$tVac], $this->tiposDia(6, $fVac), 'El día de vacaciones vuelve a su turno');
        $this->assertSame(['libre'], $this->tiposDia(3, $fExtra), 'El día de turno extra vuelve a libre');
        $this->assertSame(0, DB::table('app_cuadrante_dias')->whereIn('tipo', ['baja', 'vacaciones'])->count());

        // La app sigue funcionando con todo vacío.
        $this->puedeVer(1, '/turnos-extra');
        $this->puedeVer(1, '/bajas');
        $this->puedeVer(1, '/vacaciones');
        $this->puedeVer(3, '/turnos-extra');
    }
}
