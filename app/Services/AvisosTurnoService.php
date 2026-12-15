<?php

namespace App\Services;

use App\Http\Controllers\OrdenServicioController;
use App\Models\Policia;
use App\Support\Avisos;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Avisos automáticos de Telegram de cada turno (día 06:00–18:00, noche 18:00–06:00):
 *  - «instrucciones»: X minutos antes de empezar, las órdenes e instrucciones previstas para ese turno
 *    (Hojas de servicio → Planificar). Solo si hay alguna.
 *  - «parte»: X minutos antes de acabar, el recordatorio de rellenar el parte diario de servicio.
 * Lo llama cada minuto la tarea programada (php artisan avisos:turno). Cada aviso sale una sola vez
 * (tabla app_avisos_turno). Si la tarea se retrasa, se envía igual hasta MARGEN minutos después
 * del inicio o del fin. Telegram es un apoyo: un fallo no afecta a nada más.
 */
class AvisosTurnoService
{
    public const TABLA = 'app_avisos_turno';

    /** Minutos de margen tras el inicio o el fin en los que el aviso aún se envía si la tarea se retrasó. */
    public const MARGEN = 5;

    public const DURACION_HORAS = 12;

    public function __construct(private Reglas $reglas, private Avisos $avisos, private HojaServicioService $hojas) {}

    /**
     * Envía los avisos que tocan ahora.
     *
     * @return list<array{tipo: string, fecha: string, turno: string, destinatarios: int}>
     */
    public function enviarPendientes(?DateTimeImmutable $ahora = null): array
    {
        $ahora ??= new DateTimeImmutable('now', Fechas::tz());
        if (! $this->avisos->telegramActivo()) {
            return [];
        }
        $min = $this->reglas->avisosTurno();
        $hecho = [];
        foreach ([-1, 0, 1] as $d) {
            $f = $ahora->modify("{$d} day")->format('Y-m-d');
            foreach (['dia', 'noche'] as $turno) {
                $inicio = Fechas::inicioTurno($f, $turno);
                $fin = $inicio->modify('+'.self::DURACION_HORAS.' hours');
                foreach (['instrucciones' => [$inicio, $min['minutosAntesInicio']], 'parte' => [$fin, $min['minutosAntesFin']]] as $tipo => [$momento, $antes]) {
                    if ($ahora < $momento->modify("-{$antes} minutes") || $ahora >= $momento->modify('+'.self::MARGEN.' minutes')) {
                        continue;
                    }
                    $n = $this->enviar($tipo, $f, $turno, $inicio, $fin);
                    if ($n !== null) {
                        $hecho[] = ['tipo' => $tipo, 'fecha' => $f, 'turno' => $turno, 'destinatarios' => $n];
                    }
                }
            }
        }

        return $hecho;
    }

    /** Envía un aviso si no se había enviado ya. Devuelve a cuántos llegó, o null si no tocaba. */
    private function enviar(string $tipo, string $f, string $turno, DateTimeImmutable $inicio, DateTimeImmutable $fin): ?int
    {
        if (DB::table(self::TABLA)->where('fecha', $f)->where('turno', $turno)->where('tipo', $tipo)->exists()) {
            return null;
        }
        $valores = ['fecha' => Fechas::conDia($f), 'turno' => CuadranteMensual::labelTurno($turno), 'inicio' => $inicio->format('H:i'), 'fin' => $fin->format('H:i')];
        $teclado = null;
        if ($tipo === 'instrucciones') {
            $previstas = $this->hojas->previstas($f, $turno);
            if ($previstas->isEmpty()) {
                return null; // sin órdenes ni instrucciones para ese turno: no se envía nada
            }
            $valores['lista'] = $previstas->map(fn ($v) => $v->orden_id
                ? '📄 Orden de servicio: '.(trim((string) $v->orden_titulo) ?: 'sin título')
                : '📌 '.trim((string) $v->instruccion))->implode("\n");
            $botones = $previstas->filter(fn ($v) => $v->orden_id && $v->orden_titulo !== null)->take(5)
                ->map(fn ($v) => [['text' => '📄 '.mb_substr(trim((string) $v->orden_titulo) ?: 'Orden de servicio', 0, 40), 'url' => OrdenServicioController::urlPublica((object) ['id' => $v->orden_id])]])->values()->all();
            $teclado = $botones ? ['inline_keyboard' => $botones] : null;
        } else {
            $hojaId = DB::table(HojaServicioService::TABLA)->where('fecha', $f)->where('turno', $turno)->value('id');
            $teclado = ['inline_keyboard' => [[['text' => '📝 Abrir el parte del turno', 'url' => $hojaId ? route('hojas-servicio.show', $hojaId) : route('hojas-servicio.index')]]]];
        }
        $texto = $this->avisos->texto("turno.{$tipo}", $valores);
        if (trim($texto) === '') {
            return null; // mensaje desactivado en Configuraciones: no se marca, por si se vuelve a encender a tiempo
        }
        $ids = $this->hojas->deTurno($f, $turno)->pluck('id')->all();
        $agentes = Policia::query()->whereIn('id', $ids ?: [0])->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->get();
        if ($agentes->isEmpty()) {
            return null; // nadie trabaja ese turno
        }
        // Se marca antes de enviar: si dos tareas coinciden, solo una lo envía.
        try {
            $id = DB::table(self::TABLA)->insertGetId(['fecha' => $f, 'turno' => $turno, 'tipo' => $tipo, 'enviado_en' => now()]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
        $n = $this->avisos->telegramMasivo($agentes->map(fn (Policia $p) => [$p, $texto, $teclado])->all(), 'hojas-servicio');
        DB::table(self::TABLA)->where('id', $id)->update(['destinatarios' => $n]);

        return $n;
    }
}
