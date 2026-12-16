@extends('layouts.app')

@section('title', 'Pendientes · Policía Local de Sa Pobla')

@php $etiqueta = ['aprobar' => 'Aprobar', 'aceptar' => 'Aceptar', 'rechazar' => 'Rechazar']; @endphp

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions" style="flex-wrap:wrap;gap:0.75rem">
        <div>
            <h1>Pendientes</h1>
            <p class="text-muted">Todo lo que espera tu respuesta. Puedes aprobar o rechazar aquí mismo, o abrir la solicitud para ver el detalle.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn btn-volver">← Volver</a>
    </div>

    @if ($total === 0)
        <div class="card"><div class="card-body"><p class="text-muted" style="margin:0">No tienes nada pendiente. 👍</p></div></div>
    @endif

    @foreach ($grupos as $tipo => $g)
        <div class="card mb-4"><div class="card-body">
            <h2 style="font-size:1.05rem;margin:0 0 0.5rem">{{ $g['titulo'] }} <span class="text-muted">({{ count($g['items']) }})</span></h2>
            @if (in_array($tipo, ['prolongacion', 'turnos-especificos'], true))
                <p class="form-help" style="margin-top:0">Aprobar aquí cuenta las horas para la prioridad de horas extra. Si no deben contar, ábrela y apruébala desde su pantalla.</p>
            @endif
            @foreach ($g['items'] as $p)
                <div class="pend-fila" style="padding:0.6rem 0;border-top:1px solid #e5e7eb">
                    <div class="d-flex justify-content-between" style="gap:0.5rem;flex-wrap:wrap;align-items:center">
                        <a href="{{ $p['url'] }}" style="color:inherit;text-decoration:none"><strong>{{ $p['titulo'] }}</strong> <span class="text-muted">{{ $p['detalle'] }}</span>
                            @if (!empty($p['diaEspecial']))<span class="badge-dia-especial" title="Marcado en Configuraciones → Festivos y eventos">★ {{ $p['diaEspecial'] }}</span>@endif
                        </a>
                        <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:center">
                            @foreach ($p['acciones'] ?? [] as $accion)
                                @if ($accion === 'rechazar')
                                    <details class="accion-motivo">
                                        <summary class="btn btn-sm btn-outline-danger">Rechazar</summary>
                                        <form method="POST" action="{{ route('pendientes.resolver', [$tipo, $p['id'], 'rechazar']) }}" class="d-flex gap-2" style="margin-top:0.5rem;flex-wrap:wrap">@csrf
                                            <input class="form-control" name="motivo" required maxlength="500" placeholder="Motivo del rechazo" aria-label="Motivo del rechazo">
                                            <button class="btn btn-sm btn-danger" type="submit">Confirmar rechazo</button>
                                        </form>
                                    </details>
                                @else
                                    <form method="POST" action="{{ route('pendientes.resolver', [$tipo, $p['id'], $accion]) }}">@csrf
                                        <button class="btn btn-sm btn-primary" type="submit" data-pregunta="¿{{ $etiqueta[$accion] }}: {{ $p['titulo'] }} ({{ $p['detalle'] }})?{{ !empty($p['diaEspecial']) ? "\n\nAviso: ese día es ".\Illuminate\Support\Str::lcfirst($p['diaEspecial']).'.' : '' }}" onclick="return confirm(this.dataset.pregunta)">{{ $etiqueta[$accion] }}</button>
                                    </form>
                                @endif
                            @endforeach
                            @empty($p['acciones'])
                                <a href="{{ $p['url'] }}" class="btn btn-sm btn-secondary">Abrir</a>
                            @endempty
                        </div>
                    </div>
                </div>
            @endforeach
        </div></div>
    @endforeach
</div>
@endsection
