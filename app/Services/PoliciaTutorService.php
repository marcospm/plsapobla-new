<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Periodos de policía tutor (policiaTutorService.js): en el cuadrante se ve «PT» y esos turnos dejan de
 * contar como servicio; el día del cuadrante no se borra (al quitar el periodo vuelve a verse).
 */
class PoliciaTutorService
{
    public function __construct(private Ausencias $ausencias, private TurnoExtraService $te) {}

    /** Turnos de día/noche que tapa el periodo. */
    public function solapados(int $pid, string $ini, string $fin): array
    {
        $out = [];
        for ($d = new DateTimeImmutable($ini); $d->format('Y-m-d') <= $fin; $d = $d->modify('+1 day')) {
            $f = $d->format('Y-m-d');
            foreach (array_unique(array_map(fn ($t) => CuadranteMensual::normalizar($t), Jornada::turnosTrabajo($pid, $f))) as $t) {
                if ($t === 'dia' || $t === 'noche') {
                    $out[] = ['fecha' => $f, 'turno' => $t];
                }
            }
        }

        return $out;
    }

    /** Solo quien tiene el rol de policía tutor (ficha del agente) puede tener periodos de tutor. */
    public static function esTutor(?Policia $p): bool
    {
        return $p !== null && in_array('ROLE_POLICIA_TUTOR', $p->roles(), true);
    }

