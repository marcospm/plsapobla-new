<?php

namespace Tests\E2E;

use App\Services\ApService;
use App\Support\CuadranteMensual;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Poner una ausencia desde el cuadrante («Ajustar este día») o desde su apartado del menú tiene que dar lo mismo: la misma
 * solicitud, los mismos días del cuadrante, los mismos avisos y los mismos rechazos. Lo usa un responsable del cuadrante.
 * Cada petición se deshace al acabar, así que las dos vías parten de lo mismo.
 */
class AusenciaMismasReglasPorLasDosViasTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const RESPONSABLE = 5;

    private const MOTIVO = ['motivo' => 'Asunto familiar'];

    /** Modo del ajuste => ruta de su apartado. */
    private const RUTAS = ['ap' => 'ap', 'compensacion' => 'compensacion', 'vacaciones' => 'vacaciones', 'baja' => 'bajas', 'permiso' => 'permisos'];

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-10), 'hasta' => $this->dia(60), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-10), 'hasta' => $this->dia(60), 'fase' => 3]);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [self::RESPONSABLE]], 'telegram' => ['enabled' => true, 'botToken' => 'prueba']]);
        foreach (range(1, 7) as $id) {
            DB::table('policias')->where('id', $id)->update(['telegram_chat_id' => (string) (1000 + $id), 'dias_compensacion' => 5]);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    /** Como en la app, cada petición estrena controlador (en las pruebas la ruta lo guarda, con el estado ya leído). */
    protected function como(int $id): static
    {
        foreach (app('router')->getRoutes() as $ruta) {
            $ruta->flushController();
        }

        return parent::como($id);
    }

    /** @return array<string, mixed> */
    private function ajuste(string $modo, string $fecha, array $mas = []): array
    {
        return ['policia_id' => self::AGENTE, 'fecha' => $fecha, 'modo' => $modo] + $mas;
    }

    /** Lo que enviaría el formulario del apartado para ese día. */
    private function formularioApartado(string $modo, string $fecha, string $turno, array $mas): array
    {
        return ['policia_id' => self::AGENTE] + $mas + (in_array($modo, ['ap', 'compensacion'], true)
            ? ['fecha' => $fecha, 'turno' => $turno] : ['fecha_inicio' => $fecha, 'fecha_fin' => $fecha]);
    }

    /**
     * Solicitudes, día del cuadrante y avisos que deja la petición. Se deshace al acabar.
     *
     * @return array<string, mixed>
     */
    private function resultado(callable $antes, string $url, array $datos, string $fecha): array
    {
        DB::beginTransaction();
        try {
            $antes();
            $avisos = DB::table('app_notificaciones')->pluck('id');
            $enviados = count(Http::recorded());
            $this->como(self::RESPONSABLE)->post($url, $datos);
            $sinHoras = fn ($s) => array_filter((array) $s, fn ($k) => ! str_ends_with($k, '_en'), ARRAY_FILTER_USE_KEY);

            return [
                'rechazada' => self::errores() !== [],
                'solicitudes' => array_map(fn ($m) => DB::table("app_solicitudes_{$m}")->orderBy('id')->get()->map($sinHoras)->all(), array_keys(self::RUTAS)),
                'dia' => $this->tiposDia(self::AGENTE, $fecha),
                'campana' => DB::table('app_notificaciones')->whereNotIn('id', $avisos)->get()->map(fn ($n) => "{$n->user_id} {$n->message} {$n->hash}")->sort()->values()->all(),
                'telegram' => Http::recorded()->slice($enviados)->map(fn ($p) => $p[0]['chat_id'].' '.$p[0]['text'])->sort()->values()->all(),
            ];
        } finally {
            DB::rollBack();
            session()->flush();
        }
    }

    public function test_cada_ausencia_da_lo_mismo_desde_el_cuadrante_que_desde_su_apartado(): void
    {
        [$f, $turno] = $this->diaCompensable(self::AGENTE, $this->dia(5));
        [$pasado, $turnoPasado] = $this->diaTrabajo(self::AGENTE, $this->dia(-8));
        [$lejos, $turnoLejos] = $this->diaTrabajo(self::AGENTE, $this->dia(45));
        $tipo = ['tipo_permiso_id' => (int) DB::table('app_tipos_permiso')->min('id')];
        $casos = [
            'normal' => [$f, $turno, fn () => null, self::MOTIVO],
            'sin cupo' => [$f, $turno, function () use ($f) {
                DB::table('policias')->where('id', self::AGENTE)->update(['dias_ap_defecto' => 0, 'dias_compensacion' => 0]);
                DB::table('app_cuotas')->updateOrInsert(['policia_id' => self::AGENTE, 'anio' => (int) substr($f, 0, 4)], ['dias_vacaciones' => 0]);
            }, self::MOTIVO],
            'Sant Antoni' => [$f, $turno, fn () => $this->guardarReglas(['santAntoni' => ['inicio' => $f, 'fin' => $f]]), self::MOTIVO],
            'bajo mínimos' => [$f, $turno, fn () => $this->guardarReglas(['ap' => ['minAgentesEnTurno' => 9], 'compensacion' => ['minAgentesEnTurno' => 9], 'vacaciones' => ['maxPersonasPorGrupo' => 0]]), self::MOTIVO],
            'ya de baja' => [$f, $turno, fn () => $this->ok(1, '/bajas', $this->formularioApartado('baja', $f, $turno, self::MOTIVO)), self::MOTIVO],
            'fecha pasada' => [$pasado, $turnoPasado, fn () => null, self::MOTIVO],
            'a más de 30 días' => [$lejos, $turnoLejos, fn () => null, self::MOTIVO],
            'motivo corto' => [$f, $turno, fn () => null, ['motivo' => 'x']],
        ];
        foreach ($casos as $caso => [$fecha, $t, $antes, $motivo]) {
            foreach (self::RUTAS as $modo => $ruta) {
                $mas = $motivo + ($modo === 'permiso' ? $tipo : []);
                $menu = $this->resultado($antes, "/{$ruta}", $this->formularioApartado($modo, $fecha, $t, $mas), $fecha);
                $cuadrante = $this->resultado($antes, '/cuadrantes/ajuste', $this->ajuste($modo, $fecha, $mas), $fecha);
                $this->assertEquals($menu, $cuadrante, "{$modo}, {$caso}: no da lo mismo desde el cuadrante");
                if ($caso === 'normal') {
                    $this->assertFalse($menu['rechazada'], "{$modo} debía aceptarse");
                    $this->assertNotSame([], $menu['campana']);
                }
            }
        }
    }

    public function test_con_varios_turnos_hay_que_elegir_cual_y_solo_se_pone_ese(): void
    {
        [$f] = $this->diaCompensable(self::AGENTE, $this->dia(5));
        $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', $this->ajuste('doble', $f));
        $this->guardarReglas(['ap' => ['minAgentesEnTurno' => 0], 'compensacion' => ['minAgentesEnTurno' => 0]]);
        $this->puedeVer(self::RESPONSABLE, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}")->assertSee('id="aj-turno-elegido"', false);

        foreach (['ap', 'compensacion'] as $modo) {
            $this->assertStringContainsString('elige cuál', $this->rechazado(self::RESPONSABLE, '/cuadrantes/ajuste', $this->ajuste($modo, $f, self::MOTIVO)));
            $this->rechazado(self::RESPONSABLE, '/cuadrantes/ajuste/varios', ['policias' => [self::AGENTE], 'desde' => $f, 'hasta' => $this->dia(20), 'modo' => $modo, 'motivo' => 'x']);
        }
        $this->assertSame(['trabajo:dia', 'trabajo:noche'], $this->tiposDia(self::AGENTE, $f), 'Un rechazo no deja nada a medias');

        $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', $this->ajuste('ap', $f, self::MOTIVO + ['turno' => 'dia']));
        $this->assertSame(['ap:dia', 'trabajo:noche'], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame(1, DB::table('app_solicitudes_ap')->where('solicitante_id', self::AGENTE)->count());
        $this->assertSame(1, DB::table('app_auditoria')->where('accion', 'ajuste_ap')->count());
    }

    public function test_quitar_el_ajuste_no_devuelve_una_ausencia_ya_anulada(): void
    {
        [$f, $turno] = $this->diaCompensable(self::AGENTE, $this->dia(5));
        foreach (self::RUTAS as $modo => $ruta) {
            DB::beginTransaction();
            $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', $this->ajuste($modo, $f, self::MOTIVO + ['tipo_permiso_id' => DB::table('app_tipos_permiso')->min('id')]));
            $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', $this->ajuste('libre', $f));
            $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste/quitar', ['policia_id' => self::AGENTE, 'fecha' => $f]);
            $this->assertSame(["trabajo:{$turno}"], $this->tiposDia(self::AGENTE, $f), "Tras quitar el ajuste ({$modo})");
            $this->assertSame('cancelada', $this->ultimo("app_solicitudes_{$modo}")->estado);
            DB::rollBack();
        }
    }

    public function test_poner_otra_cosa_encima_retira_la_cobertura_y_avisa_como_al_cancelarla(): void
    {
        [$f, $turno] = $this->diaCompensable(self::AGENTE, $this->dia(5));
        $num = DB::table('policias')->where('id', self::AGENTE)->value('numero_interno');
        foreach (['ap' => 'AP', 'vacaciones' => 'vacaciones', 'compensacion' => 'compensación', 'baja' => 'baja', 'permiso' => 'permiso'] as $modo => $nombre) {
            $quedan = [];
            $avisados = [];
            foreach (['apartado', 'cuadrante'] as $via) {
                DB::beginTransaction();
                $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', $this->ajuste($modo, $f, self::MOTIVO + ['tipo_permiso_id' => DB::table('app_tipos_permiso')->min('id')]));
                $s = $this->ultimo("app_solicitudes_{$modo}");
                DB::table('app_vacantes')->insert(['id' => 900, 'fecha' => $f, 'turno' => $turno, 'motivo' => "Cobertura por {$nombre} · Nº {$num} · id ".self::AGENTE,
                    'solicitud_baja_id' => $modo === 'baja' ? $s->id : null, 'creado_por_id' => 1, 'creado_en' => now()]);
                $enviados = count(Http::recorded());
                $via === 'apartado'
                    ? $this->ok(self::RESPONSABLE, '/'.self::RUTAS[$modo]."/{$s->id}/cancelar", ['motivo' => 'El día se ha cambiado desde el cuadrante general.'])
                    : $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', $this->ajuste((string) CuadranteMensual::normalizar($turno), $f));
                $quedan[$via] = DB::table('app_vacantes')->count();
                $avisados[$via] = Http::recorded()->slice($enviados)->map(fn ($p) => $p[0]['chat_id'].' '.$p[0]['text'])->values()->all();
                DB::rollBack();
            }
            $this->assertSame($quedan['apartado'], $quedan['cuadrante'], "Turnos extra de cobertura ({$modo})");
            $this->assertSame($modo === 'permiso' ? 1 : 0, $quedan['cuadrante'], "Turnos extra de cobertura ({$modo})");
            $this->assertSame($avisados['apartado'], $avisados['cuadrante'], "Telegram ({$modo})");
        }
    }

    public function test_el_ap_puede_gastar_dias_del_anio_anterior(): void
    {
        [$f] = $this->diaCompensable(self::AGENTE, $this->dia(5));
        $anterior = (int) substr($f, 0, 4) - 1;
        $this->anioSinCupo($anterior - 1);
        $this->puedeVer(self::RESPONSABLE, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}")->assertSee("<option value=\"{$anterior}\"", false);
        $this->rechazado(self::RESPONSABLE, '/cuadrantes/ajuste', $this->ajuste('ap', $f, self::MOTIVO + ['anio' => $anterior - 1]));
        $this->ok(self::RESPONSABLE, '/cuadrantes/ajuste', $this->ajuste('ap', $f, self::MOTIVO + ['anio' => $anterior]));
        $this->assertSame($anterior, ApService::anioDe($this->ultimo('app_solicitudes_ap')));
    }
}
