<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cuenta de compensación de cada agente, en días y horas sueltas (al juntar las de un día pasan a ser un día): lo que se le suma (formación, horas extra…) o se le quita, por qué y
 * quién lo puso. No caducan. Los días que disfruta son las solicitudes de CompensacionService, que restan de esta cuenta.
 * El total concedido se guarda en policias.dias_compensacion y solo se cambia desde aquí.
 */
class DiasCompensacionService
{
    public const TABLA = 'app_compensacion_movimientos';

    public const MAX_DIAS = 60;

    public const MAX_HORAS = 200;

    /** Horas que admite cada opción de la hoja: [más de, hasta]. Las que no están no ponen límite. */
    private const HORAS_OPCION = ['fest_6_25_1' => [0, 6], 'fest_12_50_1' => [0, 12], 'lab_6_25_1' => [0, 6], 'lab_12_50_1' => [0, 12],
        'fest_4_25_1' => [0, 4], 'fest_8_50_1' => [0, 8], 'lab_4_25_1' => [0, 4], 'lab_8_50_1' => [0, 8], 'pro_3' => [0, 3], 'pro_mas3' => [3, INF]];

    /** Tipo de horas al que corresponde cada grupo de opciones. */
    private const TIPO_OPCION = ['fest' => 'festives', 'lab' => 'laborals', 'pro' => 'prolongacio'];

    public function __construct(private AppState $state, private Avisos $avisos, private Reglas $reglas) {}

    /** El administrador y los responsables del cuadrante, si la compensación está activada en Configuraciones. */
    public function puedeGestionar(Policia $u): bool
    {
        return $u->gestionaCuadrante() && $this->state->moduloVisible('compensacion');
    }

    /**
     * Lo que no cuadra entre lo que el agente ha marcado en la hoja, para que lo mire quien decide.
     *
     * @param  array<string, mixed>  $datos
     * @return list<string>
     */
    public static function dudas(array $datos): array
    {
        $opcion = (string) ($datos['opcio'] ?? '');
        $marcada = HojaHorasExtraService::opciones($opcion)[$opcion] ?? null;
        if (! $marcada) {
            return [];
        }
        $dudas = [];
        $texto = $marcada[0].' · '.$marcada[2];
        $horas = str_replace(',', '.', trim((string) ($datos['totalHores'] ?? '')));
        [$masDe, $hasta] = self::HORAS_OPCION[$opcion] ?? [0, INF];
        if (is_numeric($horas) && ((float) $horas > $hasta || (float) $horas <= $masDe)) {
            $dudas[] = 'Pone '.str_replace('.', ',', $horas).' horas, pero la opción marcada es «'.$texto.'».';
        }
        $tipo = (string) ($datos['tipusHores'] ?? '');
        if (isset(HojaHorasExtraService::TIPOS_HORAS[$tipo]) && $tipo !== self::TIPO_OPCION[strtok($opcion, '_')]) {
            $dudas[] = 'El tipo de horas es «'.HojaHorasExtraService::TIPOS_HORAS[$tipo][0].'», pero la opción marcada es de «'.$marcada[0].'».';
        }
        if ($opcion === 'lab_2' && ($datos['tipusCompensacio'] ?? '') === 'cobrament') {
            $dudas[] = 'Pide cobro, pero la opción marcada solo da días libres.';
        }

        return $dudas;
    }

    /**
     * Al procesar una hoja queda por decidir su compensación, salvo que el agente solo pida cobrar: las opciones de festivos y
     * laborables llevan días aunque se cobre una parte.
     *
     * @param  array<string, mixed>  $datos
     */
    public static function estadoAlProcesar(array $datos): string
    {
        return ($datos['tipusCompensacio'] ?? '') === 'cobrament' && ! in_array(strtok((string) ($datos['opcio'] ?? ''), '_'), ['fest', 'lab'], true) ? 'no' : 'pendiente';
    }

    /** Hojas procesadas a las que falta decidir los días. Con la hoja apagada en Configuraciones, ninguna. */
    public function hojasPendientes(): Collection
    {
        if (! HojaHorasExtraService::activa()) {
            return collect();
        }

        return DB::table(HojaHorasExtraService::TABLA)->where('estado', 'procesada')->where('compensacion', 'pendiente')->orderBy('fecha')->orderBy('id')->get();
    }

