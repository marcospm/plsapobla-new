<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Lo que espera una respuesta del usuario (pendientesService.js). */
class PendientesService
{
    public const LEIDAS = 'app_solicitudes_leidas';

    /** Tipo de pendiente => módulo del menú del inicio que lo contiene. */
    public const MODULO_DE_TIPO = ['ap' => 'ap', 'bajas' => 'bajas', 'compensacion' => 'compensacion', 'vacaciones' => 'vacaciones', 'permisos' => 'permisos', 'cambios' => 'cambios',
        'prolongacion' => 'prolongacion', 'turnos-especificos' => 'turnosEspecificos', 'vestuario' => 'vestuario', 'armamento' => 'armamento',
        'sugerencias' => 'sugerencias', 'hojasHorasExtra' => 'hojasHorasExtra', 'diasCompensacion' => 'compensacion'];

    /**
     * Pendientes que el usuario puede abrir: los de un módulo apagado no se enseñan, salvo al admin.
     *
     * @return list<array{tipo: string, titulo: string, detalle: string, url: string, id?: int, acciones?: list<string>, diaEspecial?: string, resumen?: list<string>, cuantas?: int}>
     */
    public function visibles(Policia $u): array
    {
        $items = rescue(fn () => $this->items($u), [], true);
        if ($u->isAdmin()) {
            return $items;
        }
        $state = app(AppState::class);

        return array_values(array_filter($items, function ($p) use ($state) {
            $modulo = self::MODULO_DE_TIPO[$p['tipo']] ?? '';

            return ! isset(AppState::MODULOS[$modulo]) || $state->moduloVisible($modulo);
        }));
    }

    /**
     * Lo que le toca hacer a él, sin que nadie le haya pedido una respuesta: enviar sus hojas de horas extra y, de los turnos
     * extra a los que se ha apuntado, ordenarlos y decir con cuántos se conforma. En Inicio ya tiene su propio recuadro.
     *
     * @return list<array{tipo: string, titulo: string, detalle: string, url: string, cuantas?: int}>
     */
    public function porHacer(Policia $u): array
    {
        return rescue(function () use ($u): array {
            $out = app(HojaHorasExtraService::class)->porRellenar($u)->map(fn (array $a) => ['tipo' => 'hojasPorEnviar', 'titulo' => 'Hoja de horas extra por enviar',
                'detalle' => Fechas::corta($a['fecha']).' · '.HojaHorasExtraService::textoTurno($a).($a['origen'] === 'municipal' ? ' · '.$a['municipio'] : ''),
                'url' => route('hojas.form', [$a['origen'], $a['referencia_id']])])->all();
            if ($u->esCuentaAdmin() || ! app(AppState::class)->moduloVisible('turnosExtra')) {
                return $out;
            }
            $reparto = app(RepartoExtraService::class);
            $lista = $reparto->miLista($u);
            $orden = route('turnos-extra.index').'#mi-orden';
            if ($n = RepartoExtraService::sinOrdenar($lista)) {
                $out[] = ['tipo' => 'turnosPorOrdenar', 'titulo' => 'Turnos extra por ordenar', 'detalle' => $n === 1 ? '1 turno sin ordenar' : "{$n} turnos sin ordenar", 'url' => $orden, 'cuantas' => $n];
            }
            foreach (collect($reparto->porPeriodo($u, $lista))->where('sinContestar', true) as $p) {
                $out[] = ['tipo' => 'cuantosTurnos', 'titulo' => 'Decir con cuántos turnos extra te conformas',
                    'detalle' => PeriodosExtraService::paraApuntarse($p['limite']).'. '.'Elige un número o «Todos los que me toquen»', 'url' => route('turnos-extra.index').'#te-quiere-'.$p['periodo']];
            }

            return $out;
        }, [], true);
    }

