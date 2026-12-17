<?php

use App\Models\Policia;
use App\Support\Ausencias;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Periodos de policía tutor del nº 46 en 2027, tal como salen como «PT» en los cuadrantes mensuales de 2027
 * (sin noviembre, que no estaba). Horario de tutor por defecto: 08:00–15:00.
 * Si el agente no existe no hace nada; si no tiene el rol de policía tutor, se le da. Un periodo que choca con
 * otro que ya tiene se salta, así que se puede volver a ejecutar sin duplicar nada.
 */
return new class extends Migration
{
    /** @var list<array{0: string, 1: string}> [desde, hasta] */
    private const PERIODOS = [
        ['2027-01-11', '2027-01-15'], ['2027-01-25', '2027-01-29'],
        ['2027-02-08', '2027-02-12'], ['2027-02-22', '2027-02-26'],
        ['2027-03-08', '2027-03-12'], ['2027-03-22', '2027-03-26'],
        ['2027-04-05', '2027-04-09'], ['2027-04-19', '2027-04-23'],
        ['2027-05-03', '2027-05-07'], ['2027-05-17', '2027-05-21'],
        ['2027-05-31', '2027-06-04'], ['2027-06-14', '2027-06-18'],
        ['2027-09-20', '2027-09-24'],
        ['2027-10-04', '2027-10-08'], ['2027-10-18', '2027-10-22'],
        ['2027-12-01', '2027-12-03'], ['2027-12-13', '2027-12-17'],
    ];

    private const HORA_INICIO = '08:00';

    private const HORA_FIN = '15:00';

    public function up(): void
    {
        $p = $this->agente();
        if (! $p) {
            return;
        }
        DB::transaction(function () use ($p) {
            if (! in_array('ROLE_POLICIA_TUTOR', $p->roles(), true)) {
                DB::table('policias')->where('id', $p->id)->update(['roles' => Policia::rolesParaBd([...$p->roles(), 'ROLE_POLICIA_TUTOR']), 'actualizado_en' => now()]);
            }
            foreach (self::PERIODOS as [$desde, $hasta]) {
                $choca = DB::table('app_policia_tutor')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $hasta)->where('fecha_fin', '>=', $desde)->exists();
                if ($choca) {
                    continue;
                }
                DB::table('app_policia_tutor')->insert(['id' => app(Ausencias::class)->siguienteId('app_policia_tutor', 'policiaTutor'), 'policia_id' => $p->id,
                    'fecha_inicio' => $desde, 'fecha_fin' => $hasta, 'hora_inicio' => self::HORA_INICIO, 'hora_fin' => self::HORA_FIN,
                    'creado_en' => now(), 'actualizado_en' => now()]);
            }
        });
    }

    /** Quita solo estos periodos (con las mismas fechas y horario); el rol de tutor se queda. */
    public function down(): void
    {
        $p = $this->agente();
        if (! $p) {
            return;
        }
        foreach (self::PERIODOS as [$desde, $hasta]) {
            DB::table('app_policia_tutor')->where('policia_id', $p->id)->where('fecha_inicio', $desde)->where('fecha_fin', $hasta)
                ->where('hora_inicio', self::HORA_INICIO)->where('hora_fin', self::HORA_FIN)->delete();
        }
    }

    private function agente(): ?Policia
    {
        return Policia::query()->where(fn ($q) => $q->where('numero_interno', '46')->orWhere('username', '46'))->orderBy('id')->first();
    }
};
