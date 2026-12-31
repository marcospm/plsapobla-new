@extends('layouts.app')

@section('title', 'Cómputo actual horas extra · Policía Local de Sa Pobla')

@php $P = \App\Support\Prioridad::class; $h = fn ($v) => $P::formatoHoras((float) $v); @endphp

@section('content')
<div class="container">
<div class="prioridad-extra-page">
    <x-cabecera titulo="Cómputo actual horas extra" ayuda="El orden para dar los turnos extra: primero quien tiene menos horas este año." :volver="route('dashboard')">
        <a href="{{ route('turnos-extra.index') }}" class="btn btn-secondary">Turnos extra</a>
        <a href="{{ route('prioridad.index', array_filter(['anio' => $anio, 'cat' => $cat !== 'all' ? $cat : null, 'q' => $texto]) + ['formato' => 'csv']) }}" class="btn btn-secondary">Descargar CSV</a>
        <x-slot:mas>
            Es el orden de la plantilla del Art. 12.
            <strong>Cómo se ordena ({{ $anio }}):</strong> primero quien tiene <strong>menos horas de cobertura en ese año natural</strong> (turnos extra, otro municipio, prolongaciones que cuentan como extra y servicios especiales).
            Si empatan, gana quien tiene <strong>más antigüedad</strong>: la fecha de antigüedad más antigua si los dos la tienen; si a alguno de los dos le falta o coincide, el <strong>número de agente más bajo</strong>. Si aún empatan, quien <strong>no está en prácticas</strong>.
            El contador <strong>se reinicia a 0 cada 1 de enero</strong> (no se arrastran horas de {{ $anio === $actual ? $anio - 1 : 'años anteriores' }}).
            El <strong>administrador</strong> y la categoría <strong>subinspector</strong> no cuentan en este ranking.
        </x-slot:mas>
    </x-cabecera>

    <div class="balance-own-panel" aria-label="Tu posición">
        <div class="balance-own-head">
            <div><h3 class="balance-own-title">Tu posición</h3><p class="balance-own-periodo text-muted">Año {{ $anio }}</p></div>
            @unless ($fueraRueda)
                <div class="prio-own-pos">@if ($pos)<span class="prio-own-pos-num">#{{ $pos }}</span> <span class="text-muted">de {{ $total }}</span>@else<span class="text-muted">Sin posición</span>@endif</div>
            @endunless
        </div>
        @if ($fueraRueda)
            <p class="text-muted" style="margin:0">Como {{ $fueraRueda }} no entras en la rueda de prioridad de horas extra.</p>
        @else
            <div class="balance-stat-grid">
                <div class="balance-stat-card"><span class="balance-stat-value">{{ $h($mias['extra']) }}</span><span class="balance-stat-label">Extras</span></div>
                <div class="balance-stat-card"><span class="balance-stat-value">{{ $h($mias['mun']) }}</span><span class="balance-stat-label">Otro municipio</span></div>
                <div class="balance-stat-card"><span class="balance-stat-value">{{ $h($mias['prol']) }}</span><span class="balance-stat-label">Prolongación que cuenta como extra</span></div>
                <div class="balance-stat-card"><span class="balance-stat-value">{{ $h($mias['esp']) }}</span><span class="balance-stat-label">Servicios especiales</span></div>
                <div class="balance-stat-card balance-stat-card-accent"><span class="balance-stat-value">{{ $h($mias['total']) }} h</span><span class="balance-stat-label">Total cobertura</span></div>
            </div>
        @endif
    </div>

    <form method="GET" id="prio-form" data-autofiltro>
        @if ($cat !== 'all')<input type="hidden" name="cat" value="{{ $cat }}">@endif
        <div class="balance-toolbar no-print">
            <div class="balance-toolbar-field"><label class="form-label" for="prio-anio">Año natural</label>
                <select class="form-control" id="prio-anio" name="anio" title="La prioridad se reinicia a 0 cada año" onchange="this.form.submit()">
                    @for ($y = $actual + 1; $y >= $actual - 2; $y--)<option value="{{ $y }}" @selected($y === $anio)>{{ $y }}{{ $y > $actual ? ' (empieza a 0)' : '' }}</option>@endfor
                </select></div>
            <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="prio-q">Buscar</label>
                <input class="form-control" type="search" id="prio-q" name="q" placeholder="Nº o nombre…" value="{{ $texto }}" autocomplete="off"></div>
        </div>
        <div class="balance-cat-filters" data-autofiltro-zona="categorias" role="group" aria-label="Filtrar por categoría">
            @foreach (['all' => 'Todos', 'Policía' => 'Policías', 'Oficial' => 'Oficiales'] as $k => $l)
                <button type="submit" name="cat" value="{{ $k }}" class="balance-cat-btn prio-cat-btn {{ $cat === $k ? 'is-active' : '' }}">{{ $l }} <span class="balance-cat-count">{{ $conteo[$k] ?? 0 }}</span></button>
            @endforeach
        </div>
    </form>

    <div class="balance-list-meta" data-autofiltro-zona="total">
        <span>{{ $filas->count() }} agente{{ $filas->count() === 1 ? '' : 's' }}</span> <span class="text-muted">·</span>
        <span class="text-muted">Año {{ $anio }} · Menos horas · luego más antigüedad (fecha; si a alguno le falta, número de agente) · luego quien no está en prácticas</span>
        @if ($todosCero)<span class="text-muted">·</span><span class="badge badge-info">Todos a 0 h en {{ $anio }}</span>@endif
    </div>

    <div class="table-responsive balance-table-wrap" data-autofiltro-zona="lista">
        <table class="table table-balance table-stack-mobile" id="prio-table">
            <thead><tr><th>#</th><th>Agente</th><th>Categoría</th><th>Extra</th><th>Otro mun.</th><th style="white-space:normal;min-width:9rem">Prolongación que cuenta como extra</th><th>Específ.</th><th>Total</th><th>Antigüedad</th></tr></thead>
            <tbody>
            @forelse ($filas as $f)
                @php $p = $f['p']; $s = $f['s']; $mia = (int) $p->id === (int) auth()->id(); @endphp
                <tr class="{{ $mia ? 'balance-row-mia' : '' }} {{ $f['prioridad'] === 1 ? 'extra-prioridad-primero' : '' }}">
                    <td data-label="#"><strong>{{ $f['prioridad'] }}</strong></td>
                    <td data-label="Agente"><a class="extra-agente-link" href="{{ route('prioridad.show', [$p->id, 'anio' => $anio]) }}" title="Ver detalle de coberturas">{{ $p->numero_interno ?: ($p->username ?: '—') }}</a>
                        @if ($p->nombre)<span class="balance-agente-nombre">{{ $p->nombre }}</span>@endif
                        @if ($mia) <span class="badge badge-info">Tú</span>@endif @if ($p->en_practicas) <span class="badge badge-warning">Prácticas</span>@endif</td>
                    <td data-label="Categoría"><span class="balance-cat-tag">{{ $p->categoria ?: '—' }}</span></td>
                    <td data-label="Extra">{{ $h($s['extra']) }} h</td>
                    <td data-label="Otro mun.">{{ $h($s['mun']) }} h</td>
                    <td data-label="Prolongación que cuenta como extra">{{ $h($s['prol']) }} h</td>
                    <td data-label="Específ.">{{ $h($s['esp']) }} h</td>
                    <td data-label="Total"><strong>{{ $h($s['total']) }} h</strong></td>
                    <td data-label="Antigüedad">{{ preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $p->fecha_antiguedad) ? \App\Support\Fechas::corta($p->fecha_antiguedad) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-muted" style="text-align:center;padding:1.25rem">Nadie coincide con los filtros.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="form-help" style="margin-top:1rem">Pulsa el <strong>número de agente</strong> para ver el detalle de sus coberturas del año.</p>
</div>
</div>
@endsection
