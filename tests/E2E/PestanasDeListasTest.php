<?php

namespace Tests\E2E;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/** En los listados que mezclan lo propio con lo de otros, «Lo mío» y otra pestaña con lo de los demás, según lo que cada uno pueda ver. */
class PestanasDeListasTest extends E2ETestCase
{
    /** Gestiona el cuadrante. */
    private const GESTOR = 3;

    /** Supervisor con AGENTE a su cargo. */
    private const RESPONSABLE = 2;

    private const AGENTE = 4;

    private const OTRO = 5;

    /** @var array<string, array<int, int>> ruta => [agente => id de su solicitud] */
    private static array $ids = [];

    protected function preparar(): void
    {
        $this->ponerRoles(self::RESPONSABLE, ['ROLE_SUPERVISOR']);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::GESTOR]]]);
        DB::table('policias')->update(['depende_de_id' => null]);
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => self::RESPONSABLE]);
        $this->ok(1, '/especialidades', ['codigo' => 'PEST', 'nombre' => 'Pestañas']);
        $f = $this->dia(40);
        $dia = ['fecha' => $f, 'turno' => 'dia', 'motivo' => 'Prueba'];
        $rango = ['fecha_inicio' => $f, 'fecha_fin' => $f];
        $horas = ['fecha' => $this->dia(-1), 'minutos' => 60, 'motivo' => 'Prueba'];
        $tablas = [
            'ap' => ['app_solicitudes_ap', $dia], 'compensacion' => ['app_solicitudes_compensacion', $dia], 'bajas' => ['app_solicitudes_baja', $rango + ['motivo' => 'Prueba']],
            'vacaciones' => ['app_solicitudes_vacaciones', $rango + ['anio' => (int) substr($f, 0, 4), 'mes' => (int) substr($f, 5, 2), 'dias_bloque' => 1]],
            'permisos' => ['app_solicitudes_permiso', $rango + ['tipo_permiso_id' => DB::table('app_tipos_permiso')->value('id')]],
            'prolongacion' => ['app_solicitudes_prolongacion', $horas + ['turno' => 'dia']],
            'turnos-especificos' => ['app_solicitudes_turno_especifico', $horas + ['especialidad_id' => $this->ultimo('app_especialidades')->id]],
        ];
        foreach ([self::GESTOR, self::RESPONSABLE, self::AGENTE, self::OTRO] as $i => $agente) {
            foreach ($tablas as $ruta => [$tabla, $fila]) {
                $creador = in_array($ruta, ['prolongacion', 'turnos-especificos'], true) ? ['creado_por_id' => $agente] : [];
                self::$ids[$ruta][$agente] = (int) DB::table($tabla)->insertGetId(['solicitante_id' => $agente, 'estado' => 'aprobada', 'creado_en' => now()] + $creador + $fila);
            }
            // Cada uno, un cambio con un compañero que no sale en la prueba.
            self::$ids['cambios'][$agente] = (int) DB::table('app_solicitudes_cambio')->insertGetId(['solicitante_id' => $agente, 'destinatario_id' => 7, 'estado' => 'aprobada', 'creado_en' => now(),
                'fecha_solicitante' => $f, 'turno_solicitante' => 'dia', 'fecha_destinatario' => $this->dia(41 + $i), 'turno_destinatario' => 'dia']);
        }
    }

    /** @param  list<int>  $salen */
    private function lista(int $quien, string $ruta, string $query, array $salen): string
    {
        $html = (string) $this->puedeVer($quien, "/{$ruta}{$query}")->getContent();
        foreach (self::$ids[$ruta] as $agente => $id) {
            $this->assertSame(in_array($agente, $salen, true), str_contains($html, url("/{$ruta}/{$id}").'"'), "{$ruta}{$query}: lo del {$agente}, visto por {$quien}");
        }

        return $html;
    }

    /** @return array<string, array{string}> */
    public static function rutas(): array
    {
        return collect(['ap', 'bajas', 'compensacion', 'vacaciones', 'permisos', 'prolongacion', 'turnos-especificos', 'cambios'])->mapWithKeys(fn ($r) => [$r => [$r]])->all();
    }

    #[DataProvider('rutas')]
    public function test_cada_uno_tiene_lo_suyo_y_aparte_lo_que_puede_ver_de_los_demas(string $ruta): void
    {
        $todos = array_keys(self::$ids[$ruta]);

        $html = $this->lista(self::GESTOR, $ruta, '', [self::GESTOR]);
        $this->assertStringContainsString('id="pestanas-lista"', $html);
        $this->assertMatchesRegularExpression('/aria-current="page"\s*>Lo mío</', $html);
        $this->assertStringNotContainsString('id="flt-agente"', $html, 'En «Lo mío» no hay a quién elegir');
        $html = $this->lista(self::GESTOR, $ruta, '?ver=otros', $todos);
        $this->assertMatchesRegularExpression('/aria-current="page"\s*>De todos</', $html);
        $this->assertStringContainsString('name="ver" value="otros"', $html, 'Al filtrar sigue en la misma pestaña');

        // El supervisor ve los cambios de todos; de lo demás, lo de sus agentes.
        $html = $this->lista(self::RESPONSABLE, $ruta, '', [self::RESPONSABLE]);
        $this->assertStringContainsString($ruta === 'cambios' ? '>De todos<' : '>De mis agentes<', $html);
        $this->lista(self::RESPONSABLE, $ruta, '?ver=otros', $ruta === 'cambios' ? $todos : [self::AGENTE]);

        // Quien solo ve lo suyo no tiene pestañas, aunque escriba la dirección.
        foreach (['', '?ver=otros', '?ver=otros&agente=all'] as $query) {
            $html = $this->lista(self::OTRO, $ruta, $query, [self::OTRO]);
            $this->assertStringNotContainsString('id="pestanas-lista"', $html);
            $this->assertStringNotContainsString('name="ver"', $html);
        }
    }

    #[DataProvider('rutas')]
    public function test_cambiar_de_pestana_conserva_los_filtros(string $ruta): void
    {
        $html = html_entity_decode($this->lista(self::GESTOR, $ruta, '?estado=aprobada&page=1', [self::GESTOR]));
        $this->assertStringContainsString("/{$ruta}?estado=aprobada&ver=otros\"", $html);
        $this->lista(self::GESTOR, $ruta, '?estado=rechazada&ver=otros', []);
    }

    public function test_lo_que_espera_aprobacion_sale_arriba_en_las_dos_pestanas(): void
    {
        DB::table('app_solicitudes_ap')->where('id', self::$ids['ap'][self::OTRO])->update(['estado' => 'pendiente_aprobacion']);
        foreach (['', '?ver=otros'] as $query) {
            $html = (string) $this->puedeVer(self::GESTOR, "/ap{$query}")->assertSee('Pendientes de tu aprobación')->getContent();
            $this->assertSame(1, substr_count($html, url('/ap/'.self::$ids['ap'][self::OTRO]).'"'), 'Una sola vez');
        }
    }
}
