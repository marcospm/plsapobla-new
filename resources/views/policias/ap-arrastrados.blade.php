@extends('layouts.app')

@section('title', 'AP pendientes de '.$apArr['anio'].' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <h1>AP pendientes de {{ $apArr['anio'] }} · Nº {{ $p->numero_interno ?: $p->username }}</h1>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('policias.guardarApArrastrados', $p->id) }}">
            @csrf
            @include('policias._ap-arrastrados')
            <button type="submit" class="btn btn-primary">Guardar</button>
            <a href="{{ route('policias.index') }}" class="btn btn-secondary">Cancelar</a>
        </form>
    </div></div>
</div>
@endsection
