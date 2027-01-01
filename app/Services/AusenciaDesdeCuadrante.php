<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * AP, compensación, vacaciones y bajas puestas por el admin o un responsable del cuadrante desde el cuadrante general:
 * es otra vía para lo mismo que «en nombre de otro agente» de cada apartado. Se registran con su servicio y sus reglas
 * (antelación, cupo, dotación, conflictos…), quedan aprobadas y aplicadas, salen en su lista, gastan días y avisan al
 * agente. Si después se pone otra cosa en ese día desde el cuadrante, la solicitud aprobada deja de cubrirlo.
 *
 * Los ajustes a mano de antes (que solo cambiaban el cuadrante) se pasan una vez a sus listas con pasarAjustesExistentes():
 * esas llevan la marca desde_cuadrante y, al cancelarlas, el día vuelve a como estaba antes del ajuste.
 */
class AusenciaDesdeCuadrante
{
    /**
     * Modo del ajuste => tabla, colección de ids, si va por tramo de fechas y prefijo de sus rutas.
     *
     * @var array<string, array{tabla: string, coleccion: string, rango: bool, ruta: string, nombre: string}>
     */
    public const TIPOS = [
        'ap' => ['tabla' => ApService::TABLA, 'coleccion' => ApService::COLECCION, 'rango' => false, 'ruta' => 'ap', 'nombre' => 'AP'],
        'compensacion' => ['tabla' => CompensacionService::TABLA, 'coleccion' => CompensacionService::COLECCION, 'rango' => false, 'ruta' => 'compensacion', 'nombre' => 'compensación'],
        'vacaciones' => ['tabla' => VacacionesService::TABLA, 'coleccion' => VacacionesService::COLECCION, 'rango' => true, 'ruta' => 'vacaciones', 'nombre' => 'vacaciones'],
        'baja' => ['tabla' => BajaService::TABLA, 'coleccion' => BajaService::COLECCION, 'rango' => true, 'ruta' => 'bajas', 'nombre' => 'bajas'],
        'permiso' => ['tabla' => PermisoService::TABLA, 'coleccion' => PermisoService::COLECCION, 'rango' => true, 'ruta' => 'permisos', 'nombre' => 'permisos'],
    ];

    /** Motivo de los ajustes de antes que no tenían. */
    public const MOTIVO = 'Puesto desde el cuadrante general.';

    public const MOTIVO_CAMBIO = 'El día se ha cambiado desde el cuadrante general.';

    public function __construct(private Ausencias $ausencias, private Avisos $avisos) {}

    /** «Nº 104: no le quedan días…» → «No le quedan días…» (para no repetir el número en una lista que ya lo dice). */
    public static function sinNumero(string $msg): string
    {
        return ucfirst((string) preg_replace('/^Nº \S+?:\s*/u', '', $msg));
    }

    public static function esAusencia(string $modo): bool
    {
        return isset(self::TIPOS[$modo]);
    }

    /**
     * Registra lo puesto desde el cuadrante como si se pidiera en nombre del agente desde su apartado. Vacaciones,
     * bajas y permisos (con su tipo): una solicitud del tramo. AP y compensación: una por cada turno de trabajo de cada día; en un tramo, los días
     * sin turno se saltan y lo que no cumple una regla se apunta en errores (un solo día: lanza el error).
     * Un día con varios turnos no se adivina: como en el apartado, hay que decir cuál es ($turno, solo con un día).
     *
     * @param  int|null  $anio  de qué año son los días de vacaciones; sin indicar, el de la fecha (el de los AP lo decide ApService)
     * @return array{creadas: list<object>, errores: list<string>}
     */
    public function poner(Policia $autor, int $pid, string $modo, string $ini, string $fin, string $motivo, ?int $tipoPermisoId = null, ?string $turno = null, ?int $anio = null): array
    {
        $tipo = self::TIPOS[$modo] ?? throw new ErrorNegocio('Elige qué poner en ese día.');
        $num = Policia::whereKey($pid)->value('numero_interno') ?? $pid;
        $motivo = trim($motivo);
        if ($tipo['rango']) {
            if ($modo === 'permiso' && ! $tipoPermisoId) {
                throw new ErrorNegocio('Elige el tipo de permiso.');
            }

            return ['creadas' => [$this->crear($autor, $pid, $modo, fn ($svc) => match ($modo) {
                'vacaciones' => $svc->crearEnNombreDe($autor, $pid, $ini, $fin, $anio),
                'permiso' => $svc->registrarDeOtro($autor, $pid, (int) $tipoPermisoId, $ini, $fin, null, $motivo),
                default => $svc->registrarDeOtro($autor, $pid, $ini, $fin, $motivo),
            })], 'errores' => []];
        }

        $creadas = [];
        $errores = [];
        $unDia = $ini === $fin;
        for ($d = new DateTimeImmutable($ini); $d->format('Y-m-d') <= $fin; $d = $d->modify('+1 day')) {
            $f = $d->format('Y-m-d');
            $turnos = $this->ausencias->turnosTrabajo($pid, $f);
            if (! $turnos && $unDia) {
                throw new ErrorNegocio("Nº {$num} no tiene turno de trabajo el ".Fechas::corta($f).'.');
            }
            if (! $turnos) {
                continue;
            }
            $elegido = $unDia && $turno !== null ? $turno : (count($turnos) === 1 ? (string) $turnos[0] : null);
            if ($elegido === null) {
                if ($unDia) {
                    throw new ErrorNegocio("Nº {$num} tiene varios turnos el ".Fechas::corta($f).': elige cuál.');
                }
                $errores[] = 'Nº '.$num.' · '.Fechas::corta($f).': tiene varios turnos ese día. Ponlo en «Ajustar días a mano», eligiendo el turno.';
            } else {
                try {
                    $creadas[] = $this->crear($autor, $pid, $modo, fn ($svc) => $svc->crearEnNombreDe($autor, $pid, $f, $elegido, $motivo));
                } catch (ErrorNegocio $e) {
                    if ($unDia) {
                        throw $e;
                    }
                    $errores[] = 'Nº '.$num.' · '.Fechas::corta($f).': '.self::sinNumero($e->getMessage());
                }
            }
        }
        if (! $creadas && ! $errores) {
            throw new ErrorNegocio("Nº {$num} no tiene turnos de trabajo en esas fechas.");
        }

        return ['creadas' => $creadas, 'errores' => $errores];
    }

