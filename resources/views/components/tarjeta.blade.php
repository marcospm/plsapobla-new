{{--
    Tarjeta con título opcional. tipo: '' (normal), 'gestion' (acciones de mando) o 'peligro' (borrar, restablecer…).
    Uso: <x-tarjeta titulo="Generar" class="mb-4">…</x-tarjeta>
--}}
@props(['titulo' => null, 'sub' => null, 'tipo' => ''])
<div {{ $attributes->class(['card', 'card-gestion' => $tipo === 'gestion', 'card-peligro' => $tipo === 'peligro']) }}>
    <div class="card-body">
        @if ($titulo)<h2 class="tarjeta-titulo">{{ $titulo }}</h2>@endif
        @if ($sub)<p class="tarjeta-sub">{{ $sub }}</p>@endif
        {{ $slot }}
    </div>
</div>
