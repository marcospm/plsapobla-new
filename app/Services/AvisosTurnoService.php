<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Avisos;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Avisos automáticos (campana y móvil) a quien trabaja cada turno (día 06:00–18:00, noche 18:00–06:00):
 *  - «instrucciones»: X minutos antes de empezar, las órdenes e instrucciones previstas para ese turno
 *    (Hojas de servicio → Planificar). Solo si hay alguna.
 *  - «parte»: X minutos antes de acabar, el recordatorio de rellenar el parte diario de servicio.
 *  - «informe»: el día y a la hora elegidos (por defecto, el domingo a las 19:30), a quien está de turno, el recordatorio de
 *    hacer el informe de fin de semana. Se puede desactivar.
 * Los dos primeros solo salen con el módulo «Hojas de servicio» activado en Configuraciones; el tercero, con «Informe de fin de semana».
 * Los lanza la tarea programada (php artisan avisos:turno). Cada aviso sale una sola vez (tabla app_avisos_turno).
 * Si la tarea se retrasa, se envía igual hasta MARGEN minutos después del inicio o del fin.
 */
class AvisosTurnoService
{
    public const TABLA = 'app_avisos_turno';

    /** Minutos de margen tras el inicio o el fin en los que el aviso aún se envía si la tarea se retrasó. */
    public const MARGEN = 15;

    /** Minutos en los que aún se envía el recordatorio del informe de fin de semana si la tarea se retrasa. */
    public const MARGEN_INFORME = 150;

    public function __construct(private Reglas $reglas, private Avisos $avisos, private HojaServicioService $hojas, private AppState $state) {}

    /**
     * Envía los avisos que tocan ahora.
     *
     * @return list<array{tipo: string, fecha: string, turno: string, destinatarios: int}>
     */
    public function enviarPendientes(?DateTimeImmutable $ahora = null): array
    {
        $ahora ??= new DateTimeImmutable('now', Fechas::tz());
        $hecho = [];
        foreach ([...$this->delTurno($ahora), ...$this->delInforme($ahora)] as [$tipo, $f, $turno]) {
            $n = $this->enviar($tipo, $f, $turno);
            if ($n !== null) {
                $hecho[] = ['tipo' => $tipo, 'fecha' => $f, 'turno' => $turno, 'destinatarios' => $n];
            }
        }

        return $hecho;
    }

    /**
     * Avisos de antes de empezar y de antes de acabar que tocan a esta hora.
     *
     * @return list<array{0: string, 1: string, 2: string}> tipo, fecha y turno
     */
    private function delTurno(DateTimeImmutable $ahora): array
    {
        if (! $this->state->moduloVisible('hojasServicio')) {
            return [];
        }
        $min = $this->reglas->avisosTurno();
        $tocan = [];
        foreach ([-1, 0, 1] as $d) {
            $f = $ahora->modify("{$d} day")->format('Y-m-d');
            foreach (['dia', 'noche'] as $turno) {
                foreach (['instrucciones' => [Fechas::inicioTurno($f, $turno), $min['minutosAntesInicio']], 'parte' => [self::fin($f, $turno), $min['minutosAntesFin']]] as $tipo => [$momento, $antes]) {
                    if ($ahora >= $momento->modify("-{$antes} minutes") && $ahora < $momento->modify('+'.self::MARGEN.' minutes')) {
                        $tocan[] = [$tipo, $f, $turno];
                    }
                }
            }
        }

        return $tocan;
    }

