{{-- Flechas y desplegable de mes. Por defecto, del cuadrante; el link compartido pasa su $accionMes y $urlMes.
     Las flechas se paran en el primer y el último mes del desplegable. --}}
@php
    $soloMio ??= false;
    $accionMes ??= route('cuadrante');
    $urlMes ??= fn (string $mes) => route('cuadrante', array_filter(['mes' => $mes, 'mine' => $soloMio ? 1 : null]));
@endphp
<form method="GET" action="{{ $accionMes }}" class="cuadrante-mes-selector cuadrante-mes-nav no-print">
    @if (isset($opcionesMes[$vista['prevMonth']]))
        <a href="{{ $urlMes($vista['prevMonth']) }}" class="btn btn-volver cuadrante-mes-flecha" aria-label="Mes anterior" title="Mes anterior">←</a>
    @else
        <button type="button" class="btn btn-volver cuadrante-mes-flecha" aria-label="Mes anterior" title="No hay cuadrante antes de este mes" disabled>←</button>
    @endif
    <label class="form-label cuadrante-mes-label" for="cuadrante-mes">Mes</label>
    <select id="cuadrante-mes" name="mes" class="form-control" onchange="this.form.submit()">
        @foreach ($opcionesMes as $valor => $etiqueta)
            <option value="{{ $valor }}" @selected($valor === $vista['mes'])>{{ $etiqueta }}</option>
        @endforeach
    </select>
    @if (isset($opcionesMes[$vista['nextMonth']]))
        <a href="{{ $urlMes($vista['nextMonth']) }}" class="btn btn-volver cuadrante-mes-flecha" aria-label="Mes siguiente" title="Mes siguiente">→</a>
    @else
        <button type="button" class="btn btn-volver cuadrante-mes-flecha" aria-label="Mes siguiente" title="No hay cuadrante después de este mes" disabled>→</button>
    @endif
    @if ($soloMio)
        <input type="hidden" name="mine" value="1">
    @endif
    <noscript><button type="submit" class="btn btn-secondary">Ver</button></noscript>
</form>
