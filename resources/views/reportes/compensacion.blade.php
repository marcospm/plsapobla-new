@extends('layouts.app')

@php $R = \App\Services\ReporteCompensacionService::class; $D = \App\Services\DiasCompensacionService::class; $F = \App\Support\Fechas::class; @endphp

@section('title', 'Reporte · '.$R::TITULO)

@section('content')
@include('reportes._print')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions no-print">
        <div>
            <h1>Reporte · {{ $R::TITULO }}</h1>
            <p class="text-muted">{{ $R::DESCRIPCION }} Sin lo anulado y sin restar los días ya disfrutados.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('reportes.compensacion', $filtros + ['formato' => 'csv']) }}" class="btn btn-secondary">Descargar CSV</a>
            <a href="{{ route('compensacion.tipos') }}" class="btn btn-gestion">Tipos de compensación</a>
            <a href="{{ route('reportes.index') }}" class="btn btn-volver" data-volver>← Volver</a>
        </div>
    </div>

    <div class="card mb-4 no-print"><div class="card-body">
        <form method="GET" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            <fieldset class="rep-incluir">
                <legend class="form-label">Qué incluir</legend>
                <div class="rep-chips">
                    @foreach ($tipos as $k => $label)
                        <label class="rep-chip"><input type="checkbox" name="tipos[]" value="{{ $k }}" @checked(in_array((string) $k, $elegidos, true))><span>{{ $label }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <div class="form-group" style="margin:0"><label for="r-agente">Agente</label>
                <select id="r-agente" class="form-control" name="agente">
                    <option value="">Todos</option>
                    @foreach ($agentes as $p)<option value="{{ $p->id }}" @selected($agente === (int) $p->id)>{{ $p->etiqueta() }}</option>@endforeach
                </select>
            </div>
            <div class="form-group" style="margin:0"><label for="r-desde">Desde</label><input id="r-desde" class="form-control" type="date" name="desde" value="{{ $desde }}"></div>
            <div class="form-group" style="margin:0"><label for="r-hasta">Hasta</label><input id="r-hasta" class="form-control" type="date" name="hasta" value="{{ $hasta }}"></div>
            <button class="btn btn-secondary">Filtrar</button>
            @if ($filtros)<a href="{{ route('reportes.compensacion') }}" class="btn btn-secondary">Quitar filtro</a>@endif
        </form>
        <p class="form-help mb-0">Las fechas son las del día en que se apuntó la compensación.</p>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <div class="d-flex justify-content-between mb-3" style="flex-wrap:wrap;gap:.5rem;align-items:center">
            <h2 style="margin:0;font-size:1.15rem">Total por agente y tipo</h2>
            <button type="button" class="btn btn-sm btn-primary no-print" onclick="window.print()">Imprimir horizontal (A4) / PDF</button>
        </div>
        @if ($desde || $hasta)<p class="text-muted">{{ $desde ? $F::corta($desde) : '…' }} → {{ $hasta ? $F::corta($hasta) : '…' }}</p>@endif
        @if ($lineas)
            <div class="rep-scroll"><table class="rep-tabla" id="comp-por-tipo">
                <thead><tr><th>Agente</th>@foreach ($resumen['tipos'] as $t => $_)<th class="num" style="white-space:normal">{{ $t }}</th>@endforeach<th class="num">Total</th></tr></thead>
                <tbody>
                @foreach ($resumen['agentes'] as $pid => $porTipo)
                    <tr><td>{{ $etiquetas[$pid] ?? $pid }}</td>@foreach ($resumen['tipos'] as $t => $_)<td class="num">{{ isset($porTipo[$t]) ? $svc->texto($porTipo[$t]) : '—' }}</td>@endforeach<td class="num"><b>{{ $svc->texto(array_sum($porTipo)) }}</b></td></tr>
                @endforeach
                <tr class="tot"><td><b>Total</b></td>@foreach ($resumen['tipos'] as $n)<td class="num"><b>{{ $svc->texto($n) }}</b></td>@endforeach<td class="num"><b>{{ $svc->texto($resumen['total']) }}</b></td></tr>
                </tbody>
            </table></div>
        @else
            <p class="text-muted mb-0">No hay compensación con estos filtros.</p>
        @endif
    </div></div>

    @if ($lineas)
        <div class="card"><div class="card-body">
            <h2 class="tarjeta-titulo">Detalle ({{ count($lineas) }})</h2>
            <table class="table table-stack-mobile">
                <thead><tr><th>Fecha</th><th>Agente</th><th>Tipo</th><th>Cuánto</th><th>Motivo</th><th>Lo puso</th></tr></thead>
                <tbody>
                @foreach ($lineas as $l)
                    <tr><td data-label="Fecha">{{ $l['fecha'] }}</td><td data-label="Agente">{{ $etiquetas[$l['agente']] ?? $l['agente'] }}</td><td data-label="Tipo">{{ $l['tipoLabel'] }}</td>
                        <td data-label="Cuánto">{{ $D::conSigno($l['dias'], $l['minutos']) }}</td><td data-label="Motivo">{{ $l['motivo'] ?: '—' }}</td><td data-label="Lo puso">{{ $l['autor'] ?: '—' }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    @endif
</div>
@endsection
