<?php

namespace Tests\E2E;

use App\Services\TurnoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * Pantalla principal de turnos extra: el agente ve sus tres pasos (apúntate, ordena, reparto), sus próximos turnos y
 * los abiertos; quien gestiona ve la gestión aparte (en su pestaña si además hace turnos), con el resumen en cifras.
 */
class PantallaTurnosExtraTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
        $this->guardarReglas(['cuadrante' => ['minPoliciasTurno' => 4], 'turnosExtra' => ['creadoresIds' => [2]]]);
        $this->app->forgetScopedInstances();
        $porCubrir = collect(app(TurnoExtraService::class)->turnosConPocosAgentes())->where('faltan', '>', 0)->filter(fn ($t) => $t['fecha'] >= $this->dia(10))->take(3)->values();
        $this->ok(1, '/turnos-extra/lote', ['turnos' => $porCubrir->map(fn ($t) => "dot|{$t['fecha']}|{$t['turno']}")->all(), 'inscripcion_hasta' => now()->addDays(3)->format('Y-m-d\TH:i')]);
        // Un turno ya asignado al agente 3: sale en «Tus próximos turnos extra confirmados».
        $t = $porCubrir->first();
        DB::table(TurnoExtraService::TABLA)->where('fecha', $t['fecha'])->where('turno', $t['turno'])->limit(1)->update(['policia_asignado_id' => 3]);
    }

    public function test_01_el_agente_ve_sus_pasos_y_no_la_gestion(): void
    {
        $html = $this->puedeVer(3, '/turnos-extra')->getContent();
        foreach (['class="te-que-hacer"', 'Tus próximos turnos extra confirmados', 'Turnos a los que te puedes apuntar', 'Tu orden de preferencia', '¿Cómo se reparten los turnos extra?', 'Todos los turnos convocados'] as $texto) {
            $this->assertStringContainsString($texto, $html);
        }
        foreach (['class="te-pestanas"', 'te-panel-gestion', 'tg-paso', 'id="card-por-cubrir"', 'btn-gestion', 'id="te-agente"'] as $texto) {
            $this->assertStringNotContainsString($texto, $html, "El agente no debía ver «{$texto}»");
        }
    }

    public function test_02_quien_gestiona_y_hace_turnos_tiene_dos_pestanas(): void
    {
        $html = $this->puedeVer(2, '/turnos-extra')->getContent();
        $this->assertStringContainsString('data-te-pestana="agente"', $html);
        $this->assertStringContainsString('data-te-pestana="gestion"', $html);
        $this->assertMatchesRegularExpression('/id="te-panel-agente"[^>]*>/', $html);
        $this->assertDoesNotMatchRegularExpression('/id="te-panel-agente"[^>]*hidden/', $html, 'Empieza en «Mis turnos extra»');
        $this->assertMatchesRegularExpression('/id="te-panel-gestion"[^>]*hidden/', $html);
        $this->assertStringContainsString('class="tg-pasos"', $html);
        $this->assertSame(1, substr_count($html, 'Todos los turnos convocados'), 'La lista de todos va solo en «Gestión»');

        // Con filtros (o desde el aviso de dotación) se abre en «Gestión».
        $filtrado = $this->puedeVer(2, '/turnos-extra?estado=abierto')->getContent();
        $this->assertMatchesRegularExpression('/id="te-panel-agente"[^>]*hidden/', $filtrado);
        $this->assertDoesNotMatchRegularExpression('/id="te-panel-gestion"[^>]*hidden/', $filtrado);
    }

    public function test_03_el_administrador_solo_ve_la_gestion(): void
    {
        $html = $this->puedeVer(1, '/turnos-extra')->getContent();
        $this->assertStringNotContainsString('class="te-pestanas"', $html);
        $this->assertStringNotContainsString('te-que-hacer', $html);
        $this->assertStringContainsString('data-te-paso="2" data-n="2"', $html, 'Dos turnos abiertos en el paso 2');
        $this->assertStringContainsString('Crear un turno extra a mano', $html);
        // Tiene su propio recuadro debajo de los tres pasos, y el municipio se elige de la lista, con Sa Pobla puesto.
        $this->assertStringContainsString('id="te-crear-mano"', $html);
        $this->assertStringContainsString('<option value="Sa Pobla" selected>', $html);
        foreach (['Muro', 'Alcúdia', 'Santa Margalida', 'Palma'] as $municipio) {
            $this->assertStringContainsString('<option value="'.$municipio.'" >', $html);
        }
        // El paso 1 dice cuántos policías faltan en total, además de en cuántos turnos.
        $faltan = collect(app(TurnoExtraService::class)->turnosPorCubrir())->where('pendientes', '>', 0);
        $this->assertGreaterThan(1, $faltan->count());
        $this->assertStringContainsString('Faltan '.$faltan->sum('pendientes').' policías en '.$faltan->count().' turnos', $html);
    }

    /** Se entra por la portada; cada enlace, filtro o error abre su vista, y solo una. */
    public function test_03b_solo_se_ve_una_vista_de_la_gestion(): void
    {
        $visibles = function (string $html): array {
            preg_match_all('/<section data-te-vista="(\w+)"[^>]*>/', $html, $m, PREG_SET_ORDER);
            $this->assertCount(5, $m);

            return collect($m)->reject(fn ($s) => str_contains($s[0], ' hidden'))->pluck(1)->values()->all();
        };
        $this->assertSame(['inicio'], $visibles($this->puedeVer(1, '/turnos-extra')->getContent()));
        $this->assertSame(['consultar'], $visibles($this->puedeVer(1, '/turnos-extra?estado=abierto')->getContent()));
        $this->assertSame(['mano'], $visibles($this->puedeVer(1, '/turnos-extra?crearFecha='.$this->dia(20))->getContent()));
        foreach (['/turnos-extra/lote' => ['publicar', 'turnos'], '/turnos-extra/lote/plazo' => ['abiertos', 'plazo_turnos']] as $url => [$vista, $campo]) {
            $r = $this->como(1)->post($url, [$campo => ['tur|2000-01-01|dia']]);
            $this->assertSame([$vista], $visibles($this->como(1)->get((string) $r->headers->get('Location'))->assertOk()->getContent()));
        }
    }

    /** El turno de otro municipio con el plazo terminado también cuenta como «por repartir» y sale en el reparto. */
    public function test_03c_otro_municipio_con_el_plazo_terminado_sale_por_repartir(): void
    {
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $this->dia(30), 'fecha_fin' => $this->dia(30), 'hora_inicio' => '10:00', 'hora_fin' => '14:00',
            'plazas' => 1, 'motivo' => 'Fira', 'inscripcion_hasta' => $this->plazo()]);
        $t = $this->ultimo('turnos_municipales');
        $this->assertStringContainsString('data-te-paso="3" data-n="0"', $this->puedeVer(1, '/turnos-extra')->getContent());
        DB::table('turnos_municipales')->where('id', $t->id)->update(['inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() - 60)]);
        $this->assertStringContainsString('data-te-paso="3" data-n="1"', $this->puedeVer(1, '/turnos-extra')->getContent());
        $this->puedeVer(1, '/turnos-extra/reparto')->assertSee('En Muro')->assertDontSee('Turnos de otros municipios');
        DB::table('turnos_municipales')->where('id', $t->id)->delete();
    }

    /** «Inscripción» separa los que siguen en plazo de los que ya lo tienen cerrado, y se suma a los demás filtros. */
    public function test_03d_se_filtra_por_el_periodo_de_inscripcion(): void
    {
        $libres = DB::table(TurnoExtraService::TABLA)->whereNull('policia_asignado_id')->orderBy('fecha')->get(['fecha', 'turno', 'inscripcion_hasta']);
        $cerrado = $libres->last();
        $grupo = fn () => DB::table(TurnoExtraService::TABLA)->where('fecha', $cerrado->fecha)->where('turno', $cerrado->turno);
        $rep = 'turnos-extra/local-'.$grupo()->min('id').'"';
        $lista = fn (string $filtro) => (string) str($this->puedeVer(1, '/turnos-extra?'.$filtro)->getContent())->after('table-vacantes');
        $this->assertStringContainsString($rep, $lista('plazo=abierto'));
        $this->assertStringContainsString('No hay turnos en esta vista', $lista('plazo=cerrado'));

        $grupo()->update(['inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() - 60)]);
        $this->assertStringNotContainsString($rep, $lista('plazo=abierto'));
        foreach (['plazo=cerrado', 'plazo=cerrado&estado=abierto'] as $filtro) {
            $this->assertStringContainsString($rep, $lista($filtro));
        }
        $this->assertStringNotContainsString('Apuntaos desde la app', $this->puedeVer(1, '/turnos-extra?plazo=cerrado')->getContent(), 'No se invita a apuntarse a un turno con el plazo cerrado');
        $grupo()->update(['inscripcion_hasta' => $cerrado->inscripcion_hasta]);
    }

    public function test_04_texto_para_whatsapp_con_lo_que_deja_el_filtro(): void
    {
        $asignado = DB::table(TurnoExtraService::TABLA)->where('policia_asignado_id', 3)->first();
        $fecha = substr((string) $asignado->fecha, 0, 10);
        $html = $this->puedeVer(1, '/turnos-extra?desde='.$fecha.'&hasta='.$fecha)->getContent();
        $this->assertStringContainsString('Generar texto para WhatsApp', $html);
        preg_match('#<textarea[^>]*id="te-whatsapp-texto"[^>]*>(.*?)</textarea>#s', $html, $m);
        $texto = html_entity_decode($m[1] ?? '');
        $this->assertMatchesRegularExpression('/\*TURNOS EXTRA (ABIERTOS|ASIGNADOS) · /u', $texto);
        $this->assertStringContainsString(date('d/m', strtotime($fecha)), $texto);
        $this->assertStringContainsString('Nº 102', $texto, 'Dice quién cubre el turno');
        $this->assertSame(1, preg_match_all('/^- /m', $texto), 'Una línea por turno del filtro');
        $this->assertDoesNotMatchRegularExpression('/\p{So}/u', $texto, 'Sin emoticonos');

        // El agente no lo tiene.
        $this->assertStringNotContainsString('Generar texto para WhatsApp', $this->puedeVer(3, '/turnos-extra?desde='.$fecha.'&hasta='.$fecha)->getContent());
    }

    /** Los días del plazo se eligen con un botón o escribiéndolos, y la fecha que se envía está siempre a la vista. */
    public function test_plazo_por_dias_con_la_fecha_a_la_vista(): void
    {
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => $this->dia(50), 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $html = $this->puedeVer(1, '/turnos-extra')->getContent();
        $plazo = (string) str($html)->after('id="te-plazo"')->before('</form>');
        foreach (['data-dias="3"', 'data-dias="7"', 'data-dias="10"', 'id="te-plazo-nuevo-dias"', 'name="nuevo_plazo"', 'Apuntarse hasta'] as $trozo) {
            $this->assertStringContainsString($trozo, $plazo);
        }
        $this->assertMatchesRegularExpression('/<option value="turno"\s+selected/', $plazo, 'Al cambiar el plazo, los días son de antelación al turno');
        $this->assertStringNotContainsString('hidden', (string) str($plazo)->after('data-te-elegir-plazo')->before('data-te-plazo-aviso'), 'La fecha no se esconde');

        // La fecha que rellena la pantalla (5 días antes del turno) es la que se guarda.
        $f = $this->dia(50);
        $valor = (string) str($html)->after('name="plazo_turnos[]" value="')->before('"');
        $hasta = date('Y-m-d', strtotime("{$f} -5 days"));
        preg_match('/name="plazo_turnos\[\]" value="([^"]*'.$f.'[^"]*)"/', $html, $m);
        $this->ok(1, '/turnos-extra/lote/plazo', ['plazo_turnos' => [$m[1] ?? $valor], 'nuevo_plazo' => $hasta.'T14:00']);
        $this->assertSame($hasta, TurnoExtraService::diaDelPlazo(DB::table(TurnoExtraService::TABLA)->where('fecha', $f)->whereNull('policia_asignado_id')->min('inscripcion_hasta')));
    }
}