    public function cuantasPendientes(): int
    {
        return HojaHorasExtraService::activa() ? DB::table(HojaHorasExtraService::TABLA)->where('estado', 'procesada')->where('compensacion', 'pendiente')->count() : 0;
    }

    /** Lo que se decidió con una hoja. */
    public function deHoja(int $hojaId): ?object
    {
        return DB::table(self::TABLA)->where('hoja_id', $hojaId)->whereNull('anulado_en')->orderByDesc('id')->first();
    }

    /**
     * Lo que se le ha dado a cada agente solo por horas extra, en minutos: sin formación ni otros motivos, sin lo anulado y sin
     * restar los días que ya ha disfrutado, que salen de la cuenta común.
     *
     * @param  list<int>  $pids
     * @return array<int, int> agente => minutos
     */
    public function porHorasExtra(array $pids): array
    {
        return DB::table(self::TABLA)->whereIn('policia_id', $pids)->where('origen', TipoCompensacionService::HORAS_EXTRA)->whereNull('anulado_en')->groupBy('policia_id')
            ->selectRaw('policia_id, sum(dias) as dias, sum(minutos) as minutos')->get()
            ->mapWithKeys(fn (object $m) => [(int) $m->policia_id => (int) $m->dias * $this->minutosDia() + (int) $m->minutos])->all() + array_fill_keys($pids, 0);
    }

    /** Cuántos minutos son un día libre (Configuraciones). */
    public function minutosDia(): int
    {
        return $this->reglas->compensacion()['horasPorDia'] * 60;
    }

    /** Horas escritas en un formulario («3», «3,5»), en minutos. Vacío es 0. */
    public static function aMinutos(mixed $horas): int
    {
        $h = str_replace(',', '.', trim(is_scalar($horas) ? (string) $horas : ''));
        if ($h === '') {
            return 0;
        }
        if (! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $h) || (float) $h > self::MAX_HORAS || fmod((float) $h * 2, 1) !== 0.0) {
            throw new ErrorNegocio('Las horas tienen que ir de media en media hora (por ejemplo, 3 o 3,5), hasta '.self::MAX_HORAS.'.');
        }

