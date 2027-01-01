@extends('layouts.app')

@section('title', 'Copias de la base de datos · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera titulo="Copias de la base de datos" ayuda="Cada madrugada se guarda una copia en tu Google Drive, con el cuadrante en PDF." :volver="route('dashboard')">
        <x-slot:mas>Cada madrugada se guarda una copia (.sql.gz) en la carpeta «{{ \App\Services\GoogleDriveService::CARPETA }}» de tu Google Drive y, al lado, un PDF con el cuadrante de la plantilla, una hoja por mes. Los archivos de cada día van juntos en su carpeta, dentro de la del mes y la del año. Se conservan las de los últimos {{ \App\Services\CopiaBaseService::DIAS }} días y la primera de cada mes durante un año.</x-slot:mas>
        @unless ($faltan)
            <form method="POST" action="{{ route('copias-base.hacer') }}">@csrf<button type="submit" class="btn btn-primary">Hacer copia ahora</button></form>
        @endunless
    </x-cabecera>

    @if ($faltan)
        <div class="alert alert-info" role="status">Las copias no están en marcha. Falta configurar en el servidor: <strong>{{ implode(', ', $faltan) }}</strong>.</div>
    @endif

    <div class="card"><div class="card-body">
        <table class="table">
            <thead><tr><th>Fecha</th><th>Resultado</th><th>Tamaño</th></tr></thead>
            <tbody>
            @forelse ($copias as $c)
                <tr>
                    <td>{{ $c->cuando }}</td>
                    <td>@if ($c->ok)<strong>Correcta</strong> · {{ $c->tablas }} tablas, {{ number_format($c->filas, 0, ',', '.') }} filas @if ($c->detalle)<br>El cuadrante en PDF no se ha podido guardar: {{ $c->detalle }} @endif @else<strong>Falló</strong> · {{ $c->detalle }}@endif</td>
                    <td>{{ $c->ok ? number_format($c->bytes / 1048576, 2, ',', '.').' MB' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="3">Aún no se ha hecho ninguna copia.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div>
@endsection
