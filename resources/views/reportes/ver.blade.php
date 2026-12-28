@extends('layouts.app')

@section('title', 'Reporte · '.$titulo)

@section('content')
@php $P = \App\Support\Prioridad::class; $tutor = $tipo === 'policia-tutor'; $extra = $tipo === 'turnos-extra'; $prol = collect($partidas)->contains(fn ($it) => isset($it['cuentaExtra'])); $cols = ($tutor || $prol) ? 5 : 4; $siNo = fn ($it) => isset($it['cuentaExtra']) ? ($it['cuentaExtra'] ? 'Sí' : 'No') : '—'; @endphp
@include('reportes._print')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions no-print">
        <div>
            <h1>Reporte · {{ $titulo }}</h1>
            <p class="text-muted">{{ \App\Services\ReporteService::TIPOS[$tipo][1] }}</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('reportes.ver', [$tipo] + array_filter(['desde' => $desde, 'hasta' => $hasta]) + $filtroClases + ['formato' => 'csv']) }}" class="btn btn-secondary">Descargar CSV</a>
            <a href="{{ route('reportes.index') }}" class="btn btn-volver" data-volver>← Volver</a>
        </div>
    </div>

    <div class="card mb-4 no-print"><div class="card-body">
        <form method="GET" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            @if ($extra)
                <fieldset class="rep-incluir">
                    <legend class="form-label">Qué incluir</legend>
                    <div class="rep-chips">
                        @foreach (\App\Services\ReporteService::CLASES_EXTRA as $k => $label)
                            <label class="rep-chip"><input type="checkbox" name="tipos[]" value="{{ $k }}" @checked(in_array($k, $clases, true))><span>{{ $label }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
            @endif
            <div class="form-group" style="margin:0"><label for="r-desde">Desde</label><input id="r-desde" class="form-control" type="date" name="desde" value="{{ $desde }}"></div>
            <div class="form-group" style="margin:0"><label for="r-hasta">Hasta</label><input id="r-hasta" class="form-control" type="date" name="hasta" value="{{ $hasta }}"></div>
            <button class="btn btn-secondary">Filtrar</button>
            @if ($desde || $hasta || $filtroClases)<a href="{{ route('reportes.ver', $tipo) }}" class="btn btn-secondary">Quitar filtro</a>@endif
        </form>
        <div class="d-flex gap-2 mt-3" style="flex-wrap:wrap" role="group" aria-label="Fechas rápidas">
            @foreach ($periodos as $nombre => [$d, $h])
                <a href="{{ route('reportes.ver', [$tipo, 'desde' => $d, 'hasta' => $h] + $filtroClases) }}" @class(['btn btn-sm', 'btn-primary' => $desde === $d && $hasta === $h, 'btn-secondary' => $desde !== $d || $hasta !== $h]) @if ($desde === $d && $hasta === $h) aria-current="true" @endif>{{ $nombre }}</a>
            @endforeach
        </div>
    </div></div>

    @if ($resumen)
        <div class="card mb-4"><div class="card-body">
            <div class="d-flex justify-content-between mb-3 no-print" style="flex-wrap:wrap;gap:.5rem;align-items:center">
                <h2 style="margin:0;font-size:1.15rem">Resultado del reporte</h2>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    @if ($extra)<a class="btn btn-sm btn-secondary" href="{{ request()->fullUrlWithQuery(['modo' => $resumido ? 'detallado' : 'resumido']) }}">{{ $resumido ? 'Ver detallado' : 'Ver resumido' }}</a>@endif
                    <button type="button" class="btn btn-sm btn-primary" onclick="window.print()">Imprimir horizontal (A4) / PDF</button>
                </div>
            </div>
            <div style="font-family:Arial,Helvetica,sans-serif">
                <div @class(['no-print' => $resumido]) style="font-size:16px;font-weight:700;margin:0 0 4px;color:#1a3a5c">Reporte {{ mb_strtolower($titulo) }}</div>
                <div @class(['no-print' => $resumido]) style="font-size:12px;color:#444;margin:0 0 10px">{{ $resumen['partidas'] }} línea(s) · {{ $resumen['asignaciones'] }} asignación(es) · {{ count($resumen['agentes']) }} agente(s) · <b>{{ $P::formatoHoras($resumen['totalHoras']) }} h</b> en total @if ($extra) · {{ $P::formatoHoras($resumen['hechas']) }} h hechas · {{ $P::formatoHoras($resumen['totalHoras'] - $resumen['hechas']) }} h por hacer @endif @if ($prol) · <span id="rep-cuentan">{{ $P::formatoHoras(collect($resumen['agentes'])->flatMap(fn ($a) => $a['lineas'])->filter(fn ($l) => $l['cuentaExtra'] ?? false)->sum('horas')) }} h de prolongación cuentan para horas extra</span> @endif @if ($desde || $hasta) · {{ $desde ? \App\Support\Fechas::corta($desde) : '…' }} → {{ $hasta ? \App\Support\Fechas::corta($hasta) : '…' }}@endif</div>
                @if ($resumido)
                    @include('reportes._resumido')
                @else
                <div class="rep-scroll"><table class="rep-tabla">
                    <thead><tr><th style="width:26%">Agente</th><th style="width:22%">{{ $tutor ? 'Concepto' : 'Lugar' }}</th><th style="width:22%">Fecha</th><th style="width:18%">Horario</th>@if ($prol)<th style="width:10%">Cuenta para horas extra</th>@endif @if ($tutor)<th class="num" style="width:8%">Días</th>@endif<th class="num" style="width:12%">Horas</th></tr></thead>
                    <tbody>
                    @foreach ($resumen['agentes'] as $a)
                        @foreach ($a['lineas'] as $l)
                            <tr><td>{{ $a['label'] }}</td><td>{{ $l['lugar'] }}</td><td>{{ $l['fecha'] }}@if (! ($l['hecha'] ?? true)) · <b>por hacer</b>@endif</td><td>{{ $l['horario'] }}</td>@if ($prol)<td>{{ $siNo($l) }}</td>@endif @if ($tutor)<td class="num">{{ $l['dias'] }}</td>@endif<td class="num">{{ $P::formatoHoras($l['horas']) }}</td></tr>
                        @endforeach
                        <tr class="sub"><td colspan="{{ $cols }}"><b>Total {{ $a['label'] }}</b> · {{ $a['total'] }} {{ $tutor ? 'periodo(s)' : 'línea(s)' }}@if ($extra) · {{ $P::formatoHoras($a['hechas']) }} h hechas · {{ $P::formatoHoras($a['horas'] - $a['hechas']) }} h por hacer @endif</td>@if ($tutor)<td class="num"><b>{{ $a['dias'] }}</b></td>@endif<td class="num"><b>{{ $P::formatoHoras($a['horas']) }} h</b></td></tr>
                    @endforeach
                    <tr class="tot"><td colspan="{{ $cols + ($tutor ? 1 : 0) }}"><b>Total general</b></td><td class="num"><b>{{ $P::formatoHoras($resumen['totalHoras']) }} h</b></td></tr>
                    </tbody>
                </table></div>
                @endif
            </div>
        </div></div>
    @endif

    <form method="GET" class="card mb-4 no-print" id="form-sel">
        <input type="hidden" name="generar" value="1">
        @foreach ($filtroClases['tipos'] ?? [] as $clase)<input type="hidden" name="tipos[]" value="{{ $clase }}">@endforeach
        @if ($desde)<input type="hidden" name="desde" value="{{ $desde }}">@endif
        @if ($hasta)<input type="hidden" name="hasta" value="{{ $hasta }}">@endif
        <div class="card-body">
            <div class="d-flex justify-content-between mb-3" style="flex-wrap:wrap;gap:.5rem;align-items:center">
                <h2 style="margin:0;font-size:1.15rem">{{ $extra ? 'Turnos cubiertos y aprobados' : ($tutor ? 'Periodos' : 'Aprobadas') }} ({{ count($partidas) }})</h2>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <button type="button" class="btn btn-sm btn-secondary" onclick="document.querySelectorAll('.rep-check').forEach(c => c.checked = true)">Seleccionar todos</button>
                    <button type="button" class="btn btn-sm btn-secondary" onclick="document.querySelectorAll('.rep-check').forEach(c => c.checked = false)">Ninguno</button>
                    @if ($extra)
                        <button class="btn btn-sm btn-primary" name="modo" value="resumido" @disabled(! count($partidas))>Generar resumido</button>
                        <button class="btn btn-sm btn-secondary" name="modo" value="detallado" @disabled(! count($partidas))>Generar detallado</button>
                    @else
                        <button class="btn btn-sm btn-primary" @disabled(! count($partidas))>Generar reporte</button>
                    @endif
                </div>
            </div>
            <table class="table table-stack-mobile">
                <thead><tr><th style="width:2.5rem"></th><th>{{ $tutor ? 'Agente' : 'Lugar' }}</th><th>Fecha</th><th>Horario</th>@if (! $tutor)<th>Agente(s)</th>@endif<th>Horas</th>@if ($prol)<th>Cuenta para horas extra</th>@endif</tr></thead>
                <tbody>
                @forelse ($partidas as $it)
                    <tr>
                        <td data-label=""><input type="checkbox" class="rep-check" name="sel[]" value="{{ $it['id'] }}" @checked($sel === null || in_array($it['id'], $sel, true)) aria-label="Incluir"></td>
                        <td data-label="{{ $tutor ? 'Agente' : 'Lugar' }}">@if ($tutor)núm. {{ $nums[$it['agentes'][0]] ?? $it['agentes'][0] }} @else<strong>{{ $it['lugar'] }}</strong>@endif
                            @if ($it['detalle'])<div class="text-muted" style="font-size:.8rem">{{ $it['detalle'] }}</div>@endif</td>
                        <td data-label="Fecha">{{ $it['fecha'] }}@if (! ($it['hecha'] ?? true)) <span class="badge badge-secondary">Por hacer</span>@endif</td>
                        <td data-label="Horario">{{ $it['horario'] }}@if ($tutor) · {{ $it['dias'] }} día(s)@endif</td>
                        @if (! $tutor)<td data-label="Agente(s)">{{ collect($it['agentes'])->map(fn ($p) => $nums[$p] ?? $p)->implode(', ') }}@if (array_key_exists('plazas', $it))<div class="text-muted" style="font-size:.8rem">{{ count($it['agentes']) }}/{{ $it['plazas'] ?? '∞' }}</div>@endif</td>@endif
                        <td data-label="Horas">{{ $P::formatoHoras($it['horas']) }} h</td>
                        @if ($prol)<td data-label="Cuenta para horas extra">{{ $siNo($it) }}</td>@endif
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted" style="text-align:center;padding:1.5rem">No hay datos en este periodo.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
</div>
@endsection