    /** Cómo se dice cada tipo en el aviso de «Mi cuadrante»: [uno, varios]. */
    private const NOMBRES = ['cambios' => ['cambio de turno', 'cambios de turno'], 'ap' => ['AP', 'AP'], 'compensacion' => ['día de compensación', 'días de compensación'], 'bajas' => ['baja', 'bajas'],
        'vacaciones' => ['solicitud de vacaciones', 'solicitudes de vacaciones'], 'permisos' => ['permiso', 'permisos'], 'prolongacion' => ['prolongación', 'prolongaciones'],
        'turnos-especificos' => ['servicio especial', 'servicios especiales'], 'vestuario' => ['petición de vestuario', 'peticiones de vestuario'], 'armamento' => ['petición de armamento', 'peticiones de armamento'],
        'sugerencias' => ['sugerencia', 'sugerencias'], 'hojasHorasExtra' => ['hoja de horas extra por procesar', 'hojas de horas extra por procesar'],
        'diasCompensacion' => ['hoja con días de compensación por decidir', 'hojas con días de compensación por decidir'],
        'copiaBase' => ['aviso de la copia de la base de datos', 'avisos de la copia de la base de datos'],
        'hojasPorEnviar' => ['hoja de horas extra por enviar', 'hojas de horas extra por enviar'], 'turnosPorOrdenar' => ['turno extra por ordenar', 'turnos extra por ordenar'],
        'cuantosTurnos' => ['respuesta sobre con cuántos turnos extra te conformas', 'respuestas sobre con cuántos turnos extra te conformas']];

    /** «Tienes 3 cosas pendientes: 2 cambios de turno y 1 AP.», o null si no tiene nada que responder ni que hacer. */
    public function resumen(Policia $u): ?string
    {
        $porTipo = collect([...$this->visibles($u), ...$this->porHacer($u)])->groupBy('tipo')->map(fn (Collection $items) => $items->sum(fn (array $p) => $p['cuantas'] ?? 1));
        if ($porTipo->isEmpty()) {
            return null;
        }
        $total = $porTipo->sum();
        $partes = $porTipo->map(fn (int $n, string $tipo) => $n.' '.self::NOMBRES[$tipo][$n === 1 ? 0 : 1])->values();

        return 'Tienes '.($total === 1 ? '1 cosa pendiente' : "{$total} cosas pendientes").': '.$partes->join(', ', ' y ').'.';
    }

