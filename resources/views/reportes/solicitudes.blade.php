@extends('layouts.app')

@section('title', 'Reporte · '.\App\Services\ReporteSolicitudesService::TITULO)

@section('content')
@php $S = \App\Services\ReporteSolicitudesService::class; $F = \App\Support\Fechas::class; @endphp
@include('reportes._print')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions no-print">
        <div>
            <h1>Reporte · {{ $S::TITULO }}</h1>
            <p class="text-muted">{{ $S::DESCRIPCION }} Marca las líneas y toca «Generar reporte».</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('reportes.solicitudes', $filtros + ['formato' => 'csv']) }}" class="btn btn-secondary">Descargar CSV</a>
            <a href="{{ route('reportes.index') }}" class="btn btn-secondary">Volver a Reportes</a>
        </div>
    </div>

    <div class="card mb-4 no-print"><div class="card-body">
        <form method="GET" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            <fieldset class="form-group" style="margin:0;border:0;padding:0;flex-basis:100%">
                <legend class="form-label" style="font-size:inherit;margin-bottom:.25rem">Qué incluir</legend>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    @foreach ($S::TIPOS as $k => [$label])
                        <label style="display:inline-flex;align-items:center;gap:.35rem;margin-right:.5rem"><input type="checkbox" name="tipos[]" value="{{ $k }}" @checked(in_array($k, $tipos, true))> {{ $label }}</label>
                    @endforeach
                </div>
            </fieldset>
            <div class="form-group" style="margin:0"><label for="r-agente">Agente</label>
                <select id="r-agente" class="form-control" name="agente">
                    <option value="">Todos</option>
                    @foreach ($agentes as $p)
                        <option value="{{ $p->id }}" @selected($agente === (int) $p->id)>Nº {{ $p->numero_interno ?: $p->username }}{{ $p->nombre ? ' · '.$p->nombre : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin:0"><label for="r-estado">Estado</label>
                <select id="r-estado" class="form-control" name="estado">
                    <option value="">Todos</option>
                    @foreach ($S::ESTADOS as $k => $label)
                        <option value="{{ $k }}" @selected($estado === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin:0"><label for="r-desde">Desde</label><input id="r-desde" class="form-control" type="date" name="desde" value="{{ $desde }}"></div>
            <div class="form-group" style="margin:0"><label for="r-hasta">Hasta</label><input id="r-hasta" class="form-control" type="date" name="hasta" value="{{ $hasta }}"></div>
            <button class="btn btn-secondary">Filtrar</button>
            @if ($filtros)<a href="{{ route('reportes.solicitudes') }}" class="btn btn-secondary">Quitar filtro</a>@endif
        </form>
    </div></div>

    @if ($resumen)
        <div class="card mb-4"><div class="card-body">
            <div class="d-flex justify-content-between mb-3 no-print" style="flex-wrap:wrap;gap:.5rem;align-items:center">
                <h2 style="margin:0;font-size:1.15rem">Resultado del reporte</h2>
                <button type="button" class="btn btn-sm btn-primary" onclick="window.print()">Imprimir horizontal (A4) / PDF</button>
            </div>
            <div style="font-family:Arial,Helvetica,sans-serif">
                <div style="font-size:16px;font-weight:700;margin:0 0 4px;color:#1a3a5c">Reporte de {{ mb_strtolower($S::TITULO) }}</div>
                <div style="font-size:12px;color:#444;margin:0 0 10px">
                    {{ $resumen['lineas'] }} línea(s) · {{ count($resumen['agentes']) }} agente(s) ·
                    {{ collect($resumen['porTipo'])->map(fn ($n, $t) => "{$t}: {$n}")->implode(' · ') }} ·
                    <b>{{ $resumen['dias'] }} día(s)</b> de AP, vacaciones, compensación, bajas y permisos
                    @if ($agente) · Nº {{ $nums[$agente] ?? $agente }}@endif
                    @if ($estado) · {{ $S::ESTADOS[$estado] }}@endif
                    @if ($desde || $hasta) · {{ $desde ? $F::corta($desde) : '…' }} → {{ $hasta ? $F::corta($hasta) : '…' }}@endif
                </div>
                <div class="rep-scroll"><table class="rep-tabla">
                    <thead><tr><th style="width:20%">Agente</th><th style="width:13%">Tipo</th><th style="width:17%">Fecha</th><th style="width:30%">Detalle</th><th style="width:13%">Estado</th><th class="num" style="width:7%">Días</th></tr></thead>
                    <tbody>
                    @foreach ($resumen['agentes'] as $a)
                        @foreach ($a['lineas'] as $l)
                            <tr><td>{{ $a['label'] }}</td><td>{{ $l['tipoLabel'] }}</td><td>{{ $l['fecha'] }}</td><td>{{ $l['detalle'] }}</td><td>{{ $l['estadoLabel'] }}</td><td class="num">{{ $l['dias'] ?? '—' }}</td></tr>
                        @endforeach
                        <tr class="sub"><td colspan="5"><b>Total {{ $a['label'] }}</b> · {{ $a['total'] }} línea(s): {{ collect($a['porTipo'])->map(fn ($n, $t) => "{$t} {$n}")->implode(', ') }}</td><td class="num"><b>{{ $a['dias'] }}</b></td></tr>
                    @endforeach
                    <tr class="tot"><td colspan="5"><b>Total general</b></td><td class="num"><b>{{ $resumen['dias'] }}</b></td></tr>
                    </tbody>
                </table></div>
            </div>
        </div></div>
    @endif

    <form method="GET" class="card mb-4 no-print" id="form-sel">
        <input type="hidden" name="generar" value="1">
        @foreach ($filtros as $k => $v)
            @foreach ((array) $v as $x)<input type="hidden" name="{{ $k }}{{ is_array($v) ? '[]' : '' }}" value="{{ $x }}">@endforeach
        @endforeach
        <div class="card-body">
            <div class="d-flex justify-content-between mb-3" style="flex-wrap:wrap;gap:.5rem;align-items:center">
                <h2 style="margin:0;font-size:1.15rem">Solicitudes ({{ count($lineas) }})</h2>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="document.querySelectorAll('.rep-check').forEach(c => c.checked = true)">Seleccionar todos</button>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="document.querySelectorAll('.rep-check').forEach(c => c.checked = false)">Ninguno</button>
                    <button class="btn btn-sm btn-primary" @disabled(! count($lineas))>Generar reporte</button>
                </div>
            </div>
            <table class="table table-stack-mobile">
                <thead><tr><th style="width:2.5rem"></th><th>Tipo</th><th>Fecha</th><th>Agente(s)</th><th>Detalle</th><th>Estado</th><th>Días</th></tr></thead>
                <tbody>
                @forelse ($lineas as $l)
                    <tr>
                        <td data-label=""><input type="checkbox" class="rep-check" name="sel[]" value="{{ $l['id'] }}" @checked($sel === null || in_array($l['id'], $sel, true)) aria-label="Incluir"></td>
                        <td data-label="Tipo"><strong>{{ $l['tipoLabel'] }}</strong></td>
                        <td data-label="Fecha">{{ $l['fecha'] }}</td>
                        <td data-label="Agente(s)">{{ collect($l['agentes'])->map(fn ($p) => 'Nº '.($nums[$p] ?? $p))->implode(', ') }}</td>
                        <td data-label="Detalle">{{ $l['detalle'] }}</td>
                        <td data-label="Estado">{{ $l['estadoLabel'] }}</td>
                        <td data-label="Días">{{ $l['dias'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted" style="text-align:center;padding:1.5rem">No hay solicitudes con estos filtros.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
</div>
@endsection
