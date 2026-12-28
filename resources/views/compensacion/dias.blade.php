@extends('layouts.app')

@php $D = \App\Services\DiasCompensacionService::class; $F = \App\Support\Fechas::class; @endphp

@section('title', 'Gestionar días de compensación · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera titulo="Gestionar días de compensación" ayuda="Lo que se le suma o se le quita a cada agente. Los días no caducan." :volver="route('compensacion.index')" />

    <div class="alert alert-info" id="horas-por-dia">
        <p class="mb-0">Ahora mismo <strong>{{ $horasPorDia }} {{ $horasPorDia === 1 ? 'hora' : 'horas' }}</strong> de compensación son <strong>un día libre</strong>. Puedes guardar horas sueltas: cuando un agente junta {{ $horasPorDia }}, se le convierten en un día.
            Se puede cambiar en <a href="{{ route('configuraciones') }}#cfg-ausencias">Configuraciones → Permisos y ausencias → Días de compensación</a>.</p>
    </div>

    @if (\App\Services\HojaHorasExtraService::activa())
    <div class="card card-gestion mb-4" id="hojas-por-decidir"><div class="card-body">
        <h2 class="tarjeta-titulo">Pendientes de horas extra{{ $hojas->isNotEmpty() ? " ({$hojas->count()})" : '' }}</h2>
        @forelse ($hojas as $hoja)
            @php $h = $hoja->h; $d = $hoja->d; @endphp
            <div @if (! $loop->last) style="border-bottom:1px solid var(--border-color, #e2e8f0);padding-bottom:1rem;margin-bottom:1rem" @endif>
                <p class="mb-2"><strong>Nº {{ $nums[$h->policia_id]?->etiqueta() ?? $h->policia_id }}</strong> · {{ $F::conDia($h->fecha) }} · {{ $h->municipio }} · {{ \App\Services\HojaHorasExtraService::textoTurno($h) }}{{ ($d['totalHores'] ?? '') !== '' ? " · {$d['totalHores']} h" : '' }}
                    · <a href="{{ route('hojas.show', $h->id) }}">Ver la hoja</a></p>
                @include('compensacion._decidir', ['sinTurno' => $hoja->sinTurno, 'porExtras' => $porExtras[(int) $h->policia_id]])
            </div>
        @empty
            <p class="text-muted mb-0">No hay ninguna. Aquí salen las hojas de horas extra ya procesadas en las que el agente no ha pedido solo cobrar.</p>
        @endforelse
    </div></div>
    @endif

    <div class="card mb-4" id="anadir-dias"><div class="card-body">
        <h2 class="tarjeta-titulo">Añadir o quitar días u horas</h2>
        <form method="POST" action="{{ route('compensacion.dias.store') }}">@csrf
            @if ($volverFecha)<input type="hidden" name="volver_fecha" value="{{ $volverFecha }}"><p class="form-help">Al guardar vuelves al día {{ $F::corta($volverFecha) }} de este agente en el cuadrante.</p>@endif
            <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                <div class="form-group" style="flex:1 1 14rem"><label class="form-label" for="dc-agente">Agente</label>
                    <select class="form-control" id="dc-agente" name="policia_id" required><option value="">Elige…</option>
                        @foreach ($agentes as $a)<option value="{{ $a->id }}" @selected((int) old('policia_id', $para) === (int) $a->id)>{{ $a->etiqueta() }}</option>@endforeach</select></div>
                <div class="form-group"><label class="form-label" for="dc-operacion">Qué hacer</label>
                    <select class="form-control" id="dc-operacion" name="operacion"><option value="sumar">Añadir</option><option value="quitar" @selected(old('operacion') === 'quitar')>Quitar</option></select></div>
                <div class="form-group" style="max-width:7rem"><label class="form-label" for="dc-dias">Días</label><input class="form-control" type="number" id="dc-dias" name="dias" min="0" max="{{ $D::MAX_DIAS }}" step="1" value="{{ old('dias') }}"></div>
                <div class="form-group" style="max-width:7rem"><label class="form-label" for="dc-horas">Horas</label><input class="form-control" type="number" id="dc-horas" name="horas" min="0" max="{{ $D::MAX_HORAS }}" step="0.5" value="{{ old('horas') }}"></div>
                <div class="form-group"><label class="form-label" for="dc-origen">Por</label>
                    <select class="form-control" id="dc-origen" name="origen">@foreach ($tipos as $k => $label)<option value="{{ $k }}" @selected(old('origen', 'formacion') === $k)>{{ $label }}</option>@endforeach</select></div>
            </div>
            <p class="form-help">Los de la lista «Por» se cambian en <a href="{{ route('compensacion.tipos') }}">Tipos de compensación</a>. Cuánto suma cada uno está en el <a href="{{ route('reportes.compensacion') }}">reporte de compensación por tipo</a>.</p>
            <div class="form-group"><label class="form-label" for="dc-motivo">Motivo (lo verá el agente)</label><input class="form-control" type="text" id="dc-motivo" name="motivo" maxlength="500" value="{{ old('motivo') }}" placeholder="Ej.: curso de primeros auxilios del 12 de marzo" required></div>
            <button class="btn btn-gestion" type="submit">Guardar</button>
        </form>
    </div></div>

    <div class="card"><div class="card-body">
        <h2 class="tarjeta-titulo">Días de cada agente</h2>
        <table class="table table-stack-mobile">
            <thead><tr><th>Agente</th><th>Concedidos</th><th>Pedidos o disfrutados</th><th>Le quedan</th><th></th></tr></thead>
            <tbody>
            @foreach ($agentes as $a)
                @php $total = max(0, (int) $a->dias_compensacion); $u = (int) ($usados[$a->id] ?? 0); $min = max(0, (int) $a->minutos_compensacion); @endphp
                <tr>
                    <td data-label="Agente"><a href="{{ route('compensacion.dias', ['policia' => $a->id]) }}">{{ $a->etiqueta() }}</a></td><td data-label="Concedidos">{{ $D::texto($total, $min) }}</td><td data-label="Pedidos o disfrutados">{{ $u }}</td>
                    <td data-label="Le quedan"><strong>{{ $D::texto(max(0, $total - $u), $min) }}</strong></td>
                    <td data-label=""><a class="btn btn-sm btn-secondary" href="{{ route('compensacion.dias', ['policia' => $a->id]) }}">Ver su compensación</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div></div>
</div>
@endsection
