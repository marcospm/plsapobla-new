<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Lo que falló al probar toda la aplicación (28/12/2026): guardar dos a la vez, turnos cubiertos a mano sin nadie, avisos de
 * algo borrado, vacaciones sobre otra ausencia, años imposibles, límites de intentos compartidos y mensajes en inglés.
 */
class ErroresRevisadosTest extends E2ETestCase
{
    /** @var array{0: string, 1: string} turno de la prueba 04, con una plaza dada y otra libre */
    private static array $mediasCubierto = ['', ''];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    private function fila(int $id): array
    {
        return ['id' => $id, 'autor_id' => 3, 'mensaje' => "Sugerencia {$id}", 'destinatario_ids' => '[1]', 'lecturas' => '{}', 'creado_en' => now(), 'actualizado_en' => now()];
    }

    private function te(): TurnoExtraService
    {
        $this->app->forgetScopedInstances();

        return app(TurnoExtraService::class);
    }

    public function test_01_si_otro_coge_el_mismo_numero_a_la_vez_se_repite_y_se_guarda(): void
    {
        $u = Policia::find(3);
        DB::table('app_sugerencias')->insert($this->fila(500));
        $vez = 0;
        // La primera vez usa un número que otra persona acaba de coger; se repite todo con el siguiente.
        $id = ComoUsuario::run($u, function () use (&$vez) {
            $id = ++$vez === 1 ? 500 : app(Ausencias::class)->siguienteId('app_sugerencias', 'sugerencias');
            DB::table('app_sugerencias')->insert($this->fila($id));

            return $id;
        });
        $this->assertSame([2, 501], [$vez, $id]);

        // Dentro de otra transacción, se repite entera la de fuera: no queda nada a medias.
        $fuera = $dentro = 0;
        ComoUsuario::transaccion(function () use ($u, &$fuera, &$dentro) {
            $fuera++;
            DB::table('app_sugerencias')->insert($this->fila(600));
            ComoUsuario::run($u, function () use (&$dentro) {
                DB::table('app_sugerencias')->insert($this->fila(++$dentro === 1 ? 500 : 601));
            });
        });
        $this->assertSame([2, 2], [$fuera, $dentro]);
        $this->assertSame([500, 501, 600, 601], DB::table('app_sugerencias')->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all());
    }

    public function test_02_si_no_deja_de_chocar_se_dice_y_no_se_guarda_nada(): void
    {
        $vez = 0;
        try {
            ComoUsuario::run(Policia::find(3), function () use (&$vez) {
                $vez++;
                DB::table('app_sugerencias')->insert($this->fila(700));
                DB::table('app_sugerencias')->insert($this->fila(500));
            });
            $this->fail('Tenía que avisar');
        } catch (ErrorNegocio $e) {
            $this->assertStringContainsString('varias personas guardando a la vez', $e->getMessage());
        }
        $this->assertGreaterThan(1, $vez);
        $this->assertDatabaseMissing('app_sugerencias', ['id' => 700]);
        // Una regla incumplida no se repite.
        $veces = 0;
        try {
            ComoUsuario::run(Policia::find(3), function () use (&$veces) {
                $veces++;
                throw new ErrorNegocio('No se puede.');
            });
        } catch (ErrorNegocio) {
        }
        $this->assertSame(1, $veces);
    }

