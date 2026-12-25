{{--
    Plantilla común de las guías: cabecera con el escudo, estilos y el contenido de la sección «guia». Vuelve al índice de guías
    o, si la guía es de una pantalla, a ella ($volver: url, texto del botón de arriba y del de abajo).
--}}
@extends('layouts.app')

@section('title', $guia['titulo'].' · Guías de uso')

@section('content')
@php $volver ??= ['url' => route('guias.index'), 'texto' => '← Guías de uso', 'pie' => '← Volver a las guías']; @endphp
<style>
    .guia { max-width: 52rem; margin: 0 auto; color: #1f2937; line-height: 1.55; }
    .guia-portada { text-align: center; margin: .5rem 0 1.5rem; }
    .guia-portada img { width: 110px; height: auto; }
    .guia-portada h1 { color: #1e3f7a; font-size: 1.9rem; margin: .75rem 0 .25rem; }
    .guia-portada p { font-weight: 700; margin: 0; }
    .guia h2.guia-part { background: #1e3f7a; color: #fff; font-size: 1.2rem; padding: .6rem .9rem; border-radius: 4px; margin: 2rem 0 1rem; }
    .guia h3.guia-sub { color: #1e3f7a; font-size: 1.1rem; margin: 1.5rem 0 .75rem; }
    .guia-caja { border: 2px solid; border-radius: 6px; padding: .8rem 1rem; margin: 1rem 0; }
    .guia-caja > :last-child { margin-bottom: 0; }
    .guia-caja-titulo { font-weight: 700; margin: 0 0 .35rem; }
    .guia-info { border-color: #1e3f7a; background: #e8eef8; }
    .guia-nota { border-color: #d4a106; background: #fff7d6; }
    .guia-ok { border-color: #2e8b3e; background: #e6f4e8; }
    .guia-alerta { border-color: #c62828; background: #fdecec; }
    .guia-rojo { color: #c62828; font-weight: 700; }
    .guia-paso { margin: 1.75rem 0; }
    .guia-paso-cabecera { display: flex; gap: .65rem; align-items: flex-end; border-bottom: 2px solid #1e3f7a; padding-bottom: .3rem; margin-bottom: .75rem; }
    .guia-paso-num { flex: 0 0 auto; min-width: 2.1rem; height: 2.1rem; display: inline-flex; align-items: center; justify-content: center; background: #1e3f7a; color: #fff; font-weight: 700; font-size: 1.15rem; border-radius: 4px; }
    .guia-paso-etiqueta { color: #1e3f7a; font-size: .78rem; font-weight: 700; letter-spacing: .04em; margin: 0; }
    .guia-paso-titulo { color: #1e3f7a; font-size: 1.15rem; margin: 0; }
    .guia-paso-texto p { margin: 0 0 .5rem; }
    .guia-captura { margin: .75rem 0 0; }
    .guia-captura img { display: block; max-width: 100%; height: auto; border: 1px solid #cbd5e1; border-radius: 4px; }
    .guia-captura-movil img { max-width: 260px; }
    @media (min-width: 720px) {
        .guia-paso-con-img { display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; align-items: start; }
        .guia-paso-con-img .guia-captura { margin-top: 0; }
    }
    .guia-si-no { display: grid; gap: 0 1rem; }
    .guia-si-no .guia-caja { margin: .5rem 0; }
    .guia-si-no ul { margin: 0; padding-left: 1.15rem; }
    .guia-si-no li + li { margin-top: .35rem; }
    @media (min-width: 720px) { .guia-si-no { grid-template-columns: 1fr 1fr; } }
    .guia-estados { width: 100%; border-collapse: collapse; margin: .5rem 0; }
    .guia-estados td { border-top: 1px solid #e5e7eb; padding: .45rem .4rem; vertical-align: top; }
    .guia-estados td:first-child { font-weight: 700; }
    @media (min-width: 720px) { .guia-estados td:first-child { white-space: nowrap; } }
    .guia-indice a { font-weight: 600; }
    .guia-fin { text-align: center; margin: 2rem 0 1rem; }
    .guia h2.guia-part { scroll-margin-top: 5rem; }
    .guia-toc { border: 1px solid #cbd5e1; border-radius: 6px; padding: .7rem 1rem; margin: 0 0 1.25rem; background: #f8fafc; }
    .guia-toc p { font-weight: 700; color: #1e3f7a; margin: 0 0 .35rem; }
    .guia-toc ol { margin: 0; padding-left: 1.3rem; }
    .guia-toc a { font-weight: 600; }
    .guia-veinas { display: flex; justify-content: space-between; gap: .75rem; flex-wrap: wrap; margin: 1.5rem 0 1rem; }
    .guia-veinas a { flex: 1 1 14rem; border: 1px solid #cbd5e1; border-radius: 6px; padding: .6rem .85rem; text-decoration: none; background: #fff; }
    .guia-veinas a:hover, .guia-veinas a:focus { border-color: #1e3f7a; }
    .guia-veinas small { display: block; color: #64748b; }
    .guia-veinas .guia-seguent { text-align: right; }
</style>
<div class="container">
    <div class="d-flex justify-content-between mb-2 page-actions" style="flex-wrap:wrap;gap:0.75rem">
        <a href="{{ $volver['url'] }}" class="btn btn-volver">{{ $volver['texto'] }}</a>
    </div>
    <article class="guia">
        <header class="guia-portada">
            <img src="{{ \App\Support\Recurso::url('images/logo-policia-sa-pobla-md.png') }}" alt="Policia Local de Sa Pobla" width="110" height="110">
            <h1>@yield('guia-titulo')</h1>
            <p>@yield('guia-subtitulo')</p>
        </header>
        <nav class="guia-toc" id="guia-toc" aria-label="En esta guía" hidden><p>En esta guía</p><ol></ol></nav>
        @yield('guia')
        <div class="guia-caja guia-info guia-fin">
            <p class="guia-caja-titulo">Si tienes algún problema o duda</p>
            <p>Contacta con <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>.</p>
        </div>
        @if ($anterior || $siguiente)
            <nav class="guia-veinas" aria-label="Otras guías">
                @if ($anterior)<a href="{{ route('guias.show', $anterior['clave']) }}" rel="prev"><small>← Guía anterior</small>{{ $anterior['titulo'] }}</a>@endif
                @if ($siguiente)<a class="guia-seguent" href="{{ route('guias.show', $siguiente['clave']) }}" rel="next"><small>Guía siguiente →</small>{{ $siguiente['titulo'] }}</a>@endif
            </nav>
        @endif
        <p class="text-center"><a href="{{ $volver['url'] }}" class="btn btn-volver">{{ $volver['pie'] }}</a></p>
    </article>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // Índice de la guía a partir de sus apartados (si tiene dos o más).
    var parts = document.querySelectorAll('.guia h2.guia-part'), toc = document.getElementById('guia-toc');
    if (!toc || parts.length < 2 || document.querySelector('.guia .guia-indice')) return; // la guía ya tiene uno propio
    var ol = toc.querySelector('ol');
    parts.forEach(function (h, i) {
        if (!h.id) h.id = 'apartado-' + (i + 1);
        var li = document.createElement('li'), a = document.createElement('a');
        a.href = '#' + h.id; a.textContent = h.textContent;
        li.appendChild(a); ol.appendChild(li);
    });
    toc.hidden = false;
})();
</script>
@endpush
