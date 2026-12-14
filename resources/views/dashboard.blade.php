@extends('layouts.app')

@section('title', 'Inicio · Policía Local de Sa Pobla')

@section('content')
<div class="container inicio">
    <h1 class="inicio-saludo">Hola, {{ $numero }}</h1>

    @if (count($pendientes))
        <div class="inicio-pendientes">
            <div class="inicio-pendientes-cabecera">
                <h2>Pendiente de tu respuesta ({{ count($pendientes) }})</h2>
                <a href="{{ route('pendientes.index') }}" class="btn btn-sm btn-primary">Resolver desde la bandeja</a>
            </div>
            @foreach (array_slice($pendientes, 0, 3) as $p)
                <a href="{{ $p['url'] }}" class="inicio-pendiente"><strong>{{ $p['titulo'] }}</strong><span class="text-muted">{{ $p['detalle'] }} →</span></a>
            @endforeach
            @if (count($pendientes) > 3)<p class="text-muted inicio-pendientes-mas">Y {{ count($pendientes) - 3 }} más en la bandeja.</p>@endif
        </div>
    @endif

    @if (count($principales))
        <nav class="inicio-principales inicio-principales-{{ count($principales) }}" aria-label="Accesos principales">
            @foreach ($principales as $b)
                <a href="{{ $b['href'] }}" class="btn {{ $b['clase'] }} inicio-principal">{{ $b['label'] }}@unless ($b['migrado']) ⏳@endunless</a>
            @endforeach
        </nav>
    @endif

    @if (count($usuario))
        @include('partials.dashboard-grupo', ['titulo' => null, 'secciones' => $usuario, 'clase' => ''])
    @endif
    @if (count($supervisor))
        @include('partials.dashboard-grupo', ['titulo' => 'Supervisor', 'secciones' => $supervisor, 'clase' => 'oficial'])
    @endif
    @if (count($adminSecciones))
        @include('partials.dashboard-grupo', ['titulo' => 'Administración', 'secciones' => $adminSecciones, 'clase' => 'admin'])
    @endif
    @if (!count($principales) && !count($usuario) && !count($supervisor) && !count($adminSecciones))
        <p class="text-muted">No hay accesos visibles.</p>
    @endif

    @if ($hayPendientesMigrar)
        <p class="text-muted inicio-nota">Los accesos marcados con ⏳ todavía se están pasando a esta versión.</p>
    @endif
</div>
@endsection
