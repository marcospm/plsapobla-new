@extends('layouts.app')

@section('title', 'Registro de errores · Policía Local de Sa Pobla')

@php $L = \App\Http\Controllers\LogController::class; @endphp

@section('content')
<div class="container">
    <x-cabecera titulo="Registro de errores" ayuda="Los errores que ha guardado la aplicación, con su referencia (la que ve el agente en «Algo ha fallado») y la traza para localizarlos." :volver="route('dashboard')">
        @if ($tamano > 0)
            <a href="{{ route('logs.descargar') }}" class="btn btn-secondary">Descargar el registro</a>
            <form method="POST" action="{{ route('logs.vaciar') }}" style="display:inline"
                  data-confirmar="¿Vaciar el registro? Se borran todos los errores guardados ({{ number_format($tamano / 1024, 0, ',', '.') }} KB). Si los quieres guardar, descárgalo antes. No se puede deshacer." data-confirmar-boton="Vaciar" data-confirmar-peligro>
                @csrf
                <button class="btn btn-danger" type="submit">Vaciar el registro</button>
            </form>
        @endif
        <x-slot:mas>Se leen las entradas de storage/logs/laravel.log, la más reciente primero. Por defecto, solo los errores; en «Nivel» puedes ver también los avisos o todo. Al vaciarlo queda anotado en Auditoría. Los resúmenes de «Error de la aplicación» de Auditoría no se borran.</x-slot:mas>
    </x-cabecera>

    <form method="GET" action="{{ route('logs.index') }}" class="card mb-3" data-autofiltro><div class="card-body"><div class="balance-toolbar">
        <div class="balance-toolbar-field"><label class="form-label" for="lg-tipo">Tipo de excepción</label>
            <select class="form-control" id="lg-tipo" name="tipo" onchange="this.form.submit()">
                <option value="">Todos</option>
                @foreach ($tipos as $tipo => $n)
                    <option value="{{ $tipo }}" @selected($q['tipo'] === $tipo)>{{ $tipo === $L::SIN_TIPO ? 'Sin excepción (solo mensaje)' : class_basename($tipo) }} ({{ $n }})</option>
                @endforeach
                @if ($q['tipo'] !== '' && ! $tipos->has($q['tipo']))<option value="{{ $q['tipo'] }}" selected>{{ class_basename($q['tipo']) }} (0)</option>@endif
            </select></div>
        <div class="balance-toolbar-field"><label class="form-label" for="lg-nivel">Nivel</label>
            <select class="form-control" id="lg-nivel" name="nivel" onchange="this.form.submit()">
                <option value="">Solo errores</option>
                <option value="avisos" @selected($q['nivel'] === 'avisos')>Errores y avisos</option>
                <option value="todos" @selected($q['nivel'] === 'todos')>Todo</option>
            </select></div>
        <div class="balance-toolbar-field balance-toolbar-search"><label class="form-label" for="lg-texto">Buscar</label>
            <input class="form-control" type="search" id="lg-texto" name="texto" value="{{ $q['texto'] }}" placeholder="Referencia, mensaje, dirección…"></div>
    </div>
    <div data-autofiltro-zona="quitar">@if (array_filter($q))<p class="m-0 mt-2"><a href="{{ route('logs.index') }}">Quitar filtros</a></p>@endif</div>
    </div></form>

    <div data-autofiltro-zona="lista">
    @if ($recortado)
        <p class="alert alert-info">El registro ocupa {{ number_format($tamano / 1048576, 1, ',', '.') }} MB: se enseña solo lo más reciente. Descárgalo para verlo entero.</p>
    @endif

    @if ($lista->total() === 0)
        <p class="text-muted">{{ array_filter($q) ? 'Nada coincide con los filtros.' : ($tamano > 0 ? 'No hay errores en el registro.' : 'El registro está vacío.') }}</p>
    @else
        <div class="table-responsive"><table class="table table-stack-mobile">
            <thead><tr><th>Cuándo</th><th>Tipo</th><th>Error</th></tr></thead>
            <tbody>
            @foreach ($lista as $e)
                <tr @class(['fila-error' => in_array($e['nivel'], \App\Support\RegistroLog::NIVELES_ERROR, true)])>
                    <td data-label="Cuándo" class="nowrap">{{ rescue(fn () => \App\Support\Fechas::deBd($e['fecha'])->format('d/m/Y H:i:s'), $e['fecha'], false) }}
                        <div class="texto-peq text-muted">{{ strtoupper($e['nivel']) }}</div></td>
                    <td data-label="Tipo">
                        @if ($e['tipo'])<a href="{{ route('logs.index', array_filter(['tipo' => $e['tipo']] + $q)) }}" class="enlace-plano" title="{{ $e['tipo'] }}">{{ class_basename($e['tipo']) }}</a>@else — @endif
                    </td>
                    <td data-label="Error" style="word-break:break-word">
                        @if ($e['ref'])<strong>Referencia {{ $e['ref'] }}</strong> · @endif{{ $e['mensaje'] }}
                        @if ($e['url'] || $e['lugar'])<div class="texto-peq text-muted">{{ $e['url'] }}{{ $e['url'] && $e['lugar'] ? ' · ' : '' }}{{ $e['lugar'] }}</div>@endif
                        @if ($e['traza'])
                            <details class="mt-1"><summary class="texto-peq">Ver traza</summary>
                                <pre style="white-space:pre-wrap;font-size:.75rem;max-height:24rem;overflow:auto;margin:.5rem 0 0">{{ $e['traza'] }}</pre>
                            </details>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @include('partials.paginador', ['p' => $lista])
    @endif
    </div>
</div>
@endsection
