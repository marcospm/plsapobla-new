{{--
    Iconos de la aplicación: un solo estilo (trazo, color del texto). Sustituyen a los emojis.
    Uso: <x-icono nombre="campana" />
--}}
@props(['nombre', 'titulo' => null])
@php
    $trazos = [
        'atras' => '<path d="M19 12H5"/><path d="m12 19-7-7 7-7"/>',
        'campana' => '<path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'usuario' => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
        'calendario' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'documento' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'buscar' => '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
        'lapiz' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'cerrar' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'cruz' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'deshacer' => '<path d="M3 7v6h6"/><path d="M3 13a9 9 0 1 0 3-7.7L3 8"/>',
        'estrella' => '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"/>',
        'reloj' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'aviso' => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>',
        'mano' => '<path d="M12 22a8 8 0 0 0 8-8V9a1.5 1.5 0 0 0-3 0V7a1.5 1.5 0 0 0-3 0V5.5a1.5 1.5 0 0 0-3 0V11L9.4 9.4a1.9 1.9 0 0 0-2.8 2.6L10 16"/>',
        'todo' => '<path d="M20 6 9 17l-5-5"/>',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'icono']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" @if ($titulo) role="img" aria-label="{{ $titulo }}" @else aria-hidden="true" focusable="false" @endif>{!! $trazos[$nombre] ?? $trazos['info'] !!}</svg>
