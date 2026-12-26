@extends('layouts.app')

@section('title', 'Normativa · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Normativa</h1>
            <p class="text-muted">Busca en nuestras ordenanzas para saber al momento si algo está recogido y en qué artículo.</p>
        </div>
        <div class="d-flex gap-2"><a href="{{ route('dashboard') }}" class="btn btn-volver" data-volver>← Volver</a></div>
    </div>

    <div class="normativa-lista">
        @foreach ($normas as $n)
            <a class="card normativa-tarjeta" href="{{ route('normativa.show', $n['clave']) }}">
                <div class="card-body">
                    <h2 class="normativa-tarjeta-titulo">{{ $n['corto'] }}</h2>
                    <p class="text-muted" style="margin:0.25rem 0 0.5rem" lang="ca">{{ $n['titulo'] }}</p>
                    <p class="texto-peq" style="margin:0">{{ $n['boletin'] }} · {{ $n['articulos'] }} apartados
                        @if ($n['complemento']) · con la normativa estatal y autonómica @endif
                        @if ($n['contradicciones']) · <span class="normativa-aviso">⚠ {{ $n['contradicciones'] }} {{ $n['avisoTexto'] }}</span>@endif</p>
                </div>
            </a>
        @endforeach
    </div>
</div>
@endsection
