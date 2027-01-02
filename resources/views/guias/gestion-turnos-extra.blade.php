{{--
    Guía de «Gestión» de turnos extra, solo para el administrador y los responsables del cuadrante. No sale en el índice de
    guías: se abre con el botón de la portada de Gestión (GuiaController::gestionTurnosExtra). Capturas de ordenador (t01…).
--}}
@extends('guias._guia')

@section('guia-titulo', 'Cómo gestionar los turnos extra')
@section('guia-subtitulo', 'Publicar, esperar y repartir, paso a paso. Solo para administradores y responsables del cuadrante')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">La idea, en tres pasos</p>
    <ol>
        <li><strong>Publicar:</strong> la app te dice en qué turnos faltan policías. Tú eliges cuáles publicas y hasta cuándo se pueden apuntar.</li>
        <li><strong>Esperar:</strong> los agentes se apuntan. Normalmente no tienes que hacer nada.</li>
        <li><strong>Repartir:</strong> cuando acaba el plazo, la app te dice a quién le toca y tú asignas. Cada plazo se reparte por separado.</li>
    </ol>
    <p class="mb-0">Ten claro que <strong>apuntarse no es tener el turno</strong>. El agente solo lo tiene cuando tú se lo asignas en el paso 3.</p>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ul class="mb-0">
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>. Toca la foto para verla más grande.</li>
        <li>Las fotos son de ordenador: en el móvil están los mismos botones, uno debajo del otro.</li>
        <li>En cada paso hay un recuadro con lo que <strong>puedes</strong> y lo que <strong>no puedes</strong> hacer.</li>
    </ul>
</div>

<h2 class="guia-part">Antes de empezar</h2>

<x-guia-paso numero="1" titulo="Entra en «Gestión»" img="t01-gestion.png" ancha alt="Pantalla Turnos extra con la pestaña Gestión marcada">
    <p>En <strong>Inicio</strong>, toca <strong>Turnos extra</strong>. Arriba hay dos pestañas:</p>
    <ul>
        <li><strong>Mis turnos extra:</strong> lo tuyo, como agente (apuntarte y ordenar).</li>
        <li><strong>Gestión:</strong> lo de todos. Es la que explica esta guía.</li>
    </ul>
    <p>Si tu usuario no hace turnos, no hay pestañas: entras directamente en la gestión.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Mira por dónde tienes que empezar" img="t02-pasos.png" ancha alt="Los tres pasos de la gestión con lo que toca hacer marcado">
    <p>Salen los <strong>tres pasos</strong>, cada uno con lo que hay pendiente. El que tienes que hacer primero lleva la etiqueta <strong>Empieza por aquí</strong>.</p>
    <p>Si hay turnos por repartir, la app te manda primero al paso 3; si no, al paso 1. Cuando sale <strong>Todo al día</strong>, no tienes que hacer nada.</p>
</x-guia-paso>

<h2 class="guia-part">Paso 1 de la app: Publicar</h2>

<x-guia-paso numero="3" titulo="Si quieres, mira por qué faltan policías" img="t03-desglose.png" ancha alt="Ventana Desglose con los motivos y los turnos">
    <p>Toca <strong>Desglose</strong>. Salen los motivos (vacaciones, AP, baja…) con cuántos policías faltan. Toca un motivo para ver los meses, y un mes para ver los turnos y quién falta. Con <strong>Por mes</strong> se agrupa primero por meses.</p>
    <p>Es solo para consultar: aquí no se publica ni se cambia nada.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Marca los turnos que quieres publicar" img="t04-marcar.png" ancha alt="Lista de turnos por publicar con las casillas y el botón Continuar">
    <p>Toca <strong>Publicar turnos</strong> y elige el mes. Cada línea dice el día, el turno, cuántos policías hay, quién falta y cuántas plazas se publicarán.</p>
    <p>Marca los que quieras, o <strong>Seleccionar todos los de…</strong> para marcar todo el mes. Después toca <strong>Continuar</strong>. Todavía no se ha publicado nada.</p>
</x-guia-paso>
<x-guia-si-no>
    <x-slot:si>
        <li>Marcar turnos de <strong>varios meses</strong> a la vez: lo que has marcado se conserva cuando cambias de mes.</li>
        <li>Publicar solo algunos y dejar los demás para más adelante.</li>
        <li>Cambiar las plazas o el motivo de un turno antes de publicarlo, con <strong>Cambiar datos</strong>.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Publicar desde aquí un turno que <strong>ya tiene el mínimo</strong> de policías: no sale en la lista, aunque alguien esté de vacaciones. Si lo quieres, publícalo a mano (paso 14).</li>
        <li>Hacer una <strong>segunda convocatoria</strong> del mismo día y turno. Si ya hay una y faltan más plazas, abre su ficha, toca <strong>Editar</strong> y sube las <strong>Plazas</strong>.</li>
        <li>Publicar un turno que ya ha empezado.</li>
    </x-slot:no>
</x-guia-si-no>

