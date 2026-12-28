{{--
    Todos los turnos convocados (Sa Pobla y otros municipios), con filtros. Va plegada: en «Gestión» para quien gestiona
    y al final de «Mis turnos extra» para el agente. Los filtros vuelven aquí (#te-lista).
--}}
@php
    $badge = ['abierto' => ['Abierto'], 'cubierto' => ['Cubierto'], 'cerrado' => ['Cerrado']];
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $url = fn ($p) => route('turnos-extra.index', array_filter($q, fn ($v) => $v !== '' && $v !== 'all') + ['page' => $p]).'#te-lista';
@endphp
<details class="card te-plegable mb-4" id="te-lista" @if ($conFiltros || $gestion) open @endif>
    <summary>
        <span>Todos los turnos convocados</span>
        <span class="text-muted te-plegable-meta" data-autofiltro-zona="total">{{ $total }}{{ $total !== $todos ? " de {$todos}" : '' }} · Sa Pobla y otros municipios, del más reciente al más antiguo</span>
    </summary>
    <div class="te-plegable-body">
        <form method="GET" action="{{ route('turnos-extra.index') }}#te-lista" class="mb-3" data-autofiltro><div class="balance-toolbar">
            <div class="balance-toolbar-field"><label class="form-label" for="te-estado">Estado</label>
                <select class="form-control" id="te-estado" name="estado" onchange="this.form.submit()"><option value="all">Todos</option>@foreach ($badge as $k => [$l])<option value="{{ $k }}" @selected($q['estado'] === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="balance-toolbar-field"><label class="form-label" for="te-plazo-filtro">Inscripción</label>
                <select class="form-control" id="te-plazo-filtro" name="plazo" onchange="this.form.submit()"><option value="all">Todas</option>@foreach (['abierto' => 'En plazo', 'cerrado' => 'Plazo cerrado'] as $k => $l)<option value="{{ $k }}" @selected($q['plazo'] === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="balance-toolbar-field"><label class="form-label" for="te-desde">Desde</label><input class="form-control" type="date" id="te-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()"></div>
            <div class="balance-toolbar-field"><label class="form-label" for="te-hasta">Hasta</label><input class="form-control" type="date" id="te-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()"></div>
            @if ($gestion)
                <div class="balance-toolbar-field"><label class="form-label" for="te-agente">Agente</label>
                    <select class="form-control" id="te-agente" name="agente" onchange="this.form.submit()"><option value="all">Todos</option>
                        @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected((string) $q['agente'] === (string) $a->id)>{{ $a->numero_interno ?: $a->username }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>@endforeach</select></div>
            @endif
            <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="te-texto">Buscar</label><input class="form-control" type="search" id="te-texto" name="texto" value="{{ $q['texto'] }}" placeholder="Municipio, motivo, agente…"></div>
            <div class="balance-toolbar-field" data-autofiltro-zona="quitar">@if ($conFiltros)<a class="btn btn-sm btn-secondary" href="{{ route('turnos-extra.index') }}#te-lista">Quitar filtros</a>@endif</div>
        </div></form>

        <div data-autofiltro-zona="lista">
        @if ($gestion && ($textoWhatsapp ?? '') !== '')
            {{-- Mensaje para el grupo de la plantilla con lo que deja el filtro (todas las páginas). --}}
            <details class="te-whatsapp mb-3" id="te-whatsapp">
                <summary class="btn btn-sm btn-secondary">Generar texto para WhatsApp</summary>
                <div style="margin-top:0.5rem">
                    <p class="form-help" style="margin-top:0">Con los turnos del filtro: los que siguen en plazo, para que se apunten, y los que ya tienen agentes, con quién va a cada uno. Es un aviso más para el grupo del cuartel: las notificaciones de la app siguen igual. Puedes retocarlo antes de copiarlo.</p>
                    <textarea class="form-control" id="te-whatsapp-texto" rows="{{ min(16, $total + 3) }}" aria-label="Texto para WhatsApp">{{ $textoWhatsapp }}</textarea>
                    <button type="button" class="btn btn-sm btn-primary" id="te-whatsapp-copiar" style="margin-top:0.5rem">Copiar texto</button>
                </div>
            </details>
            <script>
            (function () {
                var b = document.getElementById('te-whatsapp-copiar'), t = document.getElementById('te-whatsapp-texto');
                if (!b || !t) return;
                b.addEventListener('click', function () {
                    var hecho = function () { b.textContent = 'Copiado ✓'; setTimeout(function () { b.textContent = 'Copiar texto'; }, 2000); };
                    if (navigator.clipboard && window.isSecureContext) {
                        navigator.clipboard.writeText(t.value).then(hecho, function () { t.select(); document.execCommand('copy'); hecho(); });
                    } else { t.select(); document.execCommand('copy'); hecho(); }
                });
            })();
            </script>
        @endif

        <div class="table-responsive">
            <table class="table table-vacantes table-stack-mobile">
                <thead><tr><th>Municipio</th><th>Fecha</th><th>Horario</th><th>Plazas</th><th>Asignados</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @forelse ($items as $it)
                    @php $libres = $it['plazas'] !== null ? max(0, $it['plazas'] - count($it['asignados'])) : 0; @endphp
                    <tr>
                        <td data-label="Municipio"><strong>{{ $it['municipio'] }}</strong>
                            <div class="text-muted" style="font-size:0.8rem">{{ $it['origen'] === 'local' ? 'Local' : 'Otro municipio' }}{{ $it['motivo'] ? ' · '.$it['motivo'] : '' }}</div></td>
                        <td data-label="Fecha">@if ($it['fechaFin'] === $it['fecha']){{ $F::conDia($it['fecha']) }}@else{{ $F::corta($it['fecha']) }} – {{ $F::corta($it['fechaFin']) }}@endif</td>
                        <td data-label="Horario">@if ($it['origen'] === 'local')<span class="turno-badge turno-{{ $CM::normalizar($it['turno']) }}">{{ $it['horario'] }}</span>@else{{ $it['horario'] }}@endif</td>
                        <td data-label="Plazas">@if ($it['plazas'] === null){{ count($it['asignados']) }} asignado(s) · sin límite @else{{ count($it['asignados']) }}/{{ $it['plazas'] }}{{ $libres ? " · {$libres} libre(s)" : '' }}@endif</td>
                        <td data-label="Asignados">{{ collect($it['asignados'])->map(fn ($i) => $nums[$i] ?? $i)->implode(', ') ?: '—' }}</td>
                        <td data-label="Estado"><x-estado :valor="$it['estado']" />@if ($it['urgente']) <span class="badge badge-danger" title="Convocatoria urgente">Urgente</span>@endif
                            @if ($it['estado'] === 'abierto' && ! \App\Services\TurnoExtraService::plazoAbierto($it['limite'])) <span class="badge badge-secondary">Plazo cerrado</span>@endif
                            @if ($gestion && ! empty($filtroAgente))
                                @php $ag = (int) $filtroAgente->id; @endphp
                                @if (($it['generadas'] ?? 0) > 0) <span class="badge badge-info" title="Turno publicado para cubrir una ausencia suya">Cubre su ausencia{{ $it['generadas'] > 1 ? " ({$it['generadas']})" : '' }}</span>@endif
                                @if (in_array($ag, $it['asignados'], true)) <span class="badge badge-success">Asignado</span>@elseif (in_array($ag, $it['inscritos'], true)) <span class="badge badge-warning">Apuntado</span>@endif
                            @endif
                            @if ($gestion && ! empty($it['fueraDeOrden'])) <span class="badge badge-warning" title="{{ collect($it['fueraDeOrden'])->pluck('motivo')->implode(' · ') }}">Fuera de orden</span>@endif
                            @if ($it['yoAsignado']) <span class="badge badge-success">Tú: asignado</span>@elseif ($it['yoInscrito']) <span class="badge badge-warning">Tú: apuntado</span>@elseif ($it['bloqueo']) <span class="badge badge-secondary" title="{{ $it['bloqueo'] }}">Tú: no puedes</span><small class="text-muted d-block">{{ \Illuminate\Support\Str::after($it['bloqueo'], ': ') }}</small>@endif</td>
                        <td data-label=""><a href="{{ route('turnos-extra.show', $it['ref']) }}" class="btn btn-sm btn-primary">Ver</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted" style="text-align:center;padding:1.5rem">No hay turnos en esta vista.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if ($total > 10)
            <div class="pager">
                @if ($pagina > 1)<a class="btn btn-sm btn-secondary" href="{{ $url($pagina - 1) }}">Anterior</a>@else<button type="button" class="btn btn-sm btn-secondary" disabled>Anterior</button>@endif
                <span class="pager-meta">{{ ($pagina - 1) * 10 + 1 }}–{{ min($pagina * 10, $total) }} de {{ $total }} · pág. {{ $pagina }}/{{ $paginas }}</span>
                @if ($pagina < $paginas)<a class="btn btn-sm btn-secondary" href="{{ $url($pagina + 1) }}">Siguiente</a>@else<button type="button" class="btn btn-sm btn-secondary" disabled>Siguiente</button>@endif
            </div>
        @elseif ($total)
            <p class="pager-meta text-muted">{{ $total }} resultado(s)</p>
        @endif
        </div>
    </div>
</details>
