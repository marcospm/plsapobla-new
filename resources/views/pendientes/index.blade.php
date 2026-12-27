@extends('layouts.app')

@section('title', 'Pendientes · Policía Local de Sa Pobla')

@php $etiqueta = ['aprobar' => 'Aprobar', 'aceptar' => 'Aceptar', 'rechazar' => 'Rechazar'];
    $boton = ['hojasPorEnviar' => 'Rellenar hoja', 'turnosPorOrdenar' => 'Ordenar mis turnos', 'cuantosTurnos' => 'Contestar', 'hojasHorasExtra' => 'Ver hojas', 'diasCompensacion' => 'Decidir días', 'copiaBase' => 'Ver copias']; @endphp

@section('content')
<div class="container">
    <x-cabecera titulo="Pendientes" ayuda="Todo lo que espera tu respuesta o te falta por hacer. Aprueba o rechaza aquí mismo, o toca «Ver detalle» para verlo entero." :volver="route('dashboard')" />

    @if ($total === 0)
        <x-aviso tipo="ok">No tienes nada pendiente.</x-aviso>
    @endif

    @foreach ($grupos as $tipo => $g)
        <div class="card mb-4"><div class="card-body">
            <h2 class="tarjeta-titulo">{{ $g['titulo'] }} <span class="text-muted">({{ count($g['items']) }})</span></h2>
            @if ($tipo === 'prolongacion')
                <p class="form-help mt-0">Si la apruebas aquí, no cuenta para las horas extra. Si debe contar, ábrela, marca «Cuenta para horas extra» y apruébala desde su pantalla.</p>
            @elseif ($tipo === 'turnos-especificos')
                <p class="form-help mt-0">Aprobar aquí cuenta las horas para la prioridad de horas extra. Si no deben contar, ábrela y apruébala desde su pantalla.</p>
            @endif
            @foreach ($g['items'] as $p)
                <div class="pend-fila" style="padding:0.6rem 0;border-top:1px solid #e5e7eb">
                    <div class="d-flex justify-content-between gap-2 flex-wrap items-center">
                        <a href="{{ $p['url'] }}" class="enlace-plano"><strong>{{ $p['titulo'] }}</strong> @if (empty($p['resumen']))<span class="text-muted">{{ $p['detalle'] }}</span>@endif
                            @if (! empty($p['lados']))@include('cambios._lados', ['lados' => $p['lados']])@endif
                            @if (!empty($p['diaEspecial']))<span class="badge-dia-especial" title="Marcado en Configuraciones → Festivos y eventos">★ {{ $p['diaEspecial'] }}</span>@endif
                        </a>
                        <div class="d-flex gap-2 flex-wrap items-center">
                            <a href="{{ $p['url'] }}" class="btn btn-sm btn-secondary" aria-label="{{ $boton[$tipo] ?? 'Ver detalle' }}: {{ $p['titulo'] }} {{ $p['detalle'] }}">{{ $boton[$tipo] ?? 'Ver detalle' }}</a>
                            @foreach ($p['acciones'] ?? [] as $accion)
                                @if ($accion === 'rechazar')
                                    <details class="accion-motivo">
                                        <summary class="btn btn-sm btn-outline-danger">Rechazar</summary>
                                        <form method="POST" action="{{ route('pendientes.resolver', [$tipo, $p['id'], 'rechazar']) }}" class="d-flex gap-2 flex-wrap mt-2">@csrf
                                            @include('partials.motivos-rechazo')
                                            <input class="form-control" name="motivo" required maxlength="500" placeholder="Motivo del rechazo" aria-label="Motivo del rechazo">
                                            <button class="btn btn-sm btn-danger" type="submit">Confirmar rechazo</button>
                                        </form>
                                    </details>
                                @else
                                    <form method="POST" action="{{ route('pendientes.resolver', [$tipo, $p['id'], $accion]) }}">@csrf
                                        <button class="btn btn-sm btn-primary" type="submit" data-confirmar="{{ empty($p['resumen']) ? "¿{$etiqueta[$accion]}: {$p['titulo']} ({$p['detalle']})?" : "¿{$etiqueta[$accion]} este cambio de turno?\n\n".implode("\n\n", $p['resumen']) }}{{ !empty($p['diaEspecial']) ? "\n\nAviso: ese día es ".\Illuminate\Support\Str::lcfirst($p['diaEspecial']).'.' : '' }}" data-confirmar-boton="{{ $etiqueta[$accion] }}">{{ $etiqueta[$accion] }}</button>
                                    </form>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach
        </div></div>
    @endforeach
</div>
@endsection