<x-guia-paso numero="5" titulo="Elige el plazo y publica" img="t05-plazo.png" ancha alt="Elección del plazo con el resumen y el botón Publicar">
    <p>Elige hasta cuándo se pueden apuntar: <strong>3 días</strong>, <strong>1 semana</strong>, <strong>10 días</strong>, o los días que quieras en <strong>O escribe los días</strong>, contados <strong>desde hoy</strong> o <strong>antes del turno</strong>. La fecha de <strong>Apuntarse hasta</strong> se rellena sola y también la puedes cambiar a mano.</p>
    <p>Lee el resumen <strong>Vas a publicar</strong> y, si es correcto, toca el botón <strong>Publicar</strong>. Si te has equivocado de turnos, toca <strong>Cambiar los turnos marcados</strong>.</p>
</x-guia-paso>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Únete al plazo de los turnos que ya están abiertos</p>
    <p>Los turnos que acaban <strong>el mismo día</strong> son un mismo plazo: cada agente los ordena en una sola lista, dice un solo número y se reparten juntos. Los de días distintos llevan <strong>listas separadas</strong> y se reparten aparte.</p>
    <p>Si ya hay otros turnos abiertos, arriba sale <strong>Unirse a un plazo ya abierto</strong>, con cada plazo y cuántos turnos tiene. Toca uno y la fecha se rellena sola. Solo salen los que acaban antes de que empiece el turno. Debajo de la fecha, la app te dice si se une a un plazo abierto o empieza uno nuevo.</p>
    <p>Si puedes, <strong>júntalos en el mismo plazo</strong>: es más fácil para los agentes y haces un solo reparto. Si el turno corre prisa, ponle un plazo más corto: tendrá su propia lista y lo podrás repartir antes, sin tocar los demás.</p>
</div>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">Al publicar se avisa a toda la plantilla</p>
    <p>Repásalo bien antes. Si publicas varios turnos juntos, la plantilla recibe <strong>un solo aviso</strong>. Si los publicas de uno en uno, recibe uno por cada turno: es mejor publicarlos todos de una vez.</p>
</div>
<x-guia-si-no>
    <x-slot:si>
        <li>Poner un plazo corto (de unas horas) si el turno corre prisa. Se reparte aparte de los demás.</li>
        <li>Cambiar el plazo después de publicar (paso 7).</li>
    </x-slot:si>
    <x-slot:no>
        <li>Publicar un turno sin plazo: es obligatorio, porque el reparto se hace cuando acaba.</li>
        <li>Poner un plazo que ya ha pasado o que acabe después de empezar el turno.</li>
        <li>Poner plazos diferentes en una misma publicación: todos los turnos marcados llevan el mismo. Si los quieres diferentes, publícalos en dos veces.</li>
    </x-slot:no>
</x-guia-si-no>

<h2 class="guia-part">Paso 2 de la app: Esperar a que se apunten</h2>

<x-guia-paso numero="6" titulo="Mira quién se ha apuntado" img="t06-abiertos.png" ancha alt="Turnos abiertos con los apuntados y los botones de cada turno">
    <p>Toca <strong>Ver apuntados</strong>. En <strong>Turnos abiertos</strong> está cada turno publicado, con las plazas libres, hasta cuándo se pueden apuntar y cuántos agentes se han apuntado. Toca el número de apuntados para ver quiénes son.</p>
    <p>Cuando acaba el plazo, el turno pasa <strong>solo</strong> al paso 3, <strong>Repartir</strong>. La app no reparte: lo tienes que hacer tú.</p>
</x-guia-paso>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">¿Hay gente suficiente?</p>
    <p>Cada turno lleva una señal, y arriba de la lista tienes cuántos hay de cada una:</p>
    <ul>
        <li><strong>✓ Gente suficiente</strong> (verde): hay apuntados que pueden hacerlo para todas las plazas.</li>
        <li><strong>! Puede faltar gente</strong> (naranja): hay apuntados, pero también cuentan para otros turnos. Por ejemplo, el mismo agente está en dos turnos que no puede hacer a la vez, o en más de los que quiere.</li>
        <li><strong>✕ Falta 1 agente</strong> (rojo): no hay bastantes apuntados para las plazas que quedan.</li>
    </ul>
    <p>No se cuenta a quien ya no puede hacerlo ni a quien ya tiene los turnos que quería. Es una orientación: la señal cambia sola si se apunta o se quita alguien, y no asigna nada.</p>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Quién no ha dicho cuántos turnos quiere</p>
    <p>Si un agente está apuntado a más de un turno del mismo plazo y no ha contestado con cuántos se conforma, arriba sale un aviso con su número para que se lo puedas recordar; si hay varios plazos abiertos, dice en cuál le falta. En cada turno, al lado de los apuntados, pone cuántos están <strong>sin contestar</strong>; al tocar el número de apuntados ves quién es: <strong>No ha dicho cuántos quiere</strong>. El mismo aviso sale arriba en <strong>Repartir</strong>. La app no le avisa desde aquí. Cuando contesta, desaparece solo; mientras no lo haga, se cuenta que los quiere todos.</p>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">El aviso «Ojo: se acercan y siguen sin asignar»</p>
    <p>Sale cuando a un turno abierto le faltan pocos días y todavía no está asignado. Puedes esperar a que acabe el plazo o tocar <strong>Cerrar este plazo</strong> para repartir antes todos sus turnos. Si solo te corre prisa ese, ponle antes un plazo más corto con <strong>Cambiar plazo</strong>. Los días se cambian al final de esta pantalla, en <strong>Avisar de los turnos sin asignar desde estos días antes</strong>: el cambio vale para todos los que gestionan, y con un 0 no se avisa.</p>
