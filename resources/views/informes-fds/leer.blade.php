@extends('layouts.app')

@section('title', $i->nombre.' · Informe de fin de semana')

@section('content')
<div class="container" style="max-width:900px">
    <div class="d-flex justify-content-between mb-3 page-actions" style="flex-wrap:wrap;gap:.75rem">
        <h1>{{ $i->nombre }}</h1>
        <a href="{{ route('informes-fds.index') }}" class="btn btn-volver" data-volver>← Volver</a>
    </div>
    <div class="d-flex gap-2" style="flex-wrap:wrap">
        <button type="button" class="btn btn-primary" id="fds-pdf">Descargar PDF</button>
        <a class="btn btn-secondary" href="{{ route('informes-fds.word', $i->id) }}">Word</a>
        <button type="button" class="btn btn-secondary" id="fds-copiar">Copiar texto</button>
    </div>
    <p id="fds-status" class="fds-status" aria-live="polite"></p>
    <div class="mt-4">@include('informes-fds._hoja')</div>
</div>
@endsection

@push('scripts')
@include('informes-fds._descargas-js')
<script>
window.descargasInforme(function () { return @json($doc['archivo'].'.pdf'); }, function () { return false; });
</script>
@endpush