    public function crear(Policia $u, int $pid, string $ini, ?string $fin, string $hIni, string $hFin, bool $publicar): array
    {
        if (! CuadranteAdminService::puedeAjustar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede gestionar periodos de policía tutor.');
        }
        $fin = $fin ?: $ini;
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new ErrorNegocio('Indica la fecha de inicio y la de fin.');
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha fin no puede ser anterior al inicio.');
        }
        if ((new DateTimeImmutable($fin))->diff(new DateTimeImmutable($ini))->days > 365) {
            throw new ErrorNegocio('El periodo no puede superar un año.');
        }
        if (! preg_match('/^\d{2}:\d{2}$/', $hIni) || ! preg_match('/^\d{2}:\d{2}$/', $hFin)) {
            throw new ErrorNegocio('Indica la hora de inicio y la de fin.');
        }
        if ($hFin <= $hIni) {
            throw new ErrorNegocio('La hora de fin tiene que ser posterior a la de inicio.');
        }
        $p = Policia::find($pid);
        if (! $p || $p->eliminado) {
            throw new ErrorNegocio('Policía no encontrado.');
        }
        if (! self::esTutor($p)) {
            throw new ErrorNegocio('Este agente no tiene el rol de policía tutor. Asígnaselo antes en su ficha (Policías).');
        }
        $quitados = ComoUsuario::run($u, function () use ($p, $ini, $fin, $hIni, $hFin): int {
            Bloqueo::tomar("tutor|{$p->id}");
            $choca = DB::table('app_policia_tutor')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->first();
            if ($choca) {
                throw new ErrorNegocio('Ya hay un periodo de policía tutor del '.Fechas::corta($choca->fecha_inicio).' al '.Fechas::corta($choca->fecha_fin).'.');
            }
            DB::table('app_policia_tutor')->insert(['id' => $this->ausencias->siguienteId('app_policia_tutor', 'policiaTutor'), 'policia_id' => $p->id,
                'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hIni, 'hora_fin' => $hFin, 'creado_en' => now(), 'actualizado_en' => now()]);
            // Los días que ya tiene de vacaciones se quedan de vacaciones: el periodo se guarda sin ellos.
            $vacaciones = DB::table(VacacionesService::TABLA)->where('solicitante_id', $p->id)->where('estado', 'aprobada')
                ->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->pluck('id');
            $dias = 0;
            foreach ($vacaciones as $id) {
                $dias += $this->quitarPorVacaciones((int) $id);
            }
            if ($dias && ! DB::table('app_policia_tutor')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists()) {
                throw new ErrorNegocio('Está de vacaciones todos esos días: no puede estar de policía tutor.');
            }

            return $dias;
        });
        $solapes = $this->solapados($pid, $ini, $fin);
        $extras = 0;
        if ($publicar) {
            foreach ($solapes as $s) {
                $extras += $this->te->publicarCoberturaTutor($u, $p, $s['fecha'], $s['turno']) ? 1 : 0;
            }
        }

        return ['solapes' => count($solapes), 'extras' => $extras, 'vacaciones' => $quitados];
    }

    /** Qué pasó con los turnos y las vacaciones al crear un periodo, para el mensaje de la pantalla. */
    public static function resumenCrear(array $r): string
    {
        $msg = $r['solapes'] ? " Tapa {$r['solapes']} turno(s) de trabajo".($r['extras'] ? "; se han publicado {$r['extras']} turno(s) extra para cubrirlos." : ' (no se han publicado turnos extra).') : '';

        return $msg.($r['vacaciones'] ? ' '.($r['vacaciones'] === 1 ? 'Un día se ha quedado' : "{$r['vacaciones']} días se han quedado").' sin policía tutor porque está de vacaciones.' : '');
    }

    /**
     * Vacaciones aprobadas: esos días dejan de ser de policía tutor (el periodo se borra, se recorta o se parte en dos).
     * Lo quitado se guarda en la solicitud, para devolverlo si se cancelan. Llamar dentro de una transacción.
     *
     * @return int días que han dejado de ser de policía tutor
     */
    public function quitarPorVacaciones(int $vacacionesId): int
    {
        $s = DB::table(VacacionesService::TABLA)->where('id', $vacacionesId)->first();
        $ini = substr((string) $s->fecha_inicio, 0, 10);
        $fin = substr((string) $s->fecha_fin, 0, 10);
        Bloqueo::tomar("tutor|{$s->solicitante_id}");
        $quitado = [];
        $dias = 0;
        foreach (DB::table('app_policia_tutor')->where('policia_id', $s->solicitante_id)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->orderBy('fecha_inicio')->get() as $t) {
            $desde = substr((string) $t->fecha_inicio, 0, 10);
            $hasta = substr((string) $t->fecha_fin, 0, 10);
            $trozo = ['inicio' => max($desde, $ini), 'fin' => min($hasta, $fin), 'hora_inicio' => $t->hora_inicio, 'hora_fin' => $t->hora_fin];
            $quitado[] = $trozo;
            $dias += (new DateTimeImmutable($trozo['fin']))->diff(new DateTimeImmutable($trozo['inicio']))->days + 1;
            DB::table('app_policia_tutor')->where('id', $t->id)->delete();
            if ($desde < $ini) {
                $this->insertar((int) $t->policia_id, $desde, self::otroDia($ini, -1), $t->hora_inicio, $t->hora_fin);
            }
            if ($hasta > $fin) {
                $this->insertar((int) $t->policia_id, self::otroDia($fin, 1), $hasta, $t->hora_inicio, $t->hora_fin);
            }
        }
        if ($quitado) {
            $antes = json_decode((string) ($s->tutor_quitado ?? ''), true) ?: [];
            DB::table(VacacionesService::TABLA)->where('id', $vacacionesId)->update(['tutor_quitado' => json_encode([...$antes, ...$quitado])]);
        }

        return $dias;
    }

    /** Vacaciones canceladas: vuelve el policía tutor que se quitó al aprobarlas, unido a los periodos que lo tocan. */
    public function reponerTrasVacaciones(int $vacacionesId): void
    {
        $s = DB::table(VacacionesService::TABLA)->where('id', $vacacionesId)->first();
        $trozos = json_decode((string) ($s->tutor_quitado ?? ''), true) ?: [];
        if (! $trozos) {
            return;
        }
        $pid = (int) $s->solicitante_id;
        Bloqueo::tomar("tutor|{$pid}");
        foreach (self::esTutor(Policia::find($pid)) ? $trozos : [] as $t) {
            // Si las vacaciones se acortaron después, solo los días que aún cubrían.
            $ini = max($t['inicio'], substr((string) $s->fecha_inicio, 0, 10));
            $fin = min($t['fin'], substr((string) $s->fecha_fin, 0, 10));
            $delAgente = fn () => DB::table('app_policia_tutor')->where('policia_id', $pid);
            if ($ini > $fin || $delAgente()->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists()) {
                continue;
            }
            $mismoHorario = fn () => $delAgente()->where('hora_inicio', $t['hora_inicio'])->where('hora_fin', $t['hora_fin']);
            if ($previo = $mismoHorario()->where('fecha_fin', self::otroDia($ini, -1))->first()) {
                $ini = substr((string) $previo->fecha_inicio, 0, 10);
                $delAgente()->where('id', $previo->id)->delete();
            }
            if ($siguiente = $mismoHorario()->where('fecha_inicio', self::otroDia($fin, 1))->first()) {
                $fin = substr((string) $siguiente->fecha_fin, 0, 10);
                $delAgente()->where('id', $siguiente->id)->delete();
            }
            $this->insertar($pid, $ini, $fin, $t['hora_inicio'], $t['hora_fin']);
        }
        DB::table(VacacionesService::TABLA)->where('id', $vacacionesId)->update(['tutor_quitado' => null]);
    }

    private static function otroDia(string $fecha, int $dias): string
    {
        return (new DateTimeImmutable($fecha))->modify("{$dias} day")->format('Y-m-d');
    }

    private function insertar(int $pid, string $ini, string $fin, string $hIni, string $hFin): void
    {
        DB::table('app_policia_tutor')->insert(['id' => $this->ausencias->siguienteId('app_policia_tutor', 'policiaTutor'), 'policia_id' => $pid,
            'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hIni, 'hora_fin' => $hFin, 'creado_en' => now(), 'actualizado_en' => now()]);
    }

    /**
     * Quita un solo día de un periodo: si era de un día se borra; si no, se recorta o se parte en dos.
     */
    public function quitarDia(Policia $u, int $periodoId, string $fecha): void
    {
        if (! CuadranteAdminService::puedeAjustar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede gestionar periodos de policía tutor.');
        }
        ComoUsuario::run($u, function () use ($periodoId, $fecha) {
            $t = DB::table('app_policia_tutor')->where('id', $periodoId)->lockForUpdate()->first() ?? throw new ErrorNegocio('Periodo no encontrado.');
            $ini = substr((string) $t->fecha_inicio, 0, 10);
            $fin = substr((string) $t->fecha_fin, 0, 10);
            if ($fecha < $ini || $fecha > $fin) {
                throw new ErrorNegocio('Ese día no está dentro del periodo de policía tutor.');
            }
            $antes = (new DateTimeImmutable($fecha))->modify('-1 day')->format('Y-m-d');
            $despues = (new DateTimeImmutable($fecha))->modify('+1 day')->format('Y-m-d');
            if ($ini === $fin) {
                DB::table('app_policia_tutor')->where('id', $t->id)->delete();
            } elseif ($fecha === $ini) {
                DB::table('app_policia_tutor')->where('id', $t->id)->update(['fecha_inicio' => $despues, 'actualizado_en' => now()]);
            } elseif ($fecha === $fin) {
                DB::table('app_policia_tutor')->where('id', $t->id)->update(['fecha_fin' => $antes, 'actualizado_en' => now()]);
            } else {
                DB::table('app_policia_tutor')->where('id', $t->id)->update(['fecha_fin' => $antes, 'actualizado_en' => now()]);
                DB::table('app_policia_tutor')->insert(['id' => $this->ausencias->siguienteId('app_policia_tutor', 'policiaTutor'), 'policia_id' => $t->policia_id,
                    'fecha_inicio' => $despues, 'fecha_fin' => $fin, 'hora_inicio' => $t->hora_inicio, 'hora_fin' => $t->hora_fin, 'creado_en' => now(), 'actualizado_en' => now()]);
            }
        });
    }

    public function quitar(Policia $u, int $periodoId): void
    {
        if (! CuadranteAdminService::puedeAjustar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede gestionar periodos de policía tutor.');
        }
        ComoUsuario::run($u, fn () => DB::table('app_policia_tutor')->where('id', $periodoId)->delete()) || throw new ErrorNegocio('Periodo no encontrado.');
    }
}
