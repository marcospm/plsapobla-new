@extends('layouts.app')

@section('title', 'Inicio · Policía Local de Sa Pobla')

@section('content')
<div class="container inicio">
    <h1 class="inicio-saludo">Hola, {{ $numero }}</h1>

    {{-- Lo primero: sus turnos extra sin ordenar o sin decir con cuántos se conforma, con un botón por cada plazo. --}}
    @if (count($extraPorTerminar))
        <section @class(['inicio-terminar', 'inicio-terminar-urgente' => $extraPorTerminar[0]['urgente']]) id="extra-por-terminar" aria-labelledby="extra-por-terminar-titulo">
            <h2 id="extra-por-terminar-titulo"><x-icono nombre="aviso" /> Te falta terminar tus turnos extra</h2>
            @foreach ($extraPorTerminar as $p)
                <div class="inicio-terminar-plazo">
                    <div>
                        <strong>{{ $p['plazo'] }}</strong>
                        <ul>@foreach ($p['faltan'] as $falta)<li>{{ $falta }}</li>@endforeach</ul>
                    </div>
                    <a class="btn btn-primary" href="{{ $p['url'] }}" aria-label="Terminar ahora. {{ $p['plazo'] }}">Terminar ahora</a>
                </div>
            @endforeach
        </section>
    @endif

    @include('partials.inicio-notificaciones')

    @include('partials.hojas-por-rellenar')

    @if (count($alertas))
        <nav class="alertas-gestion" aria-label="Lo que pide actuar">
            @foreach ($alertas as $a)
                @if (! empty($a['cuadre']))
                    {{-- Para cuadrar con las ausencias: policías que faltan, plazas y por qué (lo mismo que en Gestión de turnos extra). --}}
                    <a href="{{ $a['url'] }}" class="alerta-gestion alerta-cuadre" id="inicio-cuadre"><span class="alerta-gestion-num">{{ $a['num'] }}</span><span>{{ $a['texto'] }} →
                        @foreach ($a['detalle'] ?? [] as $linea)<span class="alerta-cuadre-detalle">{{ $linea }}</span>@endforeach</span></a>
                @else
                    <a href="{{ $a['url'] }}" @class(['alerta-gestion', 'alerta-roja' => $a['urgente']])><span class="alerta-gestion-num">{{ $a['num'] }}</span><span>{{ $a['texto'] }} →
                        @if (! empty($a['aviso']))
                            <span class="alerta-cercanos"><strong>⚠ Ojo, se acercan:</strong>
                                @foreach ($a['aviso'] as $linea)<span>{{ $linea }}</span>@endforeach</span>
                        @endif</span></a>
                @endif
            @endforeach
        </nav>
    @endif

    @if (count($dotacion))
        @php $F = \App\Support\Fechas::class; @endphp
        <section class="card panel-dotacion" aria-labelledby="panel-dotacion-titulo"><div class="card-body">
            <div class="panel-dotacion-cab">
                @if ($dotacion[0]['fecha'] > \App\Support\Fechas::hoy())
                    <h2 id="panel-dotacion-titulo">Dotación: desde el {{ $F::corta($dotacion[0]['fecha']) }}</h2>
                    <span class="text-muted texto-peq" id="dotacion-sin-cuadrante">Hasta el {{ $F::corta($dotacion[0]['fecha']) }} no hay cuadrante: se enseña desde el primer día que lo tiene.</span>
                @else
                    <h2 id="panel-dotacion-titulo">Dotación: hoy y próximos días</h2>
                @endif
                @php $minimoDotacion = app(\App\Support\Reglas::class)->dotacionMinima(); $textoMinimo = app(\App\Support\Reglas::class)->textoDotacionMinima(); @endphp
                <span class="text-muted texto-peq">Policías de servicio · <span class="dotacion-turno dotacion-ok d-inline-flex">{{ $minimoDotacion }} o más</span> <span class="dotacion-turno dotacion-bajo d-inline-flex">menos de {{ $minimoDotacion }}</span>@if ($textoMinimo !== (string) $minimoDotacion) <span title="Excepciones por fechas de Configuraciones">· con excepción: {{ trim(\Illuminate\Support\Str::after($textoMinimo, $minimoDotacion.' '), '()') }}</span>@endif</span>
            </div>
            <div class="dotacion-dias">
                @foreach ($dotacion as $d)
                    @php $conInfo = $d['convocatorias'] || collect($d['turnos'])->contains(fn ($t) => $t['faltan']); @endphp
                    <div @class(['dotacion-dia', 'es-hoy' => $d['esHoy'], 'es-festivo' => $d['festivo']])>
                        @php $nombreDia = $d['esHoy'] ? 'Hoy' : \Illuminate\Support\Str::before($F::conDia($d['fecha']), ' '); @endphp
                        {{-- Día de la semana y, a su lado, la «i»; la fecha debajo, para que el botón quepa en la tarjeta. --}}
                        <div class="dotacion-fecha"><div class="dotacion-fecha-cab"><span>{{ $nombreDia }}</span>
                            @if ($conInfo)
                                {{-- Quién falta y los turnos extra publicados, en una ventana para que el día ocupe poco. --}}
                                <button type="button" class="dotacion-info js-dotacion-info" data-ventana="dotacion-info-{{ $d['fecha'] }}" aria-haspopup="dialog"
                                        aria-label="Información del {{ $F::conDia($d['fecha']) }}" title="Quién falta y turnos extra publicados">i</button>
                            @endif
                            </div>@unless ($d['esHoy'])<span>{{ $F::corta($d['fecha']) }}</span>@endunless
                        </div>
                        @if ($d['festivo'])
                            {{-- Botoncito «Festivo» / «Evento»: al tocarlo sale qué fiesta es (el title no se ve en el móvil). --}}
                            <details class="dotacion-festivo">
                                <summary>{{ \Illuminate\Support\Str::before($d['festivo'], ':') === $d['festivo'] ? $d['festivo'] : \Illuminate\Support\Str::before($d['festivo'], ':') }}</summary>
                                <div class="dotacion-festivo-nombre">{{ $d['festivo'] }}</div>
                            </details>
                        @endif
                        @forelse ($d['turnos'] as $turno => $t)
                            @php $letra = \App\Support\CuadranteMensual::codigo($turno); @endphp
                            @if ($t['estado'] === 'bajo')
                                <a class="dotacion-turno dotacion-bajo" href="{{ route('turnos-extra.index', ['crearFecha' => $d['fecha'], 'crearTurno' => $turno]) }}#card-publicar-extra"
                                   title="Faltan {{ $t['minimo'] - $t['disponibles'] }}{{ $t['publicadas'] ? ' · '.$t['publicadas'].' plaza(s) de turno extra ya publicada(s)' : ' · Publicar un turno extra' }}">
                                    <span>{{ $letra }}</span><span>{{ $t['disponibles'] }}/{{ $t['minimo'] }}</span></a>
                            @else
                                <div @class(['dotacion-turno', 'dotacion-'.$t['estado']]) title="{{ \App\Support\CuadranteMensual::labelTurno($turno) }}"><span>{{ $letra }}</span><span>{{ $t['disponibles'] }}/{{ $t['minimo'] }}</span></div>
                            @endif
                        @empty
                            <div class="dotacion-turno dotacion-sin">Sin cuadrante</div>
                        @endforelse
                    </div>
                @endforeach
            </div>
        </div></section>
        @include('partials.dotacion-info', ['dotacion' => $dotacion])
    @endif

    @if (count($paraTi))
        <section class="inicio-para-ti" aria-labelledby="para-ti-titulo">
            <h2 id="para-ti-titulo">Disponible para ti</h2>
            <div class="alertas-gestion">
                @foreach ($paraTi as $a)
                    <a href="{{ $a['url'] }}" @class(['alerta-gestion', 'alerta-agente', 'alerta-agente-suave' => ! $a['destacado']])>
                        <span class="alerta-gestion-num">{{ $a['num'] }}</span>
                        <span>{{ ucfirst($a['texto']) }} →@if ($a['detalle'])<small class="d-block">{{ $a['detalle'] }}</small>@endif</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if (count($pendientes))
        <div class="inicio-pendientes">
            <div class="inicio-pendientes-cabecera">
                <h2>Pendiente de tu respuesta ({{ count($pendientes) }})</h2>
                <a href="{{ route('pendientes.index') }}" class="btn btn-sm btn-primary">Resolver desde la bandeja</a>
            </div>
            @foreach (array_slice($pendientes, 0, 3) as $p)
                @include('partials.inicio-pendiente')
            @endforeach
            @if (count($pendientes) > 3)<p class="text-muted inicio-pendientes-mas">Y {{ count($pendientes) - 3 }} más en la bandeja.</p>@endif
        </div>
    @endif

    @if (count($paraLeer))
        {{-- El supervisor ve los cambios por aprobar igual que quien los aprueba, sin aprobarlos: plegados, que son solo para informarle. --}}
        <details class="inicio-pendientes inicio-para-leer" id="inicio-para-leer">
            <summary>
                <span class="inicio-para-leer-titulo">
                    <h2>Cambios de turno de otros agentes por aprobar ({{ count($paraLeer) }})</h2>
                    <small>Solo para tu información: no tienes que hacer nada</small>
                </span>
                <span class="btn btn-sm btn-volver"><span class="si-plegado">Ver detalles</span><span class="si-abierto">Ocultar detalles</span></span>
            </summary>
            @foreach (array_slice($paraLeer, 0, 3) as $p)
                @include('partials.inicio-pendiente')
                @include('partials.marcar-leida', ['tipo' => $p['tipo'], 'id' => $p['id']])
            @endforeach
            @if (count($paraLeer) > 3)<p class="text-muted inicio-pendientes-mas">Y {{ count($paraLeer) - 3 }} más en Cambios de turno.</p>@endif
            @if (count($paraLeer) > 1)
                <form method="POST" action="{{ route('leidas.todas', 'cambios') }}" class="marcar-leida marcar-leida-todas">@csrf<button type="submit" class="btn btn-sm btn-volver">Marcar todas como leídas</button></form>
            @endif
            <p class="inicio-pendientes-mas"><a href="{{ route('cambios.index') }}" class="btn btn-sm btn-primary">Ver cambios de turno</a></p>
        </details>
    @endif

    @if (count($deMisAgentes))
        {{-- El responsable ve lo que piden los agentes a su cargo («Depende de» en la ficha); lo puede marcar como leído. --}}
        <div class="inicio-pendientes" id="inicio-mis-agentes">
            <div class="inicio-pendientes-cabecera">
                <h2>Solicitudes de tus agentes pendientes de aprobación ({{ count($deMisAgentes) }})</h2>
            </div>
            @foreach (array_slice($deMisAgentes, 0, 6) as $p)
                @include('partials.inicio-pendiente')
                @include('partials.marcar-leida', ['tipo' => $p['tipo'], 'id' => $p['id']])
            @endforeach
            @if (count($deMisAgentes) > 6)<p class="text-muted inicio-pendientes-mas">Y {{ count($deMisAgentes) - 6 }} más: las tienes todas en su apartado.</p>@endif
            @if (count($deMisAgentes) > 1)
                <form method="POST" action="{{ route('leidas.todas', 'agentes') }}" class="marcar-leida marcar-leida-todas">@csrf<button type="submit" class="btn btn-sm btn-volver">Marcar todas como leídas</button></form>
            @endif
        </div>
    @endif

    @if (count($principales))
        <nav class="inicio-principales inicio-principales-{{ count($principales) }}" aria-label="Accesos principales">
            @foreach ($principales as $b)
                @include('partials.dashboard-acceso', ['b' => $b, 'extra' => 'inicio-principal'])
            @endforeach
        </nav>
    @endif

    @if (count($usuario))
        @include('partials.dashboard-grupo', ['titulo' => null, 'secciones' => $usuario, 'clase' => ''])
    @endif
    @if (count($supervisor))
        @include('partials.dashboard-grupo', ['titulo' => $tituloEquipo ?? 'Supervisor', 'secciones' => $supervisor, 'clase' => 'oficial'])
    @endif
    @if (count($adminSecciones))
        @include('partials.dashboard-grupo', ['titulo' => 'Administración', 'secciones' => $adminSecciones, 'clase' => 'admin'])
    @endif
    @if (!count($principales) && !count($usuario) && !count($supervisor) && !count($adminSecciones))
        <p class="text-muted">No hay accesos visibles.</p>
    @endif

    @if ($hayPendientesMigrar)
        <p class="text-muted inicio-nota"><x-icono nombre="reloj" /> Los accesos marcados así todavía se están pasando a esta versión.</p>
    @endif
</div>
@endsection
