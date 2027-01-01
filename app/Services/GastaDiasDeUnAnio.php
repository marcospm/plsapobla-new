<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AnioCupo;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\UnaVez;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * AP y vacaciones: cada solicitud dice de qué año son los días que gasta (columna anio), el de su fecha o el anterior.
 * Lo usan servicios que extienden AusenciaService y definen DIAS_DE («los AP», «las vacaciones»).
 */
trait GastaDiasDeUnAnio
{
    abstract public function diasRestantes(Policia $p, int $anio, ?int $excluirId = null): int;

    /** Días de $anio que lleva el agente entre aprobados y pendientes. */
    abstract public function diasUsados(int $pid, int $anio, ?int $excluirId = null): int;

    /** Días de $anio que tiene el agente en total. */
    abstract public function totalDias(Policia $p, int $anio): int;

    /** Lanza ErrorCupo si al agente no le quedan días de $anio para esta solicitud (sin contarla a ella). */
    abstract protected function comprobarCupoDe(Policia $p, int $anio, object $s): void;

    /** ¿Sabe la app cuántos días tiene cada agente de ese año? */
    public function llevaCupo(int $anio): bool
    {
        return AnioCupo::conCupo($anio);
    }

    /** Último día para pedir días de ese año, si tiene plazo. */
    public function limiteDe(Policia $p, int $anio): ?string
    {
        return null;
    }

    public function plazoCerrado(Policia $p, int $anio): bool
    {
        $limite = $this->limiteDe($p, $anio);

        return $limite !== null && Fechas::hoy() > $limite;
    }

    /**
     * Cuota anual del agente (app_cuotas), si la tiene.
     *
     * @param  Collection<string, object>|null  $cuotas  cuotas(), si ya se han leído
     */
    private static function cuota(int $pid, int $anio, ?Collection $cuotas = null): ?object
    {
        return $cuotas ? $cuotas->get("{$pid}|{$anio}")
            : UnaVez::leer("cuota|{$pid}|{$anio}", fn () => DB::table('app_cuotas')->where('policia_id', $pid)->where('anio', $anio)->first(['dias_ap', 'dias_vacaciones']));
    }

    /** @return Collection<string, object> las cuotas anuales de todos, por «agente|año» */
    public static function cuotas(): Collection
    {
        return DB::table('app_cuotas')->get(['policia_id', 'anio', 'dias_ap', 'dias_vacaciones'])->keyBy(fn ($c) => "{$c->policia_id}|{$c->anio}");
    }

    /** Año del que gasta los días una solicitud nueva de $fecha si nadie elige otro: el de la fecha. */
    public function anioQueToca(Policia $p, string $fecha, ?int $excluirId = null): int
    {
        return (int) substr($fecha, 0, 4);
    }

    /**
     * Años de los que $quien puede gastar los días de $p al pedirlos o al editar la solicitud $excluirId.
     *
     * @return list<int>
     */
    abstract public function aniosElegibles(Policia $quien, Policia $p, string $fecha, ?int $excluirId = null): array;

    /**
     * Los mismos años con su texto, para el formulario.
     *
     * @return array<int, string> año => texto
     */
    public function opcionesPara(Policia $quien, Policia $p, string $fecha, ?int $excluirId = null): array
    {
        return array_intersect_key($this->opcionesAnio($p, $fecha, (int) $p->id === (int) $quien->id, $excluirId, $quien->gestionaCuadrante()),
            array_flip($this->aniosElegibles($quien, $p, $fecha, $excluirId)));
    }