    /**
     * Una solicitud con el servicio de su apartado. La suya propia queda pendiente como cualquier solicitud: quien la
     * pone desde el cuadrante la aprueba a la vez (si no se puede aprobar, no se guarda).
     *
     * @param  \Closure(AusenciaService): object  $alta
     */
    private function crear(Policia $autor, int $pid, string $modo, \Closure $alta): object
    {
        $svc = $this->servicio($modo);

        return ComoUsuario::transaccion(function () use ($svc, $alta, $autor) {
            $s = $alta($svc);
            if ($s->estado === 'pendiente_aprobacion') {
                $s = $svc->aprobar($autor, (int) $s->id);
            }

            return $s;
        });
    }

    /**
     * El día $f deja de ser lo que era (se pone otra cosa desde el cuadrante o se quita el ajuste): las solicitudes
     * aprobadas que lo cubren, salvo las de tipo $salvo, dejan de cubrirlo sin volver a tocar el cuadrante. La de un solo
     * día se cancela; la de un tramo se acorta o, si el día queda en medio, se parte en dos. Como al cancelarla desde su
     * lista, se retira el turno extra que cubría ese día (si aún no está asignado) y se avisa.
     *
     * @param  string|null  $ahora  lo que tiene el agente ese día después del cambio, para decírselo en el mismo aviso
     * @return bool si se ha avisado al agente
     */
    public function liberarDia(Policia $actor, int $pid, string $f, ?string $salvo = null, ?string $ahora = null): bool
    {
        $avisado = false;
        foreach (self::TIPOS as $modo => $tipo) {
            if ($modo === $salvo) {
                continue;
            }
            foreach ($this->cubren($modo, $pid, $f)->where('estado', 'aprobada')->get() as $s) {
                [$ini, $fin] = $tipo['rango'] ? [substr((string) $s->fecha_inicio, 0, 10), substr((string) $s->fecha_fin, 0, 10)] : [$f, $f];
                $antes = date('Y-m-d', strtotime("{$f} -1 day"));
                $despues = date('Y-m-d', strtotime("{$f} +1 day"));
                // Lo que queda a cada lado del día, si aún tiene días de ese tipo en el cuadrante.
                $partes = array_values(array_filter([[$ini, $antes], [$despues, $fin]],
                    fn ($p) => $p[0] <= $p[1] && $tipo['rango'] && self::diasDelTipo($modo, $pid, $p[0], $p[1]) > 0));
                ComoUsuario::run($actor, function () use ($modo, $tipo, $s, $partes, $actor, $pid) {
                    if (! $partes) {
                        DB::table($tipo['tabla'])->where('id', $s->id)->update(['estado' => 'cancelada', 'motivo_cancelacion' => self::MOTIVO_CAMBIO,
                            'cancelada_en' => now(), 'cancelada_por_id' => $actor->id]);

                        return;
                    }
                    if (isset($partes[1])) {
                        $copia = (array) $s;
                        $copia['id'] = $this->ausencias->siguienteId($tipo['tabla'], $tipo['coleccion']);
                        DB::table($tipo['tabla'])->insert(self::tramo($modo, $pid, $copia, $partes[1][0], $partes[1][1]));
                    }
                    DB::table($tipo['tabla'])->where('id', $s->id)->update(array_diff_key(self::tramo($modo, $pid, (array) $s, $partes[0][0], $partes[0][1]), ['id' => true]));
                });
                $this->retirarCobertura($actor, $modo, $s, $f);
                if (! $partes) {
                    if ((int) $s->solicitante_id !== (int) $actor->id) {
                        $this->avisos->campana($pid, 'warning', self::textoQuitada($modo, $f).' '.self::MOTIVO_CAMBIO.($ahora !== null ? " Ahora tienes: {$ahora}." : ''), '/'.$tipo['ruta']."/{$s->id}", $tipo['ruta']);
                        $avisado = true;
                    }
                    $this->servicio($modo)->avisarCancelada($actor, (int) $s->id, $tipo['ruta']);
                }
            }
        }

        return $avisado;
    }

