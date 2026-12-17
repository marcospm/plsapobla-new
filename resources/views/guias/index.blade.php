@extends('layouts.app')

@section('title', 'Guías de uso · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions" style="flex-wrap:wrap;gap:0.75rem">
        <h1>Guías de uso</h1>
        <a href="{{ route('dashboard') }}" class="btn btn-volver">← Volver</a>
    </div>
    <p class="text-muted">Guías paso a paso con capturas de la app (en catalán). Si tienes cualquier problema o duda, contacta con David Uribe o Marcos Pacheco.</p>
    @foreach ($guias as $clave => $g)
        <div class="card mb-3" id="guia-{{ $clave }}"><div class="card-body">
            <h3 class="tarjeta-titulo">{{ $g['titulo'] }}</h3>
            <p>{{ $g['descripcion'] }}</p>
            <a href="{{ route('guias.show', $clave) }}" class="btn btn-primary">Abrir guía</a>
        </div></div>
    @endforeach
</div>
@endsection
