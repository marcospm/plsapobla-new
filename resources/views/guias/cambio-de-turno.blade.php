@extends('guias._guia')

@section('guia-titulo', 'Com demanar un canvi de torn')
@section('guia-subtitulo', 'Demanar-lo a un company, acceptar-lo i aprovar-lo')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Demanar a un company que us canviï un torn per un dels seus.</li>
        <li>Saber què ha de fer el company per acceptar-lo.</li>
        <li>Saber qui l'aprova i quan surt al quadrant.</li>
        <li>Saber en quin estat està la vostra sol·licitud.</li>
        <li>Si sou administrador o responsable del quadrant: fer un canvi a mà entre dos agents.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>Seguiu els passos en ordre.</li>
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
        <li>Les fotos són d'un exemple: el 103 demana un canvi al 104.</li>
    </ol>
</div>

<h2 class="guia-part">Com funciona un canvi de torn</h2>
<table class="guia-estados">
    <tr><td>1. Vosaltres</td><td>Enviau la proposta: quin torn vostre cedeu i quin torn del company rebeu.</td></tr>
    <tr><td>2. El company</td><td>L'accepta (o la rebutja).</td></tr>
    <tr><td>3. L'administrador o un responsable del quadrant</td><td>L'aprova i el canvi <strong>es posa tot sol al quadrant</strong>.</td></tr>
</table>
<p>Fins que no s'aprova (pas 3), <strong>el quadrant no canvia</strong>.</p>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bo de saber</p>
    <ul class="mb-0">
        <li>Es canvia <strong>torn per torn</strong>: un dia lliure no s'intercanvia.</li>
        <li>S'ha de demanar amb <strong>antelació</strong> (la pantalla us diu quanta: ara mateix, 72 hores).</li>
        <li>Els <strong>torns extra</strong> no es poden canviar.</li>
        <li>L'app comprova soles les regles (descans, antelació…): si alguna cosa no quadra, us ho diu i no deixa enviar-lo.</li>
    </ul>
</div>

<h2 class="guia-part">Part 1 · Demanar el canvi</h2>

<x-guia-paso numero="1" titulo="Toqueu «Cambios de turno»" img="c01-inicio.png" alt="Inici amb el botó Cambios de turno">
    <p>Entrau a l'app. A la pantalla d'<strong>Inicio</strong>, toqueu el botó <strong>Cambios de turno</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Nuevo cambio»" img="c02-lista.png" alt="Botó Nuevo cambio">
    <p>Veureu la llista dels vostres canvis de torn (si en teniu).</p>
    <p>Toqueu el botó blau <strong>Nuevo cambio</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Triau el dia que voleu cedir" img="c03-cedes.png" alt="Apartat Lo que cedes">
    <p>A l'apartat <strong>Lo que cedes</strong>, a <strong>Tus próximos días con turno</strong>, toqueu el dia que voleu canviar (també podeu escriure la data a dalt).</p>
    <p>El torn d'aquell dia s'omple tot sol a <strong>Tu turno ese día</strong>.</p>
    <p>Toqueu <strong>Sugerir cambios</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Triau el company" img="c04-sugerencias.png" alt="Llista de canvis possibles">
    <p>Sortirà la llista de <strong>canvis possibles</strong>, mes a mes: cada dia amb els companys que us poden fer el canvi complint totes les regles.</p>
    <p>Toqueu el company (i el dia) que vulgueu. S'omplirà tot sol l'apartat <strong>Lo que recibes</strong>.</p>
    <div class="guia-caja guia-info">
        <p class="guia-caja-titulo">Bo de saber</p>
        <p>Si ja ho heu parlat amb un company, també podeu omplir <strong>Lo que recibes</strong> a mà: company, dia i torn.</p>
    </div>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Revisau i toqueu «Enviar propuesta»" img="c05-recibes.png" alt="Apartat Lo que recibes amb Enviar propuesta">
    <p>Comprovau el <strong>company</strong>, el <strong>dia</strong> i el <strong>torn</strong> que rebeu.</p>
    <p>Si voleu, escriviu un <strong>motiu</strong> (és opcional).</p>
    <p>Toqueu <strong>Enviar propuesta</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Ja està enviada" img="c06-enviada.png" alt="Sol·licitud enviada, pendent del company">
    <p>Sortirà el missatge <strong>«Solicitud de cambio enviada a tu compañero»</strong> i l'estat <strong>Pendiente del compañero</strong>.</p>
    <p>A baix veureu els passos: el que ja està fet surt en verd i el que falta, en gris.</p>
    <p>Al company li arriba un avís a l'app (i a Telegram, si el té configurat).</p>
</x-guia-paso>

<h2 class="guia-part">Part 2 · El company l'accepta</h2>

<x-guia-paso numero="7" titulo="El company obre el canvi" img="c07-inicio-companero.png" alt="Inici del company amb el canvi pendent">
    <p>Al company li surt a l'<strong>Inicio</strong>, a <strong>Pendiente de tu respuesta</strong>, i a la campana de dalt.</p>
    <p>Toca <strong>Cambio de turno por responder</strong> (o entra a <strong>Cambios de turno</strong>).</p>
</x-guia-paso>