    /** Lo mismo que hace cada apartado con las plazas de turnos extra al cancelar una aprobada, pero solo de ese día. */
    private function retirarCobertura(Policia $actor, string $modo, object $s, string $f): void
    {
        $columna = ['baja' => 'solicitud_baja_id', 'vacaciones' => 'solicitud_vacaciones_id'][$modo] ?? null;
        if ($columna !== null) {
            ComoUsuario::autorizado($actor, function () use ($columna, $s, $f) {
                $plazas = fn () => DB::table(TurnoExtraService::TABLA)->where($columna, $s->id)->where('fecha', $f);
                $plazas()->whereNull('policia_asignado_id')->delete();
                $plazas()->update([$columna => null]);
            });
        }
        $turnos = match ($modo) {
            'ap', 'compensacion' => [(string) CuadranteMensual::normalizar($s->turno)],
            default => ['dia', 'noche'],
        };
        app(TurnoExtraService::class)->retirarCoberturas($actor, $modo, (int) $s->solicitante_id, array_map(fn ($t) => [$f, $t], $turnos));
    }

    /** ¿Hay una solicitud aprobada de ese tipo que cubra el día? */
    public function aprobadaCubre(string $modo, int $pid, string $f): bool
    {
        return $this->cubren($modo, $pid, $f)->where('estado', 'aprobada')->exists();
    }

    /** Página de la solicitud aprobada que cubre ese día, o null. */
    public function solicitudDelDia(int $pid, string $f): ?string
    {
        foreach (self::TIPOS as $modo => $tipo) {
            if ($id = $this->cubren($modo, $pid, $f)->where('estado', 'aprobada')->orderByDesc('id')->value('id')) {
                return route($tipo['ruta'].'.show', $id);
            }
        }

        return null;
    }

    private function servicio(string $modo): AusenciaService
    {
        return app(match ($modo) {
            'ap' => ApService::class, 'compensacion' => CompensacionService::class,
            'vacaciones' => VacacionesService::class, 'permiso' => PermisoService::class, default => BajaService::class,
        });
    }

    /**
     * Pasa a sus listas los AP, vacaciones, compensaciones y bajas puestos antes a mano en el cuadrante (que solo
     * cambiaban el cuadrante): una solicitud aprobada por quien hizo el ajuste, con su fecha y su motivo, marcada
     * desde_cuadrante y sin avisos. Solo los ajustes que siguen siendo el contenido del día y que no cubre ya otra
     * solicitud del mismo tipo. Vacaciones y bajas, un registro por tramo de días seguidos. Se puede repetir sin duplicar.
     *
     * @return array<string, int> modo => solicitudes creadas
     */
    public function pasarAjustesExistentes(): array
    {
        $cuadrante = app(CuadranteAdminService::class);
        $porAgente = [];
        foreach ((array) (app(AppState::class)->meta()['ajustesManuales'] ?? []) as $clave => $aj) {
            [$pid, $f] = array_pad(explode('|', (string) $clave, 2), 2, '');
            $modo = (string) ($aj['modo'] ?? '');
            // Los permisos no se podían poner a mano antes: no hay ajustes de antes que pasar.
            if (! self::esAusencia($modo) || $modo === 'permiso' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) || ! Policia::whereKey((int) $pid)->exists()
                || ! $cuadrante->ajuste((int) $pid, $f) || $this->cubren($modo, (int) $pid, $f)->exists()) {
                continue;
            }
            $porAgente[(int) $pid][$modo][$f] = $aj;
        }

