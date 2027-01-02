<?php

namespace Tests\E2E;

use App\Services\HojaServicioService;
use App\Services\InformeFdsService;
use App\Support\TextoCifrado;
use Illuminate\Support\Facades\DB;

/** Lo escrito en los informes de fin de semana y en las hojas de servicio no se puede leer en la base de datos ni en Auditoría. */
class CifradoInformesYHojasTest extends E2ETestCase
{
    private const SECRETO = 'Detenido por robo en la plaza';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(60), 'fase' => 0]);
    }

    /** Ninguna columna de la tabla, ni Auditoría, tiene el texto. */
    private function assertNoSeLee(string $tabla, string $texto = self::SECRETO): void
    {
        foreach ([$tabla, 'app_auditoria'] as $t) {
            $this->assertStringNotContainsString($texto, json_encode(DB::table($t)->get(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $t);
        }
    }

    private function assertAuditoriaSoloDiceLaAccion(string $accion): void
    {
        $fila = DB::table('app_auditoria')->where('accion', $accion)->orderByDesc('id')->first();
        $this->assertNotNull($fila, "«{$accion}» queda en Auditoría");
        $this->assertSame([1, 'hecho', null], [(int) $fila->actor_id, $fila->resultado, $fila->detalle]);
    }

    public function test_el_informe_se_guarda_cifrado_y_se_lee_en_la_aplicacion(): void
    {
        $this->ok(1, '/informes-fin-de-semana', ['fecha_ref' => $this->dia(7), 'idioma' => 'es']);
        $url = '/informes-fin-de-semana/'.$this->ultimo(InformeFdsService::TABLA)->id;
        $this->ok(1, $url, ['idioma' => 'es', 'turnos' => ['sabado_dia' => ['agentes' => ['102'], 'texto' => self::SECRETO]]]);

        $this->assertTrue(TextoCifrado::estaCifrado($this->ultimo(InformeFdsService::TABLA)->turnos));
        $this->assertNoSeLee(InformeFdsService::TABLA);
        foreach ([$url, "{$url}/leer", "{$url}/word"] as $pagina) {
            $this->puedeVer(1, $pagina)->assertSee(self::SECRETO);
        }
        $this->ok(1, "{$url}/eliminar");
        foreach (['store', 'update', 'destroy'] as $accion) {
            $this->assertAuditoriaSoloDiceLaAccion("informes-fds.{$accion}");
        }
        $this->assertNoSeLee(InformeFdsService::TABLA);
    }

    public function test_la_hoja_de_servicio_y_lo_previsto_se_guardan_cifrados(): void
    {
        [$f, $turno] = $this->diaTrabajo(3, $this->dia(3));
        $prever = ['turnos' => ["{$f}|{$turno}"], 'instrucciones' => ['Vigilar el almacén']];
        $this->ok(1, '/hojas-servicio/planificar', $prever);
        $this->ok(1, '/hojas-servicio/planificar', $prever);
        $this->assertSame(1, DB::table(HojaServicioService::TABLA_PREVISTAS)->count(), 'Aunque vaya cifrada, no se repite');

        $this->ok(1, '/hojas-servicio', ['fecha' => $f, 'turno' => $turno]);
        $url = '/hojas-servicio/'.$this->ultimo(HojaServicioService::TABLA)->id;
        $this->ok(1, $url, ['servicios' => [['hora' => '10:00', 'lugar' => 'Carrer Major', 'descripcion' => self::SECRETO]], 'notas' => 'Nota reservada',
            'ordenes' => [['ordenTexto' => 'Orden reservada', 'horaInicio' => '10:00']]]);

        $h = $this->ultimo(HojaServicioService::TABLA);
        foreach (['agentes', 'servicios', 'ordenes_ejecutadas', 'notas'] as $columna) {
            $this->assertTrue(TextoCifrado::estaCifrado($h->{$columna}), $columna);
        }
        foreach ([self::SECRETO, 'Carrer Major', 'Nota reservada', 'Orden reservada'] as $texto) {
            $this->assertNoSeLee(HojaServicioService::TABLA, $texto);
            $this->puedeVer(1, $url)->assertSee($texto);
        }
        $this->assertNoSeLee(HojaServicioService::TABLA_PREVISTAS, 'Vigilar el almacén');
        $this->puedeVer(1, $url)->assertSee('Vigilar el almacén');
        foreach (['prever', 'store', 'update'] as $accion) {
            $this->assertAuditoriaSoloDiceLaAccion("hojas-servicio.{$accion}");
        }
    }

    public function test_lo_que_ya_habia_se_cifra_al_actualizar_y_se_puede_deshacer(): void
    {
        $turnos = json_encode(['viernes_dia' => ['agentes' => ['102'], 'texto' => self::SECRETO]]);
        $informe = DB::table(InformeFdsService::TABLA)->insertGetId(['nombre' => 'Antiguo', 'fecha_ref' => $this->dia(-40), 'fecha_viernes' => $this->dia(-40), 'fecha_domingo' => $this->dia(-38), 'turnos' => $turnos]);
        $hoja = DB::table(HojaServicioService::TABLA)->insertGetId(['fecha' => $this->dia(-40), 'turno' => 'dia', 'agentes' => '[]', 'servicios' => json_encode([['hora' => '', 'descripcion' => self::SECRETO]]), 'notas' => self::SECRETO]);
        $texto = fn () => InformeFdsService::turnosDe(DB::table(InformeFdsService::TABLA)->find($informe))['viernes_dia']['texto'];
        $this->assertSame(self::SECRETO, $texto(), 'Sin cifrar también se lee');

        $migracion = require database_path('migrations/2027_01_02_100000_cifrar_informes_y_hojas_de_servicio.php');
        $migracion->up();
        $migracion->up();
        $this->assertNoSeLee(InformeFdsService::TABLA);
        $this->assertNoSeLee(HojaServicioService::TABLA);
        $this->assertSame(self::SECRETO, $texto());
        $this->assertSame(self::SECRETO, app(HojaServicioService::class)->find($hoja)->notas);

        $migracion->down();
        $this->assertSame(self::SECRETO, json_decode(DB::table(InformeFdsService::TABLA)->where('id', $informe)->value('turnos'), true)['viernes_dia']['texto']);
        $this->assertSame(self::SECRETO, DB::table(HojaServicioService::TABLA)->where('id', $hoja)->value('notas'));
        $migracion->up();
        $this->assertSame(self::SECRETO, $texto());
    }

    public function test_no_hay_errores_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
