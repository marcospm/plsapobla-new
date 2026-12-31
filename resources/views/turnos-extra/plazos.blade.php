@extends('layouts.app')

@section('title', 'Historial de plazos · Policía Local de Sa Pobla')

@php
    $PE = \App\Services\PeriodosExtraService::class;
    $cuando = fn (?string $utc) => $utc ? (new DateTimeImmutable($utc))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y \a \l\a\s H:i') : null;
@endphp

@section('content')
<div class="container">
<div class="turnos-extra-page">
    <x-cabecera titulo="Historial de plazos" ayuda="Quién ha cerrado o cambiado cada plazo, y cómo tenía su lista cada agente cuando se cerró. Sirve para explicar un reparto." :volver="route('turnos-extra.index').'#card-plazo'" />

    @forelse ($plazos as $p)
        <details class="tg-caja" id="plazo-{{ $p['id'] }}">
            <summary><strong>{{ $p['diaPrevisto'] ? "Plazo del {$p['diaPrevisto']}" : ($p['abierto'] ? 'Se cierra el ' : 'Se cerró el ').$PE::texto($p['limite']) }}</strong>
                @if ($p['abierto'])<span class="badge badge-success">Abierto</span>@elseif ($p['cerradoEn'])<span class="badge badge-warning">Cerrado antes de tiempo</span>@else<span class="badge badge-secondary">Terminado</span>@endif</summary>
            @if ($p['cerradoEn'])<p>Lo cerró {{ $p['cerradoPor'] ?? 'un responsable' }} el {{ $cuando($p['cerradoEn']) }}.</p>@endif
            @if ($p['cambios']->isNotEmpty())
                <h2 class="turnos-extra-h2">Cambios</h2>
                <ul>
                    @foreach ($p['cambios'] as $c)
                        <li>{{ $cuando($c->creado_en) }} · {{ $c->actor_label }}: {{ $c->resumen }}. {{ $c->detalle }}</li>
                    @endforeach
                </ul>
            @endif
            @if ($p['copia'])
                <h2 class="turnos-extra-h2">Cómo quedaron las listas</h2>
                <p class="text-muted">Guardado el {{ $cuando($p['copiaEn']) }}. Turnos: {{ implode(', ', $p['copia']['turnos']) }}.</p>
                @forelse ($p['copia']['agentes'] as $a)
                    <p><strong>Nº {{ $a['num'] }}</strong> · {{ ! $a['contestado'] ? (count($a['lista']) > 1 ? 'No dijo cuántos quería: se cuentan todos' : 'Apuntado a un solo turno') : ($a['quiere'] === null ? 'Quería todos los que le tocaran' : 'Se conformaba con '.($a['quiere'] === 1 ? '1 turno' : "{$a['quiere']} turnos")) }}
                        <br>@foreach ($a['lista'] as $x){{ $x['orden'] === null ? 'Sin ordenar' : $x['orden'].'.º' }}: {{ $x['turno'] }}{{ $loop->last ? '' : ' · ' }}@endforeach</p>
                @empty
                    <p>No se había apuntado nadie.</p>
                @endforelse
            @elseif (! $p['abierto'])
                <p class="text-muted">Las listas se guardan la mañana siguiente a que acabe el plazo o al empezar a repartirlo.</p>
            @endif
        </details>
    @empty
        <div class="tg-caja">Todavía no hay ningún plazo.</div>
    @endforelse
</div>
</div>
@endsection
