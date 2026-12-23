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
        <li>Un AP <strong>no l'ha d'acceptar cap company</strong>: només l'ha d'aprovar l'administrador o un responsable del quadrant.</li>
        <li>Es demana amb <strong>antelació</strong>: la pantalla us diu entre quines dates el podeu demanar (ara mateix, d'entre 24 hores i 30 dies abans del torn). Si és <strong>urgent</strong> i no arribau a l'antelació mínima, posau-vos en contacte amb l'administrador o un responsable del quadrant: ells el poden registrar sense antelació mínima.</li>
        <li>A la pantalla d'AP veureu <strong>quants dies us queden</strong>. Amb el botó <strong>Días por año</strong> veureu els gastats i els que us queden de cada any, per saber si encara en teniu de l'any passat.</li>
    </ul>
</div>

<h2 class="guia-part">Demanar l'AP</h2>

<x-guia-paso numero="1" titulo="Toqueu «AP»" img="a01-inicio.png" alt="Inici amb el botó AP">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Permisos y cambios</strong>, toqueu <strong>AP</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Pedir AP»" img="a02-lista.png" alt="Botó Pedir AP">
    <p>Veureu els vostres AP (si en teniu), amb l'any dels dies que gasten (<strong>Año de los AP</strong>), i els dies que encara podeu demanar.</p>
    <p>Toqueu el botó blau <strong>Pedir AP</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Triau el dia, el torn i el motiu" img="a03-formulario.png" alt="Formulari de nou AP">
    <p>A dalt, el requadre blau us diu <strong>entre quines dates</strong> el podeu demanar avui.</p>
    <p>A <strong>Tus próximos días con turno</strong>, toqueu el dia que voleu (o escriviu la data).</p>
    <p>Comprovau el <strong>Turno</strong> (s'omple tot sol) i escriviu el <strong>Motivo</strong>.</p>
    <p>A <strong>Año de los AP</strong> triau de quin any són els dies d'AP que gastau: surt l'any del dia triat, però si us en queda algun de l'any anterior, triau aquell any.</p>
    <p>Toqueu <strong>Enviar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="a04-pendiente.png" alt="AP pendent d'aprovació">
    <p>Sortirà el missatge <strong>«Solicitud de AP enviada. Queda pendiente de aprobación»</strong>.</p>
    <p>L'administrador i els responsables del quadrant reben un avís per aprovar-lo.</p>
    <p>Mentre està pendent el podeu canviar amb <strong>Editar</strong> (es tornen a comprovar les mateixes regles) o, si us penediu, retirar-lo amb <strong>Retirar solicitud</strong>, sense posar cap motiu.</p>
    <p>Si ja està aprovat i el voleu desfer, demanau-ho a l'administrador o a un responsable del quadrant.</p>
</x-guia-paso>

<h2 class="guia-part">L'aprovació</h2>

<x-guia-paso numero="5" titulo="El responsable del quadrant toca «Aprobar y aplicar»" img="a05-aprobar.png" alt="Botó Aprobar y aplicar de l'AP">
    <p>L'administrador o un responsable del quadrant obre la sol·licitud i toca <strong>Aprobar y aplicar</strong> (o <strong>Rechazar</strong>, amb el motiu).</p>
    <p>Vosaltres no podeu aprovar el vostre propi AP.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Fet: «Aprobada»" img="a06-aprobada.png" alt="AP aprovat">
    <p>Rebeu un avís i l'estat passa a <strong>Aprobada</strong>.</p>
    <p>A <strong>Mi cuadrante</strong> aquell dia ja surt com a <strong>AP</strong>.</p>
</x-guia-paso>

@include('guias._agents-a-carrec')

<h2 class="guia-part">Els estats d'un AP</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>L'heu enviat i falta que l'aprovi l'administrador o un responsable del quadrant.</td></tr>
    <tr><td>Aprobada</td><td>Ja està al quadrant.</td></tr>
    <tr><td>Rechazada</td><td>No s'ha aprovat. Podeu veure el motiu a la sol·licitud.</td></tr>
    <tr><td>Cancelada</td><td>S'ha retirat.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si sou administrador o responsable del quadrant</p>
    <ul class="mb-0">
        <li>Al formulari podeu triar un altre <strong>agent</strong> i demanar-ho <strong>en nom seu</strong>: es comproven les mateixes regles que si ho demanàs ell, <strong>excepte l'antelació mínima</strong> (per a les urgències), queda <strong>aprovat i aplicat</strong> en guardar-ho i li arriba un avís.</li>
        <li>Si posau un AP directament al <strong>quadrant general</strong> (canviant el dia a mà), és el mateix que demanar-lo en nom seu, amb les mateixes regles (motiu, antelació, dies que li queden, mínim d'agents…). Si en falla alguna, no es posa i us diu per què; si no, surt en aquesta llista <strong>aprovat</strong>, gasta un dia dels seus AP i li arriba un avís. Si aquell dia té més d'un torn, triau quin a <strong>Turno</strong>; a <strong>Año de los AP</strong> podeu triar que gasti dies de l'any anterior. Si el cancel·lau des de la llista, el dia del quadrant torna a com estava. Si al quadrant hi posau una altra cosa damunt (per exemple, <strong>Libre</strong>), l'AP queda cancel·lat, el torn extra que el cobria es retira si encara no està assignat i li arriba un avís.</li>
        <li>Si ja no li queden AP, l'app no el posa i us avisa: primer li heu d'augmentar el cupo d'AP d'aquell any a la seva fitxa (<strong>Policías</strong>).</li>
        <li>Dins un AP, amb <strong>Cambiar año</strong> podeu canviar de quin any són els dies que gasta, també si ja està aprovat (per exemple, un AP de l'any passat que es fa ara). Es comprova que n'hi quedin d'aquell any. No toca el quadrant.</li>
        <li>A <strong>Policías</strong> veis quants AP duu i quants n'hi queden a cada agent de cada any. Els responsables del quadrant ho poden consultar; les fitxes només les canvia l'administrador.</li>
        <li>Les vostres pròpies sol·licituds queden pendents i les podeu <strong>aprovar vosaltres mateixos</strong> quan vulgueu.</li>
    </ul>
</div>
@endsection
