@extends('guias._guia')

@section('guia-titulo', 'La prioritat d\'hores extra')
@section('guia-subtitulo', 'En quin ordre us toquen els torns extra i com es calcula')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Saber <strong>en quina posició</strong> estau per rebre torns extra.</li>
        <li>Entendre <strong>com es calcula</strong> l'ordre i quan es reinicia.</li>
    </ul>
</div>

<x-guia-paso numero="1" titulo="Toqueu «Prioridad horas extra»" img="r01-inicio.png" alt="Inici amb el botó Prioridad horas extra">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Refuerzos y horas</strong>, toqueu <strong>Prioridad horas extra</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Mirau «Tu posición»" img="r02-posicion.png" movil alt="Quadre Tu posición amb les hores de cada tipus">
    <p>El quadre <strong>Tu posición</strong> us diu el vostre lloc (per exemple, <strong>#3 de 25</strong>) i les hores que duis aquest any de cada tipus.</p>
    <p>A sota hi ha la llista de tota la plantilla. Podeu cercar per número o nom i triar un altre any.</p>
    <p>Toqueu el número d'un agent per veure el detall de les seves cobertures de l'any.</p>
</x-guia-paso>

<h2 class="guia-part">Com s'ordena</h2>
<ol>
    <li>Primer qui té <strong>menys hores de cobertura</strong> aquest any: torns extra, torns a un altre municipi, prolongacions i hores d'especialitat aprovades.</li>
    <li>Si empaten, qui té <strong>més antiguitat</strong>: la data d'antiguitat més antiga, si tots dos en tenen.</li>
    <li>Si a algun dels dos li falta la data d'antiguitat, o coincideix, el <strong>número d'agent més baix</strong>.</li>
    <li>Si encara empaten, qui <strong>no està en pràctiques</strong>.</li>
</ol>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bo de saber</p>
    <ul class="mb-0">
        <li>Cada <strong>1 de gener</strong> tothom torna a 0 hores: no s'arrosseguen hores de l'any anterior.</li>
        <li>La vostra <strong>data d'antiguitat</strong> la posau a <strong>Mi perfil</strong>, <strong>una sola vegada</strong>. Es fa servir per desempatar. Si està malament, demanau a l'administrador o a un responsable del quadrant que la corregeixi.</li>
        <li>Si sou administrador o responsable del quadrant, la corregiu al detall de l'agent (tocant el seu número a la llista): canviau la data a <strong>Fecha de antigüedad</strong> i toqueu <strong>Cambiar antigüedad</strong>. Queda a l'auditoria.</li>
        <li>L'administrador i la categoria de subinspector no compten en aquesta llista.</li>
        @if (\App\Http\Controllers\GuiaController::visible('turnos-extra'))<li>Com es reparteixen els torns extra amb aquesta llista ho explica la guia <a href="{{ route('guias.show', 'turnos-extra') }}">Com apuntar-se a un torn extra</a>.</li>@endif
    </ul>
</div>
@endsection