        $n = array_fill_keys(array_diff(array_keys(self::TIPOS), ['permiso']), 0);
        foreach ($porAgente as $pid => $modos) {
            foreach ($modos as $modo => $dias) {
                ksort($dias);
                $tipo = self::TIPOS[$modo];
                foreach ($tipo['rango'] ? self::tramos(array_keys($dias)) : array_map(fn ($f) => [$f, $f], array_keys($dias)) as [$ini, $fin]) {
                    $aj = $dias[$ini];
                    $motivo = trim((string) ($aj['motivo'] ?? '')) ?: self::MOTIVO;
                    $turno = CuadranteMensual::normalizar((string) (collect($aj['antes'] ?? [])->firstWhere('tipo', 'trabajo')['turno'] ?? '')) ?: 'dia';
                    $cuando = isset($aj['at']) ? (new DateTimeImmutable((string) $aj['at']))->setTimezone(new \DateTimeZone(config('app.timezone')))->format('Y-m-d H:i:s') : now();
                    $actor = (int) ($aj['actorId'] ?? 0) ?: null;
                    $fila = match ($modo) {
                        'ap' => ['fecha' => $ini, 'turno' => $turno, 'motivo' => $motivo, 'anio' => (int) substr($ini, 0, 4)],
                        'compensacion' => ['fecha' => $ini, 'turno' => $turno, 'motivo' => $motivo],
                        'baja' => ['fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => $motivo],
                        default => self::tramo('vacaciones', $pid, [], $ini, $fin),
                    };
                    ComoUsuario::transaccion(function () use ($tipo, $fila, $pid, $cuando, $actor) {
                        DB::table($tipo['tabla'])->insert($fila + [
                            'id' => $this->ausencias->siguienteId($tipo['tabla'], $tipo['coleccion']), 'solicitante_id' => $pid, 'estado' => 'aprobada',
                            'creado_en' => $cuando, 'aprobada_en' => $cuando, 'aprobada_por_id' => $actor, 'aplicada_en' => $cuando,
                            'registrado_por_id' => $actor, 'desde_cuadrante' => true,
                        ]);
                    });
                    $n[$modo]++;
                }
            }
        }

        return $n;
    }

    /** Solicitudes activas (pendientes o aprobadas) de ese tipo que cubren el día. */
    private function cubren(string $modo, int $pid, string $f): Builder
    {
        $tipo = self::TIPOS[$modo];

        return DB::table($tipo['tabla'])->where('solicitante_id', $pid)->whereIn('estado', Ausencias::ACTIVOS)
            ->when($tipo['rango'], fn ($q) => $q->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f), fn ($q) => $q->where('fecha', $f));
    }

    /**
     * Días agrupados en tramos de días seguidos del mismo año.
     *
     * @param  list<string>  $fechas  ordenadas
     * @return list<array{0: string, 1: string}>
     */
    private static function tramos(array $fechas): array
    {
        $tramos = [];
        foreach ($fechas as $f) {
            $i = count($tramos) - 1;
            if ($i >= 0 && date('Y-m-d', strtotime($tramos[$i][1].' +1 day')) === $f && substr($tramos[$i][1], 0, 4) === substr($f, 0, 4)) {
                $tramos[$i][1] = $f;
            } else {
                $tramos[] = [$f, $f];
            }
        }

        return $tramos;
    }

    /**
     * La solicitud con otras fechas. En vacaciones, también mes y días (el año del que son los días no cambia): los servicios de vacaciones que tiene el
     * cuadrante en el tramo (como al aprobarlas, cada turno de trabajo pasado a vacaciones gasta uno).
     *
     * @param  array<string, mixed>  $fila
     * @return array<string, mixed>
     */
    private static function tramo(string $modo, int $pid, array $fila, string $ini, string $fin): array
    {
        if ($modo !== 'vacaciones') {
            return array_merge($fila, ['fecha_inicio' => $ini, 'fecha_fin' => $fin]);
        }

        return array_merge($fila, ['anio' => $fila['anio'] ?? (int) substr($ini, 0, 4), 'mes' => (int) substr($ini, 5, 2), 'decena' => null,
            'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'dias_bloque' => self::diasDelTipo('vacaciones', $pid, $ini, $fin)]);
    }

    /** Filas del cuadrante del agente con ese tipo (vacaciones, baja…) entre dos fechas. */
    private static function diasDelTipo(string $modo, int $pid, string $ini, string $fin): int
    {
        return DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', DB::table('app_cuadrantes')->select('id')->where('policia_id', $pid))
            ->whereBetween('fecha', [$ini, $fin])->where('tipo', $modo)->count();
    }

    private static function textoQuitada(string $modo, string $f): string
    {
        return match ($modo) {
            'ap' => 'Tu AP del '.Fechas::corta($f).' ha quedado sin efecto.',
            'compensacion' => 'Tu día de compensación del '.Fechas::corta($f).' ha quedado cancelado.',
            'vacaciones' => 'Tus vacaciones del '.Fechas::corta($f).' han quedado sin efecto.',
            'permiso' => 'Tu permiso del '.Fechas::corta($f).' ha quedado sin efecto.',
            default => 'Tu baja del '.Fechas::corta($f).' ha quedado sin efecto.',
        };
    }
}