</div>

<x-guia-paso numero="7" titulo="Cambia el plazo o ciérralo" img="t07-cambiar-plazo.png" ancha alt="Formulario Cambiar el plazo de un turno abierto">
    <p>Los turnos están agrupados por plazo: toca arriba uno de los botones <strong>Se cierra el…</strong> para ver los suyos. En azul sale el que estás viendo.</p>
    <p><strong>Cambiar plazo:</strong> elige los días o la fecha nueva y toca <strong>Guardar el plazo</strong>. Sirve para alargarlo o para acortarlo. Para cambiar más de un turno de ese plazo, márcalos y usa el botón de la barra de abajo; si pasas a otro plazo, se quitan las marcas. A los apuntados les llega un aviso.</p>
    <ul>
        <li>Si mueves <strong>el plazo entero</strong> a un día en que no acaba ningún otro, los agentes conservan su orden y su número.</li>
        <li>Si mueves <strong>solo algunos turnos</strong>, o los pasas a un día en que ya acaba otro plazo, entran en la otra lista <strong>sin ordenar</strong> y a los apuntados se les vuelve a preguntar con cuántos se conforman de ese plazo.</li>
    </ul>
    <p><strong>Cerrar este plazo:</strong> acaba en ese momento, <strong>con todos sus turnos</strong>, y pasan a <strong>Repartir</strong>. Los demás plazos no se tocan. La app te pide que lo confirmes. Desde entonces los agentes ya no pueden cambiar ni su orden ni su número de ese plazo.</p>
    <p>En <strong>Historial de plazos</strong>, al final de la lista, está quién cerró o cambió cada plazo y cuándo, y cómo tenía su lista cada agente al cerrarse. Te sirve si alguien pregunta por un reparto.</p>
</x-guia-paso>
<x-guia-si-no>
    <x-slot:si>
        <li>Volver a abrir un turno con el plazo acabado: está en <strong>Con el plazo ya terminado</strong>, al final de la lista. Toca <strong>Cambiar plazo</strong>. Nunca vuelve al plazo que ya se cerró.</li>
        <li>Cambiar el plazo sin perder a nadie: los apuntados siguen apuntados.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Cerrar <strong>solo un turno</strong> de un plazo: se cierra entero. Si uno corre prisa, cámbialo antes a un plazo más corto.</li>
        <li>Cerrar dos plazos a la vez, ni cerrarlo poniendo una fecha que ya ha pasado.</li>
        <li>Confiar en que toda la plantilla lo sabrá: cuando cambias o cierras un plazo, <strong>solo se avisa a los apuntados</strong>. Si quieres que todos lo sepan, usa <strong>Avisar de nuevo a la plantilla</strong> (paso 12).</li>
        <li>Poner un plazo posterior al comienzo del turno.</li>
    </x-slot:no>
</x-guia-si-no>

<x-guia-paso numero="8" titulo="Mira quién puede y apunta a un agente" img="t08-apuntar.png" ancha alt="Lista Quién puede hacerlo de un turno abierto, con los que pueden apuntarse y los que no">
    <p>En un turno abierto, toca <strong>Quién puede hacerlo</strong>. Debajo sale la lista: <strong>Pueden apuntarse</strong>, por orden de prioridad y con sus horas extra del año, y <strong>No pueden</strong>, cada uno con su razón. En el teléfono, toca <strong>No pueden</strong> para ver las razones y <strong>Cerrar lista</strong> para recogerla.</p>
    <p>Si un agente te pide que lo apuntes, toca <strong>Apuntar</strong> al lado de su número y confírmalo. Recibe un aviso, que también le pide que vuelva a decir con cuántos turnos se conforma, si ya lo había dicho.</p>
</x-guia-paso>
<x-guia-si-no>
    <x-slot:si>
        <li>Hacerlo mientras el plazo está abierto. Queda apuntado igual que si lo hubiera hecho él, y él mismo se puede quitar.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Saltarte las reglas: no puedes apuntar a quien ese día ya hace ese turno, está de vacaciones, AP o baja, o haría demasiadas horas seguidas. La app te dice el motivo.</li>
        <li>Darle el turno así: solo está <strong>apuntado</strong>, y no tiene ninguna ventaja en el reparto.</li>
        <li>Apuntarlo con el plazo acabado. Primero lo tienes que volver a abrir.</li>
    </x-slot:no>
</x-guia-si-no>

