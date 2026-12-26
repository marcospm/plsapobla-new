@extends('layouts.app')

@section('title', 'Días por año · '.$cfg['corto'].' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>{{ $cfg['corto'] }}: tus días por año</h1>
            <p class="text-muted">Los gastados son los aprobados y los que tienes pendientes de aprobar.</p>
        </div>
        <a href="{{ route($cfg['ruta'].'.index') }}" class="btn btn-volver" data-volver>← Volver</a>
    </div>

    <div class="card"><div class="card-body">
        <table class="table table-stack-mobile">
            <thead><tr><th>Año</th><th>Total</th><th>Gastados</th><th>Te quedan</th></tr></thead>
            <tbody>
            @forelse ($dias as $y => $d)
                <tr>
                    <td data-label="Año"><strong>{{ $y }}</strong></td>
                    <td data-label="Total">{{ $d['total'] }}</td>
                    <td data-label="Gastados">{{ $d['usados'] }}</td>
                    <td data-label="Te quedan"><strong>{{ $d['restantes'] }}</strong>@if ($d['hasta']) (hasta el {{ \App\Support\Fechas::corta($d['hasta']) }})@endif</td>
                </tr>
            @empty
                <tr><td colspan="4">Todavía no hay ningún año con cupo en la app.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>
</div>
@endsection
