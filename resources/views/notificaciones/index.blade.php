@extends('layouts.app')

@section('title', 'Notificaciones · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    @php
        $NC = \App\Http\Controllers\NotificacionController::class;
        $F = \App\Support\Fechas::class;
        $hoy = $F::hoy();
        $ayer = (new DateTimeImmutable($hoy))->modify('-1 day')->format('Y-m-d');
        $diaDe = fn ($n) => (new DateTimeImmutable($n->created_at))->setTimezone($F::tz())->format('Y-m-d');
        $tituloDia = fn ($d) => $d === $hoy ? 'Hoy' : ($d === $ayer ? 'Ayer' : ucfirst($F::conDia($d)));
        $nombreTipo = fn ($t) => $NC::TIPOS_RUTA[$t] ?? 'Otros';
        $filtro = fn (array $cambio) => route('notificaciones', array_filter(array_merge(['ver' => $soloNuevas ? 'nuevas' : null, 'tipo' => $tipo ?: null], $cambio)));
        $diaAnterior = null;
    @endphp
    <x-cabecera titulo="Mis notificaciones" :volver="route('dashboard')">
        @if ($sinLeer)<a class="btn btn-secondary" href="#lista-notificaciones">Ver {{ $sinLeer }} sin leer ↓</a>@endif
    </x-cabecera>

    {{-- Plegado para que la lista de avisos quede arriba. --}}
    <details class="card mb-4 te-plegable" id="ajustes-avisos">
    <summary><span>Ajustes de las notificaciones</span></summary>
    <div class="te-plegable-body">
    @include('partials.avisos-movil', ['movilMarcados' => count(array_filter($prefs['movilByKey']))])

    <details class="card mb-4" id="preferencias"><summary class="card-body" style="cursor:pointer"><strong style="font-size:1.1rem">Qué avisos quiero recibir</strong>
        <span class="form-help" style="display:block;margin:.25rem 0 0">Toca aquí para elegirlos. De entrada los recibes todos{{ isset($tipos['cambios-demas']) ? ' (en el móvil, menos los cambios de turno de los demás)' : '' }}: desmarca los que no quieras y pulsa «Guardar preferencias».</span></summary>
        <form method="POST" action="{{ route('notificaciones.preferencias') }}" class="card-body" style="padding-top:0">
            @csrf
            <label class="d-flex gap-2" style="align-items:center;margin-bottom:0.75rem"><input type="checkbox" name="app_enabled" value="1" @checked($prefs['appEnabled'])> Recibir avisos en la aplicación</label>
            <table class="table" style="width:100%">
                <thead><tr><th>Tipo</th><th style="text-align:center;width:4rem">App</th><th style="text-align:center;width:4rem">Móvil</th></tr></thead>
                <tbody>
                @foreach ($tipos as $k => $t)
                    @php $l = $t['nombre']; @endphp
                    <tr><td>{{ $l }}@if ($t['ademas'])<br><small class="text-muted">{{ $t['ademas'] }}</small>@endif</td>
                        <td style="text-align:center"><input type="checkbox" name="app[{{ $k }}]" value="1" aria-label="{{ $l }} en la app" @checked(($prefs['appByKey'][$k] ?? true) !== false)></td>
                        <td style="text-align:center"><input type="checkbox" name="movil[{{ $k }}]" value="1" class="js-pref-movil" aria-label="{{ $l }} en el móvil" @checked($prefs['movilByKey'][$k] === true)></td></tr>
                @endforeach
                </tbody>
            </table>
            <p><button type="button" class="btn btn-secondary btn-sm" onclick="document.querySelectorAll('.js-pref-movil').forEach(function (c) { c.checked = false; })">Desmarcar todos los del móvil</button></p>
            <p class="form-help">Los del móvil solo llegan a los dispositivos activados en <a href="#movil">Avisos en el móvil</a>.</p>
            <button class="btn btn-primary" type="submit">Guardar preferencias</button>
        </form>
    </details>
    </div>
    </details>

    <div class="card" id="lista-notificaciones"><div class="card-body">
        <div class="d-flex gap-2 flex-wrap items-center mb-3" style="justify-content:space-between">
            <h2 style="margin:0;font-size:1.1rem">Avisos recibidos</h2>
            <div class="d-flex gap-2 flex-wrap">
                @if ($sinLeer)<form method="POST" action="{{ route('notificaciones.leerTodas') }}">@csrf<button class="btn btn-secondary btn-sm" type="submit">Marcar todo leído</button></form>@endif
                <form method="POST" action="{{ route('notificaciones.borrarLeidas') }}">@csrf<button class="btn btn-outline-danger btn-sm" type="submit" data-confirmar="¿Borrar las notificaciones ya leídas?" data-confirmar-peligro>Borrar leídas</button></form>
            </div>
        </div>
        <nav class="filtros-chips" aria-label="Mostrar">
            <a href="{{ $filtro(['ver' => null]) }}" @class(['chip', 'is-activo' => ! $soloNuevas]) @if (! $soloNuevas) aria-current="true" @endif>Todas</a>
            <a href="{{ $filtro(['ver' => 'nuevas']) }}" @class(['chip', 'is-activo' => $soloNuevas]) @if ($soloNuevas) aria-current="true" @endif>Sin leer <span class="chip-num">{{ $sinLeer }}</span></a>
        </nav>
        @if (count($porTipo) > 1)
            <nav class="filtros-chips" aria-label="Tipo">
                <a href="{{ $filtro(['tipo' => null]) }}" @class(['chip', 'is-activo' => $tipo === '']) @if ($tipo === '') aria-current="true" @endif>Todos los tipos</a>
                @foreach (collect($porTipo)->sortKeys() as $t => $c)
                    <a href="{{ $filtro(['tipo' => $t]) }}" @class(['chip', 'is-activo' => $tipo === $t]) @if ($tipo === $t) aria-current="true" @endif>{{ $nombreTipo($t) }}@if ($c['nuevas'])<span class="chip-num">{{ $c['nuevas'] }}</span>@endif</a>
                @endforeach
            </nav>
        @endif
        @forelse ($lista as $n)
            @php $d = $diaDe($n); @endphp
            @if ($d !== $diaAnterior)
                <h2 class="notif-grupo-dia">{{ $tituloDia($d) }}</h2>
                @php $diaAnterior = $d; @endphp
            @endif
            <a href="{{ route('notificaciones.abrir', $n->id) }}" @class(['notif-item', 'es-leida' => $n->read, 'es-nueva' => ! $n->read])>
                <span class="notif-tipo">{{ $nombreTipo($NC::tipo($n->hash)) }}</span>
                <span class="flex-1"><span class="notif-texto pre-line">{{ $n->message }}</span><br><small class="text-muted">{{ (new DateTimeImmutable($n->created_at))->setTimezone($F::tz())->format('H:i') }}@unless ($n->read) · <strong class="texto-error">Nueva</strong>@endunless</small></span>
            </a>
        @empty
            <p class="text-muted m-0">{{ $soloNuevas || $tipo ? 'Nada con este filtro.' : 'No tienes notificaciones.' }}</p>
        @endforelse
        @include('partials.paginador', ['p' => $lista])
    </div></div>
</div>
@endsection

@push('scripts')
<script>
// Al llegar desde un enlace a los ajustes (#movil o #preferencias), se despliegan.
(function () {
    function abrir() {
        if (['#ajustes-avisos', '#movil', '#preferencias'].indexOf(location.hash) < 0) return;
        var destino = document.querySelector(location.hash);
        document.getElementById('ajustes-avisos').open = true;
        if (location.hash === '#preferencias') { destino.open = true; }
        destino.scrollIntoView();
    }
    abrir();
    window.addEventListener('hashchange', abrir);
})();
</script>
@endpush
