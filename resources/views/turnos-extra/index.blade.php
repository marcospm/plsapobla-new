@extends('layouts.app')

@section('title', 'Turnos extra · Policía Local de Sa Pobla')

@php
    // Quien gestiona y además hace turnos ve dos pestañas: lo suyo como agente y la gestión, por separado.
    $esGestor = $puedeRevisar || $puedeCrear || $puedeRepartir;
    $esAgente = $mis !== null;
    $pestanas = $esGestor && $esAgente;
    // Se abre en «Gestión» si se viene de una acción de gestión (filtros, aviso de dotación o un formulario con errores).
    $inicial = $esAgente && ! ($pestanas && ($conFiltros || $crearFecha || old('plazo_turnos') || old('turnos') || old('modalidad') || $errors->hasAny(['plazo', 'lote']))) ? 'agente' : 'gestion';
    $avisoGestion = $esGestor ? collect($porCubrir)->where('pendientes', '>', 0)->count() + $porRepartir + count($municipiosPorRepartir) + $hojasPendientes : 0;
    $avisoAgente = $esAgente ? $mis['sinOrdenar'] + (int) $mis['sinContestar'] : 0;
@endphp

@section('content')
<div class="container">
<div class="turnos-extra-page">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Turnos extra</h1>
            <p class="text-muted">@if ($pestanas)En «Mis turnos extra», lo tuyo como agente: apuntarte, ordenar y tus turnos. En «Gestión», {{ \App\Services\HojaHorasExtraService::activa() ? 'publicar, repartir y las hojas' : 'publicar y repartir' }}.@elseif ($esGestor){{ \App\Services\HojaHorasExtraService::activa() ? 'Publica lo que falta por cubrir, reparte cuando termina el plazo y procesa las hojas.' : 'Publica lo que falta por cubrir y reparte cuando termina el plazo.' }}@else Apúntate a los turnos abiertos, ordénalos por preferencia y, al terminar el plazo, se reparten.@endif</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn btn-volver" data-volver>← Volver</a>
    </div>

    @if ($pestanas)
        <div class="te-pestanas" role="tablist" aria-label="Turnos extra">
            <button type="button" role="tab" class="te-pestana" id="te-tab-agente" data-te-pestana="agente" aria-controls="te-panel-agente" aria-selected="{{ $inicial === 'agente' ? 'true' : 'false' }}">
                Mis turnos extra @if ($avisoAgente)<span class="te-pestana-num" title="Sin ordenar">{{ $avisoAgente }}</span>@endif
            </button>
            <button type="button" role="tab" class="te-pestana te-pestana-gestion" id="te-tab-gestion" data-te-pestana="gestion" aria-controls="te-panel-gestion" aria-selected="{{ $inicial === 'gestion' ? 'true' : 'false' }}">
                <span class="etiqueta-gestion">Gestión</span> @if ($avisoGestion)<span class="te-pestana-num" title="{{ \App\Services\HojaHorasExtraService::activa() ? 'Por publicar, por repartir y hojas por procesar' : 'Por publicar y por repartir' }}">{{ $avisoGestion }}</span>@endif
            </button>
        </div>
    @endif

    @if ($esAgente)
        <section id="te-panel-agente" class="te-panel" data-te-panel="agente" @if ($pestanas) role="tabpanel" aria-labelledby="te-tab-agente" @endif @if ($inicial !== 'agente') hidden @endif>
            @include('turnos-extra._mis-turnos')
            @unless ($esGestor)
                @include('turnos-extra._lista', ['gestion' => false])
            @endunless
        </section>
    @endif

    @if ($esGestor)
        <section id="te-panel-gestion" class="te-panel te-panel-gestion" data-te-panel="gestion" @if ($pestanas) role="tabpanel" aria-labelledby="te-tab-gestion" @endif @if ($inicial !== 'gestion') hidden @endif>
            @unless ($pestanas)<p class="te-gestion-cabecera"><span class="etiqueta-gestion">Gestión</span> Solo administración y responsables</p>@endunless
            @include('turnos-extra._gestion')
        </section>
    @elseif (! $esAgente)
        @include('turnos-extra._lista', ['gestion' => false])
    @endif
</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // Pestañas «Mis turnos extra» / «Gestión». Un enlace con #ancla a algo de la otra pestaña la abre;
    // las cajas plegadas a las que se salta se despliegan.
    var paneles = document.querySelectorAll('[data-te-panel]');
    function mostrar(nombre) {
        if (!document.querySelector('[data-te-pestana]')) return;
        paneles.forEach(function (p) { p.hidden = p.getAttribute('data-te-panel') !== nombre; });
        document.querySelectorAll('[data-te-pestana]').forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-te-pestana') === nombre ? 'true' : 'false'); });
        try { sessionStorage.setItem('te-pestana', nombre); } catch (e) {}
    }
    window.teMostrarPestana = mostrar;
    function irA(id) {
        var el = id && document.getElementById(id);
        if (!el) return false;
        var panel = el.closest('[data-te-panel]');
        if (panel && panel.hidden) mostrar(panel.getAttribute('data-te-panel'));
        // La gestión enseña una vista a la vez (portada, publicar, abiertos…): se abre la del ancla.
        var vista = el.closest('[data-te-vista]');
        if (vista) document.querySelectorAll('[data-te-vista]').forEach(function (v) { v.hidden = v !== vista; });
        for (var d = el.closest('details'); d; d = d.parentElement && d.parentElement.closest('details')) d.open = true;
        // Una vista entera se ve desde arriba, con los mensajes de la página.
        setTimeout(function () { if (el === vista) window.scrollTo(0, 0); else el.scrollIntoView({ block: 'start' }); }, 0);
        return true;
    }
    document.querySelectorAll('[data-te-pestana]').forEach(function (b) {
        b.addEventListener('click', function () { mostrar(b.getAttribute('data-te-pestana')); });
    });
    window.addEventListener('hashchange', function () { irA(location.hash.slice(1)); });
    // Al entrar: el #ancla manda; si no, la última pestaña usada en esta sesión (salvo que el servidor haya abierto «Gestión»).
    if (!irA(location.hash.slice(1)) && @js($inicial) === 'agente' && !document.getElementById('te-recien')) {
        var ultima = null; try { ultima = sessionStorage.getItem('te-pestana'); } catch (e) {}
        if (ultima === 'gestion') mostrar('gestion');
    }
})();
</script>
@endpush

@if ($puedeCrear)
@push('scripts')
@include('turnos-extra._campos-js')
<script>
// Al volver con «Atrás», el navegador no repone la fecha de otro turno: el formulario arranca vacío
// salvo que se haya entrado con un botón «Crear turno extra».
window.addEventListener('pageshow', function (e) {
    var f = document.getElementById('te-form');
    if (e.persisted && f && f.getAttribute('data-vaciar') && !document.querySelector('#te-form ~ .alert, .alert-danger')) f.reset();
});
</script>
@endpush
@endif