    public function test_03_un_turno_dado_por_cubierto_sin_nadie_se_puede_volver_a_publicar(): void
    {
        [$f, $t] = $this->diaTrabajo(2, $this->dia(20));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 2, 'fecha' => $f, 'modo' => 'vacaciones']);
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => $t, 'plazas' => '', 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $rep = $this->te()->grupoDe($f, $t)['rep'];
        $this->ok(1, "/turnos-extra/local-{$rep}/cubrir");
        $this->assertTrue($this->te()->grupoDe($f, $t)['cubiertoManual']);
        // Le sigue faltando un policía: sale en «Publicar turnos» y se puede publicar.
        $this->assertSame(1, collect($this->te()->turnosPorCubrir())->firstWhere('valor', "tur|{$f}|{$t}")['pendientes']);
        $this->ok(1, '/turnos-extra/lote', ['turnos' => ["tur|{$f}|{$t}"], 'inscripcion_hasta' => $this->plazo()]);
        $g = $this->te()->grupoDe($f, $t);
        $this->assertSame(['abierto', false, false, 1], [$g['estado'], $g['cubiertoManual'], $g['sinLimite'], $g['pendientes']->count()]);
        $this->assertTrue(TurnoExtraService::plazoAbierto($g['limite']));
        $this->assertSame(0, collect($this->te()->turnosPorCubrir())->firstWhere('valor', "tur|{$f}|{$t}")['pendientes'], 'Ya no pide publicarlo');
    }

    public function test_04_los_motivos_de_lo_que_falta_bajan_segun_se_cubre(): void
    {
        [$f, $t] = self::$mediasCubierto = $this->diaTrabajo(2, $this->dia(40));
        foreach ([2, 3] as $pid) {
            $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => $pid, 'fecha' => $f, 'modo' => $pid === 2 ? 'vacaciones' : 'baja', 'motivo' => 'Prueba']);
        }
        $del = fn () => collect(TurnoExtraService::desglose($filas = $this->te()->turnosPorCubrir()))->firstWhere('fecha', $f) + ['cuadre' => TurnoExtraService::cuadre($filas)];
        $this->assertCount(2, $del()['faltanPor']);
        $this->ok(1, '/turnos-extra/lote', ['turnos' => ["tur|{$f}|{$t}"], 'inscripcion_hasta' => $this->plazo()]);
        $this->assertCount(2, $del()['faltanPor'], 'Publicado, pero sin nadie: siguen faltando dos');
        $plaza = $this->te()->grupoDe($f, $t)['pendientes']->first();
        $this->ok(1, "/turnos-extra/local-{$plaza->id}/asignar", ['policia_id' => 5, 'manual' => 1, 'forzar' => 1]);
        $d = $del();
        $this->assertSame([1, 1], [$d['faltan'], count($d['faltanPor'])]);
        $motivos = 0;
        foreach (TurnoExtraService::desglose($this->te()->turnosPorCubrir()) as $x) {
            $motivos += count($x['faltanPor']);
        }
        $this->assertSame($d['cuadre']['faltan'], $motivos, 'Los motivos suman lo mismo que el total');
    }

    public function test_05_ver_detalles_en_el_orden_de_preferencia_es_un_enlace(): void
    {
        [$f, $t] = self::$mediasCubierto;
        $rep = $this->te()->grupoDe($f, $t)['rep'];
        $quien = collect([5, 6, 7, 4])->first(fn ($pid) => $this->te()->validar($f, $t, Policia::find($pid))['ok']);
        $this->assertNotNull($quien, 'Alguien puede apuntarse');
        $this->ok($quien, '/turnos-extra/apuntarme', ['turnos' => [$rep]]);
        $this->assertNotEmpty(app(RepartoExtraService::class)->miLista(Policia::find($quien)));
        $html = $this->puedeVer($quien, '/turnos-extra')->getContent();
        $this->assertStringNotContainsString('<ahref', $html);
        $this->assertStringContainsString('/turnos-extra/local-'.$rep.'">Ver detalles</a>', (string) str($html)->after('te-orden-enlaces'));
    }

    public function test_06_el_aviso_de_algo_borrado_lleva_a_su_lista(): void
    {
        $abrir = function (string $hash) {
            DB::table('app_notificaciones')->where('id', 'n_prueba')->delete();
            DB::table('app_notificaciones')->insert(['id' => 'n_prueba', 'user_id' => 3, 'type' => 'info', 'message' => 'Prueba', 'hash' => $hash, 'read' => false, 'created_at' => now()]);

            return $this->como(3)->get('/notificaciones/n_prueba/abrir');
        };
        foreach (['/turnos-extra/local-99999' => '/turnos-extra', '/turnos-extra/99999' => '/turnos-extra', '/turnos-extra/mun-99999' => '/turnos-extra', '/ap/99999' => '/ap', '/cambios/99999' => '/cambios'] as $hash => $lista) {
            $abrir($hash)->assertRedirect($lista)->assertSessionHas('status', 'Ese aviso es de algo que ya no existe: se borró después de avisarte.');
            $this->puedeVer(3, $lista);
        }
        $id = (int) DB::table(TurnoExtraService::TABLA)->min('id');
        $abrir("/turnos-extra/local-{$id}")->assertRedirect("/turnos-extra/local-{$id}")->assertSessionMissing('status');
        $abrir('/turnos-extra#mis-turnos')->assertRedirect('/turnos-extra#mis-turnos');
    }

    public function test_07_vacaciones_sobre_otra_ausencia_dice_cual_y_no_que_falte_el_cuadrante(): void
    {
        [$f] = $this->diaTrabajo(6, $this->dia(30));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 6, 'fecha' => $f, 'modo' => 'baja', 'motivo' => 'Prueba']);
        $error = $this->rechazado(6, '/vacaciones', ['fecha_inicio' => $f, 'fecha_fin' => $f]);
        $this->assertStringContainsString('Ya tienes una baja el '.Fechas::corta($f), $error);
        $this->assertStringNotContainsString('No tienes cuadrante', $error);
        $periodo = $this->como(6)->getJson("/vacaciones/turnos?fecha={$f}&hasta={$f}")->assertOk()->json('periodo');
        $this->assertFalse($periodo['ok']);
        $this->assertStringContainsString('ya hay una baja', $periodo['lineas'][0]);
        // Sin cuadrante de verdad, se sigue diciendo.
        $this->assertStringContainsString('No tienes cuadrante', $this->rechazado(6, '/vacaciones', ['fecha_inicio' => $this->dia(121), 'fecha_fin' => $this->dia(121)]));
    }

    public function test_08_un_ano_imposible_no_rompe_y_se_avisa(): void
    {
        // Al teclear «2027» el campo pasa por 0002, 0020 y 0202.
        foreach (['0002-03-04', '0202-03-04', '9999-12-31'] as $f) {
            $this->assertSame(Fechas::REVISA_ANIO, $this->como(3)->getJson("/vacaciones/turnos?fecha={$f}")->assertOk()->json('periodo.mensaje'));
            foreach (['/ap/turnos', '/prolongacion/turnos'] as $url) {
                $this->assertSame([], $this->como(3)->getJson("{$url}?fecha={$f}")->assertOk()->json('turnos'));
            }
            $this->assertStringContainsString(Fechas::REVISA_ANIO, $this->rechazado(3, '/vacaciones', ['fecha_inicio' => $f, 'fecha_fin' => $f]));
        }
        $this->assertSame(['04/03/0202', '04/03/2099', 'jueves 04/03/2027', 4], [Fechas::corta('0202-03-04'), Fechas::corta('2099-03-04 10:00:00'), Fechas::conDia('2027-03-04'), Fechas::diaSemana('2027-03-04')]);
    }

    public function test_09_cada_pantalla_lleva_su_limite_de_intentos(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->assertNotSame(429, $this->como(4)->post('/pendientes/ap/99999/aprobar')->getStatusCode());
        }
        $this->assertNotSame(429, $this->como(4)->post('/sugerencias', ['mensaje' => ''])->getStatusCode());
        $this->assertNotSame(429, $this->como(4)->post('/perfil/password', [])->getStatusCode());
        // Dos límites no pueden llamarse igual, o volverían a compartir la cuenta.
        preg_match_all("/throttle:([^']+)'/", (string) file_get_contents(base_path('routes/web.php')), $m);
        $nombres = array_map(fn ($x) => explode(',', $x)[2] ?? $x, $m[1]);
        // Salvo el PIN de la vista y el de farmacias, que es el mismo: sus intentos se cuentan juntos.
        $this->assertSame(['pin-vista'], array_keys(array_filter(array_count_values($nombres), fn ($n) => $n > 1)));
        $this->assertSame([], array_filter($m[1], fn ($x) => substr_count($x, ',') === 1), 'Un límite sin nombre se comparte con los demás');
    }

    public function test_10_al_entrar_se_cuentan_los_intentos_de_cada_usuario(): void
    {
        auth()->forgetGuards();
        for ($i = 0; $i < 10; $i++) {
            $this->assertNotSame(429, $this->post('/login', ['username' => '102', 'password' => 'mal'])->getStatusCode());
        }
        $this->assertSame(429, $this->post('/login', ['username' => '102', 'password' => 'mal'])->getStatusCode());
        $this->assertSame(429, $this->post('/login', ['username' => ' 102@plsapobla.local', 'password' => 'mal'])->getStatusCode(), 'Es el mismo usuario');
        $this->assertNotSame(429, $this->post('/login', ['username' => '103', 'password' => 'mal'])->getStatusCode(), 'Un compañero sí puede entrar');
        // Y un tope por conexión, para quien pruebe con muchos usuarios.
        $codigos = [];
        for ($i = 0; $i < 60; $i++) {
            $codigos[] = $this->post('/login', ['username' => "u{$i}", 'password' => 'mal'])->getStatusCode();
        }
        $this->assertContains(429, $codigos);
    }

    public function test_11_los_mensajes_de_los_formularios_salen_en_castellano(): void
    {
        $this->assertSame('es', config('app.locale'));
        $textos = [
            $this->rechazado(3, '/ap', []), $this->rechazado(3, '/cambios', []), $this->rechazado(3, '/bajas', ['fecha_inicio' => 'x', 'fecha_fin' => 'x']),
            $this->rechazado(3, '/sugerencias', ['mensaje' => str_repeat('x', 3000)]), $this->rechazado(1, '/cuadrantes/generar', []),
            $this->rechazado(1, '/especialidades', ['nombre' => 'x', 'codigo' => str_repeat('A', 300)]), $this->rechazado(1, '/mensajes-generales', []),
        ];
        foreach ($textos as $t) {
            $this->assertDoesNotMatchRegularExpression('/\b(field|must|required|The)\b|validation\./', $t);
            $this->assertDoesNotMatchRegularExpression('/[a-z]_[a-z]/', $t, 'El campo sale con su nombre de verdad');
        }
        $this->assertStringContainsString('Falta rellenar: fecha.', $textos[0]);
    }

    public function test_12_una_direccion_manipulada_vuelve_a_la_lista_en_vez_de_dar_error(): void
    {
        foreach (['/ap', '/cambios', '/prolongacion', '/turnos-especificos', '/turnos-extra'] as $url) {
            $r = $this->como(1)->get("{$url}?texto[]=x&estado[]=y&desde[]=z");
            $this->assertNotSame(500, $r->getStatusCode(), $url);
            if ($r->isRedirect()) {
                $r->assertRedirect($url);
                $this->puedeVer(1, $url);
            }
        }
        $this->assertNotSame(500, $this->como(1)->post('/turnos-extra/lote', ['turnos' => [['x']], 'inscripcion_hasta' => $this->plazo()])->getStatusCode());
    }

    public function test_13_inicio_dice_tuyo_o_tuya_segun_lo_que_sea(): void
    {
        $base = ['solicitante_id' => 7, 'creado_en' => now()];
        [$f, $t] = $this->diaTrabajo(7, $this->dia(50));
        DB::table('app_solicitudes_ap')->insert($base + ['id' => 9001, 'fecha' => $f, 'turno' => $t, 'motivo' => 'x', 'estado' => 'pendiente_aprobacion', 'anio' => (int) substr($f, 0, 4)]);
        DB::table('app_solicitudes_baja')->insert($base + ['id' => 9001, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'x', 'estado' => 'pendiente_aprobacion']);
        $this->puedeVer(7, '/inicio')->assertSee('AP tuyo pendiente de aprobar')->assertSee('Mientras tanto puedes editarlo o retirarlo')
            ->assertSee('Baja tuya pendiente de aprobar')->assertSee('Mientras tanto puedes editarla o retirarla');
    }

    public function test_14_las_peticiones_de_material_estan_en_castellano(): void
    {
        foreach (['vestuario', 'armamento'] as $tipo) {
            $r = $this->puedeVer(3, "/{$tipo}/nueva")->assertSee('Artículos')->assertSee('Firma del agente')->assertSee('Firmar');
            $tipo === 'vestuario' && $r->assertSee('Cantidad');
            foreach (['Articles', 'Quantitat', 'Signa', 'Uniformitat'] as $catalan) {
                $r->assertDontSee($catalan);
            }
        }
    }

    public function test_12_una_direccion_con_datos_imposibles_avisa_y_no_rompe(): void
    {
        $parametros = ['estado', 'tipo', 'agente', 'texto'];
        $rutas = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => in_array('GET', $r->methods(), true) && ! str_contains($r->uri(), '{') && str_starts_with($r->getActionName(), 'App\\'))
            ->map(fn ($r) => '/'.ltrim($r->uri(), '/'))->unique()->push('/reportes/turnos-extra');
        $rotas = [];
        foreach ($rutas as $ruta) {
            $casos = ['fecha=2027-13-01&policia=3', 'desde=2027-13-01&hasta=2027-02-31', 'mes=2027-13&dia=2027-13-01&crearFecha=2027-13-01', ...array_map(fn ($p) => "{$p}[]=x", $parametros)];
            foreach ($casos as $caso) {
                if (($codigo = $this->como(1)->get("{$ruta}?{$caso}")->getStatusCode()) >= 500) {
                    $rotas[] = "{$ruta}?{$caso} ({$codigo})";
                }
            }
        }
        $this->assertSame([], $rotas);
        $this->como(1)->getJson('/ap/turnos?fecha=2027-13-01')->assertStatus(422)->assertJson(['message' => 'Esa fecha no existe. Revisa el día y el mes.']);
    }
}