        return (int) round((float) $h * 60);
    }

    /** Suma (o quita, con números negativos) días y horas sueltas a la cuenta de un agente. */
    public function anadir(Policia $u, int $pid, int $dias, int $minutos, string $origen, string $motivo): void
    {
        $this->assertGestionar($u);
        $motivo = trim($motivo);
        if (! isset(TipoCompensacionService::nombres()[$origen])) {
            throw new ErrorNegocio('Elige de qué son los días o las horas.');
        }
        if (($dias === 0 && $minutos === 0) || abs($dias) > self::MAX_DIAS) {
            throw new ErrorNegocio('Indica cuántos días (hasta '.self::MAX_DIAS.') o cuántas horas.');
        }
        if ($motivo === '') {
            throw new ErrorNegocio('Escribe el motivo: es lo que verá el agente.');
        }
        ComoUsuario::autorizado($u, fn () => $this->apuntar($u, $pid, $dias, $minutos, $origen, $motivo));
        $suma = $dias > 0 || $minutos > 0;
        $this->avisar($pid, ($suma ? 'Se te han añadido ' : 'Se te han quitado ').self::texto($dias, $minutos).' de compensación. Motivo: '.rtrim($motivo, '.').'.', $suma ? 'success' : 'warning');
    }

    /** Decide los días y las horas de una hoja procesada: 0 si no le corresponde nada. */
    public function gestionarHoja(Policia $u, int $hojaId, int $dias, int $minutos = 0, string $motivo = ''): void
    {
        $this->assertGestionar($u);
        if ($dias < 0 || $dias > self::MAX_DIAS || $minutos < 0) {
            throw new ErrorNegocio('Indica cuántos días, entre 0 y '.self::MAX_DIAS.'.');
        }
        $h = ComoUsuario::autorizado($u, function () use ($u, $hojaId, $dias, $minutos, $motivo): object {
            $h = DB::table(HojaHorasExtraService::TABLA)->where('id', $hojaId)->lockForUpdate()->first() ?? throw new ErrorNegocio('Hoja no encontrada.');
            if ($h->estado !== 'procesada') {
                throw new ErrorNegocio('Primero hay que marcar la hoja como procesada.');
            }
            if ($h->compensacion === 'gestionada') {
                throw new ErrorNegocio('La compensación de esta hoja ya está gestionada. Para cambiarla, anúlala antes.');
            }
            $this->apuntar($u, (int) $h->policia_id, $dias, $minutos, TipoCompensacionService::HORAS_EXTRA, trim($motivo), $hojaId);
            DB::table(HojaHorasExtraService::TABLA)->where('id', $hojaId)->update(['compensacion' => 'gestionada']);

            return $h;
        });
        $motivo = trim($motivo) !== '' ? ' '.rtrim(trim($motivo), '.').'.' : '';
        $deQue = 'por la hoja de horas extra del '.Fechas::corta($h->fecha);
        $hay = $dias || $minutos;
        $this->avisar((int) $h->policia_id, ($hay ? 'Se te han añadido '.self::texto($dias, $minutos)." de compensación {$deQue}." : "No se te añaden días de compensación {$deQue}.").$motivo, $hay ? 'success' : 'info');
    }

    /** Anula un apunte. Si venía de una hoja, la hoja vuelve a quedar pendiente de gestionar. */
    public function anular(Policia $u, int $id): void
    {
        $this->assertGestionar($u);
        $m = ComoUsuario::autorizado($u, function () use ($u, $id): object {
            $m = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Apunte no encontrado.');
            if ($m->anulado_en) {
                throw new ErrorNegocio('Ese apunte ya está anulado.');
            }
            $this->mover((int) $m->policia_id, -(int) $m->dias, -(int) $m->minutos, (int) $m->minutos_dia ?: null);
            DB::table(self::TABLA)->where('id', $id)->update(['anulado_en' => now(), 'anulado_por_id' => $u->id]);
            if ($m->hoja_id) {
                DB::table(HojaHorasExtraService::TABLA)->where('id', $m->hoja_id)->where('compensacion', 'gestionada')->update(['compensacion' => 'pendiente']);
            }
            $this->auditar($u, 'compensacion_anular', (int) $m->policia_id, 'Días de compensación anulados', self::conSigno((int) $m->dias, (int) $m->minutos), $m->hoja_id, (string) $m->motivo);

            return $m;
        });
        [$dias, $minutos] = [(int) $m->dias, (int) $m->minutos];
        if ($dias || $minutos) {
            $texto = self::texto($dias, $minutos).' de compensación';
            $this->avisar((int) $m->policia_id, $dias > 0 || $minutos > 0 ? "Se ha anulado lo que se te había añadido: {$texto}." : "Se te devuelven {$texto}.", 'info');
        }
    }

    /** Tras cambiar cuántas horas son un día: a quien ya le llegan las sueltas, se le convierten en días. */
    public function juntarHorasSueltas(Policia $u): void
    {
        $pids = DB::table('policias')->where('minutos_compensacion', '>=', $this->minutosDia())->pluck('id');
        if ($pids->isNotEmpty()) {
            ComoUsuario::autorizado($u, fn () => $pids->each(fn ($pid) => $this->guardarCuenta(Policia::query()->whereKey($pid)->lockForUpdate()->first(), 0, 0)));
        }
    }

    /** @return Collection<int, object> apuntes del agente, el último primero, con quién lo puso */
    public function movimientos(int $pid): Collection
    {
        return DB::table(self::TABLA.' as m')->leftJoin('policias as a', 'a.id', '=', 'm.creado_por_id')->where('m.policia_id', $pid)
            ->orderByDesc('m.id')->get(['m.*', 'a.numero_interno as autor_num', 'a.nombre as autor_nombre']);
    }

    public static function conSigno(int $dias, int $minutos = 0): string
    {
        return ($dias > 0 || $minutos > 0 ? '+' : ($dias < 0 || $minutos < 0 ? '−' : '')).self::texto($dias, $minutos);
    }

    /** «2 días y 3,5 h», «1 día», «3 h» o «0 días», sin signo. */
    public static function texto(int $dias, int $minutos = 0): string
    {
        [$dias, $minutos] = [abs($dias), abs($minutos)];
        $partes = [];
        if ($dias || ! $minutos) {
            $partes[] = $dias === 1 ? '1 día' : "{$dias} días";
        }
        if ($minutos) {
            $partes[] = str_replace('.', ',', (string) round($minutos / 60, 2)).' h';
        }

        return implode(' y ', $partes);
    }

    private function assertGestionar(Policia $u): void
    {
        if (! $this->puedeGestionar($u)) {
            throw new ErrorNegocio('Los días de compensación los gestiona el administrador o un responsable del cuadrante.');
        }
    }

    private function apuntar(Policia $u, int $pid, int $dias, int $minutos, string $origen, string $motivo, ?int $hojaId = null): void
    {
        $this->mover($pid, $dias, $minutos);
        DB::table(self::TABLA)->insert(['policia_id' => $pid, 'dias' => $dias, 'minutos' => $minutos, 'minutos_dia' => $minutos ? $this->minutosDia() : null, 'origen' => $origen, 'hoja_id' => $hojaId,
            'motivo' => mb_substr($motivo, 0, 500) ?: null, 'creado_por_id' => $u->id, 'creado_en' => now()]);
        $this->auditar($u, 'compensacion_dias', $pid, 'Días de compensación', self::conSigno($dias, $minutos), $hojaId, $motivo);
    }

    /** Cambia lo concedido sin dejarlo por debajo de lo que ya ha pedido o disfrutado. $minutosDia: con cuántos se deshace un día. */
    private function mover(int $pid, int $dias, int $minutos, ?int $minutosDia = null): void
    {
        $p = Policia::query()->whereKey($pid)->lockForUpdate()->first();
        if (! $p || $p->eliminado || $p->esCuentaAdmin()) {
            throw new ErrorNegocio('Elige un agente.');
        }
        $this->guardarCuenta($p, $dias, $minutos, $minutosDia);
    }

    /** Las horas sueltas se quedan siempre por debajo de un día: si llegan, suman un día; si faltan, se deshace uno. */
    private function guardarCuenta(Policia $p, int $dias, int $minutos, ?int $minutosDia = null): void
    {
        $saldo = app(CompensacionService::class)->saldo($p);
        $total = (int) $p->dias_compensacion + $dias;
        $sueltos = $saldo['minutos'] + $minutos;
        while ($sueltos < 0) {
            $sueltos += $minutosDia ?? $this->minutosDia();
            $total--;
        }
        $total += intdiv($sueltos, $this->minutosDia());
        $sueltos %= $this->minutosDia();
        if (($dias < 0 || $minutos < 0) && $total < $saldo['usados']) {
            throw new ErrorNegocio('Nº '.$p->etiqueta().' solo tiene '.self::texto($saldo['restantes'], $saldo['minutos']).' de compensación sin usar: no se le pueden quitar '.self::texto($dias, $minutos).'.');
        }
        DB::table('policias')->where('id', $p->id)->update(['dias_compensacion' => $total, 'minutos_compensacion' => $sueltos, 'actualizado_en' => now()]);
    }

    private function auditar(Policia $u, string $accion, int $pid, string $que, string $cuanto, ?int $hojaId, string $motivo): void
    {
        $num = (string) (Policia::whereKey($pid)->value('numero_interno') ?: $pid);
        DB::table('app_auditoria')->insert(['accion' => $accion, 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username, 'objetivo_id' => $pid, 'objetivo_label' => $num,
            'resumen' => "{$que} · {$num} · {$cuanto}", 'detalle' => trim(($hojaId ? "Hoja de horas extra #{$hojaId}. " : '').$motivo), 'canal' => 'app']);
    }

    private function avisar(int $pid, string $texto, string $tipo): void
    {
        $p = Policia::find($pid);
        $saldo = $p ? app(CompensacionService::class)->saldo($p) : ['restantes' => 0, 'minutos' => 0];
        $this->avisos->campana($pid, $tipo, "{$texto} Tienes ".self::texto($saldo['restantes'], $saldo['minutos']).' sin usar.', '/compensacion/dias', 'compensacion');
    }
}
