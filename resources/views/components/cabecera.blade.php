{{--
    Cabecera de página: título, una línea de ayuda opcional (más detalle en <x-slot:mas>, plegado) y la barra de acciones.
    Uso:
    <x-cabecera titulo="Cambios de turno" ayuda="Lo que has pedido y lo que te han propuesto." :volver="route('dashboard')">
        <a href="…" class="btn btn-primary">Nuevo cambio</a>
    </x-cabecera>
--}}
@props(['titulo', 'ayuda' => null, 'volver' => null, 'volverTexto' => 'Volver'])
<div {{ $attributes->merge(['class' => 'cabecera-pagina']) }}>
    <div class="cabecera-texto">
        <h1>{{ $titulo }}</h1>
        @if ($ayuda)<p class="cabecera-ayuda">{{ $ayuda }}</p>@endif
        {{ $extra ?? '' }}
        @isset($mas)
            <x-ayuda>{{ $mas }}</x-ayuda>
        @endisset
    </div>
    @if (trim((string) $slot) !== '' || $volver)
        <div class="cabecera-acciones">
            {{ $slot }}
            @if ($volver)<a href="{{ $volver }}" class="btn btn-volver">← {{ $volverTexto }}</a>@endif
        </div>
    @endif
</div>
