<?php

namespace Tests\E2E;

use App\Support\Fechas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Cambiar a mano el turno de un agente en el cuadrante le avisa, si el día es de hoy en adelante. */
class AvisoDiaCambiadoTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-30), 'hasta' => $this->dia(90), 'fase' => 0]);
    }

    /** @return Collection<int, string> */
    private function avisos(int $pid = self::AGENTE): Collection
    {
        return DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', 'Ha cambiado tu turno%')->pluck('message');
    }

    private function ajuste(string $f, string $modo, array $mas = []): array
    {
        return $mas + ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => $modo];
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_notificaciones')->delete();
    }

    public function test_avisa_de_lo_que_cambia_y_de_que_vuelve_a_estar_como_antes(): void
    {
        [$f] = $this->diaTrabajo(self::AGENTE, $this->dia(8));
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, 'libre', ['motivo' => 'Curso']));
        $this->assertStringContainsString('Se ha avisado al agente del cambio', $this->ultimoAviso);
        $this->assertCount(1, $this->avisos());
        $this->assertMatchesRegularExpression('/^Ha cambiado tu turno en el cuadrante: el '.preg_quote(Fechas::corta($f), '/').', Libre \(antes, .+\)\. Motivo: Curso$/u', $this->avisos()[0]);
        $aviso = DB::table('app_notificaciones')->where('user_id', self::AGENTE)->first();
        $this->como(self::AGENTE)->get(route('notificaciones.abrir', $aviso->id))->assertRedirect(url('/cuadrante').'?mes='.substr($f, 0, 7));

        // Dejar libre lo que ya está libre no es un cambio.
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, 'libre'));
        $this->assertCount(1, $this->avisos());

        $this->ok(1, '/cuadrantes/ajuste/quitar', ['policia_id' => self::AGENTE, 'fecha' => $f]);
        $this->assertCount(2, $this->avisos());
        $this->assertCount(1, $this->avisos()->filter(fn (string $m) => str_contains($m, '(antes, Libre)')));
    }

    public function test_un_solo_aviso_para_varios_dias_seguidos(): void
    {
        $this->ok(1, '/cuadrantes/ajuste/varios', ['policias' => [self::AGENTE, 4], 'desde' => $this->dia(20), 'hasta' => $this->dia(29), 'modo' => 'libre']);
        $this->assertCount(1, $this->avisos());
        $this->assertCount(1, $this->avisos(4));
        $this->assertStringContainsString(', Libre', $this->avisos()[0]);
    }

    public function test_no_avisa_de_un_dia_pasado_ni_de_lo_que_se_cambia_uno_mismo(): void
    {
        [$pasado] = $this->diaTrabajo(self::AGENTE, $this->dia(-20));
        $this->assertLessThan(Fechas::hoy(), $pasado);
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($pasado, 'libre'));
        $this->assertStringNotContainsString('avisado al agente del cambio', $this->ultimoAviso);
        [$f] = $this->diaTrabajo(self::AGENTE, $this->dia(40));
        $this->ponerRoles(self::AGENTE, ['ROLE_ADMIN']);
        $this->ok(self::AGENTE, '/cuadrantes/ajuste', $this->ajuste($f, 'libre'));
        $this->assertCount(0, $this->avisos());
        $this->ponerRoles(self::AGENTE, []);
    }

    public function test_quien_no_quiere_avisos_del_cuadrante_no_lo_recibe(): void
    {
        $pl = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true);
        $pl['meta']['notifPrefsByUser'][(string) self::AGENTE] = ['appEnabled' => true, 'appByKey' => ['cuadrante' => false]];
        DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($pl)]);
        [$f] = $this->diaTrabajo(self::AGENTE, $this->dia(50));
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, 'libre'));
        $this->assertCount(0, $this->avisos());
    }

    public function test_no_hay_errores_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
