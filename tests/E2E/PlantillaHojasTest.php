<?php

namespace Tests\E2E;

use App\Services\AvisosTurnoService;
use App\Services\HojaServicioService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** El parte de servicio en papel (14 actuaciones en 2 páginas): en blanco para imprimir varios, y el de una hoja rellenada en la app. */
class PlantillaHojasTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 0]);
    }

    public function test_el_administrador_imprime_varios_partes_en_blanco(): void
    {
        [$f, $turno] = $this->diaTrabajo(3, $this->dia(3));
        // Aunque las hojas de servicio estén desactivadas: se usa mientras tanto.
        $this->guardarReglas(['dashboard' => ['modulos' => ['hojasServicio' => false]]]);
        $this->puedeVer(1, '/inicio')->assertSeeInOrder(['Consultas e informes', 'Plantilla de hojas de servicio', 'Configuración y sistema']);
        $this->puedeVer(1, '/plantilla-hojas')->assertSee('name="turnos[]" value="'.$this->dia(0).'|dia"', false)->assertSee($this->dia(13).'|noche')->assertDontSee($this->dia(14).'|dia');
        $this->puedeVer(1, '/plantilla-hojas?desde='.$this->dia(0).'&hasta='.$this->dia(200))->assertSee('se ha recortado');

        $otro = $this->dia(1);
        $html = (string) $this->puedeVer(1, '/plantilla-hojas/imprimir?'.http_build_query(['turnos' => ["{$f}|{$turno}", "{$otro}|noche", "{$otro}|noche", 'x|dia', '2027-02-31|dia']]))->getContent();
        $this->assertSame(2, substr_count($html, 'class="parte"'), 'Uno por turno, sin repetir ni colar lo que no es una fecha');
        $this->assertSame(4, substr_count($html, 'class="parte-pagina"'), 'Dos páginas por parte');
        $this->assertSame(28, substr_count($html, 'class="parte-actuacio"'));
        $this->assertLessThan(strpos($html, Fechas::corta($f)), strpos($html, Fechas::corta($otro)), 'Por orden de fecha');
        $this->assertStringContainsString('ORDRE DE SERVEI POLICIA LOCAL DE SA POBLA', $html);
        foreach (app(HojaServicioService::class)->deTurno($f, $turno) as $p) {
            $this->assertStringContainsString('<td class="parte-cp parte-gris">'.$p->numero_interno.'</td>', $html);
        }
        $this->noPuedeVer(1, '/plantilla-hojas/imprimir');
        $this->guardarReglas(['dashboard' => ['modulos' => ['hojasServicio' => true]]]);
    }

    public function test_solo_la_ve_el_administrador(): void
    {
        foreach ([2, 3] as $pid) {
            $this->noPuedeVer($pid, '/plantilla-hojas');
            $this->noPuedeVer($pid, '/plantilla-hojas/imprimir?turnos[]='.$this->dia(1).'%7Cdia');
            $this->puedeVer($pid, '/inicio')->assertDontSee('Plantilla de hojas de servicio');
        }
    }

    public function test_la_hoja_de_la_app_tiene_14_actuaciones_con_su_lugar_y_sale_igual_en_papel(): void
    {
        [$f, $turno] = $this->diaTrabajo(3, $this->dia(5));
        $this->ok(3, '/hojas-servicio', ['fecha' => $f, 'turno' => $turno]);
        $id = (int) $this->ultimo('app_hojas_servicio')->id;
        // Una de antes: 10 servicios sin lugar.
        DB::table('app_hojas_servicio')->where('id', $id)->update(['servicios' => json_encode(array_map(fn ($i) => ['numero' => $i, 'hora' => '', 'descripcion' => $i === 2 ? 'Servei antic' : ''], range(1, 10)))]);
        $html = (string) $this->puedeVer(3, "/hojas-servicio/{$id}/editar")->assertSee('Servei antic')->getContent();
        $datos = $this->formulario($html, "/hojas-servicio/{$id}");
        $this->assertCount(14, $datos['servicios']);
        $datos['servicios'][13] = ['hora' => '05:10', 'lugar' => 'Plaça Major', 'descripcion' => 'Última actuació'];
        $this->ok(3, "/hojas-servicio/{$id}", $datos);
        $guardada = HojaServicioService::servicios(DB::table('app_hojas_servicio')->where('id', $id)->first());
        $this->assertSame(['05:10', 'Plaça Major', 'Última actuació'], [$guardada[13]['hora'], $guardada[13]['lugar'], $guardada[13]['descripcion']]);
        $this->assertSame('Servei antic', $guardada[1]['descripcion']);
        $papel = strstr((string) $this->puedeVer(3, "/hojas-servicio/{$id}")->getContent(), 'class="parte"');
        foreach (['05:10', 'Plaça Major', 'Última actuació', 'Servei antic'] as $texto) {
            $this->assertStringContainsString($texto, $papel);
        }
    }

    public function test_al_eliminar_una_orden_la_hoja_conserva_su_titulo(): void
    {
        [$f, $turno] = $this->diaTrabajo(3, $this->dia(9));
        $orden = DB::table('ordenes_servicio')->insertGetId(['titulo' => 'Control de velocidad', 'fecha' => $this->dia(0), 'archivo_nombre' => 'x.pdf', 'storage_path' => 'x.pdf', 'subido_por_id' => 1, 'creado_en' => now()]);
        $this->ok(1, '/hojas-servicio/planificar', ['turnos' => ["{$f}|{$turno}"], 'orden_ids' => [$orden]]);
        $this->ok(3, '/hojas-servicio', ['fecha' => $f, 'turno' => $turno]);
        $id = (int) $this->ultimo('app_hojas_servicio')->id;
        $this->ok(3, "/hojas-servicio/{$id}", ['ordenes' => [['ordenId' => $orden, 'horaInicio' => '10:00', 'horaFinal' => '11:00']], 'servicios' => []]);
        $this->ok(1, "/ordenes-servicio/{$orden}/eliminar");
        $this->assertFalse(DB::table('ordenes_servicio')->where('id', $orden)->exists());

        $html = (string) $this->puedeVer(3, "/hojas-servicio/{$id}/editar")->assertSee('Control de velocidad (ya no está en el catálogo)')->getContent();
        // Guardar otra vez, sin tocarla, no la pierde.
        $this->ok(3, "/hojas-servicio/{$id}", $this->formulario($html, "/hojas-servicio/{$id}"));
        $this->assertStringContainsString('Control de velocidad', strstr((string) $this->puedeVer(3, "/hojas-servicio/{$id}")->getContent(), 'class="parte"'));
        $this->assertSame('Control de velocidad', HojaServicioService::json(DB::table('app_hojas_servicio')->where('id', $id)->value('ordenes_ejecutadas'))[0]['ordenTitulo']);
        // Ni el aviso del turno dice «sin título».
        $aviso = (new \ReflectionMethod(AvisosTurnoService::class, 'mensaje'))->invoke(app(AvisosTurnoService::class), 'ordenes', $f, $turno);
        $this->assertStringContainsString('Control de velocidad', $aviso[0]);
    }

    public function test_no_hay_errores_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