<h2 class="guia-part">Paso 3 de la app: Repartir</h2>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Cómo decide la app a quién le toca</p>
    <ol>
        <li><strong>Plazo a plazo:</strong> se reparten juntos los turnos del <strong>mismo plazo</strong>, aunque sean de meses distintos. Si han acabado dos plazos, son dos repartos: arriba sale un botón por cada uno, y se empieza por el que antes acabó. Solo si hay turnos de dos años (diciembre y enero) salen en dos repartos, porque las horas empiezan de cero cada 1 de enero.</li>
        <li><strong>Por prioridad:</strong> va siempre primero quien tiene <strong>menos horas</strong> ese año (turnos extra, otros municipios, prolongaciones y horas de servicios especiales). Si empatan, quien tiene más antigüedad; después, el número de agente más bajo; y después, quien no está en prácticas.</li>
        <li><strong>De uno en uno:</strong> cada turno que asignas suma sus horas y la lista se vuelve a ordenar. A un mismo agente le pueden tocar dos seguidos si sigue teniendo menos horas. De los turnos de repartos anteriores solo cuentan las horas.</li>
        <li><strong>Hasta los que quiere cada uno:</strong> cada agente dice con cuántos se conforma en cada plazo. En su línea sale, por ejemplo, <strong>1 asignado de 2 que quiere</strong>. Solo cuentan los de ese plazo: los de otros no restan, pero sí suman horas. Dentro de su línea, <strong>En este reparto ya tiene</strong> te dice cuáles son. Si se apunta a más turnos de ese plazo, tiene que volver a contestar. Si pone <strong>No ha dicho cuántos quiere</strong>, cuenta como que los quiere todos: pregúntale si tienes dudas. Cuando tiene los que quería, deja de tocarle y pasa a <strong>Ya tienen los turnos que querían</strong>.</li>
    </ol>
    <p class="mb-0">No tienes que calcular nada: quien sale arriba del todo con <strong>Le toca ahora</strong> es a quien le toca.</p>
</div>

<x-guia-paso numero="9" titulo="Asigna un turno a quien le toca" img="t09-repartir.png" ancha alt="Lista de agentes por orden con el primero abierto y los botones Asignar">
    <p>Toca <strong>Repartir</strong>. El agente al que le toca sale abierto, con sus turnos por orden de preferencia. El botón azul <strong>Asignar</strong> es el de su preferido.</p>
    <p>Dentro de cada agente pone <strong>por qué va en ese puesto</strong>: por las horas o, si empata, por la antigüedad.</p>
    <p>Toca <strong>Asignar</strong> y confirma. El turno entra en su cuadrante, se le suman las horas, recibe un aviso y la lista se vuelve a ordenar. Sigue con el siguiente hasta que salga <strong>Reparto terminado</strong> o no queden turnos.</p>
</x-guia-paso>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Si hay más de un plazo por repartir</p>
    <p>La mañana después de que acabe un plazo te llega un aviso si quedan turnos por repartir.</p>
    <p>Cada plazo es un reparto distinto, con el orden y el número que cada agente puso <strong>en ese plazo</strong>. Arriba, los botones <strong>Plazo que acabó el…</strong> te dejan cambiar de uno a otro. Si lo cerraste antes de tiempo, sale con la fecha que tenía. Empieza por el que antes acabó: las horas que des ahí ya cuentan para la prioridad del siguiente.</p>
    <p>No hace falta esperar a los plazos que siguen abiertos: no cambian este reparto.</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/t09b-repartos.png') }}" alt="Dos plazos por repartir, con un botón para cada uno" loading="lazy"></figure>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Si debajo de un turno pone «Ojo si le das este turno»</p>
    <p>Es un recuadro amarillo con todo lo que conviene mirar antes de dar ese turno. Puede tener un motivo o los dos:</p>
    <p><strong>Su preferencia:</strong> dándole ese turno, el agente se quedaría sin otro que <strong>prefiere</strong>: porque no puede hacer los dos (por ejemplo, la Tarde de un día y el Día del siguiente) o porque con ese ya tendría los que quería. Te dice cuál perdería y qué opción es para él. Es solo un aviso: si lo tienes claro, toca <strong>Asignar igualmente</strong>.</p>
    <p><strong>Otro agente sin turno:</strong> dándole ese turno a quien le toca, otro apuntado se quedaría sin ningún turno de este reparto, y dándole otro o dejándolo pasar no. Por ejemplo: el primero puede hacer el 10 y el 11, y el otro solo se apuntó al 10. Si al primero le puedes dar otro turno sin dejar a nadie sin nada, te dice cuál.</p>
    <p>Es solo información: no cambia a quién le toca ni te pide nada más al asignar. Si quieres dárselo al otro agente aunque no le toque, usa <strong>Asignar fuera de orden</strong> en su línea. El aviso se vuelve a calcular con cada turno que asignas, y no sale si no hay forma de que todos tengan alguno.</p>
    <p>Los mismos avisos salen en la ficha del turno.</p>
