<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Fechas;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Inicio de cada agente: lo que tiene disponible y le toca hacer a él (turnos extra abiertos para
 * apuntarse, los de otros municipios, su lista de preferencia sin ordenar…), con enlace a donde se hace.
 * Es el equivalente, para el plantel, de las alertas de gestión del panel de inicio.
 */
class PanelAgenteService
{
    public function __construct(private AppState $state, private RepartoExtraService $reparto, private TurnoMunicipalService $municipales) {}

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
            'turnosEspecificos' => ['tabla' => 'app_solicitudes_turno_especifico', 'pendientes' => $p, 'nombre' => ['turno específico', 'turnos específicos'], 'genero' => 'o', 'url' => route('turnos-especificos.index')],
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
        $mis = $this->reparto->misTurnos($u);
        $index = route('turnos-extra.index');

        $paraMi = collect($mis['abiertos'])->filter(fn (array $a) => ! $a['apuntado'] && $a['puede']);
        if ($paraMi->isNotEmpty()) {
            $avisos[] = self::avisoParaApuntarse($paraMi->count(), count($mis['lista']), $paraMi->pluck('g.limite')->filter()->min())
                + ['url' => "{$index}#te-abiertos", 'destacado' => true];
        }

        $otros = $this->municipalesParaMi($u);
        if ($otros) {
            $n = count($otros);
            $avisos[] = [
                'num' => $n,
                'texto' => $n === 1 ? 'turno extra especial (otro municipio) abierto' : 'turnos extra especiales (otros municipios) abiertos',
                'detalle' => self::hasta(collect($otros)->filter()->min()),
                'url' => "{$index}#te-abiertos",
                'destacado' => true,
            ];
        }

        $sinOrden = RepartoExtraService::sinOrdenar($mis['lista']);
        if ($sinOrden) {
            $avisos[] = [
                'num' => $sinOrden,
                'texto' => $sinOrden === 1 ? 'turno extra apuntado sin ordenar por preferencia' : 'turnos extra apuntados sin ordenar por preferencia',
                'detalle' => 'Los que no ordenes van al final de tu lista',
                'url' => "{$index}#mi-orden",
                'destacado' => false,
            ];
        }

        $cuantos = $this->reparto->cuantosQuiere($u, $mis['lista']);
        if (RepartoExtraService::sinContestar($cuantos)) {
            $avisos[] = [
                'num' => $cuantos['tope'],
                'texto' => 'turnos extra apuntados: falta decir con cuántos te conformas',
                'detalle' => 'Elige un número o «Todos los que me toquen»',
                'url' => "{$index}#mi-orden",
                'destacado' => false,
            ];
        }

        return $avisos;
    }

    /**
     * Turnos de otros municipios abiertos, en plazo, a los que el agente aún no se ha apuntado y puede.
     *
     * @return list<?string> plazo para apuntarse de cada uno
     */
    private function municipalesParaMi(Policia $u): array
    {
        $turnos = DB::table(TurnoMunicipalService::T)->where('activo', true)->where('fecha_fin', '>=', Fechas::hoy())->get();
        if ($turnos->isEmpty()) {
            return [];
        }
        $inscripciones = DB::table(TurnoMunicipalService::I)->whereIn('turno_municipal_id', $turnos->pluck('id'))->get()->groupBy('turno_municipal_id');
        $agenda = TurnoMunicipalService::agendaPara([(int) $u->id], $turnos);
        $plazos = [];
        foreach ($turnos as $t) {
            $insc = $inscripciones[$t->id] ?? collect();
            $yaEsta = $insc->contains(fn ($i) => (int) $i->policia_id === (int) $u->id && in_array($i->estado, ['inscrito', 'asignado'], true));
            if ($yaEsta || TurnoMunicipalService::estado($t, $insc) !== 'abierto' || ! TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
                continue;
            }
            if ($this->municipales->motivoNoPuedeApuntarse($t, $u, $agenda) === null) {
                $plazos[] = $t->inscripcion_hasta;
            }
        }

        return $plazos;
    }

    /**
     * Los turnos extra a los que aún se puede apuntar, dejando claro que es voluntario y, si ya está en alguno, que ese lo tiene hecho.
     *
     * @return array{num: int, texto: string, detalle: string}
     */
    private static function avisoParaApuntarse(int $n, int $apuntados, ?string $limite): array
    {
        $plazo = $limite ? (new DateTimeImmutable($limite))->setTimezone(Fechas::tz())->format('d/m \a \l\a\s H:i') : null;
        if ($apuntados === 0) {
            return ['num' => $n, 'texto' => 'Hay '.($n === 1 ? '1 turno extra al' : "{$n} turnos extra a los").' que puedes apuntarte',
                'detalle' => ($plazo ? "Hasta el {$plazo}. " : '').'Es voluntario.'];
        }

        return ['num' => $n, 'texto' => 'Ya estás apuntado a '.($apuntados === 1 ? '1 turno extra' : "{$apuntados} turnos extra")
            .'. Hay '.($n === 1 ? '1 más al' : "{$n} más a los").' que no te has apuntado',
            'detalle' => 'Si te interesa'.($n === 1 ? '' : ' alguno').', apúntate'.($plazo ? " antes del {$plazo}" : '').'. Si no, no tienes que hacer nada.'];
    }

    private static function hasta(?string $limite): ?string
    {
        return $limite ? 'Apúntate hasta el '.(new DateTimeImmutable($limite))->setTimezone(Fechas::tz())->format('d/m H:i') : null;
    }
}
