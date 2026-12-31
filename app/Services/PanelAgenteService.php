<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Fechas;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Inicio de cada agente: lo que tiene disponible y le toca hacer a él (turnos extra abiertos para
 * apuntarse, su lista de preferencia sin ordenar…), con enlace a donde se hace.
 * Es el equivalente, para el plantel, de las alertas de gestión del panel de inicio.
 */
class PanelAgenteService
{
    public function __construct(private AppState $state, private RepartoExtraService $reparto) {}

    /**
     * @return list<array{num: int, texto: string, detalle: ?string, url: string, destacado: bool}>
     */
    public function avisos(Policia $u): array
    {
        // La cuenta «admin» no es un agente: no se apunta a turnos.
        if ($u->esCuentaAdmin()) {
            return [];
        }

        $avisos = [];
        if ($this->state->moduloVisible('turnosExtra')) {
            array_push($avisos, ...$this->turnosExtra($u));
        }
        array_push($avisos, ...$this->misSolicitudes($u));

        return $avisos;
    }

    /**
     * Los plazos abiertos en los que le falta ordenar sus turnos extra o decir con cuántos se conforma, del que antes acaba al
     * último. Sale arriba del todo en Inicio.
     *
     * @return list<array{plazo: string, urgente: bool, faltan: list<string>, url: string}>
     */
    public function porTerminar(Policia $u): array
    {
        if ($u->esCuentaAdmin() || ! $this->state->moduloVisible('turnosExtra')) {
            return [];
        }

        $faltan = array_filter($this->reparto->porPeriodo($u, $this->misTurnos($u)['lista']), fn (array $p) => $p['sinOrdenar'] || $p['sinContestar']);

        return array_values(array_map(function (array $p): array {
            return [
                'plazo' => PeriodosExtraService::paraApuntarse($p['limite']),
                'urgente' => PeriodosExtraService::acabaHoy($p['limite']),
                'faltan' => array_values(array_filter([
                    $p['sinOrdenar'] ? 'Ordenar '.($p['sinOrdenar'] === 1 ? '1 turno' : "{$p['sinOrdenar']} turnos") : null,
                    $p['sinContestar'] ? 'Decir con cuántos te conformas' : null,
                ])),
                'url' => route('turnos-extra.index').($p['sinOrdenar'] ? '#te-periodo-' : '#te-quiere-').$p['periodo'],
            ];
        }, $faltan));
    }

    /** @var array<int, array<string, mixed>> misTurnos() de cada agente: lo usan los dos avisos de Inicio. */
    private array $mis = [];

    /** @return array<string, mixed> */
    private function misTurnos(Policia $u): array
    {
        return $this->mis[(int) $u->id] ??= $this->reparto->misTurnos($u);
    }

    /** Días que se avisa de una solicitud rechazada. */
    public const DIAS_RECHAZOS = 7;

    /**
     * Tipos de solicitud del agente: módulo, tabla, estados pendientes, nombre (singular, plural), género («o», «a») y ruta.
     *
     * @return array<string, array{tabla: string, pendientes: list<string>, nombre: array{0: string, 1: string}, genero: string, url: string}>
     */
    private static function tiposSolicitud(): array
    {
        $p = ['pendiente_aprobacion'];

        return [
            'ap' => ['tabla' => 'app_solicitudes_ap', 'pendientes' => $p, 'nombre' => ['AP', 'AP'], 'genero' => 'o', 'url' => route('ap.index')],
            'compensacion' => ['tabla' => 'app_solicitudes_compensacion', 'pendientes' => $p, 'nombre' => ['día de compensación', 'días de compensación'], 'genero' => 'o', 'url' => route('compensacion.index')],
            'vacaciones' => ['tabla' => 'app_solicitudes_vacaciones', 'pendientes' => $p, 'nombre' => ['solicitud de vacaciones', 'solicitudes de vacaciones'], 'genero' => 'a', 'url' => route('vacaciones.index')],
            'bajas' => ['tabla' => 'app_solicitudes_baja', 'pendientes' => $p, 'nombre' => ['baja', 'bajas'], 'genero' => 'a', 'url' => route('bajas.index')],
            'permisos' => ['tabla' => 'app_solicitudes_permiso', 'pendientes' => $p, 'nombre' => ['permiso', 'permisos'], 'genero' => 'o', 'url' => route('permisos.index')],
            'cambios' => ['tabla' => 'app_solicitudes_cambio', 'pendientes' => ['pendiente_destinatario', 'pendiente_aprobaciones'], 'nombre' => ['cambio de turno', 'cambios de turno'], 'genero' => 'o', 'url' => route('cambios.index')],
            'prolongacion' => ['tabla' => 'app_solicitudes_prolongacion', 'pendientes' => $p, 'nombre' => ['prolongación', 'prolongaciones'], 'genero' => 'a', 'url' => route('prolongacion.index')],
            'turnosEspecificos' => ['tabla' => 'app_solicitudes_turno_especifico', 'pendientes' => $p, 'nombre' => ['servicio especial', 'servicios especiales'], 'genero' => 'o', 'url' => route('turnos-especificos.index')],
            'vestuario' => ['tabla' => 'app_solicitudes_vestuario', 'pendientes' => $p, 'nombre' => ['petición de vestuario', 'peticiones de vestuario'], 'genero' => 'a', 'url' => route('material.index', 'vestuario')],
            'armamento' => ['tabla' => 'app_solicitudes_armamento', 'pendientes' => $p, 'nombre' => ['petición de armamento', 'peticiones de armamento'], 'genero' => 'a', 'url' => route('material.index', 'armamento')],
        ];
    }