</div>
<x-guia-si-no>
    <x-slot:si>
        <li>Dar a quien le toca <strong>cualquiera de sus turnos</strong> que pueda hacer, no solo el preferido.</li>
        <li>Ver los turnos de otro agente tocando su línea, y sus horas con <strong>Ver sus horas</strong>.</li>
        <li>Dejar el reparto a medias y continuar otro día.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Repartir un turno con el plazo todavía abierto. Si corre prisa, cierra primero su plazo con <strong>Cerrar este plazo</strong> (paso 7).</li>
        <li>Repartir juntos turnos de plazos distintos.</li>
        <li>Asignar un turno a quien sale con <strong>No puede</strong>: la app dice el motivo (ya trabaja, está de vacaciones, haría demasiadas horas…).</li>
        <li>Asignar aquí un turno a alguien que <strong>no se ha apuntado</strong>. Para eso está <strong>Asignar por urgencia</strong> (paso 13).</li>
    </x-slot:no>
</x-guia-si-no>

<h3 id="proponer-reparto">Más rápido: «Proponer reparto»</h3>
<div class="guia-caja guia-info">
    <p>Encima de la lista, <strong>Proponer reparto</strong> te propone de una vez un agente para cada turno de ese plazo que hay por cubrir, con las mismas reglas, y debajo de cada turno te dice <strong>por qué le toca a ese agente</strong>. Es un <strong>borrador</strong>: míralo sin miedo, porque no asigna nada ni avisa a nadie hasta que confirmas. No es obligatorio: puedes seguir asignando de uno en uno, o asignar unos cuantos y pedir la propuesta para el resto.</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/t17-propuesta.png') }}" alt="Propuesta de reparto con el agente de cada turno y un cambio con su motivo" loading="lazy"></figure>
    <ul class="mb-0">
        <li><strong>Para cambiar un turno</strong>, elige a otro agente en su lista o <strong>Dejar sin asignar</strong>. Tu cambio se queda fijo y el resto se recalcula. Si eliges a otro agente, escribe el <strong>motivo</strong>.</li>
        <li>Si pone que un agente <strong>se queda sin turno y se puede evitar</strong>, te dice qué turno le puedes dar y quién lo tiene ahora. La propuesta no lo cambia sola: decides tú.</li>
        <li><strong>Deshacer mis cambios</strong> vuelve a la propuesta original.</li>
        <li><strong>Volver al reparto normal</strong> sale sin asignar ni guardar nada.</li>
        <li><strong>Confirmar reparto</strong> asigna todos los turnos y avisa a cada agente. Aquí no hay «Deshacer»: para corregir uno, toca <strong>Desasignar</strong> en su ficha (paso 13).</li>
    </ul>
</div>

<x-guia-paso numero="10" titulo="Si te equivocas, toca «Deshacer»" img="t10-deshacer.png" ancha alt="Mensaje de asignado con el botón Deshacer">
    <p>Después de asignar sale un mensaje con el botón <strong>Deshacer</strong>. El turno sale del cuadrante del agente, la plaza vuelve a quedar libre y él sigue apuntado.</p>
    <p>El botón solo está <strong>justo después</strong> de asignar. Si ya no está, abre la ficha del turno y toca <strong>Desasignar</strong> (paso 13): hace lo mismo.</p>
</x-guia-paso>

<x-guia-paso numero="11" titulo="Si lo tienes que hacer fuera de orden, explica por qué" img="t11-fuera-orden.png" ancha alt="Asignar fuera de orden con el turno y el motivo">
    <p>Abre la línea del agente, toca <strong>Asignar fuera de orden</strong>, elige el turno y escribe el <strong>motivo</strong> (10 caracteres como mínimo). También sirve para dar otro turno a quien ya tiene los que quería.</p>
    <p>Úsalo solo cuando haga falta: quedan registrados el motivo, quién lo ha hecho y a quién le tocaba, en el turno y en la auditoría.</p>
</x-guia-paso>

<x-guia-paso numero="12" titulo="Si un turno se queda sin nadie, vuelve a abrirlo" img="t12-reabrir.png" ancha alt="Aviso de plazas libres con un plazo nuevo y el botón Avisar de nuevo a la plantilla">
    <p>En el reparto salen en <strong>Turnos que nadie puede hacer</strong>. Toca <strong>Volver a abrir</strong>: en la ficha, pon un plazo nuevo y toca <strong>Avisar de nuevo a la plantilla</strong>. Todos vuelven a recibir el aviso para apuntarse. El turno se une al plazo que ya acabe ese día o empieza uno nuevo, nunca vuelve al que se cerró.</p>
    <p>Si solo lo pueden hacer agentes que ya tienen los que querían, sale aparte, en <strong>Turnos que solo pueden hacer agentes que ya tienen los que querían</strong>. Decides tú: vuelve a abrirlo o dáselo a uno de ellos fuera de orden (paso 11).</p>
    <p>Si no hay tiempo, usa <strong>Asignar por urgencia</strong> (paso siguiente).</p>
</x-guia-paso>

<h2 class="guia-part">Corregir un turno: la ficha</h2>