<x-guia-paso numero="8" titulo="Toca «Aceptar»" img="c09-confirmar.png" alt="Confirmació per acceptar el canvi" movil>
    <p>Revisa què cedeix i què rep, i toca <strong>Aceptar</strong>. L'app li demana confirmació: torna a tocar <strong>Aceptar</strong>.</p>
    <p>Si no li va bé, toca <strong>Rechazar</strong> i escriu el motiu.</p>
    <p>Un cop acceptat, l'estat passa a <strong>Pendiente de aprobación</strong>.</p>
</x-guia-paso>

<h2 class="guia-part">Part 3 · L'administrador o un responsable del quadrant l'aprova</h2>

<x-guia-paso numero="9" titulo="El responsable del quadrant toca «Aprobar y aplicar»" img="c11-aprobar.png" alt="Botó Aprobar y aplicar">
    <p>El pot aprovar <strong>qualsevol administrador o responsable del quadrant</strong>. Els supervisors en reben el mateix avís i el veuen igual, a <strong>Inicio</strong> i a <strong>Cambios de turno</strong>, però no el poden aprovar ni rebutjar. Amb <strong>Marcar como leída</strong> deixa de sortir-los a Inicio; el canvi continua a la llista.</p>
    <p>Abans d'aprovar-lo, la pantalla ensenya <strong>com quedarà</strong>: què <strong>cedeix</strong> i què <strong>rep</strong> cada agent, el seu quadrant aquells dies (<strong>Ahora</strong> i <strong>Quedará</strong>), quants policies hi haurà a cada torn i si es compleixen les regles.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/c11b-resumen.png') }}" alt="Resum de com queda el canvi per a un agent" loading="lazy"></figure>
    <p>Toca <strong>Aprobar y aplicar</strong> i el canvi <strong>es posa tot sol al quadrant</strong> dels dos.</p>
</x-guia-paso>

<x-guia-paso numero="10" titulo="Fet: «Aprobado y aplicado»" img="c12-aprobada.png" alt="Canvi aprovat i aplicat">
    <p>Els dos rebeu un avís. A la sol·licitud surt l'estat <strong>Aprobado y aplicado</strong>, amb els tres passos en verd i qui l'ha aprovat.</p>
    <p>A <strong>Mi cuadrante</strong> ja veureu el torn nou.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si sou responsable del quadrant</p>
    <p>Si el canvi és vostre (l'heu demanat vosaltres o us l'han demanat a vosaltres), primer l'<strong>acceptau com a agent</strong> i després el podeu <strong>aprovar com a mando</strong> amb <strong>Aprobar y aplicar</strong>. No cal esperar ningú més.</p>
</div>

<h2 class="guia-part">Part 4 · Canvi a mà entre dos agents (administrador i responsable del quadrant)</h2>

<x-guia-paso numero="11" titulo="Toqueu «Cambio manual entre dos agentes»" img="c13-manual.png" alt="Formulari del canvi manual entre dos agents">
    <p>L'administrador i els responsables del quadrant tenen aquest botó a <strong>Cambios de turno</strong>, al costat de <strong>Nuevo cambio</strong>.</p>
    <p>Triau el <strong>Primer agente</strong> i el <strong>Segundo agente</strong>, i de cadascun el dia i el torn que cedeix. Si voleu, escriviu un motiu.</p>
    <p>Toqueu <strong>Revisar el cambio</strong>. L'app comprova les <strong>mateixes regles</strong> que si ho demanassin ells (antelació, descans, jornada, mínims de plantilla, absències…): si alguna no es compleix, us ho diu i no el deixa fer.</p>
</x-guia-paso>

<x-guia-paso numero="12" titulo="Confirmau-lo" img="c14-confirmar-manual.png" alt="Pantalla per confirmar el canvi manual">
    <p>Surt la pantalla <strong>¿Confirmas este cambio de turno?</strong> amb el que farà cadascú. Encara no s'ha guardat res.</p>
    <p>Toqueu <strong>Confirmar el cambio</strong>: queda <strong>aprovat i aplicat al quadrant</strong> al moment i els dos agents reben un avís. Amb <strong>Volver y corregir</strong> tornau al formulari.</p>
</x-guia-paso>

<h2 class="guia-part">Els estats d'un canvi</h2>
<table class="guia-estados">
    <tr><td>Pendiente del compañero</td><td>L'heu enviat i el company encara no ha contestat.</td></tr>
    <tr><td>Pendiente de aprobación</td><td>El company l'ha acceptat; falta que l'aprovi l'administrador o un responsable del quadrant.</td></tr>
    <tr><td>Aprobado y aplicado</td><td>Ja està al quadrant.</td></tr>
    <tr><td>Rechazado</td><td>El company no l'ha acceptat o l'administrador o un responsable del quadrant no l'ha aprovat. Podeu veure el motiu.</td></tr>
    <tr><td>Cancelado</td><td>S'ha retirat abans d'aplicar-se.</td></tr>
    <tr><td>Deshecho</td><td>Estava aplicat i s'ha desfet: el quadrant ha tornat a com estava.</td></tr>
</table>

<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">I si us penediu?</p>
    <ul class="mb-0">
        <li>Mentre està <strong>pendent</strong>, qui l'ha demanat el pot retirar amb <strong>Retirar solicitud</strong>. El company, un cop l'ha acceptat, el pot cancel·lar amb <strong>Cancelar solicitud</strong>.</li>
        <li>Un cop <strong>aprovat</strong>, ja no el podeu desfer vosaltres: demanau-ho a l'administrador o a un responsable del quadrant.</li>
    </ul>
</div>
@endsection
