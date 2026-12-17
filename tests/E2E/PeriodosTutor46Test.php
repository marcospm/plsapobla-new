<?php

namespace Tests\E2E;

use App\Models\Policia;
use Illuminate\Support\Facades\DB;

/** La migración da de alta los periodos de policía tutor del nº 46 en 2027 (los «PT» de los cuadrantes). */
class PeriodosTutor46Test extends E2ETestCase
{
    private function migracion(): object
    {
        return require database_path('migrations/2026_12_17_151310_anadir_periodos_policia_tutor_2027_del_46.php');
    }

    public function test_da_de_alta_los_periodos_del_46_con_su_rol_y_sin_duplicar(): void
    {
        DB::table('policias')->where('id', 7)->update(['numero_interno' => '46']);
        DB::table('app_policia_tutor')->insert(['id' => 900001, 'policia_id' => 7, 'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-01-15', 'hora_inicio' => '09:00', 'hora_fin' => '14:00']);
        $this->assertNotContains('ROLE_POLICIA_TUTOR', Policia::find(7)->roles());

        $this->migracion()->up();
        $this->migracion()->up();

        $periodos = DB::table('app_policia_tutor')->where('policia_id', 7)->orderBy('fecha_inicio')->get();
        $this->assertCount(17, $periodos, 'Los 17 periodos, sin duplicar al repetir');
        $this->assertSame('09:00', $periodos->first()->hora_inicio, 'El periodo que ya tenía no se toca');
        $this->assertSame(['2027-05-31', '2027-06-04', '08:00', '15:00'], [substr($periodos[10]->fecha_inicio, 0, 10), substr($periodos[10]->fecha_fin, 0, 10), $periodos[10]->hora_inicio, $periodos[10]->hora_fin]);
        $this->assertSame('2027-12-17', substr($periodos->last()->fecha_fin, 0, 10));
        $this->assertContains('ROLE_POLICIA_TUTOR', Policia::find(7)->roles(), 'Se le da el rol de policía tutor');
        $this->assertSame(0, DB::table('app_policia_tutor')->where('policia_id', '!=', 7)->count(), 'A nadie más');

        $this->migracion()->down();
        $this->assertSame(1, DB::table('app_policia_tutor')->where('policia_id', 7)->count(), 'Al deshacer solo queda el que ya tenía');
    }
}
