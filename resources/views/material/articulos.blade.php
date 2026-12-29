@extends('layouts.app')

@section('title', 'Artículos de '.$tipo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    @include('material._nav', ['activa' => 'articulos'])
    <h1>Artículos de {{ $tipo }}</h1>
    <p class="text-muted">Lo que cada agente puede marcar en «Nueva petición». Solo lo ven el responsable de {{ $tipo }}, los responsables del cuadrante y los administradores.</p>
    <form method="POST" action="{{ route('material.articulos.guardar', $tipo) }}" class="card"><div class="card-body">
        @csrf
        @include('material._articulos')
        <p class="form-help">Si ningún artículo pide descripción, en el formulario sale también «Otro», para escribir lo que se necesita.</p>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Guardar la lista</button></div>
    </div></form>
</div>
@endsection

@push('scripts')
@include('material._articulos-js')
@endpush
