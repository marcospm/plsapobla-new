@extends('layouts.app')

@section('title', 'Diagnóstico de la base de datos · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera titulo="Diagnóstico de la base de datos" ayuda="Mide cuánto tarda la base de datos. No cambia nada." :volver="route('dashboard')">
        <x-slot:mas>Mide cuánto tarda la aplicación en conectar con la base de datos y en consultarla. No cambia nada. Ábrela varias veces seguidas y copia los resultados de cada una.</x-slot:mas>
        <a href="{{ route('diagnostico-base') }}" class="btn btn-primary">Medir otra vez</a>
    </x-cabecera>

    <div class="card mb-3"><div class="card-body">
        <table class="table">
            <thead><tr><th>Qué se mide</th><th>Medida</th><th>Resultado</th></tr></thead>
            <tbody>
            @foreach ($filas as $fila)
                <tr><td>{{ $fila['grupo'] }}</td><td>{{ $fila['medida'] }}</td><td><strong>{{ $fila['valor'] }}</strong></td></tr>
            @endforeach
            </tbody>
        </table>
    </div></div>

    <div class="card"><div class="card-body">
        <label class="form-label" for="diagnostico-texto">Resultados para copiar</label>
        <textarea class="form-control" id="diagnostico-texto" rows="8" readonly onclick="this.select()">@foreach ($filas as $fila){{ $fila['grupo'].' · '.$fila['medida'].': '.$fila['valor']."\n" }}@endforeach</textarea>
    </div></div>
</div>
@endsection
