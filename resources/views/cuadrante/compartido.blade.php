@extends('layouts.app')

@section('title', 'Cuadrante de '.$agente.' · Policía Local de Sa Pobla')

{{-- Link compartido de «Mi cuadrante»: el mismo calendario, solo para consultar (sin notas ni compañeros). --}}
@section('content')
<div class="container">
<div class="cuadrante-mensual-page is-mine-only is-mine-calendar">
    <div class="cuadrante-mensual-header d-flex justify-content-between mb-4">
        <div class="cuadrante-mensual-header-text">
            <h1>Cuadrante de {{ $agente }}</h1>
            <p class="text-muted">Policía Local de Sa Pobla · Compartido por el agente, solo para consultar.</p>
        </div>
        <div class="cuadrante-mensual-actions d-flex gap-2 no-print">
            <button type="button" class="btn btn-secondary" id="cuad-pdf" data-orientacion="portrait" data-archivo="Cuadrante {{ $agente }} {{ $vista['mes'] }}.pdf">Descargar PDF</button>
        </div>
    </div>

    @include('partials.selector-mes', [
        'accionMes' => route('compartido', $token),
        'urlMes' => fn (string $mes) => route('compartido', ['token' => $token, 'mes' => $mes]),
    ])

    @include('cuadrante._calendario', ['interactivo' => false])

    @if (!$fila)
        <p class="text-muted text-center">No hay días asignados en este mes.</p>
    @endif

    @include('partials.leyenda')
</div>
</div>
@endsection

@include('cuadrante._pdf')
