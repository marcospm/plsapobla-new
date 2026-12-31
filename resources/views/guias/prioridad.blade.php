@extends('guias._guia')

@section('guia-titulo', 'La prioridad de horas extra')
@section('guia-subtitulo', 'En qué orden te tocan los turnos extra y cómo se calcula')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Saber <strong>en qué posición</strong> estás para recibir turnos extra.</li>
        <li>Entender <strong>cómo se calcula</strong> el orden y cuándo se reinicia.</li>
    </ul>
</div>

<x-guia-paso numero="1" titulo="Toca «Cómputo actual horas extra»" img="r01-inicio.png" alt="Inicio con el botón Cómputo actual horas extra">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Refuerzos y horas</strong>, toca <strong>Cómputo actual horas extra</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Mira «Tu posición»" img="r02-posicion.png" movil alt="Cuadro Tu posición con las horas de cada tipo">
    <p>El cuadro <strong>Tu posición</strong> te dice tu lugar (por ejemplo, <strong>#3 de 25</strong>) y las horas que llevas en el año de cada tipo.</p>
    <p>Debajo está la lista de toda la plantilla. Puedes buscar por número o nombre (la lista se filtra sola mientras escribes) y elegir otro año.</p>
    <p>Toca el número de un agente para ver el detalle de sus coberturas del año. El tuyo también lo tienes en <strong>Turnos extra</strong>, tocando <strong>Mi histórico de turnos extra</strong>.</p>
</x-guia-paso>

<h2 class="guia-part">Cómo se ordena</h2>
<ol>
    <li>Primero quien tiene <strong>menos horas de cobertura</strong> este año: turnos extra, turnos en otro municipio, prolongaciones que cuentan como extra y horas de especialidad aprobadas. En la lista salen como <strong>Prolongación que cuenta como extra</strong>: las demás prolongaciones no suman.</li>
    <li>Si empatan, quien tiene <strong>más antigüedad</strong>: la fecha de antigüedad más antigua, si los dos la tienen.</li>
    <li>Si a alguno de los dos le falta la fecha de antigüedad, o coincide, el <strong>número de agente más bajo</strong>.</li>
    <li>Si todavía empatan, quien <strong>no está en prácticas</strong>.</li>
</ol>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bueno es saberlo</p>
    <ul class="mb-0">
        <li>Cada <strong>1 de enero</strong> todos vuelven a 0 horas: no se arrastran horas del año anterior.</li>
        <li>Tu <strong>fecha de antigüedad</strong> la pones en <strong>Mi perfil</strong>, <strong>una sola vez</strong>. Se usa para desempatar. Si está mal, pide al administrador o a un responsable del cuadrante que la corrija.</li>
        <li>Si eres administrador o responsable del cuadrante, la corriges en el detalle del agente (tocando su número en la lista): cambia la fecha en <strong>Fecha de antigüedad</strong> y toca <strong>Cambiar antigüedad</strong>. Queda en la auditoría.</li>
        <li>El administrador y la categoría de subinspector no cuentan en esta lista.</li>
        @if (\App\Http\Controllers\GuiaController::visible('turnos-extra'))<li>Cómo se reparten los turnos extra con esta lista lo explica la guía <a href="{{ route('guias.show', 'turnos-extra') }}">Cómo apuntarse a un turno extra</a>.</li>@endif
    </ul>
</div>
@endsection
