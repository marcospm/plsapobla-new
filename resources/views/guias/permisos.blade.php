@extends('guias._guia')

@section('guia-titulo', 'Com demanar un permís')
@section('guia-subtitulo', 'Permisos per família, trasllat, exàmens… amb el document que ho justifica')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Demanar un <strong>permís</strong> d'un o més dies i triar-ne el <strong>tipus</strong>.</li>
        <li>Adjuntar el <strong>document</strong> que el justifica (o explicar per què no en teniu).</li>
        <li>Saber quan ja surt al quadrant.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>Seguiu els passos en ordre.</li>
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
    </ol>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Els permisos no gasten dies</p>
    <p class="mb-0">Un permís no descompta dies d'AP, de vacances ni de compensació. No cal antelació i es pot demanar per a dies ja passats.</p>
</div>

<h2 class="guia-part">Demanar el permís</h2>

<x-guia-paso numero="1" titulo="Toqueu «Permisos»" img="g01-inicio.png" alt="Inici amb el botó Permisos">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Permisos y cambios</strong>, toqueu <strong>Permisos</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Pedir permiso»" img="g02-lista.png" movil alt="Llista de permisos amb el botó Pedir permiso">
    <p>Veureu els permisos que ja heu demanat. Toqueu <strong>Pedir permiso</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Triau el tipus, les dates i el document" img="g03-formulario.png" movil alt="Formulari per demanar un permís">
    <p>Triau el <strong>Tipo de permiso</strong> i posau la <strong>Fecha de inicio</strong> i la <strong>Fecha de fin</strong> (si és un sol dia, la mateixa data a les dues).</p>
    <p>A <strong>Documento que justifica el permiso</strong> adjuntau el justificant: un PDF, un Word, una foto… qualsevol arxiu.</p>
    <p>Si no teniu el document, escriviu a <strong>Si no tienes documento, explica por qué</strong> el motiu (per exemple, que encara us l'han de donar). Sense document ni motiu no es pot enviar.</p>
    <p>Toqueu <strong>Enviar</strong>. El període ha de tenir algun dia de servei. Si no, l'app us diu <strong>«No tienes turnos de trabajo asignados en ese periodo.»</strong></p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda pendent: el podeu corregir" img="g04-pendiente.png" movil alt="Permís pendent amb el document adjunt">
    <p>Mentre està pendent podeu tocar <strong>Editar</strong> per canviar el tipus, les dates o el document, o <strong>Retirar solicitud</strong> per retirar-lo.</p>
    <p>A la llista de <strong>Permisos</strong>, amb <strong>Tipo</strong> podeu veure només els d'un tipus (per exemple, <strong>Consulta médica</strong>).</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="El responsable del quadrant l'aprova o el denega">
    <p>L'administrador o un responsable del quadrant el revisa. Si l'aprova, rebeu un avís i a <strong>Mi cuadrante</strong> aquells dies surten amb una <strong>P</strong>.</p>
    <p>Si el denega, us ha de dir per què: el motiu surt a la sol·licitud.</p>
</x-guia-paso>

@include('guias._agents-a-carrec')

<h2 class="guia-part">Els estats d'un permís</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>L'heu enviat i falta que l'aprovi l'administrador o un responsable del quadrant. El podeu editar.</td></tr>
    <tr><td>Aprobada</td><td>Ja està al quadrant (P).</td></tr>
    <tr><td>Rechazada</td><td>No s'ha aprovat. El motiu surt a la sol·licitud.</td></tr>
    <tr><td>Cancelada</td><td>S'ha retirat.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si sou administrador o responsable del quadrant</p>
    <ul class="mb-0">
        <li>A <strong>Permisos</strong> teniu el botó <strong>Tipos de permiso</strong>: hi podeu afegir tipus (<strong>Añadir tipo</strong>), canviar-los el nom (<strong>Guardar nombre</strong>) i eliminar-los (<strong>Eliminar</strong>). Un tipus que ja té permisos no es pot eliminar, només canviar-li el nom.</li>
        <li>Al formulari podeu triar un altre <strong>Agent</strong> i demanar-lo en nom seu: el document no és obligatori, queda <strong>aprovat i aplicat</strong> en guardar-ho i li arriba un avís.</li>
        <li>També el podeu posar des del <strong>quadrant general</strong> (<strong>Ajustar días a mano</strong>, opció <strong>Permiso</strong>, triant el tipus): és el mateix que registrar-lo en nom seu, sense document.</li>
        <li>Els dies de permís compten per a la dotació mínima com qualsevol absència, però no impedeixen aprovar-lo.</li>
        <li>A la llista de <strong>Permisos</strong> veis els de tothom i amb <strong>Tipo</strong> els podeu filtrar per tipus.</li>
        <li>Els permisos surten a l'informe <strong>Permisos, ausencias y cambios</strong>, que es pot imprimir. Si hi marcau <strong>Permiso</strong>, a <strong>Tipos de permiso</strong> surten tots els tipus marcats: desmarcau els que no vulgueu (o <strong>Ninguno</strong> i triau-ne només un).</li>
    </ul>
</div>
@endsection