    /**
     * Lo que queda de cada año, para verlo mientras se pide aunque ese año no se pueda elegir: el pasado, el actual, el
     * de la fecha y, desde octubre, el siguiente. «toca»: el año del que se gasta, si lo decide la app (AP) y hay fecha.
     *
     * @return list<array{anio: int, texto: string, toca: bool}>
     */
    public function saldos(Policia $quien, Policia $p, ?string $fecha = null, ?int $excluirId = null): array
    {
        $y = (int) substr(Fechas::hoy(), 0, 4);
        $base = $fecha ? (int) substr($fecha, 0, 4) : $y;
        $anios = [$base - 1, $base, ...((int) substr(Fechas::hoy(), 5, 2) >= 10 ? [$y + 1] : [])];
        $anios = array_filter(array_unique($anios), fn (int $a) => $a >= AnioCupo::arrastrado());
        sort($anios);
        $propio = (int) $p->id === (int) $quien->id;
        $elegibles = $fecha ? $this->aniosElegibles($quien, $p, $fecha, $excluirId) : [];
        $conDias = [];
        $out = [];
        foreach ($anios as $anio) {
            if (! $this->llevaCupo($anio)) {
                $texto = $quien->gestionaCuadrante()
                    ? ($propio ? 'llevas ' : 'lleva ').AnioCupo::gastados($this->diasUsados((int) $p->id, $anio, $excluirId)).'. La app no sabe cuántos quedan de ese año.'
                    : 'la app no lleva los de ese año. Si te quedan, habla con el administrador o un responsable del cuadrante.';
                $out[] = ['anio' => $anio, 'texto' => $texto, 'toca' => false];

                continue;
            }
            $quedan = $this->diasRestantes($p, $anio, $excluirId);
            $cerrado = $this->plazoCerrado($p, $anio);
            $limite = $this->limiteDe($p, $anio);
            $texto = AnioCupo::quedan($quedan, $propio).' de '.$this->totalDias($p, $anio)
                .($cerrado ? ', pero su plazo ya acabó' : ($limite && $quedan ? ', hasta el '.Fechas::corta($limite) : '')).'.';
            if (in_array($anio - 1, $conDias, true)) {
                $texto .= ' Se gastan cuando se acaben los de '.($anio - 1).'.';
            }
            if (self::KIND === 'ap' && $quedan > 0 && ! $cerrado) {
                $conDias[] = $anio;
            }
            $out[] = ['anio' => $anio, 'texto' => $texto, 'toca' => self::KIND === 'ap' && in_array($anio, $elegibles, true)];
        }

        return $out;
    }

    /** Año que ya tiene la solicitud que se edita, si también vale para $fecha. */
    private function anioQueConserva(?int $id, string $fecha): ?int
    {
        $anio = $id && ($s = $this->find($id)) ? self::anioDe($s) : null;

        return $anio !== null && in_array($anio, AnioCupo::posibles($fecha), true) ? $anio : null;
    }

    /** Año del que gasta días una solicitud guardada: el indicado o, si no lo indica, el de su fecha. */
    public static function anioDe(object $s): int
    {
        return (int) ($s->anio ?? substr(self::fechaDe($s), 0, 4));
    }

    private static function fechaDe(object $s): string
    {
        return substr((string) ($s->fecha ?? $s->fecha_inicio ?? ''), 0, 10);
    }

    /** «de 2026» si los días no son del año de la fecha; si lo son, nada. */
    public static function deOtroAnio(object $s): string
    {
        $anio = self::anioDe($s);

        return $anio === (int) substr(self::fechaDe($s), 0, 4) ? '' : "de {$anio}";
    }

    /**
     * Años que se pueden elegir para una solicitud de $fecha, con los días que le quedan al agente en cada uno. De un año
     * sin cupo en la app, a quien gestiona el cuadrante ($verGastados) se le dicen los que lleva.
     *
     * @return array<int, string> año => texto
     */
    public function opcionesAnio(Policia $p, string $fecha, bool $propio, ?int $excluirId = null, bool $verGastados = false): array
    {
        $out = [];
        $suyo = $excluirId && ($s = $this->find($excluirId)) ? self::anioDe($s) : null;
        $toca = $this->anioQueToca($p, $fecha, $excluirId);
        foreach (AnioCupo::posibles($fecha) as $y) {
            // Mientras queden del año anterior, del siguiente no se gasta (salvo la que ya es de ese año).
            if ($y > $toca && $y !== $suyo) {
                continue;
            }
            // Un año con plazo sin nada que gastar no sale, salvo que sea el de la fecha o el que ya tiene la solicitud.
            if ($y !== (int) substr($fecha, 0, 4) && $y !== $suyo && $this->limiteDe($p, $y) !== null
                && ($this->plazoCerrado($p, $y) || $this->diasRestantes($p, $y, $excluirId) < 1)) {
                continue;
            }
            $out[$y] = match (true) {
                $this->plazoCerrado($p, $y) => "{$y} (plazo cerrado)",
                $this->llevaCupo($y) => "{$y} (".AnioCupo::quedan($this->diasRestantes($p, $y, $excluirId), $propio).')',
                $verGastados => "{$y} (".($propio ? 'llevas ' : 'lleva ').AnioCupo::gastados($this->diasUsados((int) $p->id, $y)).')',
                default => AnioCupo::etiqueta($y),
            };
        }

        return $out;
    }