<x-guia-paso numero="13" titulo="Abre la ficha del turno" img="t13-ficha.png" ancha alt="Ficha de un turno con los asignados y los botones de gestión">
    <p>Llegas con <strong>Ver y editar</strong> o <strong>Ver</strong>. Está quién lo tiene asignado y quién se ha apuntado (por orden de prioridad). Abajo del todo están los demás botones:</p>
    <p>Mientras quedan plazas, junto a cada apuntado pone <strong>qué opción es para él</strong> este turno, entre los que tiene pendientes (por ejemplo, «Es su 5.ª opción de 7»), y cuáles prefiere antes. Si el que va delante en el orden de prioridad prefiere otros y a otro apuntado este le interesa más, sale un aviso. Es solo información: lo normal es repartir desde <strong>Repartir</strong> (paso 9).</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/t13b-preferencias.png') }}" alt="Aviso y apuntados con la opción que es este turno para cada uno" loading="lazy"></figure>    <figure class="guia-captura"><a href="{{ \App\Support\Recurso::url('images/guias/t16-ficha-botones.png') }}" target="_blank" rel="noopener" title="Ver la foto más grande"><img src="{{ \App\Support\Recurso::url('images/guias/t16-ficha-botones.png') }}" alt="Botones Asignar por urgencia, Editar y Eliminar al final de la ficha" loading="lazy"></a></figure>
    <table class="guia-estados">
        <tr><td>Desasignar</td><td>Quita el turno al agente y de su cuadrante. Él recibe un aviso; el resto, no. La plaza queda libre y él sigue apuntado.</td></tr>
        <tr><td>Intercambiar</td><td>Cambia los turnos extra de dos agentes que ya los tienen asignados. Solo sale si hay otro turno extra asignado con el que cambiar. No altera los turnos que cuentan para el número con el que se conforma cada uno.</td></tr>
        <tr><td>Asignar por urgencia</td><td>Da el turno a cualquier agente, aunque no se haya apuntado y sin seguir el orden.</td></tr>
        <tr><td>Editar</td><td>Cambia la fecha, el horario, las plazas, el motivo o el plazo. No se puede mover a un día que ya ha pasado. <strong>Se avisa a los apuntados y, si cambia la fecha o el horario, a los asignados.</strong></td></tr>
        <tr><td>Eliminar</td><td>Borra la convocatoria entera. Si alguien la tenía asignada, el turno sale de su cuadrante. <strong>Se avisa solo a los apuntados y a los asignados.</strong></td></tr>
    </table>
</x-guia-paso>
<x-guia-si-no>
    <x-slot:si>
        <li>Asignar por urgencia con el plazo todavía abierto o con el turno ya cubierto (se añade una plaza).</li>
        <li>Marcar <strong>Asignar igualmente</strong> cuando la app avisa de que el agente no cumple la jornada o el descanso, aunque sean 24 h seguidas. Es decisión y responsabilidad tuya: piénsalo antes. Queda guardado en Auditoría, con lo que avisaba la app. No sirve para quien ese día está de vacaciones, AP, compensación, baja o permiso, ni si las horas se pisan con otro servicio suyo.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Asignar por urgencia a quien no tiene cuadrante ese día o ya hace ese mismo turno.</li>
        <li>Asignar horas que se pisan con otro servicio del agente: no puede estar en dos sitios a la vez. Ni con <strong>Asignar igualmente</strong>.</li>
        <li>Asignar a quien está ausente ese día: primero cancela la ausencia y después asígnalo.</li>
        <li>Poner menos plazas que agentes asignados: primero tienes que desasignar a alguno.</li>
        <li>Cambiar la fecha o el horario si un agente asignado no puede hacer el nuevo: primero lo tienes que desasignar.</li>
        <li>Recuperar un turno eliminado: habría que volver a publicarlo, y los apuntados tendrían que volver a apuntarse.</li>
    </x-slot:no>
