@extends('guias._guia')

@section('guia-titulo', 'Com demanar un dia de compensació')
@section('guia-subtitulo', 'Gastar un dia del saldo de compensació en un dels vostres torns')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Saber <strong>quants dies de compensació us queden</strong>.</li>
        <li>Demanar-ne un per a un dels vostres torns.</li>
        <li>Seguir-ne l'aprovació.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>Seguiu els passos en ordre.</li>
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
    </ol>
</div>

<h2 class="guia-part">Demanar el dia</h2>

<x-guia-paso numero="1" titulo="Toqueu «Días de compensación»" img="d01-inicio.png" alt="Inici amb el botó Días de compensación">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Permisos y cambios</strong>, toqueu <strong>Días de compensación</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Mirau el saldo i toqueu «Pedir compensación»" img="d02-lista.png" movil alt="Pantalla Días de compensación amb el saldo">
    <p>A dalt surt el <strong>saldo</strong>: quants dies us queden aquest any (al desembre, també el de l'any següent).</p>
    <p>Toqueu <strong>Pedir compensación</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Triau el dia i toqueu «Enviar»" img="d03-formulario.png" movil alt="Formulari Nuevo día de compensación amb els dies amb torn">
    <p>A <strong>Tus próximos días con turno</strong>, toqueu el dia que voleu (o escriviu la data a <strong>Fecha</strong>).</p>
    <p>Comprovau el <strong>Turno</strong>: s'omple tot sol. Si aquell dia en teniu dos, triau quin voleu compensar.</p>
    <p>La <strong>tarda</strong> (18:00–06:00) no es pot compensar en divendres, dissabte, festiu ni en un esdeveniment d'alta assistència. En un esdeveniment normal, sí. El torn de dia es pot compensar sempre que quedin prou agents.</p>
    <p>El <strong>Motivo</strong> és opcional. Toqueu <strong>Enviar</strong>.</p>
    <p>Si ja no us queden dies, l'app us diu <strong>«No te quedan días de compensación»</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="d04-pendiente.png" movil alt="Compensació pendent d'aprovació">
    <p>L'administrador i els responsables del quadrant reben un avís. Mentre està pendent, la podeu canviar amb <strong>Editar</strong> o retirar amb <strong>Retirar solicitud</strong> (sense motiu).</p>
    <p>Quan l'aproven, rebeu un avís i a <strong>Mi cuadrante</strong> aquell dia surt amb <strong>DC</strong>.</p>
</x-guia-paso>

@include('guias._agents-a-carrec')

<h2 class="guia-part">Els estats</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>Falta que l'aprovi l'administrador o un responsable del quadrant.</td></tr>
    <tr><td>Aprobada</td><td>Ja està al quadrant (DC) i s'ha descomptat del saldo.</td></tr>
    <tr><td>Rechazada</td><td>No s'ha aprovat. El motiu surt a la sol·licitud.</td></tr>
    <tr><td>Cancelada</td><td>S'ha retirat.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si sou administrador o responsable del quadrant</p>
    <ul class="mb-0">
        <li>Al formulari podeu triar un altre <strong>agent</strong> i demanar-ho <strong>en nom seu</strong>: es comproven les mateixes regles que si ho demanàs ell, queda <strong>aprovat i aplicat</strong> en guardar-ho i li arriba un avís.</li>
        <li>Si posau una compensació directament al <strong>quadrant general</strong> (canviant el dia a mà), és el mateix que demanar-la en nom seu, amb les mateixes regles (dies que li queden, mínim d'agents, altres absències…). Si en falla alguna, no es posa i us diu per què; si no, surt en aquesta llista <strong>aprovada</strong>, gasta un dia de compensació i li arriba un avís. Si aquell dia té més d'un torn, triau quin a <strong>Turno</strong>. Si la cancel·lau des de la llista, el dia del quadrant torna a com estava. Si al quadrant hi posau una altra cosa damunt (per exemple, <strong>Libre</strong>), la compensació queda cancel·lada, el torn extra que el cobria es retira si encara no està assignat i li arriba un avís.</li>
        <li>Si ja no li queden dies, l'app no la posa i us avisa: primer li heu d'augmentar els <strong>Días de compensación / año</strong> a la seva fitxa (<strong>Policías</strong>).</li>
        <li>Les vostres pròpies sol·licituds queden pendents i les podeu <strong>aprovar vosaltres mateixos</strong> quan vulgueu.</li>
    </ul>
</div>
@endsection
