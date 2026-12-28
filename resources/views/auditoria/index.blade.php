@extends('layouts.app')

@section('title', 'Auditoría · Policía Local de Sa Pobla')

@php $A = \App\Http\Controllers\AuditoriaController::class; @endphp

@section('content')
<div class="container">
    <x-cabecera titulo="Auditoría" ayuda="Quién hizo qué y cuándo: impersonar, ajustes manuales del cuadrante, repartos y cambios de configuración." :volver="route('dashboard')">
        <a href="{{ route('auditoria', array_filter($q) + ['formato' => 'csv']) }}" class="btn btn-secondary">Descargar CSV</a>
        <a href="{{ route('auditoria', ['accion' => 'error_app']) }}" class="btn btn-secondary">Ver errores de la app</a>
        <a href="{{ route('logs.index') }}" class="btn btn-secondary">Registro de errores</a>
        <x-slot:mas>Este listado es de solo lectura: no se puede editar ni borrar desde la aplicación. El CSV descarga lo que coincide con los filtros (como mucho 20 000 filas).</x-slot:mas>
    </x-cabecera>
    <form method="GET" class="card mb-3" data-autofiltro><div class="card-body"><div class="balance-toolbar">
        <div class="balance-toolbar-field"><label class="form-label" for="au-agente">Agente</label>
            <select class="form-control" id="au-agente" name="agente" onchange="this.form.submit()"><option value="">Todos</option>@foreach ($agentes as $p)<option value="{{ $p->id }}" @selected($q['agente'] === (string) $p->id)>Nº {{ $p->numero_interno ?: $p->username }}{{ $p->nombre ? ' · '.$p->nombre : '' }}</option>@endforeach</select></div>
        <div class="balance-toolbar-field"><label class="form-label" for="au-accion">Acción</label>
            <select class="form-control" id="au-accion" name="accion" onchange="this.form.submit()"><option value="">Todas</option>@foreach ($acciones as $a)<option value="{{ $a }}" @selected($q['accion'] === $a)>{{ $A::etiqueta($a) }}</option>@endforeach</select></div>
        <div class="balance-toolbar-field"><label class="form-label" for="au-desde">Desde</label><input class="form-control" type="date" id="au-desde" name="desde" value="{{ $q['desde'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field"><label class="form-label" for="au-hasta">Hasta</label><input class="form-control" type="date" id="au-hasta" name="hasta" value="{{ $q['hasta'] }}" onchange="this.form.submit()"></div>
        <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="au-texto">Buscar</label><input class="form-control" type="search" id="au-texto" name="texto" value="{{ $q['texto'] }}" placeholder="Administrador, agente, detalle…"></div>
    </div>
    <div data-autofiltro-zona="quitar">@if (array_filter($q))<p class="m-0 mt-2"><a href="{{ route('auditoria') }}">Quitar filtros</a></p>@endif</div>
    </div></form>
    <div data-autofiltro-zona="lista">
    @if ($lista->isEmpty() && ! array_filter($q))
        <p class="text-muted">Todavía no hay registros.</p>
    @else
        <div class="table-responsive"><table class="table table-stack-mobile">
            <thead><tr><th>Cuándo</th><th>Acción</th><th>Quién</th><th>Agente</th><th>Detalle</th></tr></thead>
            <tbody>
            @forelse ($lista as $r)
                @php $fechaAj = $A::fechaAjuste($r); @endphp
                <tr @class(['fila-error' => $r->accion === 'error_app'])>
                    <td data-label="Cuándo" class="nowrap">{{ (new DateTimeImmutable($r->creado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}</td>
                    <td data-label="Acción"><a href="{{ route('auditoria', array_filter(['accion' => $r->accion] + $q)) }}" class="enlace-plano" title="Ver solo esta acción">{{ $A::etiqueta($r->accion) }}</a></td>
                    <td data-label="Quién">
                        @php $quien = $r->actor_label ?: ($r->actor_id ? ($nombres[(int) $r->actor_id] ?? '#'.$r->actor_id) : '—'); @endphp
                        @if ($r->actor_id)<a href="{{ route('auditoria', array_filter(['agente' => $r->actor_id] + $q)) }}" class="enlace-plano" title="Ver solo lo de esta persona">{{ $quien }}</a>@else{{ $quien }}@endif
                    </td>
                    @if ($r->es_trigger)
                        <td data-label="Agente">@if ($r->impersonando)<span title="El administrador actuaba en nombre de este agente">como {{ $nombres[$r->impersonando] ?? '#'.$r->impersonando }}</span>@else — @endif</td>
                    @else
                        <td data-label="Agente">
                            @if ($r->objetivo_id)
                                <a href="{{ route('auditoria', array_filter(['agente' => $r->objetivo_id] + $q)) }}" class="enlace-plano" title="Ver solo lo de este agente">{{ $r->objetivo_label ?: '#'.$r->objetivo_id }}</a>
                            @else
                                {{ $r->objetivo_label ?: '—' }}
                            @endif
                        </td>
                    @endif
                    <td data-label="Detalle">@if ($r->resumen)<div>{{ $r->resumen }}</div>@endif @if ($r->detalle)<div class="text-muted pre-line">{{ $r->detalle }}</div>@endif
                        @if ($fechaAj && \App\Services\CuadranteAdminService::puedeAjustar(auth()->user()))<a href="{{ route('cuadrantes.ajuste', ['policia' => $r->objetivo_id, 'fecha' => $fechaAj]) }}" class="texto-peq">Ver el día en el cuadrante</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5">Nada coincide con los filtros.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @include('partials.paginador', ['p' => $lista])
    @endif
    </div>
</div>
@endsection