    /**
     * Lo que lleva y lo que le queda al agente de cada año con cupo: el pasado, el actual y, desde octubre, el siguiente.
     *
     * @return array<int, array{usados: int, total: int, restantes: int, hasta: string|null}>
     */
    public function diasPorAnio(Policia $p): array
    {
        $y = (int) substr(Fechas::hoy(), 0, 4);
        $dias = [];
        foreach ([$y - 1, $y, $y + 1] as $anio) {
            $usados = $this->llevaCupo($anio) ? $this->diasUsados((int) $p->id, $anio) : 0;
            if (! $this->llevaCupo($anio) || $this->plazoCerrado($p, $anio) || ($anio > $y && $usados === 0 && (int) substr(Fechas::hoy(), 5, 2) < 10)) {
                continue;
            }
            $total = $this->totalDias($p, $anio);
            $dias[$anio] = ['usados' => $usados, 'total' => $total, 'restantes' => max(0, $total - $usados), 'hasta' => $this->limiteDe($p, $anio)];
        }

        return $dias;
    }

    /** Aviso para quien aprueba si los días son de un año que la app no lleva. */
    public function avisoSinCupo(object $s): ?string
    {
        $anio = self::anioDe($s);

        return $this->llevaCupo($anio) ? null : "Es de {$anio}: la app no sabe cuántos días le quedan de ese año. Contando esta solicitud, lleva ".AnioCupo::gastados($this->diasUsados((int) $s->solicitante_id, $anio)).'.';
    }

    /**
     * El administrador o un responsable del cuadrante cambia el año del que gasta días una solicitud (también si ya
     * está aprobada): así lo que se arrastra del año anterior no gasta días del nuevo. Queda en la auditoría.
     */
    public function cambiarAnio(Policia $user, int $id, int $anio): object
    {
        if (! $user->gestionaCuadrante()) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede cambiar el año.');
        }
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        $fecha = self::fechaDe($s);
        if ($fecha === '') {
            throw new ErrorNegocio('La solicitud no tiene fecha.');
        }
        $antes = self::anioDe($s);
        $anio = AnioCupo::para($fecha, $anio, self::DIAS_DE);
        if ($anio === $antes) {
            return $s;
        }
        $agente = Policia::find($s->solicitante_id) ?? throw new ErrorNegocio('Agente no encontrado.');
        $num = $agente->numero_interno ?: $agente->username;
        $toca = $this->anioQueToca($agente, $fecha, $id);
        if ($anio > $toca) {
            throw new ErrorNegocio("Nº {$num}: todavía puede gastar ".self::DIAS_DE." de {$toca}, que van antes que los de {$anio}.");
        }
        try {
            $this->comprobarCupoDe($agente, $anio, $s);
        } catch (ErrorNegocio $e) {
            throw new ErrorNegocio("Nº {$num}: ".self::paraQuienRegistra($e));
        }
        ComoUsuario::run($user, function () use ($id, $anio, $antes, $user, $s, $num, $fecha) {
            DB::table(self::TABLA)->where('id', $id)->update(['anio' => $anio]);
            DB::table('app_auditoria')->insert(['accion' => 'cambiar_anio_'.self::KIND, 'actor_id' => $user->id, 'actor_label' => $user->nombre ?: $user->username,
                'objetivo_id' => $s->solicitante_id, 'objetivo_label' => "Nº {$num}",
                'resumen' => (self::KIND === 'ap' ? 'AP' : 'Vacaciones').' del '.Fechas::corta($fecha)." de Nº {$num}: año {$antes} → {$anio}",
                'detalle' => json_encode([self::KIND => $id, 'antes' => $antes, 'despues' => $anio]), 'canal' => 'app']);
        });

        return $this->find($id);
    }
}