    /**
     * Cambios de turno pendientes de aprobación que un supervisor ve en Inicio igual que quien los aprueba, pero solo para
     * leer: sin acciones y sin contar como algo que tenga que responder.
     *
     * @return list<array{tipo: string, titulo: string, detalle: string, url: string, id: int, diaEspecial?: string, resumen: list<string>}>
     */
    public function cambiosParaLeer(Policia $u): array
    {
        if (! $u->isSupervisor() || $u->gestionaCuadrante() || ! app(AppState::class)->moduloVisible('cambios')) {
            return [];
        }
        $cambios = app(CambioTurnoService::class);
        $pendientes = DB::table(CambioTurnoService::TABLA)->where('estado', 'pendiente_aprobaciones')->orderBy('id')->get()->filter(fn ($s) => $cambios->soloLee($s, $u));
        $pendientes = $this->sinLeer($u, 'cambios', $pendientes);
        $nums = $pendientes->isEmpty() ? collect() : Policia::pluck('numero_interno', 'id');
        $reglas = app(Reglas::class);

        return $pendientes->map(fn ($s) => self::conResumenDelCambio(['tipo' => 'cambios', 'titulo' => 'Cambio de turno por aprobar',
            'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' ↔ Nº '.($nums[$s->destinatario_id] ?? '?'), 'url' => route('cambios.show', $s->id), 'id' => (int) $s->id], $s, $nums, $reglas))->values()->all();
    }

    /**
     * Quita las que esa persona ya ha marcado como leídas. Una lectura anterior a la solicitud no cuenta: es de otra que
     * se borró y tenía el mismo número.
     *
     * @param  Collection<int, object>  $solicitudes
     * @return Collection<int, object>
     */
    private function sinLeer(Policia $u, string $tipo, Collection $solicitudes): Collection
    {
        if ($solicitudes->isEmpty()) {
            return $solicitudes;
        }
        // Si la tabla aún no existe (justo al desplegar), no hay nada leído.
        $leidas = rescue(fn () => DB::table(self::LEIDAS)->where('policia_id', $u->id)->where('tipo', $tipo)
            ->whereIn('solicitud_id', $solicitudes->pluck('id'))->pluck('leido_en', 'solicitud_id'), collect(), false);

        return $solicitudes->reject(fn ($s) => isset($leidas[$s->id]) && $leidas[$s->id] >= (string) $s->creado_en)->values();
    }

    /**
     * Todo lo que esa persona tiene en Inicio solo para verlo y no ha marcado como leído.
     *
     * @return list<array{tipo: string, titulo: string, detalle: string, url: string, id: int}>
     */
    public function paraLeer(Policia $u): array
    {
        return [...$this->cambiosParaLeer($u), ...$this->deMisAgentesParaLeer($u)];
    }

    /**
     * Marca como leídas las que tenga en Inicio ($tipo e $id null: todas las de ese bloque) y su aviso de la campana.
     *
     * @param  'cambios'|'agentes'|null  $bloque
     */
    public function marcarLeidas(Policia $u, ?string $bloque, ?string $tipo = null, ?int $id = null): int
    {
        $items = collect($this->paraLeer($u))->filter(fn ($p) => $bloque !== null
            ? ($p['tipo'] === 'cambios') === ($bloque === 'cambios') : $p['tipo'] === $tipo && $p['id'] === $id);
        if ($items->isEmpty()) {
            return 0;
        }
        DB::table(self::LEIDAS)->upsert($items->map(fn ($p) => ['policia_id' => $u->id, 'tipo' => $p['tipo'], 'solicitud_id' => $p['id'], 'leido_en' => now()])->values()->all(),
            ['policia_id', 'tipo', 'solicitud_id'], ['leido_en']);
        DB::table('app_notificaciones')->where('user_id', $u->id)->where('read', false)
            ->whereIn('hash', $items->map(fn ($p) => "/{$p['tipo']}/{$p['id']}")->all())->update(['read' => true, 'read_at' => now()]);

        // Varios tramos de vacaciones llegan en un solo aviso, sin número: se da por leído cuando no queda ninguno por leer.
        if ($items->contains('tipo', 'vacaciones') && ! collect($this->deMisAgentesParaLeer($u))->contains('tipo', 'vacaciones')) {
            DB::table('app_notificaciones')->where('user_id', $u->id)->where('read', false)->where('hash', '/vacaciones')
                ->where('message', 'like', '%Pendiente de aprobación.')->update(['read' => true, 'read_at' => now()]);
        }

        return $items->count();
    }

    /** Solicitudes que el responsable ve de sus agentes: apartado => [tabla, título, columna de la fecha]. */
    private const DE_SUS_AGENTES = [
        'ap' => [ApService::TABLA, 'AP por aprobar', 'fecha'], 'bajas' => [BajaService::TABLA, 'Baja por aprobar', 'fecha_inicio'],
        'compensacion' => [CompensacionService::TABLA, 'Compensación por aprobar', 'fecha'], 'vacaciones' => [VacacionesService::TABLA, 'Vacaciones por aprobar', 'fecha_inicio'],
        'permisos' => [PermisoService::TABLA, 'Permiso por aprobar', 'fecha_inicio'], 'prolongacion' => [ProlongacionService::TABLA, 'Prolongación por aprobar', 'fecha'],
        'turnos-especificos' => [TurnoEspecificoService::TABLA, 'Horas de servicios especiales por aprobar', 'fecha'],
    ];

    /**
     * Lo que tienen pendiente de aprobación los agentes de los que es responsable («Depende de» en su ficha), solo para leer:
     * sin acciones y sin contar como algo que tenga que responder.
     *
     * @return list<array{tipo: string, titulo: string, detalle: string, url: string, id: int}>
     */
    public function deMisAgentesParaLeer(Policia $u): array
    {
        $agentes = $u->gestionaCuadrante() ? [] : $u->idsACargo();
        if (! $agentes) {
            return [];
        }
        $nums = Policia::whereIn('id', $agentes)->pluck('numero_interno', 'id');
        $state = app(AppState::class);
        $out = [];
        foreach (self::DE_SUS_AGENTES as $ruta => [$tabla, $titulo, $col]) {
            if (! $state->moduloVisible(self::MODULO_DE_TIPO[$ruta])) {
                continue;
            }
            foreach ($this->sinLeer($u, $ruta, DB::table($tabla)->where('estado', 'pendiente_aprobacion')->whereIn('solicitante_id', $agentes)->orderBy($col)->get()) as $s) {
                $out[] = ['tipo' => $ruta, 'titulo' => $titulo, 'detalle' => self::quien($s, $u, $nums).' · '.self::fechas($s, $col).self::deOtroAnio($ruta, $s),
                    'url' => route("{$ruta}.show", $s->id), 'id' => (int) $s->id];
            }
        }

        return $out;
    }

    /** «05/01/2027» o, si son varios días, «05/01/2027 – 08/01/2027». */
    private static function fechas(object $s, string $col): string
    {
        $hasta = isset($s->fecha_fin) && substr((string) $s->fecha_fin, 0, 10) !== substr((string) $s->{$col}, 0, 10) ? ' – '.Fechas::corta($s->fecha_fin) : '';

        return Fechas::corta($s->{$col}).$hasta;
    }

    /** « · días de 2026» en los AP y vacaciones que gastan días de un año que no es el de su fecha. */
    private static function deOtroAnio(string $ruta, object $s): string
    {
        $de = match ($ruta) {
            'ap' => ApService::deOtroAnio($s),
            'vacaciones' => VacacionesService::deOtroAnio($s),
            default => '',
        };

        return $de === '' ? '' : " · días {$de}";
    }

    /**
     * Añade qué cede y recibe cada agente y si alguna de las dos fechas cae en festivo o evento.
     *
     * @param  array<string, mixed>  $item
     * @param  Collection<int, mixed>  $nums
     * @return array<string, mixed>
     */
    private static function conResumenDelCambio(array $item, object $s, Collection $nums, Reglas $reglas): array
    {
        $item['resumen'] = CambioTurnoService::frases($s, (string) ($nums[$s->solicitante_id] ?? '?'), (string) ($nums[$s->destinatario_id] ?? '?'));
        $item['lados'] = CambioTurnoService::lados($s, (string) ($nums[$s->solicitante_id] ?? '?'), (string) ($nums[$s->destinatario_id] ?? '?'));
        $especiales = collect([$s->fecha_solicitante, $s->fecha_destinatario])->map(fn ($f) => substr((string) $f, 0, 10))->unique()
            ->map(fn ($f) => ($e = $reglas->etiquetaDiaEspecial($f)) ? $e.' ('.Fechas::corta($f).')' : null)->filter();
        if ($especiales->isNotEmpty()) {
            $item['diaEspecial'] = $especiales->implode(' · ');
        }

        return $item;
    }

    public function items(Policia $u): array
    {
        $nums = Policia::pluck('numero_interno', 'id');
        $out = [];
        $cambios = app(CambioTurnoService::class);
        $reglas = app(Reglas::class);
        $hay = $this->tablasConPendientes();
        foreach ($hay[CambioTurnoService::TABLA] ? DB::table(CambioTurnoService::TABLA)->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])->orderBy('id')->get() : [] as $s) {
            $item = null;
            if ($s->estado === 'pendiente_destinatario' && $cambios->puedeAceptar($s, $u)) {
                $item = ['tipo' => 'cambios', 'titulo' => 'Cambio de turno por responder', 'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' · '.Fechas::corta($s->fecha_solicitante), 'url' => route('cambios.show', $s->id), 'id' => (int) $s->id, 'acciones' => ['aceptar', 'rechazar']];
            } elseif ($s->estado === 'pendiente_aprobaciones' && $cambios->puedeAprobar($s, $u)) {
                $item = ['tipo' => 'cambios', 'titulo' => 'Cambio de turno por aprobar', 'detalle' => 'Nº '.($nums[$s->solicitante_id] ?? '?').' ↔ Nº '.($nums[$s->destinatario_id] ?? '?').' · '.Fechas::corta($s->fecha_solicitante)
                    .(substr((string) $s->fecha_destinatario, 0, 10) !== substr((string) $s->fecha_solicitante, 0, 10) && $s->turno_destinatario !== 'libre' ? ' ↔ '.Fechas::corta($s->fecha_destinatario) : ''),
                    'url' => route('cambios.show', $s->id), 'id' => (int) $s->id, 'acciones' => ['aprobar', 'rechazar']];
            }
            if ($item) {
                $out[] = self::conResumenDelCambio($item, $s, $nums, $reglas);
            }
        }
        $aus = ['ap' => [ApService::class, 'AP por aprobar', 'fecha'], 'compensacion' => [CompensacionService::class, 'Compensación por aprobar', 'fecha'],
            'bajas' => [BajaService::class, 'Baja por aprobar', 'fecha_inicio'], 'vacaciones' => [VacacionesService::class, 'Vacaciones por aprobar', 'fecha_inicio'],
            'permisos' => [PermisoService::class, 'Permiso por aprobar', 'fecha_inicio']];
        foreach ($aus as $ruta => [$cls, $titulo, $col]) {
            if (! $hay[$cls::TABLA]) {
                continue;
            }
            $svc = app($cls);
            // También lo propio, si quien mira se lo puede aprobar (admin o responsable del cuadrante): está pendiente de él.
            foreach (DB::table($cls::TABLA)->where('estado', 'pendiente_aprobacion')->orderBy($col)->get() as $s) {
                if ($svc->puedeAprobar($s, $u)) {
                    $item = ['tipo' => $ruta, 'titulo' => $titulo, 'detalle' => self::quien($s, $u, $nums).' · '.self::fechas($s, $col).self::deOtroAnio($ruta, $s), 'url' => route("{$ruta}.show", $s->id), 'id' => (int) $s->id, 'acciones' => ['aprobar', 'rechazar']];
                    if ($ruta === 'ap' && ($especial = $reglas->etiquetaDiaEspecial((string) $s->fecha))) {
                        $item['diaEspecial'] = $especial;
                    }
                    $out[] = $item;
                }
            }
        }
        foreach (['prolongacion' => [ProlongacionService::class, 'Prolongación por aprobar'], 'turnos-especificos' => [TurnoEspecificoService::class, 'Servicio especial por aprobar']] as $ruta => [$cls, $titulo]) {
            if (! $hay[$cls::TABLA]) {
                continue;
            }
            $svc = app($cls);
            foreach (DB::table($cls::TABLA)->where('estado', 'pendiente_aprobacion')->orderBy('fecha')->get() as $s) {
                if ($svc->puedeAprobar($s, $u)) {
                    $out[] = ['tipo' => $ruta, 'titulo' => $titulo, 'detalle' => self::quien($s, $u, $nums).' · '.Fechas::corta($s->fecha), 'url' => route("{$ruta}.show", $s->id), 'id' => (int) $s->id, 'acciones' => ['aprobar', 'rechazar']];
                }
            }
        }
        $mat = app(MaterialService::class);
        foreach (['vestuario' => 'Vestuario por revisar', 'armamento' => 'Armamento por revisar'] as $tipo => $titulo) {
            if (! $mat->esResponsable($tipo, $u)) {
                continue;
            }
            foreach (DB::table(MaterialService::TIPOS[$tipo]['tabla'])->where('estado', 'pendiente_aprobacion')->orderBy('fecha')->get() as $s) {
                if ($mat->puedeResolver($tipo, $s, $u)) {
                    $out[] = ['tipo' => $tipo, 'titulo' => $titulo, 'detalle' => self::quien($s, $u, $nums).' · '.Fechas::corta($s->fecha), 'url' => route('material.show', [$tipo, $s->id]), 'id' => (int) $s->id, 'acciones' => ['aprobar', 'rechazar']];
                }
            }
        }
        $sug = app(SugerenciaService::class);
        foreach (DB::table(SugerenciaService::TABLA)->orderByDesc('id')->limit(200)->get() as $s) {
            if (! $sug->esDestinatario($s, $u) || SugerenciaService::leidaPor($s, (int) $u->id)) {
                continue;
            }
            $preview = preg_replace('/\s+/u', ' ', trim((string) $s->mensaje)) ?: '';
            if (mb_strlen($preview) > 120) {
                $preview = mb_substr($preview, 0, 120).'…';
            }
            $out[] = ['tipo' => 'sugerencias', 'titulo' => 'Sugerencia por leer', 'detalle' => $preview, 'url' => route('sugerencias.show', $s->id)];
        }
        $hojas = app(HojaHorasExtraService::class);
        if (HojaHorasExtraService::activa() && $hojas->puedeGestionar($u) && ($n = DB::table(HojaHorasExtraService::TABLA)->where('estado', 'enviada')->count())) {
            $out[] = ['tipo' => 'hojasHorasExtra', 'titulo' => "{$n} hoja(s) de horas extra por procesar", 'detalle' => '', 'url' => route('hojas.pendientes'), 'cuantas' => $n];
        }
        $dias = app(DiasCompensacionService::class);
        if ($dias->puedeGestionar($u) && ($n = $dias->cuantasPendientes())) {
            $out[] = ['tipo' => 'diasCompensacion', 'titulo' => "{$n} hoja(s) de horas extra con días de compensación por decidir", 'detalle' => '', 'url' => route('compensacion.dias'), 'cuantas' => $n];
        }
        // rescue: justo después de desplegar, la tabla puede no existir todavía.
        if ($u->isAdmin() && ($copia = rescue(fn () => app(CopiaBaseService::class)->aviso()))) {
            // La primera, para que se vea también en Inicio, que solo enseña unas pocas.
            array_unshift($out, ['tipo' => 'copiaBase', 'titulo' => ucfirst(str_starts_with($copia['texto'], 'aviso') ? $copia['texto'] : "{$copia['num']} {$copia['texto']}"), 'detalle' => '', 'url' => route('copias-base')]);
        }

        return $out;
    }

    /**
     * Qué tablas de solicitudes tienen alguna pendiente, con una sola consulta: las demás no hace falta leerlas.
     *
     * @return array<string, bool>
     */
    private function tablasConPendientes(): array
    {
        $estados = [CambioTurnoService::TABLA => ['pendiente_destinatario', 'pendiente_aprobaciones']]
            + array_fill_keys([ApService::TABLA, CompensacionService::TABLA, BajaService::TABLA, VacacionesService::TABLA,
                PermisoService::TABLA, ProlongacionService::TABLA, TurnoEspecificoService::TABLA], ['pendiente_aprobacion']);
        $consulta = DB::query();
        foreach ($estados as $tabla => $pendientes) {
            $consulta->selectSub(DB::table($tabla)->selectRaw('count(*)')->whereIn('estado', $pendientes), $tabla);
        }

        return array_map(fn ($n) => (int) $n > 0, (array) $consulta->first());
    }

    /**
     * «Nº 12», o «Nº 12 (tuya)» si la solicitud es de quien mira.
     *
     * @param  Collection<int, mixed>  $nums
     */
    private static function quien(object $s, Policia $u, $nums): string
    {
        return 'Nº '.($nums[$s->solicitante_id] ?? '?').((int) $s->solicitante_id === (int) $u->id ? ' (tuya)' : '');
    }
}