    /**
     * El recordatorio del informe de fin de semana, si es su día y su hora y todavía no se ha notificado el de ese fin de semana (de lunes
     * a jueves, el que acaba de pasar). Va a quien trabaja a esa hora.
     *
     * @return list<array{0: string, 1: string, 2: string}> tipo, fecha y turno
     */
    private function delInforme(DateTimeImmutable $ahora): array
    {
        $cuando = $this->reglas->recordatorioInforme();
        if (! $cuando['enviar'] || ! $this->state->moduloVisible('informeFinDeSemana')) {
            return [];
        }
        // También el de ayer: a las 23:30, el margen pasa de medianoche.
        foreach ([0, -1] as $d) {
            $momento = new DateTimeImmutable($ahora->modify("{$d} day")->format('Y-m-d').' '.$cuando['hora'], Fechas::tz());
            if ((int) $momento->format('w') !== $cuando['dia'] || $ahora < $momento || $ahora >= $momento->modify('+'.self::MARGEN_INFORME.' minutes')) {
                continue;
            }
            $dia = $cuando['dia'];
            $delFinDeSemana = $dia >= 1 && $dia <= 4 ? $momento->modify("-{$dia} days") : $momento;
            $viernes = InformeFdsService::rango($delFinDeSemana->format('Y-m-d'))['viernes'];
            if (DB::table(InformeFdsService::TABLA)->where('fecha_viernes', $viernes)->whereNotNull('notificado_en')->exists()) {
                return [];
            }
            $h = (int) $momento->format('G');

            // Antes de las 6:00 aún es la noche del día anterior.
            return [['informe', ($h < 6 ? $momento->modify('-1 day') : $momento)->format('Y-m-d'), $h >= 6 && $h < 18 ? 'dia' : 'noche']];
        }

        return [];
    }

    /** Un turno acaba cuando empieza el siguiente. */
    private static function fin(string $f, string $turno): DateTimeImmutable
    {
        return $turno === 'dia' ? Fechas::inicioTurno($f, 'noche') : Fechas::inicioTurno((new DateTimeImmutable($f))->modify('+1 day')->format('Y-m-d'), 'dia');
    }

    /** Envía un aviso si no se había enviado ya. Devuelve a cuántos agentes, o null si no tocaba. */
    private function enviar(string $tipo, string $f, string $turno): ?int
    {
        if (DB::table(self::TABLA)->where('fecha', $f)->where('turno', $turno)->where('tipo', $tipo)->exists()) {
            return null;
        }
        $aviso = $this->mensaje($tipo, $f, $turno);
        $agentes = $aviso ? $this->agentes($f, $turno) : collect();
        if ($agentes->isEmpty()) {
            return null; // no hay nada que decir o nadie trabaja ese turno
        }
        // Se marca antes de enviar: si dos tareas coinciden, solo una lo envía.
        try {
            DB::table(self::TABLA)->insert(['fecha' => $f, 'turno' => $turno, 'tipo' => $tipo, 'enviado_en' => now(), 'destinatarios' => $agentes->count()]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
        [$texto, $hash, $clave] = $aviso;
        foreach ($agentes as $p) {
            $this->avisos->campana((int) $p->id, 'info', $texto, $hash, $clave);
        }

        return $agentes->count();
    }

    /**
     * Texto, pantalla a la que lleva y tipo de aviso; null si no hay nada que avisar.
     *
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function mensaje(string $tipo, string $f, string $turno): ?array
    {
        if ($tipo === 'informe') {
            return ['Recuerda que hoy toca hacer el informe de fin de semana. Puedes hacerlo desde «Informe de fin de semana» y, cuando lo termines, pulsar «Notificar» o descargarlo para enviarlo por WhatsApp.', '/informes-fin-de-semana', 'informes-fds'];
        }
        $hojaId = DB::table(HojaServicioService::TABLA)->where('fecha', $f)->where('turno', $turno)->value('id');
        $hash = $hojaId ? "/hojas-servicio/{$hojaId}" : '/hojas-servicio';
        $cual = CuadranteMensual::labelTurno($turno).' del '.Fechas::conDia($f);
        if ($tipo === 'parte') {
            return ["Tu turno de {$cual} está a punto de acabar: recuerda rellenar el parte diario de servicio.", $hash, 'hojas-servicio'];
        }
        $previstas = $this->hojas->previstas($f, $turno);
        if ($previstas->isEmpty()) {
            return null;
        }
        $lista = $previstas->map(fn ($v) => $v->orden_id
            ? 'orden de servicio «'.(trim((string) ($v->orden_titulo ?: $v->instruccion)) ?: 'sin título').'»'
            : Str::squish((string) $v->instruccion))->implode('; ');

        return ["Para tu turno de {$cual}: ".Str::limit($lista, 400, '…'), $hash, 'hojas-servicio'];
    }

    /** @return Collection<int, Policia> los activos que trabajan ese turno */
    private function agentes(string $f, string $turno): Collection
    {
        return Policia::query()->whereIn('id', $this->hojas->deTurno($f, $turno)->pluck('id')->all() ?: [0])
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->get();
    }
}
