<?php

namespace Tests\E2E;

use App\Services\BajaService;
use Illuminate\Support\Facades\DB;

/**
 * Bajas registradas por un mando: el admin o un responsable del cuadrante crea la baja de otro agente
 * y queda aprobada y aplicada al momento, sin aviso de «pendiente de aprobar». La que crea el propio
 * agente sigue pendiente. Un agente no puede crear bajas de otros.
 *
 * Grupo 2 = ids 5, 6, 7 (Nº 104, 105, 106), todos dependen de 2 (Nº 101), que aprueba.
 */
class BajasRegistradasTest extends E2ETestCase
{
    private function ultimaBaja(int $agente): ?object
    {
        return DB::table(BajaService::TABLA)->where('solicitante_id', $agente)->orderByDesc('id')->first();
    }

    private function avisos(int $user, string $texto): int
    {
        return DB::table('app_notificaciones')->where('user_id', $user)->where('message', 'like', "%{$texto}%")->count();
    }

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    public function test_01_admin_y_responsable_registran_bajas_de_otros_aprobadas(): void
    {
        // El admin ve el desplegable de agentes; un agente normal, no.
        $this->puedeVer(1, '/bajas/nueva')->assertSee('name="policia_id"', false)->assertSee('Nº 104');
        $this->puedeVer(5, '/bajas/nueva')->assertDontSee('name="policia_id"', false);

        // El admin registra la baja de Nº 104: aprobada y aplicada, aviso al agente y ninguno a quien aprueba.
        [$f] = $this->diaTrabajo(5, $this->dia(30));
        $pendientesAntes = $this->avisos(2, 'Nueva solicitud de baja');
        $this->ok(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja médica']);
        $b = $this->ultimaBaja(5);
        $this->assertNotNull($b);
        $this->assertSame('aprobada', $b->estado);
        $this->assertSame(1, (int) $b->aprobada_por_id);
        $this->assertSame([], array_filter($this->tiposDia(5, $f), fn ($t) => str_starts_with($t, 'trabajo')), "El {$f} de Nº 104 debía quedar como baja");
        $this->assertContains('baja', array_map(fn ($t) => explode(':', $t)[0], $this->tiposDia(5, $f)));
        $this->assertSame(1, $this->avisos(5, 'Se te ha registrado una baja'));
        $this->assertSame(0, $this->avisos(5, 'ha sido aprobada'));
        $this->assertSame($pendientesAntes, $this->avisos(2, 'Nueva solicitud de baja'), 'No debía avisarse para aprobar');
        $this->puedeVer(5, "/bajas/{$b->id}")->assertSee('Baja médica');

        // Las comprobaciones de siempre: solapes y fechas pasadas.
        $this->assertStringContainsString('solapa', $this->rechazado(1, '/bajas', ['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Otra vez']));
        $this->assertStringContainsString('pasadas', $this->rechazado(1, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $this->dia(-2), 'fecha_fin' => $this->dia(-2), 'motivo' => 'Baja médica']));

        // Un responsable del cuadrante (Nº 103, id 4) también la registra aprobada, ve el listado y el detalle.
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [4]]]);
        $this->puedeVer(4, '/bajas/nueva')->assertSee('name="policia_id"', false);
        [$f6] = $this->diaTrabajo(6, $this->dia(30));
        $this->ok(4, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $f6, 'fecha_fin' => $f6, 'motivo' => 'Accidente']);
        $b6 = $this->ultimaBaja(6);
        $this->assertSame('aprobada', $b6->estado);
        $this->assertSame(4, (int) $b6->aprobada_por_id);
        $this->assertSame(1, $this->avisos(6, 'Se te ha registrado una baja'));
        $this->puedeVer(4, '/bajas')->assertSee("/bajas/{$b6->id}\"", false)->assertSee("/bajas/{$b->id}\"", false);
        $this->puedeVer(4, "/bajas/{$b6->id}")->assertSee('Accidente');
    }

    public function test_02_el_agente_crea_la_suya_y_queda_pendiente(): void
    {
        [$f] = $this->diaTrabajo(7, $this->dia(60));
        $antes = $this->avisos(2, 'Nueva solicitud de baja');
        // Con su propio id en policia_id es lo mismo que sin él: su baja, pendiente.
        $this->ok(7, '/bajas', ['policia_id' => 7, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe']);
        $b = $this->ultimaBaja(7);
        $this->assertSame('pendiente_aprobacion', $b->estado);
        $this->assertSame($antes + 1, $this->avisos(2, 'Nueva solicitud de baja'), 'Quien aprueba debía recibir el aviso');
        $this->assertSame(0, $this->avisos(7, 'Se te ha registrado una baja'));
    }

    public function test_03_un_agente_no_crea_bajas_de_otros(): void
    {
        [$f] = $this->diaTrabajo(6, $this->dia(90));
        $antes6 = DB::table(BajaService::TABLA)->where('solicitante_id', 6)->count();
        $antes5 = DB::table(BajaService::TABLA)->where('solicitante_id', 5)->count();

        $this->assertStringContainsString('responsable del cuadrante', $this->rechazado(5, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja de otro']));
        // Ni el supervisor, que no es responsable del cuadrante.
        $this->rechazado(2, '/bajas', ['policia_id' => 6, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Baja de otro']);

        $this->assertSame($antes6, DB::table(BajaService::TABLA)->where('solicitante_id', 6)->count());
        $this->assertSame($antes5, DB::table(BajaService::TABLA)->where('solicitante_id', 5)->count());
    }
}