    /**
     * Lo suyo que espera a otro (pendiente) y lo que le han rechazado en los últimos días.
     *
     * @return list<array{num: int, texto: string, detalle: ?string, url: string, destacado: bool}>
     */
    private function misSolicitudes(Policia $u): array
    {
        $pendientes = [];
        $rechazos = [];
        $tipos = array_filter(self::tiposSolicitud(), fn ($m) => $this->state->moduloVisible($m), ARRAY_FILTER_USE_KEY);
        $cuentas = $this->cuentasSolicitudes($u, $tipos);
        foreach ($tipos as $modulo => $t) {
            $n = $cuentas[$modulo]['pendientes'];
            if ($n) {
                $pendientes[] = ['num' => $n, 'texto' => ($n === 1 ? $t['nombre'][0] : $t['nombre'][1]).' tuy'.$t['genero'].($n === 1 ? '' : 's').' pendiente'.($n === 1 ? '' : 's').' de aprobar',
                    'detalle' => "Mientras tanto puedes editarl{$t['genero']} o retirarl{$t['genero']}", 'url' => $t['url'], 'destacado' => false];
            }
            $r = $cuentas[$modulo]['rechazos'];
            if ($r) {
                $rechazos[] = ['num' => $r, 'texto' => ($r === 1 ? $t['nombre'][0] : $t['nombre'][1]).' rechazad'.$t['genero'].($r === 1 ? '' : 's').' estos días',
                    'detalle' => "Mira el motivo y, si quieres, vuelve a pedirl{$t['genero']}", 'url' => $t['url'], 'destacado' => true];
            }
        }

        return [...$rechazos, ...$pendientes];
    }

    /**
     * Cuántas solicitudes suyas de cada tipo esperan a otro y cuántas le han rechazado en los últimos días, con una sola
     * consulta para todos los tipos (antes eran dos por tipo).
     *
     * @param  array<string, array{tabla: string, pendientes: list<string>}>  $tipos
     * @return array<string, array{pendientes: int, rechazos: int}>
     */
    private function cuentasSolicitudes(Policia $u, array $tipos): array
    {
        $out = array_map(fn () => ['pendientes' => 0, 'rechazos' => 0], $tipos);
        $desde = now()->subDays(self::DIAS_RECHAZOS);
        $consulta = null;
        foreach ($tipos as $modulo => $t) {
            $marcas = implode(',', array_fill(0, count($t['pendientes']), '?'));
            $q = DB::table($t['tabla'])->where('solicitante_id', $u->id)
                ->selectRaw('? as modulo', [$modulo])
                ->selectRaw("COALESCE(SUM(CASE WHEN estado IN ({$marcas}) THEN 1 ELSE 0 END), 0) as pendientes", $t['pendientes'])
                ->selectRaw("COALESCE(SUM(CASE WHEN estado = 'rechazada' AND rechazada_en >= ? THEN 1 ELSE 0 END), 0) as rechazos", [$desde]);
            $consulta = $consulta ? $consulta->unionAll($q) : $q;
        }
        foreach ($consulta?->get() ?? [] as $fila) {
            $out[$fila->modulo] = ['pendientes' => (int) $fila->pendientes, 'rechazos' => (int) $fila->rechazos];
        }

        return $out;
    }

    /** @return list<array{num: int, texto: string, detalle: ?string, url: string, destacado: bool}> */
    private function turnosExtra(Policia $u): array
    {
        $avisos = [];
        $mis = $this->misTurnos($u);
        $index = route('turnos-extra.index');

        $paraMi = collect($mis['abiertos'])->filter(fn (array $a) => ! $a['apuntado'] && $a['puede']);
        if ($paraMi->isNotEmpty()) {
            $avisos[] = self::avisoParaApuntarse($paraMi->count(), count($mis['lista']), $paraMi->pluck('g.limite')->filter()->min(), $paraMi->pluck('g.periodo')->unique()->count() > 1)
                + ['url' => "{$index}#te-abiertos", 'destacado' => true];
        }

        return $avisos;
    }

    /**
     * Los turnos extra a los que aún se puede apuntar, dejando claro que es voluntario y, si ya está en alguno, que ese lo tiene hecho.
     *
     * @return array{num: int, texto: string, detalle: string}
     */
    private static function avisoParaApuntarse(int $n, int $apuntados, ?string $limite, bool $variosPlazos): array
    {
        $plazo = $limite ? (new DateTimeImmutable($limite))->setTimezone(Fechas::tz())->format('d/m \a \l\a\s H:i') : null;
        if ($apuntados === 0) {
            return ['num' => $n, 'texto' => 'Hay '.($n === 1 ? '1 turno extra al' : "{$n} turnos extra a los").' que puedes apuntarte',
                'detalle' => ($plazo ? ($variosPlazos ? "El primer plazo acaba el {$plazo}. " : "Hasta el {$plazo}. ") : '').'Es voluntario.'];
        }

        return ['num' => $n, 'texto' => 'Ya estás apuntado a '.($apuntados === 1 ? '1 turno extra' : "{$apuntados} turnos extra")
            .'. Hay '.($n === 1 ? '1 más al' : "{$n} más a los").' que no te has apuntado',
            'detalle' => 'Si te interesa'.($n === 1 ? '' : ' alguno').', apúntate'.($plazo ? ($variosPlazos ? ": el primer plazo acaba el {$plazo}" : " antes del {$plazo}") : '').'. Si no, no tienes que hacer nada.'];
    }
}