</x-guia-si-no>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Si una ausencia cambia después de publicar</p>
    <ul class="mb-0">
        <li><strong>Se anula la ausencia</strong> (por ejemplo, el agente ya no hace vacaciones): si la plaza de su cobertura está libre, se retira sola y se avisa a los apuntados. Si ya la tiene alguien, se avisa a quien aprueba para que decida.</li>
        <li><strong>Alguien no puede venir hoy y ya sabes quién lo cubre:</strong> no hace falta crear el turno. Al poner la baja en el cuadrante general, contesta que se cubre por urgencia y elige al agente: queda asignado como turno extra.</li>
        <li><strong>Un agente hace horas de más y no hace falta convocarlas:</strong> en el cuadrante general, toca su día y elige <strong>Añadir horas extra</strong> (si ese día libra, <strong>Ponerle a trabajar</strong> y <strong>Otras horas</strong>). Pon a qué hora empieza y termina (solo las horas de más) y el motivo. Antes de guardar ves cuántas horas haría seguidas y cuántas se suman. Queda asignado como turno extra, cuenta sus horas y le llega un aviso; a la plantilla no. En la misma pantalla las puedes <strong>Quitar</strong>.</li>
        <li><strong>Le alargas la jornada desde el cuadrante:</strong> toca su día y <strong>Cambiar turno u horario</strong>. En <strong>Otro horario</strong> pon a qué hora empieza y termina, y en <strong>Cuenta como</strong>, si es Día o Tarde. Hasta 12 h no suma. Lo que pase de 12 h se suma solo como horas extra: por ejemplo, un Día de 06:00 a 20:00 suma 2 h. Lo ves antes de guardar. Si vuelves a dejarla en 12 h o menos, o quitas el ajuste, esas horas extra desaparecen y se avisa al agente. Las prolongaciones van aparte: normalmente no cuentan.</li>
        <li><strong>El agente asignado coge la baja:</strong> cuando la baja se aprueba, la plaza vuelve a quedar libre. No se avisa a la plantilla: tienes que decidir tú si la vuelves a abrir (paso 12) o la asignas por urgencia. Si el turno era de otro municipio, te llega un aviso para que lo comuniques allí.</li>
        <li><strong>Cambias a mano en el cuadrante el día de un agente con un turno extra:</strong> si eliges <strong>Dejarlo libre</strong> se le quita el extra y la plaza queda libre. Si le cambias el horario, sigue siendo suyo y cuentan las horas nuevas. Al dejarlo libre, la misma pantalla te pide un <strong>plazo para apuntarse</strong>: ponlo, toca <strong>Abrir y avisar a la plantilla</strong> y el turno queda abierto.</li>
        <li><strong>Un agente que libra viene a trabajar:</strong> toca su día y <strong>Ponerle a trabajar</strong>. Un Día o una Tarde cuenta como turno extra. Si es un turno suyo que pasa de un día a otro, marca <strong>Un turno suyo que se mueve de otro día</strong> y elige qué día deja de trabajar: ese día queda libre y no suma horas.</li>
        <li><strong>Quieres saber si un día cuenta como horas extra:</strong> toca el día en el cuadrante general y sale arriba, por ejemplo <strong>Suma 12 h extra</strong> o <strong>No suma horas extra</strong>. Al ponerle a trabajar o cambiar su turno también lo ves en cuanto eliges, antes de guardar.</li>
        <li><strong>Un agente con un turno extra asignado quiere pedir vacaciones, AP, compensación o un permiso ese día:</strong> la app no le deja hasta que le quites el turno extra (<strong>Desasignar</strong>, en la ficha del turno).</li>
    </ul>
</div>

<h2 class="guia-part">Otros botones de la gestión</h2>

<x-guia-paso numero="14" titulo="Crear un turno a mano" img="t14-a-mano.png" ancha alt="Formulario Crear un turno extra a mano">
    <p>Debajo de los tres pasos, en <strong>Crear un turno a mano</strong>, toca <strong>Crear turno</strong>. Sirve para un refuerzo, un evento, un horario diferente o un turno de otro municipio. Son tres partes:</p>
    <ol>
        <li><strong>El turno:</strong> el municipio (ya sale <strong>Sa Pobla</strong>), la fecha, el horario (<strong>Día</strong>, <strong>Tarde</strong> u <strong>Otras horas</strong>), las plazas y el motivo.</li>
        <li><strong>¿Hasta cuándo se pueden apuntar?</strong> Lo más fácil es <strong>unirse a un plazo ya abierto</strong>. También puedes elegir los días o poner la fecha a mano, como en el paso 5.</li>
        <li><strong>Vas a publicar:</strong> lee el resumen y toca <strong>Publicar</strong>. Se avisa a la plantilla.</li>
    </ol>
    <ul>
        <li><strong>Plazas vacías:</strong> no hay límite. El turno no se cierra solo: cuando tengas suficientes, toca <strong>Marcar cubierto</strong> en la ficha.</li>
        <li><strong>Otras horas:</strong> si la hora de fin es anterior a la de inicio, el turno acaba al día siguiente. Por ejemplo, de 23:00 a 04:00.</li>
        <li><strong>Otro municipio:</strong> pon siempre la hora de <strong>inicio</strong> y la de <strong>fin</strong> (no hay Día ni Tarde). Cada turno es de un solo día: si son varios, crea uno para cada día. No entra en el cuadrante, pero en todo lo demás es igual que uno de Sa Pobla: lleva plazo, los agentes lo ordenan con los suyos, se reparte junto con los demás de su plazo y las horas cuentan para la prioridad. Lo reconocerás porque lleva el nombre del municipio.</li>
    </ul>
</x-guia-paso>

<x-guia-paso numero="15" titulo="Consultar los turnos y preparar el mensaje de WhatsApp" img="t15-consultar.png" ancha alt="Consultar turnos con Ver por agente, los filtros y el texto para WhatsApp">
    <p>Toca <strong>Consultar turnos</strong>:</p>
    <ul>
        <li><strong>Ver por agente:</strong> escribe el número o el nombre. Salen los turnos que han generado sus ausencias, los que faltan por publicar y dónde está asignado o apuntado.</li>
        <li><strong>Todos los turnos convocados:</strong> la lista completa, con filtros por estado, inscripción, fechas y agente.</li>
        <li><strong>Generar texto para WhatsApp:</strong> hace un mensaje con los turnos que deja el filtro. Puedes retocarlo y copiarlo. La app <strong>no lo envía</strong>: lo tienes que pegar tú en el grupo.</li>
    </ul>
</x-guia-paso>

