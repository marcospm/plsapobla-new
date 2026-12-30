<?php

namespace Tests\E2E;

use App\Support\Reglas;
use Illuminate\Support\Facades\DB;

/**
 * Mejoras para quien gestiona el cuadrante: inicio con dotación y alertas, «Deshacer» tras aprobar, dotación y
 * festivos en los cambios de turno, motivos de rechazo configurables, totales y panel de cada celda del cuadrante,
 * ajuste con contexto y de varios días a la vez, auditoría filtrada, descargas CSV y notificaciones agrupadas.
 */
class MejorasGestionTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const COMPANERO = 5;

    private static string $festivo = '';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        // Con 4 por turno como mínimo, todos los turnos van cortos: hay dotación baja que enseñar.
        [self::$festivo] = $this->diaTrabajo(self::AGENTE, $this->dia(15));
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 4], 'cambiosTurno' => ['requiereAprobacionResponsable' => true],
            'diasEspeciales' => [['fecha' => self::$festivo, 'tipo' => 'festivo', 'etiqueta' => 'Sant Antoni']]]);
    }

    public function test_01_el_inicio_de_quien_gestiona_enseña_dotacion_alertas_y_numeros(): void
    {
        $html = $this->puedeVer(1, '/inicio')->getContent();
        $this->assertStringContainsString('Dotación: hoy y próximos días', $html);
        $this->assertStringContainsString('dotacion-bajo', $html, 'Con mínimo 4 los turnos salen bajo mínimo');
        $this->assertStringNotContainsString('dotacion-justo', $html, 'En Inicio solo hay verde (llega al mínimo) y rojo (no llega)');
        $this->assertStringContainsString('4 o más', $html);
        $this->assertStringContainsString('menos de 4', $html);
        $this->assertStringContainsString('class="alertas-gestion"', $html);
        $this->assertStringContainsString('crearFecha=', $html, 'El turno bajo mínimo lleva a crear el turno extra');

        $agente = $this->puedeVer(self::AGENTE, '/inicio')->getContent();
        $this->assertStringNotContainsString('Dotación: hoy y próximos días', $agente, 'El agente no ve el panel de dotación');
        $this->assertStringNotContainsString('class="alertas-gestion"', $agente);
    }

    public function test_02_al_aprobar_un_ap_se_puede_deshacer(): void
    {
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(5));
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Gestiones']);
        $id = $this->ultimo('app_solicitudes_ap')->id;
        $this->assertStringContainsString('acceso-num', $this->puedeVer(2, '/inicio')->getContent(), 'El responsable ve el número de lo que espera');

        $r = $this->como(1)->post("/ap/{$id}/aprobar");
        $deshacer = session('deshacer');
        $this->assertIsArray($deshacer, 'Tras aprobar sale «Deshacer»');
        $this->assertStringEndsWith("/ap/{$id}/cancelar", $deshacer['url']);
        $this->como(1)->get($r->headers->get('Location'))->assertSee('alert-deshacer', false);

        $this->ok(1, $deshacer['url'], $deshacer['campos']);
        $this->assertSame('cancelada', DB::table('app_solicitudes_ap')->where('id', $id)->value('estado'));
        $this->assertContains('trabajo:'.$t, $this->tiposDia(self::AGENTE, $f), 'El día vuelve a ser de trabajo');
    }

    public function test_03_el_cambio_enseña_festivo_y_dotacion_si_se_acepta(): void
    {
        $id = $this->pedirCambio(self::$festivo);
        $this->assertNotNull($id, 'Hace falta un cambio que toque el festivo');

        foreach ([self::AGENTE, self::COMPANERO, 1, 2] as $quien) {
            $html = $this->puedeVer($quien, "/cambios/{$id}")->getContent();
            $this->assertStringContainsString('★', $html, "Nº {$quien} ve la marca de festivo");
            $this->assertStringContainsString('Sant Antoni', $html, "Nº {$quien} ve el nombre del festivo");
        }
        $this->assertStringContainsString('Sant Antoni', $this->puedeVer(self::AGENTE, '/cambios')->getContent(), 'También en la lista');

        $admin = $this->puedeVer(1, "/cambios/{$id}")->getContent();
        $this->assertStringContainsString('Policías en cada turno con el cambio', $admin);
        $this->assertStringNotContainsString('Policías en cada turno con el cambio', $this->puedeVer(self::AGENTE, "/cambios/{$id}")->getContent(), 'Quien lo pide no ve la dotación');
        $this->ok(1, "/cambios/{$id}/cancelar", ['motivo' => 'Fin de la prueba']);
    }

    public function test_04_los_motivos_de_rechazo_se_configuran_y_salen_al_rechazar(): void
    {
        $this->guardarReglas(['motivosRechazo' => ['No hay dotación suficiente', 'Fuera de plazo']]);
        $this->assertStringContainsString('name="motivos_rechazo"', $this->puedeVer(1, '/configuraciones')->getContent(), 'Se editan en Configuraciones');
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(25));
        $this->ok(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Viaje']);
        $html = $this->puedeVer(1, '/ap/'.$this->ultimo('app_solicitudes_ap')->id)->getContent();
        $this->assertStringContainsString('motivo-rapido', $html);
        $this->assertStringContainsString('No hay dotación suficiente', $html);
        $this->assertStringContainsString('Fuera de plazo', $html);
    }

    public function test_05_el_cuadrante_tiene_totales_y_cada_celda_abre_su_panel(): void
    {
        $mes = substr(self::$festivo, 0, 7);
        $html = $this->puedeVer(1, "/cuadrante?mes={$mes}")->getContent();
        $this->assertStringContainsString('class="cuadrante-totales"', $html);
        $this->assertStringContainsString('total-bajo', $html);
        $this->assertStringContainsString('id="panel-celda"', $html);
        $this->assertStringContainsString('js-celda', $html);
        $this->assertStringContainsString('crearTurno=', $html, 'Desde el cuadrante se sigue pudiendo crear el turno extra');

        $agente = $this->puedeVer(self::AGENTE, "/cuadrante?mes={$mes}")->getContent();
        $this->assertStringContainsString('dia-dotacion-link', $html, 'Quien gestiona ve los avisos «!»');
        $this->assertStringContainsString('class="cuadrante-totales"', $agente, 'El agente ve los totales (p. ej. 2/3)');
        $this->assertStringContainsString('total-bajo', $agente);
        $this->assertStringNotContainsString('dia-dotacion-', $agente, 'Pero no los avisos «!» de dotación');
        $this->assertStringNotContainsString('leyenda-dotacion', $agente);
        $supervisor = $this->puedeVer(2, "/cuadrante?mes={$mes}")->getContent();
        $this->assertMatchesRegularExpression('/dia-dotacion-(link|marca)/', $supervisor, 'El supervisor ve los avisos «!»');
        // Cualquier agente ve el detalle del día de otro, sin nada de gestión.
        $this->assertStringContainsString('id="panel-celda"', $agente);
        $this->assertMatchesRegularExpression('/class="celda-enlace js-celda" data-policia="5"[^>]*data-detalle="(Día|Tarde) \(/', $agente);
        foreach (['panel-celda-acciones', 'id="pc-', 'data-computo'] as $gestion) {
            $this->assertStringNotContainsString($gestion === 'id="pc-' ? 'id="pc-turno"' : 'class="'.$gestion, $agente);
        }
        $this->assertStringNotContainsString('id="pc-historial"', $agente);
        $this->assertDoesNotMatchRegularExpression('/data-computo="/', $agente);

        // Historial del día: solo quien puede ajustar.
        $this->como(self::AGENTE)->getJson('/cuadrantes/ajuste/historial?policia='.self::AGENTE.'&fecha='.self::$festivo)->assertForbidden();
        $this->como(1)->getJson('/cuadrantes/ajuste/historial?policia='.self::AGENTE.'&fecha='.self::$festivo)->assertOk()->assertJsonStructure(['items']);
    }

    public function test_06_el_ajuste_enseña_los_dias_de_alrededor_la_dotacion_y_su_historial(): void
    {
        [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(40));
        $html = $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}")->getContent();
        $this->assertStringContainsString('Sus días alrededor', $html);
        $this->assertSame(7, substr_count((string) str($html)->after('class="mini-cuadrante"')->before('</table>'), '<th>'), '3 días antes, el día y 3 después');
        $this->assertStringContainsString('id="aj-impacto"', $html);
        $this->assertStringContainsString('"dia":', $html);

        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'libre', 'motivo' => 'Prueba de historial']);
        $items = $this->como(1)->getJson('/cuadrantes/ajuste/historial?policia='.self::AGENTE."&fecha={$f}")->json('items');
        $this->assertNotEmpty($items);
        $this->assertStringContainsString('Libre', $items[0]['texto']);
        $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}")->assertSee('Historial de este día (1)');
    }

    public function test_07_se_ajustan_varios_dias_y_agentes_de_una_vez(): void
    {
        $desde = $this->dia(50);
        $hasta = $this->dia(52);
        $this->rechazado(self::AGENTE, '/cuadrantes/ajuste/varios', ['policias' => [4], 'desde' => $desde, 'hasta' => $hasta, 'modo' => 'libre']);
        $this->rechazado(1, '/cuadrantes/ajuste/varios', ['policias' => [4], 'desde' => $hasta, 'hasta' => $desde, 'modo' => 'libre']);
        $this->rechazado(1, '/cuadrantes/ajuste/varios', ['desde' => $desde, 'hasta' => $hasta, 'modo' => 'libre']);

        $antes = DB::table('app_auditoria')->where('accion', 'ajuste_libre')->count();
        $this->ok(1, '/cuadrantes/ajuste/varios', ['policias' => [4, 6], 'desde' => $desde, 'hasta' => $hasta, 'modo' => 'libre', 'motivo' => 'Curso']);
        $this->assertStringContainsString('6 días cambiados', $this->ultimoAviso);
        foreach ([4, 6] as $pid) {
            foreach ([$desde, $this->dia(51), $hasta] as $f) {
                $this->assertSame(['libre'], $this->tiposDia($pid, $f), "Nº {$pid} el {$f}");
            }
        }
        $this->assertSame($antes + 6, DB::table('app_auditoria')->where('accion', 'ajuste_libre')->count(), 'Cada día queda en la auditoría');
    }

    public function test_08_la_auditoria_filtra_por_agente_enlaza_y_se_descarga(): void
    {
        $html = $this->puedeVer(1, '/auditoria?agente='.self::AGENTE)->getContent();
        $this->assertStringContainsString('Ver el día en el cuadrante', $html, 'El ajuste enlaza a su día');
        $this->assertStringNotContainsString('Curso', $html, 'Lo de otros agentes no sale');
        $this->assertStringContainsString('Curso', $this->puedeVer(1, '/auditoria?agente=4')->getContent());

        $csv = $this->como(1)->get('/auditoria?agente=4&formato=csv');
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $texto = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $texto, 'Con BOM para Excel');
        $this->assertStringContainsString('Cuándo;Acción;Quién;Agente', $texto);
        $this->assertStringContainsString('Curso', $texto);
        $this->noPuedeVer(self::AGENTE, '/auditoria?formato=csv');
    }

    public function test_09_reportes_balance_y_prioridad_se_descargan_en_csv(): void
    {
        foreach (['/reportes/balance-servicios?formato=csv' => 'Prioridad;Nº;Nombre', '/prioridad?formato=csv' => 'Prioridad;Nº;Nombre',
            '/reportes/turnos-extra?formato=csv' => 'Fecha;Lugar;Detalle'] as $url => $cabecera) {
            $r = $this->como(1)->get($url);
            $r->assertOk();
            $this->assertStringContainsString($cabecera, $r->streamedContent(), $url);
        }
        $this->assertStringContainsString('Descargar CSV', $this->puedeVer(1, '/prioridad')->getContent());
    }

    public function test_10_notificaciones_agrupadas_por_dia_y_filtro_sin_leer(): void
    {
        DB::table('app_notificaciones')->where('user_id', self::AGENTE)->delete();
        DB::table('app_notificaciones')->insert([
            ['id' => 'n-prueba-1', 'user_id' => self::AGENTE, 'type' => 'info', 'priority' => 'normal', 'message' => 'Aviso de AP sin leer', 'hash' => '/ap/1', 'created_at' => now(), 'read' => false],
            ['id' => 'n-prueba-2', 'user_id' => self::AGENTE, 'type' => 'info', 'priority' => 'normal', 'message' => 'Aviso de cambio leído', 'hash' => '/cambios/1', 'created_at' => now()->subDays(3), 'read' => true],
        ]);
        $todas = $this->puedeVer(self::AGENTE, '/notificaciones')->getContent();
        $this->assertStringContainsString('class="notif-grupo-dia"', $todas);
        $this->assertStringContainsString('Hoy', $todas);
        $this->assertStringContainsString('Aviso de cambio leído', $todas);
        $this->assertStringContainsString('Sin leer <span class="chip-num">1</span>', $todas);

        $nuevas = $this->puedeVer(self::AGENTE, '/notificaciones?ver=nuevas')->getContent();
        $this->assertStringContainsString('Aviso de AP sin leer', $nuevas);
        $this->assertStringNotContainsString('Aviso de cambio leído', $nuevas);

        $cambios = $this->puedeVer(self::AGENTE, '/notificaciones?tipo=cambios')->getContent();
        $this->assertStringContainsString('Aviso de cambio leído', $cambios);
        $this->assertStringNotContainsString('Aviso de AP sin leer', $cambios);
    }

    public function test_11_eliminar_un_agente_se_hace_desde_su_ficha(): void
    {
        $this->assertStringNotContainsString('policias/7/eliminar', $this->puedeVer(1, '/policias')->getContent(), 'Ya no está en la lista');
        $ficha = $this->puedeVer(1, '/policias/7')->getContent();
        $this->assertStringContainsString('Zona peligrosa', $ficha);
        $this->assertStringContainsString('Eliminar usuario', $ficha);
        $this->assertStringNotContainsString('Zona peligrosa', $this->puedeVer(1, '/policias/1')->getContent(), 'No te puedes eliminar a ti mismo');
    }

    public function test_12_especialidades_con_buscador_chips_y_activas_primero(): void
    {
        $this->assertStringContainsString('Crea la primera', $this->puedeVer(1, '/especialidades')->getContent());

        $this->ok(1, '/especialidades', ['codigo' => 'zeta', 'nombre' => 'Zeta inactiva']);
        $zeta = (int) $this->ultimo('app_especialidades')->id;
        $this->ok(1, "/especialidades/{$zeta}", ['codigo' => 'zeta', 'nombre' => 'Zeta inactiva', 'descripcion' => '']);
        $this->ok(1, '/especialidades', ['codigo' => 'viogen', 'nombre' => 'VioGén', 'descripcion' => 'Violencia de género']);
        $viogen = (int) $this->ultimo('app_especialidades')->id;
        $r = $this->post("/especialidades/{$viogen}/asignar", ['policia_id' => self::AGENTE]);
        $r->assertRedirect(route('especialidades.index').'#esp-'.$viogen);

        $html = $this->puedeVer(1, '/especialidades')->getContent();
        $this->assertStringContainsString('data-esp-buscar', $html);
        $this->assertStringContainsString('esp-chip', $html, 'Los agentes salen como chips con su botón de quitar');
        $this->assertStringContainsString('Añadir a todos', $html);
        $this->assertLessThan(strpos($html, 'id="esp-'.$zeta.'"'), strpos($html, 'id="esp-'.$viogen.'"'), 'Las activas van antes que las inactivas');
        $this->assertStringContainsString('Inactiva', $html);
        $this->assertStringContainsString('Eliminar especialidad', $html, 'Eliminar queda dentro de «Editar»');
    }

    public function test_13_retirar_cuota_propia_deja_la_de_la_plantilla(): void
    {
        $general = app(Reglas::class);
        DB::table('policias')->where('id', self::AGENTE)->update(['dias_ap_defecto' => 9, 'dias_por_bloque' => 3, 'bloques_anuales_defecto' => 4]);
        $anio = (int) date('Y');
        DB::table('app_cuotas')->updateOrInsert(['policia_id' => self::AGENTE, 'anio' => $anio], ['id' => 9001, 'dias_ap' => 9, 'dias_vacaciones' => 12]);

        $this->assertStringContainsString('Cuota propia', $this->puedeVer(1, '/policias')->getContent());
        $this->assertStringContainsString('Retirar cuota propia', $this->puedeVer(1, '/policias/'.self::AGENTE)->getContent());
        $this->rechazado(self::AGENTE, '/policias/'.self::AGENTE.'/quitar-cuota-propia');

        $this->ok(1, '/policias/'.self::AGENTE.'/quitar-cuota-propia');
        $p = DB::table('policias')->where('id', self::AGENTE)->first();
        $this->assertNull($p->dias_ap_defecto);
        $this->assertNull($p->dias_por_bloque);
        $this->assertNull($p->bloques_anuales_defecto);
        $cuota = DB::table('app_cuotas')->where('policia_id', self::AGENTE)->where('anio', $anio)->first();
        $this->assertSame($general->ap()['diasApDefecto'], (int) $cuota->dias_ap);
        $this->assertSame($general->vacaciones()['diasVacacionesDefecto'], (int) $cuota->dias_vacaciones);
        $this->assertStringNotContainsString('Retirar cuota propia', $this->puedeVer(1, '/policias/'.self::AGENTE)->getContent());
        $fila = collect(explode('<tr', $this->puedeVer(1, '/policias')->getContent()))->first(fn ($tr) => str_contains($tr, '/policias/'.self::AGENTE.'"'));
        $this->assertStringNotContainsString('Cuota propia', (string) $fila);
    }

    /** Pide un cambio del AGENTE al COMPANERO que toca $fecha (el día que cede el agente) y devuelve su id. */
    private function pedirCambio(string $fecha): ?int
    {
        $tSol = collect($this->tiposDia(self::AGENTE, $fecha))->first(fn ($x) => str_starts_with($x, 'trabajo:'));
        if (! $tSol || $this->tiposDia(self::COMPANERO, $fecha) !== ['libre']) {
            return null;
        }
        for ($i = 0; $i < 20; $i++) {
            [$fDest, $tDest] = $this->diaTrabajo(self::COMPANERO, $this->dia(5), $i);
            if ($this->tiposDia(self::AGENTE, $fDest) === ['libre'] && substr($fDest, 0, 4) === substr($fecha, 0, 4)) {
                $this->ok(self::AGENTE, '/cambios', ['destinatario_id' => self::COMPANERO, 'fecha_solicitante' => $fecha, 'turno_solicitante' => substr($tSol, 8),
                    'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest]);

                return (int) $this->ultimo('app_solicitudes_cambio')->id;
            }
        }

        return null;
    }
}
