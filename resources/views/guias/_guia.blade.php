{{-- Plantilla común de las guías: cabecera con el escudo, estilos y el contenido de la sección «guia». --}}
@extends('layouts.app')

@section('title', $guia['titulo'].' · Guías de uso')

@section('content')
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
    .guia-estados { width: 100%; border-collapse: collapse; margin: .5rem 0; }
    .guia-estados td { border-top: 1px solid #e5e7eb; padding: .45rem .4rem; vertical-align: top; }
    .guia-estados td:first-child { white-space: nowrap; font-weight: 700; }
    .guia-indice a { font-weight: 600; }
    .guia-fin { text-align: center; margin: 2rem 0 1rem; }
</style>
<div class="container">
    <div class="d-flex justify-content-between mb-2 page-actions" style="flex-wrap:wrap;gap:0.75rem">
        <a href="{{ route('guias.index') }}" class="btn btn-volver">← Guías de uso</a>
    </div>
    <article class="guia" lang="ca">
        <header class="guia-portada">
            <img src="{{ asset('images/logo-policia-sa-pobla.png') }}" alt="Policia Local de Sa Pobla" width="110" height="110">
            <h1>@yield('guia-titulo')</h1>
            <p>@yield('guia-subtitulo')</p>
        </header>
        @yield('guia')
        <div class="guia-caja guia-info guia-fin">
            <p class="guia-caja-titulo">Si teniu algun problema o dubte</p>
            <p>Contactau amb <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>.</p>
        </div>
        <p class="text-center"><a href="{{ route('guias.index') }}" class="btn btn-volver">← Tornar a les guies</a></p>
    </article>
</div>
@endsection
