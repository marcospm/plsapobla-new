@extends('layouts.app')

@section('title', 'Guías de uso · Policía Local de Sa Pobla')

@section('content')
<style>
    .guias-buscar { margin: 0 0 .75rem; }
    .guias-saltos { display: flex; flex-wrap: wrap; gap: .4rem; margin: 0 0 1.25rem; padding: 0; list-style: none; }
    .guias-saltos a { display: inline-block; padding: .3rem .75rem; border: 1px solid #cbd5e1; border-radius: 999px; text-decoration: none; font-weight: 600; font-size: .9rem; background: #fff; }
    .guias-saltos a:hover, .guias-saltos a:focus { background: #e8eef8; }
    .guias-saltos .num { color: #64748b; font-weight: 400; }
    .guias-grupo { scroll-margin-top: 5rem; margin: 0 0 1.5rem; }
    .guias-grupo h2 { font-size: 1rem; text-transform: uppercase; letter-spacing: .04em; color: #475569; margin: 0 0 .6rem; }
    .guias-lista { display: grid; gap: .75rem; grid-template-columns: repeat(auto-fill, minmax(17rem, 1fr)); }
    .guias-lista a.guia-tarjeta { display: flex; flex-direction: column; gap: .3rem; padding: .85rem 1rem; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; color: inherit; text-decoration: none; height: 100%; }
    .guias-lista a.guia-tarjeta:hover, .guias-lista a.guia-tarjeta:focus { border-color: #1e3f7a; box-shadow: 0 0 0 2px #e8eef8; }
    .guia-tarjeta strong { color: #1e3f7a; font-size: 1.02rem; }
    .guia-tarjeta span { color: #475569; font-size: .92rem; }
    .guias-vacio { display: none; }
</style>
<div class="container">
    <x-cabecera titulo="Guías de uso" :volver="route('dashboard')" />
    <p class="text-muted">Guías paso a paso con capturas de la app (en catalán). Si tienes cualquier problema o duda, contacta con David Uribe o Marcos Pacheco.</p>

    @if ($total === 0)
        <p class="text-muted">Todavía no hay guías disponibles.</p>
    @else
        <div class="guias-buscar">
            <label class="form-label" for="guias-buscar">Buscar guía</label>
            <input class="form-control" type="search" id="guias-buscar" placeholder="Vacaciones, turno extra, Telegram…" autocomplete="off">
        </div>

        <nav aria-label="Apartados de las guías">
            <ul class="guias-saltos" id="guias-saltos">
                @foreach ($grupos as $clave => $g)
                    <li><a href="#grupo-{{ $clave }}">{{ $g['nombre'] }} <span class="num">{{ count($g['guias']) }}</span></a></li>
                @endforeach
            </ul>
        </nav>

        @foreach ($grupos as $clave => $g)
            <section class="guias-grupo" id="grupo-{{ $clave }}" aria-labelledby="grupo-{{ $clave }}-titulo">
                <h2 id="grupo-{{ $clave }}-titulo">{{ $g['nombre'] }}</h2>
                <div class="guias-lista">
                    @foreach ($g['guias'] as $claveGuia => $guia)
                        <a class="guia-tarjeta" id="guia-{{ $claveGuia }}" href="{{ route('guias.show', $claveGuia) }}"
                           data-buscar="{{ mb_strtolower($guia['titulo'].' '.$guia['descripcion'].' '.$g['nombre']) }}">
                            <strong>{{ $guia['titulo'] }}</strong>
                            <span>{{ $guia['descripcion'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
        <p class="text-muted guias-vacio" id="guias-vacio">Ninguna guía coincide con la búsqueda.</p>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var buscar = document.getElementById('guias-buscar');
    if (!buscar) return;
    var sinAcentos = function (s) { return s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };
    buscar.addEventListener('input', function () {
        var q = sinAcentos(buscar.value.trim()), alguna = false;
        document.querySelectorAll('.guias-grupo').forEach(function (grupo) {
            var visibles = 0;
            grupo.querySelectorAll('.guia-tarjeta').forEach(function (t) {
                var ok = !q || sinAcentos(t.getAttribute('data-buscar')).indexOf(q) !== -1;
                t.style.display = ok ? '' : 'none';
                if (ok) visibles++;
            });
            grupo.style.display = visibles ? '' : 'none';
            if (visibles) alguna = true;
        });
        document.getElementById('guias-saltos').style.display = q ? 'none' : '';
        document.getElementById('guias-vacio').style.display = alguna ? 'none' : 'block';
    });
})();
</script>
@endpush
