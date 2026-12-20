@extends('guias._guia')

@section('guia-titulo', 'Com demanar un AP')
@section('guia-subtitulo', 'Demanar un dia d\'assumptes propis i seguir-ne l\'aprovació')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Demanar un <strong>AP</strong> (assumptes propis) per a un dels vostres torns.</li>
        <li>Saber qui l'aprova i en quin estat està.</li>
        <li>Retirar-lo si us penediu.</li>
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
    <p class="guia-caja-titulo">Bo de saber</p>
    <ul class="mb-0">
        <li>Un AP <strong>no l'ha d'acceptar cap company</strong>: només l'ha d'aprovar un responsable (el vostre, un administrador o un responsable del quadrant).</li>
        <li>Es demana amb <strong>antelació</strong>: la pantalla us diu entre quines dates el podeu demanar (ara mateix, d'entre 24 hores i 30 dies abans del torn).</li>
        <li>A la pantalla d'AP veureu <strong>quants dies us queden</strong> aquest any.</li>
        <li>Com a molt podeu tenir <strong>dos AP seguits sense treballar cap dia entremig</strong> (Art. 42 bis.3). Els lliures, festius i vacances no els separen: per exemple, AP l'1, lliures del 2 al 5 i AP el 6 compten com dos AP seguits, i un tercer el 7 ja no el deixa demanar. Perquè el tercer sí que es pugui, hi ha d'haver almenys un dia de feina abans.</li>
    </ul>
</div>

<h2 class="guia-part">Demanar l'AP</h2>

<x-guia-paso numero="1" titulo="Toqueu «AP»" img="a01-inicio.png" alt="Inici amb el botó AP">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Permisos y cambios</strong>, toqueu <strong>AP</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Pedir AP»" img="a02-lista.png" alt="Botó Pedir AP">
    <p>Veureu els vostres AP (si en teniu) i els dies que encara podeu demanar.</p>
    <p>Toqueu el botó blau <strong>Pedir AP</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Triau el dia, el torn i el motiu" img="a03-formulario.png" alt="Formulari de nou AP">
    <p>A dalt, el requadre blau us diu <strong>entre quines dates</strong> el podeu demanar avui.</p>
    <p>A <strong>Tus próximos días con turno</strong>, toqueu el dia que voleu (o escriviu la data).</p>
    <p>Comprovau el <strong>Turno</strong> (s'omple tot sol) i escriviu el <strong>Motivo</strong>.</p>
    <p>Toqueu <strong>Enviar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="a04-pendiente.png" alt="AP pendent d'aprovació">
    <p>Sortirà el missatge <strong>«Solicitud de AP enviada. Queda pendiente de aprobación»</strong>.</p>
    <p>El vostre responsable rep un avís per aprovar-lo.</p>
    <p>Mentre està pendent el podeu canviar amb <strong>Editar</strong> (es tornen a comprovar les mateixes regles) o, si us penediu, retirar-lo amb <strong>Retirar solicitud</strong>, sense posar cap motiu.</p>
    <p>Si ja està aprovat i el voleu desfer, demanau-ho a l'administrador o a un responsable del quadrant.</p>
</x-guia-paso>

<h2 class="guia-part">L'aprovació</h2>

<x-guia-paso numero="5" titulo="El responsable toca «Aprobar y aplicar»" img="a05-aprobar.png" alt="Botó Aprobar y aplicar de l'AP">
    <p>El responsable obre la sol·licitud i toca <strong>Aprobar y aplicar</strong> (o <strong>Rechazar</strong>, amb el motiu).</p>
    <p>Vosaltres no podeu aprovar el vostre propi AP.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Fet: «Aprobada»" img="a06-aprobada.png" alt="AP aprovat">
    <p>Rebeu un avís i l'estat passa a <strong>Aprobada</strong>.</p>
    <p>A <strong>Mi cuadrante</strong> aquell dia ja surt com a <strong>AP</strong>.</p>
</x-guia-paso>

<h2 class="guia-part">Els estats d'un AP</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>L'heu enviat i falta que l'aprovi un responsable.</td></tr>
    <tr><td>Aprobada</td><td>Ja està al quadrant.</td></tr>
    <tr><td>Rechazada</td><td>No s'ha aprovat. Podeu veure el motiu a la sol·licitud.</td></tr>
    <tr><td>Cancelada</td><td>S'ha retirat.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si sou administrador o responsable del quadrant</p>
    <ul class="mb-0">
        <li>Al formulari podeu triar un altre <strong>agent</strong> i demanar-ho <strong>en nom seu</strong>: es comproven les mateixes regles que si ho demanàs ell, queda <strong>aprovat i aplicat</strong> en guardar-ho i li arriba un avís.</li>
        <li>Si en nom d'un agent surt l'error de <strong>«No se pueden juntar más de 2 AP»</strong>, apareix el camp <strong>Registrar igualmente: justificación</strong>: escriviu-hi per què i tornau a tocar <strong>Registrar y aprobar</strong>. La justificació queda guardada a la sol·licitud. La resta de regles es comproven igual.</li>
        <li>Les vostres pròpies sol·licituds queden pendents i les podeu <strong>aprovar vosaltres mateixos</strong> quan vulgueu.</li>
    </ul>
</div>
@endsection
