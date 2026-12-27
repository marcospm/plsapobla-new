<?php

namespace Tests\E2E;

use App\Support\CuadranteRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Permisos: el agente lo pide con su tipo y un documento (o el motivo de no tenerlo); lo aprueban o deniegan el
 * administrador, o un responsable del cuadrante. No gasta días, sale en el cuadrante (P) y en
 * el reporte. El administrador lo registra en nombre del agente (sin documento), también desde el cuadrante general.
 * Los tipos los gestionan administración y responsables: uno en uso no se elimina, solo se renombra.
 */
class PermisosTest extends E2ETestCase
{
    /** Depende del agente 2 (supervisor), que no lo puede aprobar. */
    private const AGENTE = 5;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-30), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-30), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function tipo(string $nombre): int
    {
        return (int) DB::table('app_tipos_permiso')->where('nombre', $nombre)->value('id');
    }

    private function claseCelda(int $pid, string $f): string
    {
        $this->app->forgetScopedInstances();

        return collect(app(CuadranteRepository::class)->vistaMensual((int) substr($f, 0, 4), (int) substr($f, 5, 2), $this->dia(0))['filas'])
            ->firstWhere('policiaId', $pid)['celdas'][(int) substr($f, 8, 2)]['clase'];
    }

    public function test_la_lista_y_el_reporte_se_filtran_por_tipo_de_permiso(): void
    {
        [$f1] = $this->diaTrabajo(self::AGENTE, $this->dia(85));
        [$f2] = $this->diaTrabajo(self::AGENTE, $this->dia(95));
        $medico = $this->tipo('Consulta médica');
        $formacion = $this->tipo('Formación');
        $this->ok(self::AGENTE, '/permisos', ['tipo_permiso_id' => $medico, 'fecha_inicio' => $f1, 'fecha_fin' => $f1, 'motivo' => 'Filtro médico']);
        $this->ok(self::AGENTE, '/permisos', ['tipo_permiso_id' => $formacion, 'fecha_inicio' => $f2, 'fecha_fin' => $f2, 'motivo' => 'Filtro curso']);
        $idMedico = (int) DB::table('app_solicitudes_permiso')->where('motivo', 'Filtro médico')->value('id');
        $idCurso = (int) DB::table('app_solicitudes_permiso')->where('motivo', 'Filtro curso')->value('id');

        // El agente, en su lista; el admin, viendo todos (el suyo puede salir arriba, en «espera tu aprobación»).
        foreach ([self::AGENTE, 1] as $quien) {
            $this->puedeVer($quien, '/permisos')->assertSee('id="flt-tipo"', false)->assertSee("/permisos/{$idMedico}\"", false)->assertSee("/permisos/{$idCurso}\"", false);
            $this->puedeVer($quien, "/permisos?tipo={$medico}")->assertSee("/permisos/{$idMedico}\"", false)->assertDontSee("/permisos/{$idCurso}\"", false);
            $this->puedeVer($quien, "/permisos?tipo={$formacion}")->assertSee("/permisos/{$idCurso}\"", false)->assertDontSee("/permisos/{$idMedico}\"", false);
        }

        // Reporte: por defecto, todos los tipos de permiso marcados; se puede dejar solo alguno.
        $url = '/reportes/permisos-ausencias-cambios?tipos[]=permisos';
        $todos = (string) $this->puedeVer(1, $url)->getContent();
        $this->assertStringContainsString('value="permisos-'.$idMedico.'"', $todos);
        $this->assertStringContainsString('value="permisos-'.$idCurso.'"', $todos);
        $this->assertSame(DB::table('app_tipos_permiso')->count(), preg_match_all('/name="ptipos\[\]" value="\d+"/', $todos));
        $this->assertSame(DB::table('app_tipos_permiso')->count(), preg_match_all('/name="ptipos\[\]" value="\d+" checked/', $todos));

        $soloMedico = (string) $this->puedeVer(1, $url."&ptipos[]={$medico}")->getContent();
        $this->assertStringContainsString('value="permisos-'.$idMedico.'"', $soloMedico);
        $this->assertStringNotContainsString('value="permisos-'.$idCurso.'"', $soloMedico);
        $this->assertSame(1, preg_match_all('/name="ptipos\[\]" value="\d+" checked/', $soloMedico));
    }

    public function test_el_agente_lo_pide_con_documento_o_explicando_por_que_no_lo_tiene(): void
    {
        [$f] = $this->diaTrabajo(self::AGENTE, $this->dia(15));
        $base = ['tipo_permiso_id' => $this->tipo('Traslado de domicilio (mudanza)'), 'fecha_inicio' => $f, 'fecha_fin' => $f];

        $this->assertStringContainsString('documento', $this->rechazado(self::AGENTE, '/permisos', $base));
        $this->rechazado(self::AGENTE, '/permisos', ['tipo_permiso_id' => 999999] + $base + ['motivo' => 'Me lo dan mañana']);

        $this->ok(self::AGENTE, '/permisos', $base + ['documento' => UploadedFile::fake()->create('padrón.docx', 30)]);
        $p = $this->ultimo('app_solicitudes_permiso');
        $this->assertSame(['pendiente_aprobacion', 'padrón.docx'], [$p->estado, $p->documento_nombre]);
        Storage::disk('uploads')->assertExists('permisos/'.$p->documento_ruta);

        // El documento lo descargan el agente y quien lo aprueba; otro agente no.
        // Con su nombre original (con acentos, en filename*).
        $descarga = $this->puedeVer(self::AGENTE, "/permisos/{$p->id}/documento")->assertDownload();
        $this->assertStringContainsString(rawurlencode('padrón.docx'), (string) $descarga->headers->get('Content-Disposition'));
        $this->puedeVer(1, "/permisos/{$p->id}/documento");
        $this->noPuedeVer(2, "/permisos/{$p->id}/documento");
        $this->noPuedeVer(4, "/permisos/{$p->id}/documento");

        // Sin documento, con el motivo; no puede solaparse con el anterior.
        $this->rechazado(self::AGENTE, '/permisos', $base + ['motivo' => 'Me lo dan mañana']);
        [$f2] = $this->diaTrabajo(self::AGENTE, $this->dia(25));
        $this->ok(self::AGENTE, '/permisos', ['fecha_inicio' => $f2, 'fecha_fin' => $f2, 'motivo' => 'Me lo dan mañana'] + $base);
        $this->assertNull($this->ultimo('app_solicitudes_permiso')->documento_ruta);
    }

    public function test_lo_aprueba_quien_gestiona_sin_gastar_dias_y_denegar_pide_motivo(): void
    {
        $dias = DB::table('policias')->where('id', self::AGENTE)->first(['dias_compensacion']);
        [$f, $turno] = $this->diaTrabajo(self::AGENTE, $this->dia(-3));
        $this->ok(self::AGENTE, '/permisos', ['tipo_permiso_id' => $this->tipo('Consulta médica'), 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Justificante en papel']);
        $p = $this->ultimo('app_solicitudes_permiso');

        $this->rechazado(4, "/permisos/{$p->id}/aprobar");
        $this->rechazado(2, "/permisos/{$p->id}/aprobar");
        $this->ok(1, "/permisos/{$p->id}/aprobar");
        $this->assertSame('aprobada', DB::table('app_solicitudes_permiso')->where('id', $p->id)->value('estado'));
        $this->assertSame(["permiso:{$turno}"], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame('celda-permiso', $this->claseCelda(self::AGENTE, $f));
        $this->assertEquals($dias, DB::table('policias')->where('id', self::AGENTE)->first(['dias_compensacion']));

        // Cancelarlo devuelve el turno.
        $this->ok(1, "/permisos/{$p->id}/cancelar", ['motivo' => 'Error']);
        $this->assertSame(["trabajo:{$turno}"], $this->tiposDia(self::AGENTE, $f));

        [$f2] = $this->diaTrabajo(self::AGENTE, $this->dia(40));
        $this->ok(self::AGENTE, '/permisos', ['tipo_permiso_id' => $this->tipo('Formación'), 'fecha_inicio' => $f2, 'fecha_fin' => $f2, 'motivo' => 'Curso sin certificado']);
        $q = $this->ultimo('app_solicitudes_permiso');
        $this->rechazado(1, "/permisos/{$q->id}/rechazar", ['motivo' => '']);
        $this->ok(1, "/permisos/{$q->id}/rechazar", ['motivo' => 'Falta el certificado del curso']);
        $rechazada = DB::table('app_solicitudes_permiso')->where('id', $q->id)->first();
        $this->assertSame(['rechazada', 'Falta el certificado del curso'], [$rechazada->estado, $rechazada->motivo_rechazo]);
    }

    public function test_el_admin_lo_registra_en_nombre_del_agente_sin_documento_y_sale_en_el_reporte(): void
    {
        [$f] = $this->diaTrabajo(6, $this->dia(30));
        $fin = date('Y-m-d', strtotime("{$f} +2 days"));
        $this->ok(1, '/permisos', ['policia_id' => 6, 'tipo_permiso_id' => $this->tipo('Matrimonio o pareja de hecho'), 'fecha_inicio' => $f, 'fecha_fin' => $fin]);
        $p = $this->ultimo('app_solicitudes_permiso');
        $this->assertSame([6, 'aprobada', 1], [(int) $p->solicitante_id, $p->estado, (int) $p->registrado_por_id]);
        $this->assertSame('celda-permiso', $this->claseCelda(6, $f));

        // Un agente no registra permisos de otros.
        $this->rechazado(4, '/permisos', ['policia_id' => 6, 'tipo_permiso_id' => $this->tipo('Formación'), 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Por si cuela']);

        $this->puedeVer(1, '/reportes/permisos-ausencias-cambios?tipos[]=permisos')
            ->assertSee('Permiso')->assertSee('Matrimonio o pareja de hecho · sin documento');
    }

    public function test_desde_el_cuadrante_general_con_su_tipo(): void
    {
        [$f, $turno] = $this->diaTrabajo(7, $this->dia(50));
        $ajuste = ['policia_id' => 7, 'fecha' => $f, 'modo' => 'permiso'];
        $this->assertStringContainsString('tipo de permiso', $this->rechazado(1, '/cuadrantes/ajuste', $ajuste));
        $this->ok(1, '/cuadrantes/ajuste', $ajuste + ['tipo_permiso_id' => $this->tipo('Exámenes y pruebas de aptitud')]);
        $p = $this->ultimo('app_solicitudes_permiso');
        $this->assertSame([7, 'aprobada', 1, null], [(int) $p->solicitante_id, $p->estado, (int) $p->registrado_por_id, $p->documento_ruta]);
        $this->assertSame(["permiso:{$turno}"], $this->tiposDia(7, $f));
        $this->puedeVer(1, '/permisos')->assertSee("/permisos/{$p->id}", false);
    }

    public function test_un_tipo_en_uso_se_renombra_pero_no_se_elimina(): void
    {
        $this->noPuedeVer(4, '/permisos/tipos');
        // El administrador los tiene también en Inicio, junto a las especialidades.
        $this->puedeVer(1, '/inicio')->assertSee('Tipos de permiso')->assertSee('href="'.route('permisos.tipos').'"', false);
        $this->puedeVer(4, '/inicio')->assertDontSee(route('permisos.tipos'), false);
        $this->rechazado(4, '/permisos/tipos', ['nombre' => 'Inventado']);

        $this->ok(1, '/permisos/tipos', ['nombre' => 'Donación de sangre']);
        $nuevo = $this->tipo('Donación de sangre');
        $this->rechazado(1, '/permisos/tipos', ['nombre' => 'donación  de SANGRE']);
        $this->ok(1, "/permisos/tipos/{$nuevo}/eliminar");
        $this->assertSame(0, $this->tipo('Donación de sangre'));

        [$f] = $this->diaTrabajo(self::AGENTE, $this->dia(60));
        $usado = $this->tipo('Deber inexcusable de carácter público o personal');
        $this->ok(self::AGENTE, '/permisos', ['tipo_permiso_id' => $usado, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Mesa electoral']);
        $this->assertStringContainsString('No se puede eliminar', $this->rechazado(1, "/permisos/tipos/{$usado}/eliminar"));
        $this->ok(1, "/permisos/tipos/{$usado}", ['nombre' => 'Deber inexcusable']);
        $this->puedeVer(1, '/permisos/tipos')->assertSee('Deber inexcusable')->assertSee('En uso: no se puede eliminar');
    }
}
