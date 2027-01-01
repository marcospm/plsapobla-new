@extends('layouts.app')

@php $D = \App\Services\DiasCompensacionService::class; $F = \App\Support\Fechas::class; $mio = (int) $agente->id === (int) auth()->id(); @endphp

@section('title', 'Historial de días de compensación · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera :titulo="$mio ? 'Mis días de compensación' : 'Días de compensación · Nº '.$agente->etiqueta()" :volver="$gestor ? route('compensacion.dias') : route('compensacion.index')">
        <x-slot:extra><p class="text-muted mb-0">{{ $mio ? 'Te quedan' : 'Le quedan' }} <strong>{{ $D::texto($saldo['restantes'], $saldo['minutos']) }}</strong>. No caducan. Con {{ $horasPorDia }} horas se junta un día.</p></x-slot:extra>
    </x-cabecera>

    <div class="card mb-4" id="por-concepto"><div class="card-body">
        <h2 class="tarjeta-titulo">Acumulado por concepto</h2>
        <table class="table table-stack-mobile">
            <thead><tr><th>Concepto</th><th>{{ $mio ? 'Se te ha dado' : 'Se le ha dado' }}</th></tr></thead>
            <tbody>
            @forelse ($conceptos['tipos'] as $concepto => $minutos)
                <tr><td data-label="Concepto">{{ $concepto }}</td><td data-label="{{ $mio ? 'Se te ha dado' : 'Se le ha dado' }}"><strong>{{ $reporte->texto($minutos) }}</strong></td></tr>
            @empty
                <tr><td colspan="2">Todavía nada.</td></tr>
            @endforelse
            </tbody>
        </table>
        <p class="mb-0">En total, <strong>{{ $reporte->texto($conceptos['total']) }}</strong>. Días pedidos o disfrutados: <strong>{{ $saldo['usados'] }}</strong>. {{ $mio ? 'Te quedan' : 'Le quedan' }} <strong>{{ $D::texto($saldo['restantes'], $saldo['minutos']) }}</strong>.</p>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h2 class="tarjeta-titulo">Días concedidos</h2>
        <table class="table table-stack-mobile">
            <thead><tr><th>Fecha</th><th>Cuánto</th><th>Por</th><th>Motivo</th><th>Lo puso</th><th></th></tr></thead>
            <tbody>
            @forelse ($movimientos as $m)
                <tr @if ($m->anulado_en) style="opacity:.6" @endif>
                    <td data-label="Fecha">{{ $F::deBd($m->creado_en)->format('d/m/Y') }}</td>
                    <td data-label="Cuánto"><strong @if ($m->anulado_en) style="text-decoration:line-through" @endif>{{ $D::conSigno((int) $m->dias, (int) $m->minutos) }}</strong></td>
                    <td data-label="Por">{{ $tipos[$m->origen] ?? $m->origen }}@if ($m->hoja_id && \App\Services\HojaHorasExtraService::activa()) · <a href="{{ route('hojas.show', $m->hoja_id) }}">ver la hoja</a>@endif</td>
                    <td data-label="Motivo">{{ $m->motivo ?: '—' }}</td>
                    <td data-label="Lo puso">{{ $m->autor_num ?: ($m->autor_nombre ?: '—') }}</td>
                    <td data-label="">
                        @if ($m->anulado_en)Anulado
                        @elseif ($gestor)
                            <form method="POST" action="{{ route('compensacion.dias.anular', $m->id) }}" data-confirmar="¿Anular este apunte de {{ $D::conSigno((int) $m->dias, (int) $m->minutos) }}? Se avisará al agente.{{ $m->hoja_id ? ' La hoja vuelve a quedar pendiente de decidir.' : '' }}" data-confirmar-boton="Anular">@csrf<button class="btn btn-sm btn-danger" type="submit">Anular</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">Todavía no hay días concedidos.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>

    <div class="card"><div class="card-body">
        <h2 class="tarjeta-titulo">Días pedidos o disfrutados</h2>
        <table class="table table-stack-mobile">
            <thead><tr><th>Día</th><th>Turno</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($disfrutados as $s)
                <tr><td data-label="Día">{{ $F::conDia($s->fecha) }}</td><td data-label="Turno">{{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}</td>
                    <td data-label="Estado"><x-estado :valor="$s->estado" /></td><td data-label=""><a class="btn btn-sm btn-secondary" href="{{ route('compensacion.show', $s->id) }}">Ver</a></td></tr>
            @empty
                <tr><td colspan="4">Ninguno.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div>
@endsection
