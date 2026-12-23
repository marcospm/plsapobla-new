@extends('guias._guia')

@section('guia-titulo', 'Com comunicar una prolongació')
@section('guia-subtitulo', 'Quan us heu hagut de quedar més temps en acabar el torn')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Comunicar el temps que us heu quedat <strong>després d'acabar el torn</strong>.</li>
        <li>Saber fins quan ho podeu fer i qui ho aprova.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>Seguiu els passos en ordre.</li>
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
    </ol>
</div>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">Hi ha un termini</p>
    <p class="mb-0">La prolongació es comunica <strong>quan el torn ja s'ha fet</strong> i <strong>dins les hores següents al seu final</strong> (per defecte, 6 hores; la xifra exacta surt a la pantalla). Passat el termini, l'app no la deixa enviar i l'ha de posar l'administrador o un responsable del quadrant.</p>
</div>

<h2 class="guia-part">Comunicar-la</h2>

<x-guia-paso numero="1" titulo="Toqueu «Prolongación»" img="p01-inicio.png" alt="Inici amb el botó Prolongación">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Refuerzos y horas</strong>, toqueu <strong>Prolongación</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Reportar»" img="p02-lista.png" movil alt="Pantalla Prolongación de jornada amb el botó Reportar">
    <p>Veureu les vostres prolongacions i el seu estat. Toqueu <strong>Reportar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Omplir-la i toqueu «Guardar»" img="p03-formulario.png" movil alt="Formulari Comunicar prolongación">
    <p>El requadre blau us diu <strong>per a quins torns encara sou a temps</strong> i fins a quina hora.</p>
    <p>Posau la <strong>Fecha del turno prolongado</strong> i el <strong>Turno</strong>.</p>
    <p>A <strong>Horas</strong> i <strong>Minutos</strong>, el temps que us heu quedat de més. Escriviu el <strong>Motivo</strong> (per exemple, «Detingut al final del torn»).</p>
    <p>Toqueu <strong>Guardar</strong>.</p>
    <p>El torn més la prolongació no poden passar de la jornada màxima seguida (16 hores, o la de l'excepció que hi hagi aquells dies).</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="p04-pendiente.png" movil alt="Prolongació pendent d'aprovació">
    <p>L'administrador i els responsables del quadrant reben un avís i un d'ells l'aprova o la rebutja. Vosaltres no podeu aprovar la vostra (l'administrador i els responsables del quadrant sí que poden aprovar la seva).</p>
    <p>En aprovar-la, qui l'aprova marca la casella <strong>Cuenta para horas extra</strong> si ha de comptar per a les hores extra. <strong>Per defecte no hi compta.</strong> A la prolongació aprovada surt si compta o no.</p>
    <p>Mentre està pendent, la podeu corregir amb <strong>Editar</strong> o retirar amb <strong>Retirar solicitud</strong> (sense motiu).</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Per a què serveix</p>
    <ul class="mb-0">
        <li>Les prolongacions aprovades <strong>només</strong> compten com a <strong>hores de cobertura</strong> a la <strong>Prioridad horas extra</strong> si qui l'aprova ha marcat <strong>Cuenta para horas extra</strong>.</li>
        <li>També surten als <strong>Reportes</strong>.</li>
        <li>L'administrador o un responsable del quadrant també pot posar-vos una prolongació directament. En aquest cas rebeu un avís.</li>
        <li>Si sou administrador o responsable del quadrant, a <strong>Prolongación</strong> teniu el botó <strong>Asignar</strong>: triau l'<strong>Agente</strong> i la registrau en nom seu (de qualsevol agent). Queda aprovada en guardar-la i li arriba un avís.</li>
    </ul>
</div>

@include('guias._agents-a-carrec')

<h2 class="guia-part">Els estats</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>Falta que l'aprovi l'administrador o un responsable del quadrant.</td></tr>
    <tr><td>Aprobada</td><td>Ja compta a les vostres hores.</td></tr>
    <tr><td>Rechazada</td><td>No s'ha aprovat. El motiu surt a la sol·licitud.</td></tr>
    <tr><td>Cancelada</td><td>S'ha retirat.</td></tr>
</table>
@endsection
