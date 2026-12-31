@extends('layouts.app')

@section('title', 'Notificaciones enviadas · Policía Local de Sa Pobla')

@section('content')
@php
    $F = \App\Support\Fechas::class;
    $hora = fn ($f) => (new DateTimeImmutable((string) $f))->setTimezone($F::tz())->format('d/m/Y H:i');
@endphp
<div class="container">
    <x-cabecera titulo="Notificaciones enviadas" ayuda="Los avisos que la app ha mandado a los agentes." :volver="route('dashboard')">
        <x-slot:mas>Los avisos de la campana que la app ha mandado a los agentes en los últimos {{ \App\Http\Controllers\NotificacionEnviadaController::DIAS }} días. Los que un agente borra de su lista siguen aquí, con la marca «Borrada por el agente». Si borras tú uno, desaparece del todo y ya no le sale al agente (ni en la campana ni en Notificaciones).</x-slot:mas>
    </x-cabecera>

    <form method="GET" action="{{ route('notificaciones-enviadas.index') }}" class="card mb-4"><div class="card-body d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
        <div class="form-group" style="margin:0;min-width:220px">
            <label class="form-label" for="ne-agente">Agente</label>
            <select class="form-control" id="ne-agente" name="agente">
                <option value="">Todos</option>
                @foreach ($agentes as $p)
                    <option value="{{ $p->id }}" @selected($agente === (int) $p->id)>{{ $etiquetas[$p->id] }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group" style="margin:0">
            <label class="form-label" for="ne-ver">Mostrar</label>
            <select class="form-control" id="ne-ver" name="ver">
                <option value="">Todas</option>
                <option value="sin-leer" @selected($soloSinLeer)>Solo sin leer</option>
            </select>
        </div>
        <button class="btn btn-secondary" type="submit">Filtrar</button>
    </div></form>

    @if ($recortado)
        <p class="alert alert-info">Se enseñan las {{ \App\Http\Controllers\NotificacionEnviadaController::MAXIMO }} más recientes. Filtra por agente para ver más.</p>
    @endif

    <div class="card"><div class="card-body">
        @forelse ($grupos as $g)
            @php $sinLeer = $g['avisos']->where('read', false); @endphp
            <div class="mb-4 ne-grupo" style="border-top:1px solid var(--border-color, #e5e7eb);padding-top:.75rem">
                <div class="d-flex justify-content-between gap-2" style="flex-wrap:wrap;align-items:flex-start">
                    <div style="flex:1;min-width:220px">
                        <p style="white-space:pre-line;margin:0">{{ $g['mensaje'] }}</p>
                        <small class="text-muted">{{ $hora($g['enviado']) }} · a {{ $g['avisos']->count() }} {{ $g['avisos']->count() === 1 ? 'agente' : 'agentes' }} · leída por {{ $g['avisos']->count() - $sinLeer->count() }}@if ($g['hash']) · <a href="{{ url($g['hash']) }}">abrir</a>@endif</small>
                    </div>
                    @if ($g['avisos']->count() > 1)
                        <form method="POST" action="{{ route('notificaciones-enviadas.destroy') }}"
                              data-confirmar="¿Borrar esta notificación a los {{ $g['avisos']->count() }} agentes? Ya no les saldrá. No se puede deshacer." data-confirmar-boton="Borrar a todos">
                            @csrf
                            @foreach ($g['avisos'] as $n)<input type="hidden" name="ids[]" value="{{ $n->id }}">@endforeach
                            <button class="btn btn-sm btn-danger" type="submit">Borrar a todos</button>
                        </form>
                    @endif
                </div>
                <ul class="m-0 mt-2" style="padding-left:1.2rem">
                    @foreach ($g['avisos'] as $n)
                        <li style="margin-bottom:.25rem">
                            {{ $etiquetas[$n->user_id] ?? 'Agente '.$n->user_id }}
                            @if ($n->read)<span class="badge badge-secondary">Leída{{ $n->read_at ? ' '.$hora($n->read_at) : '' }}</span>@else<span class="badge badge-warning">Sin leer</span>@endif
                            @if ($n->borrada_en)<span class="badge badge-secondary">Borrada por el agente {{ $hora($n->borrada_en) }}</span>@endif
                            <form method="POST" action="{{ route('notificaciones-enviadas.destroy') }}" style="display:inline"
                                  data-confirmar="¿Borrar esta notificación a {{ $etiquetas[$n->user_id] ?? 'este agente' }}? Ya no le saldrá. No se puede deshacer." data-confirmar-boton="Borrar">
                                @csrf<input type="hidden" name="ids[]" value="{{ $n->id }}">
                                <button class="btn btn-sm btn-secondary ne-borrar" type="submit" style="padding:.1rem .5rem;font-size:.8rem">Borrar</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <p class="text-muted m-0">No hay notificaciones enviadas{{ $soloSinLeer ? ' sin leer' : '' }}{{ $agente ? ' a este agente' : '' }} en los últimos {{ \App\Http\Controllers\NotificacionEnviadaController::DIAS }} días.</p>
        @endforelse
    </div></div>
</div>
@endsection