@php $hojaEnApp = \App\Services\HojaHorasExtraService::activa(); @endphp
<x-guia-paso numero="16" :titulo="$hojaEnApp ? 'Repasar las hojas de horas' : 'Las hojas de horas extra, en papel'">
    @if ($hojaEnApp)
    <p>Desde que empieza el turno, el agente rellena y envía su hoja (antes la app no le deja, por si hay cambios). También llegan aquí las hojas de los <strong>servicios especiales</strong> y de las <strong>prolongaciones</strong> aprobados. En <strong>Hojas de horas por revisar</strong> las puedes ver, imprimir o descargar en PDF. Cuando la hayas tramitado, toca <strong>Procesada</strong>.</p>
    <p>Hasta entonces, el agente la puede corregir o cancelar el envío. Una vez procesada, él ya no la puede tocar: el administrador o un responsable del cuadrante la corrige en <strong>Procesadas</strong>, con <strong>Corregir</strong>.</p>
    <p>Si el agente no ha pedido solo cobrar, al procesarla la app te pide los <strong>días de compensación</strong> que le corresponden. La app no propone nada: los pones tú, en días, en <strong>horas</strong> o las dos cosas, viendo lo que lleva acumulado por horas extra. Toca <strong>Guardar días</strong>. Si lo dejas para luego, la hoja te espera en <strong>Días de compensación</strong> → <strong>Gestionar días</strong> y en <strong>Pendientes</strong>.</p>
    @else
    <p>El agente rellena la hoja en papel y te la entrega, como siempre. Cuando acaba el turno, la app le envía un aviso para recordárselo.</p>
    <p>Si le corresponden días u horas libres, añádeselos en <strong>Días de compensación</strong> → <strong>Gestionar días</strong> → <strong>Añadir o quitar días u horas</strong>, eligiendo <strong>Horas extra</strong> en <strong>Por</strong>.</p>
    @endif
    <p>En <strong>Cómputo actual horas extra</strong> ves el orden de todos los agentes con las horas que llevan este año. En <strong>Cuadrar con las ausencias</strong> está el recuento de policías que faltan y por qué.</p>
</x-guia-paso>

<h2 class="guia-part">Quién recibe un aviso cada vez</h2>
<table class="guia-estados">
    <tr><td>Publicar</td><td><strong>Toda la plantilla</strong>, menos quien publica. Un solo aviso si publicas varios turnos juntos.</td></tr>
    <tr><td>Cambiar plazo · Cerrar plazo</td><td>Solo los apuntados a esos turnos. Cuando un plazo acaba en su fecha, nadie.</td></tr>
    <tr><td>Apuntar a un agente</td><td>Solo ese agente.</td></tr>
    <tr><td>Asignar</td><td>Ese agente, al momento. Cuando terminas de repartir los turnos de ese plazo, los apuntados que se han quedado sin alguno también reciben su aviso, al momento. Si lo dejas a medias, los de los turnos ya cubiertos lo reciben a la mañana siguiente.</td></tr>
    <tr><td>Deshacer · Desasignar</td><td>Solo ese agente.</td></tr>
    <tr><td>Avisar de nuevo a la plantilla</td><td>Toda la plantilla.</td></tr>
    <tr><td>Editar · Eliminar</td><td>Solo los apuntados y los asignados a ese turno.</td></tr>
</table>

<h2 class="guia-part">Dudas habituales</h2>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">He publicado un turno por error. ¿Qué hago?</p>
    <p>Abre su ficha y toca <strong>Eliminar</strong>. Los apuntados y los asignados reciben un aviso de que se ha eliminado.</p>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Un turno que falta cubrir no sale en «Publicar turnos». ¿Por qué?</p>
    <p>Porque ya tiene el mínimo de policías o porque ya está publicado. Si está publicado, lo encontrarás en <strong>Turnos abiertos</strong>, en <strong>Repartir</strong> o en <strong>Consultar turnos</strong>.</p>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Un agente ya no puede hacer el turno que tiene asignado</p>
    <p>Él no se puede quitar solo: te lo tiene que decir. Abre la ficha, toca <strong>Desasignar</strong> y da la plaza a otro desde <strong>Repartir</strong>, o vuelve a abrirla. Como sigue apuntado, <strong>le puede volver a tocar</strong>: si es así, no se lo asignes.</p>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">¿Lo puede hacer cualquiera?</p>
    <p>No. Todo lo que explica esta guía lo pueden hacer el administrador y los responsables del cuadrante. Un agente solo se puede apuntar, quitar y ordenar sus turnos.</p>
</div>

<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">Resumen: lo que tienes que hacer cada mes</p>
    <ol class="mb-0">
        <li>Entra en <strong>Gestión</strong> y publica <strong>todos los turnos del mes juntos</strong>, con el mismo plazo: así hay una sola lista y un solo reparto.</li>
        <li>Espera a que acabe el plazo.</li>
        <li>Entra en <strong>Repartir</strong> y asigna, uno por uno, a quien sale con <strong>Le toca ahora</strong>.</li>
        <li>Vuelve a abrir los que se hayan quedado sin nadie.</li>
    </ol>
</div>
@endsection
