@extends('layouts.app')

@section('title', 'Mensajes generales · Policía Local de Sa Pobla')

@section('content')
@php $F = \App\Support\Fechas::class; @endphp
<div class="container">
    <x-cabecera titulo="Mensajes generales" ayuda="Un aviso para toda la plantilla: cada agente lo ve al entrar en la app hasta que lo marca como leído." :volver="route('dashboard')" />

    <div class="card mb-4">
        <form method="POST" action="{{ route('mensajes-generales.store') }}" class="card-body">
            @csrf
            <h2 class="h5" style="margin-top:0">Nuevo mensaje</h2>
            <div class="form-group">
                <label class="form-label" for="mg-titulo">Título</label>
                <input class="form-control" id="mg-titulo" name="titulo" required maxlength="150" value="{{ old('titulo') }}" placeholder="Cambio en el horario del vestuario">
            </div>
            <div class="form-group">
                <label class="form-label" for="mg-texto">Mensaje</label>
                <textarea class="form-control" id="mg-texto" name="texto" required maxlength="5000" rows="5">{{ old('texto') }}</textarea>
            </div>
            <button class="btn btn-primary" type="submit">Publicar mensaje</button>
        </form>
    </div>

    <div class="card"><div class="card-body">
        <h2 class="h5" style="margin-top:0">Mensajes publicados</h2>
        @forelse ($lista as $m)
            <div class="mb-4" id="mg-{{ $m->id }}" style="border-top:1px solid var(--border-color, #e5e7eb);padding-top:.75rem">
                <div class="d-flex justify-content-between gap-2" style="flex-wrap:wrap;align-items:flex-start">
                    <div>
                        <strong>{{ $m->titulo }}</strong>
                        @if ($m->activo)<span class="badge badge-success">Publicado</span>@else<span class="badge badge-secondary">Retirado</span>@endif
                        <br><small class="text-muted">{{ (new DateTimeImmutable($m->created_at))->setTimezone($F::tz())->format('d/m/Y H:i') }} · Leído por {{ $leidos[$m->id] ?? 0 }} de {{ $plantilla }} agentes</small>
                    </div>
                    <div class="d-flex gap-2">
                        <form method="POST" action="{{ route('mensajes-generales.activar', $m->id) }}">@csrf<button class="btn btn-sm btn-secondary" type="submit">{{ $m->activo ? 'Retirar' : 'Volver a publicar' }}</button></form>
                        <form method="POST" action="{{ route('mensajes-generales.destroy', $m->id) }}" onsubmit="return confirm('¿Borrar este mensaje? No se puede deshacer.')">@csrf<button class="btn btn-sm btn-danger" type="submit">Borrar</button></form>
                    </div>
                </div>
                <p style="white-space:pre-line;margin:.5rem 0 0">{{ $m->texto }}</p>
            </div>
        @empty
            <p class="text-muted m-0">Aún no hay mensajes.</p>
        @endforelse
    </div></div>
</div>
@endsection
