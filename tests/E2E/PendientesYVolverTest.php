<?php

namespace Tests\E2E;

use App\Services\HojaHorasExtraService;
use Illuminate\Support\Facades\DB;

/** «Mi cuadrante» (donde se llega al entrar) avisa de lo pendiente, y en todas las pantallas se puede volver atrás. */
class PendientesYVolverTest extends E2ETestCase
{
    private const RESPONSABLE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 0]);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE]]]);
    }

    public function test_mi_cuadrante_dice_que_hay_pendiente_y_lleva_a_verlo(): void
    {
        $this->puedeVer(self::RESPONSABLE, '/cuadrante?mine=1')->assertDontSee('id="mi-pendientes"', false);

        [$f, $t] = $this->diaCompensable(4, $this->dia(8));
        $this->ok(4, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto']);
        $this->puedeVer(self::RESPONSABLE, '/cuadrante?mine=1')->assertSee('Tienes 1 cosa pendiente: 1 AP.')->assertSee('Ver pendientes')->assertSee('href="'.route('pendientes.index').'"', false);

        [$g] = $this->diaTrabajo(4, $this->dia(16));
        $this->ok(4, '/bajas', ['fecha_inicio' => $g, 'fecha_fin' => $g, 'motivo' => 'Gripe']);
        foreach ([1, 2] as $i) {
            DB::table('app_hojas_horas_extra')->insert(['origen' => 'local', 'referencia_id' => 900 + $i, 'policia_id' => 4, 'fecha' => $this->dia(-1), 'estado' => 'enviada', 'creado_en' => now()]);
        }
        $this->puedeVer(self::RESPONSABLE, '/cuadrante?mine=1')->assertSee('Tienes 4 cosas pendientes: 1 AP, 1 baja y 2 hojas de horas extra por procesar.');

        // Solo ahí: ni en la plantilla ni a quien no tiene que responder nada.
        $this->puedeVer(self::RESPONSABLE, '/cuadrante')->assertDontSee('id="mi-pendientes"', false);
        $this->puedeVer(4, '/cuadrante?mine=1')->assertDontSee('id="mi-pendientes"', false);
    }

    public function test_cada_pendiente_tiene_su_boton_de_ver_detalle_y_desde_el_se_puede_volver(): void
    {
        [$f, $t] = $this->diaCompensable(4, $this->dia(24));
        $this->ok(4, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => 'Asunto']);
        [$g] = $this->diaTrabajo(4, $this->dia(32));
        $this->ok(4, '/bajas', ['fecha_inicio' => $g, 'fecha_fin' => $g, 'motivo' => 'Gripe']);
        DB::table('app_vacantes')->insert(['fecha' => $this->dia(-2), 'turno' => 'dia', 'policia_asignado_id' => 4]);
        foreach ([self::RESPONSABLE => 'Ver detalle', 4 => 'Rellenar hoja'] as $quien => $boton) {
            $html = $this->puedeVer($quien, '/pendientes')->getContent();
            $n = preg_match_all('/<a href="([^"]+)" class="btn btn-sm btn-secondary" aria-label="'.$boton.': [^"]+">'.$boton.'<\/a>/', $html, $m);
            $this->assertGreaterThan(0, $n, $boton);
            $this->assertStringNotContainsString('>Abrir</a>', $html);
            foreach ($m[1] as $url) {
                $this->puedeVer($quien, html_entity_decode($url))->assertSee('data-volver>← Volver', false);
            }
        }
        // A un formulario de hoja ya enviado no se vuelve, sea del turno que sea.
        $js = (string) file_get_contents(resource_path('views/partials/volver-js.blade.php'));
        $this->assertStringContainsString('('.implode('|', array_keys(HojaHorasExtraService::ORIGENES)).')', $js);
    }

    public function test_la_flecha_de_volver_sale_en_todas_las_pantallas_menos_en_inicio(): void
    {
        $this->puedeVer(1, '/inicio')->assertDontSee('<a href="'.route('dashboard').'" class="nav-volver"', false);
        foreach (['/cuadrante?mine=1', '/cuadrante', '/ap', '/ap/nueva', '/cambios', '/vacaciones', '/turnos-extra', '/perfil', '/notificaciones', '/configuraciones', '/policias', '/guias'] as $url) {
            $this->puedeVer(1, $url)->assertSee('data-volver-barra', false)->assertSee('Volver a la pantalla anterior');
        }
    }

    public function test_los_botones_de_volver_llevan_a_la_pantalla_anterior_y_tienen_adonde_ir(): void
    {
        foreach (['/ap', '/cambios', '/vacaciones', '/bajas', '/permisos', '/compensacion', '/hojas-horas-extra', '/ordenes-servicio', '/sugerencias'] as $url) {
            $this->assertMatchesRegularExpression('/<a href="https?:[^"]+" class="btn (btn-sm )?btn-volver" data-volver>← Volver<\/a>/', $this->puedeVer(4, $url)->getContent(), $url);
        }
    }
}
