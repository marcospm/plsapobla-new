@extends('guias._guia')

@section('guia-titulo', 'Cómo apuntarse a un turno extra')
@section('guia-subtitulo', 'Apuntarse a un turno suelto y ordenar tus turnos por preferencia')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Apuntarte a un <strong>turno extra</strong> (un turno suelto, fuera de tu cuadrante).</li>
        <li>Si te apuntas a varios turnos, indicar <strong>cuál prefieres</strong> y <strong>con cuántos te conformas</strong>.</li>
        <li>Saber cómo y cuándo se reparten.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ol class="mb-0">
        <li>Sigue los pasos en orden. No hace falta hacerlo todo de una vez.</li>
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</li>
    </ol>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Cómo funciona, en tres ideas</p>
    <ol class="mb-0">
        <li><strong>Te apuntas</strong> a los turnos que quieres hacer, mientras el plazo está abierto.</li>
        <li><strong>Los ordenas</strong>: el número 1 es el que más te interesa. Si no los quieres todos, dices con cuántos te conformas. Si hay turnos con <strong>plazos distintos</strong>, cada plazo tiene su lista y su número.</li>
        <li>Cuando acaba el plazo, <strong>se reparten</strong> y recibes un aviso con los que te han tocado.</li>
    </ol>
    <p class="mb-0"><strong>Importante:</strong> apuntarte a un solo turno o a todos los del mes no es lo mismo. Si solo eliges un turno y lo quiere alguien con más prioridad, te puedes quedar sin nada. Lo explicamos en <a href="#suelto-o-todo-el-mes">¿Un turno suelto o todos los del mes?</a></p>
</div>

<h2 class="guia-part">Primera parte: apuntarse</h2>

<x-guia-paso numero="1" titulo="Toca «Turnos extra»" img="e01-inicio.png" alt="Botón Turnos extra en Inicio">
    <p>Arriba en la pantalla de <strong>Inicio</strong>, en los botones azules, toca <strong>Turnos extra</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Ver los turnos»" img="e02-que-hacer.png" alt="Recuadro con los turnos disponibles">
    <p>Arriba, el cuadro te dice <strong>cuántos turnos hay</strong> a los que te puedes apuntar.</p>
    <p>Toca <strong>Ver los turnos</strong> y la pantalla bajará hasta la lista.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Elige el turno y toca «Apuntarme»" img="e03-tarjeta.png" movil alt="Tarjeta de un turno extra con el botón Apuntarme">
    <p>Los turnos están separados <strong>por plazos</strong>: arriba de cada recuadro pone <strong>Turnos a los que te puedes apuntar hasta el…</strong>, con el día y la hora. Debajo de esos turnos está tu orden de ese plazo y, después, viene el plazo siguiente. Si ya estás apuntado a alguno, te dice si te falta ordenarlos o decir con cuántos te conformas, y <strong>Ver mi lista de este plazo</strong> te lleva a ella.</p>
    <p>Cada tarjeta muestra:</p>
    <ul>
        <li>el <strong>día</strong>;</li>
        <li>el <strong>turno</strong> (Día o Tarde) y el horario;</li>
        <li>el <strong>motivo</strong> del servicio;</li>
        <li>las <strong>plazas libres</strong> y hasta cuándo te puedes apuntar;</li>
        <li>los <strong>apuntados</strong>: el número de los agentes que ya se han apuntado, para ayudarte a decidir. No es un orden de llegada: apuntarse antes no da ventaja;</li>
        <li><strong>en qué puesto vas</strong> por horas y antigüedad entre los apuntados (o irías, si te apuntas). Es orientativo: cambia si se apunta alguien más o si a alguno le dan otro turno. Ir el segundo no quiere decir que no te toque: el primero puede preferir otro.</li>
    </ul>
    <p>Si lo quieres hacer, toca <strong>Apuntarme</strong>.</p>
    <p>Los turnos de otros municipios están en la misma lista, con el <strong>nombre del municipio</strong> destacado. Funcionan igual que los de Sa Pobla: te apuntas, los ordenas, se reparten con los demás de su plazo y sus horas cuentan igual.</p>
</x-guia-paso>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">¿Dudas? Mira cómo tienes esos días</p>
    <p>Toca <strong>Ver detalles</strong> y después <strong>Ver mi semana en el cuadrante</strong>. Verás tus <strong>5 días de antes y tus 5 de después</strong>: si trabajas, libras o estás de vacaciones. El día del turno extra sale marcado en azul.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e03d-semana.png') }}" alt="Mi semana en el cuadrante, con el día del turno extra marcado en azul" loading="lazy"></figure>
</div>
<x-guia-paso numero="4" titulo="Ya estás apuntado" img="e04-apuntado.png" movil alt="Tarjeta con el mensaje Estás apuntado">
    <p>La tarjeta se pone en verde y sale <strong>«✓ Estás apuntado»</strong>.</p>
    <p>Todavía <strong>no tienes el turno asignado</strong>: solo has dicho que lo quieres hacer. La asignación se hace cuando acaba el plazo.</p>
    <p>Si te has equivocado, toca <strong>Quitarme</strong>.</p>
    <p>Puedes repetir el paso 3 con todos los turnos que quieras. Si ya tienes más de uno de ese plazo, en la tarjeta sale el botón <strong>Ordenar mis turnos</strong>, que te lleva a la segunda parte.</p>
</x-guia-paso>

<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">¿Por qué hay turnos que no puedo hacer?</p>
    <p>Están al final de cada plazo, plegados en <strong>Turnos que no puedes hacer</strong>. Tócalo para verlos: cada uno lleva un recuadro, <strong>Por qué no puedes hacerlo</strong>, con la razón y el turno con el que choca.</p>
    <p>Las razones más habituales son:</p>
    <ul>
        <li><strong>Ya trabajas</strong> a esas horas, en Sa Pobla o en otro municipio.</li>
        <li><strong>Estás de vacaciones</strong>, AP, baja, permiso o compensación.</li>
        <li><strong>Demasiadas horas seguidas</strong>: juntando ese turno con los tuyos pasarías del máximo.</li>
        <li><strong>Poco descanso</strong> entre ese turno y el tuyo de antes o de después.</li>
    </ul>
    <p>Lo que sí puedes es apuntarte a <strong>dos turnos que no podrías hacer juntos</strong> (por ejemplo, la Tarde del 11 y el Día del 12). Cuando te asignen uno, el otro deja de poder tocarte. Lo explicamos en el recuadro siguiente.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e03c-no-puedes.png') }}" alt="Turno al que no te puedes apuntar, con el motivo" loading="lazy"></figure>
</div>

<div class="guia-caja guia-info" id="turnos-que-chocan">
    <p class="guia-caja-titulo">Si te apuntas a dos turnos que no puedes hacer juntos</p>
    <p>Te lo avisa un recuadro en los dos turnos y en tu orden de preferencia. Puedes seguir apuntado a los dos: en el reparto nunca te tocarán ambos.</p>
    <ul>
        <li><strong>Solo te puede tocar uno de los dos:</strong> te dice con qué turno choca y por qué (por ejemplo, serían 24 h seguidas). Si choca con más de uno, pone <strong>No puedes hacerlo junto con otros de tu lista</strong>.</li>
        <li><strong>Ya no te puede tocar:</strong> ya tienes otro turno, o una ausencia, que no te deja hacerlo. No hace falta que te quites: en el reparto se salta y cuentan los demás turnos de esa lista.</li>
    </ul>
    <p>Qué hacer para que te toque el que prefieres:</p>
    <ul>
        <li><strong>Si son del mismo plazo:</strong> pon delante el que prefieras (paso 6). Si ese se lo lleva otro, todavía te puede tocar el segundo.</li>
        <li><strong>Si son de plazos distintos:</strong> no los puedes ordenar entre sí y te quedas con el que te toque antes. Normalmente se reparte primero el plazo que antes acaba. Si prefieres el del otro plazo, toca <strong>Quitarme</strong> en el que se reparte primero. Piénsalo bien: si te quitas, puede que no te toque ninguno.</li>
    </ul>
    <p>Por ejemplo: la Tarde del 11 es del plazo que acaba el día 1 y el Día del 12, del que acaba el día 5. Si te toca la Tarde del 11, ya no te puede tocar el Día del 12, aunque lo prefieras.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e04b-chocan.png') }}" alt="Turno en el que estás apuntado, con el aviso de que choca con otro" loading="lazy"></figure>
</div>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Apuntarte a todos los turnos de un plazo</p>
    <p>Al lado de la fecha del plazo está el botón <strong>Apuntarme a todos</strong>, que te apunta de golpe a todos los turnos de ese plazo que puedes hacer. La app te pedirá que lo confirmes.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e03b-todos.png') }}" alt="Botón Apuntarme a todos" loading="lazy"></figure>
</div>

<h2 class="guia-part">Segunda parte: ordenar tus turnos</h2>

<p>Si te has apuntado a varios turnos, tienes que indicar cuál prefieres. Así, si no te pueden dar todos, te darán primero los que más te interesan.</p>

<x-guia-paso numero="5" titulo="Baja hasta «Tu orden de preferencia»" img="e05-orden.png" movil alt="Lista Tu orden de preferencia con los botones Subir y Bajar">
    <p>Debajo de los turnos de cada plazo está su recuadro <strong>2 · Tu orden de preferencia</strong>, con el mismo día y la misma hora que los turnos de arriba.</p>
    <p>Salen los turnos de ese plazo a los que estás apuntado. Los que se cierran el <strong>mismo día</strong> van juntos en una lista, aunque sean de meses distintos.</p>
    <p>Los turnos nuevos salen los últimos de su lista, con la etiqueta <strong>Sin ordenar</strong>.</p>
    <p>Si en una lista solo tienes <strong>un turno</strong>, no tienes que ordenarla ni decir con cuántos te conformas: no te sale ningún aviso. Si después se añaden más turnos a ese plazo y te apuntas a otro, entonces sí te lo pedimos.</p>
</x-guia-paso>

<div class="guia-caja guia-info" id="varios-plazos">
    <p class="guia-caja-titulo">Si tienes turnos con plazos distintos</p>
    <p>Sale <strong>un recuadro por cada plazo</strong>, con su fecha arriba: primero, los turnos para apuntarte y, debajo, tu orden. Cada uno tiene su propia lista y su propia pregunta de con cuántos te conformas, porque se reparten por separado, cada uno cuando acaba.</p>
    <ul class="mb-0">
        <li>Ordena y contesta en <strong>cada recuadro</strong>. Lo que pones en uno no cambia los otros.</li>
        <li>En cada recuadro hay un número 1: es el que prefieres <strong>de ese plazo</strong>.</li>
        <li>Cuando un plazo acaba, su lista pasa abajo, a <strong>Plazos cerrados, pendientes de repartir</strong>, y se queda como está: <strong>ya no puedes cambiar ni el orden ni el número</strong>.</li>
    </ul>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e05c-plazos.png') }}" alt="Dos plazos, cada uno con su lista y su pregunta" loading="lazy"></figure>
</div>

<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">El aviso de turnos sin ordenar</p>
    <p>Si te queda alguno por ordenar, en el cuadro de arriba sale en amarillo cuántos son, aunque ya hayas ordenado los demás. Toca <strong>Ordenar mis turnos</strong> para ir a la lista.</p>
    <p>En <strong>Inicio</strong>, arriba del todo, sale un recuadro naranja: <strong>Te falta terminar tus turnos extra</strong>. Dice qué te falta en cada plazo: ordenar turnos o decir con cuántos te conformas. Toca <strong>Terminar ahora</strong> para ir a ese plazo. El último día sale en rojo y, cuando lo tienes todo hecho, desaparece.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e05d-inicio.png') }}" alt="Recuadro naranja de Inicio con el botón Terminar ahora" loading="lazy"></figure>
    <p>El día antes de que acabe cada plazo te llega además una notificación si te falta ordenar algún turno de ese plazo o decir con cuántos te conformas.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e05b-aviso.png') }}" alt="Aviso de turnos sin ordenar con el botón Ordenar mis turnos" loading="lazy"></figure>
</div>

<x-guia-paso numero="6" titulo="Sube el que más te interesa" img="e06-movido.png" movil alt="Lista ordenada con números 1, 2 y 3">
    <p>Toca <strong>▲ Subir</strong> para subir un turno y <strong>▼ Bajar</strong> para bajarlo.</p>
    <p><strong>El número 1 (el de arriba) es el que más te interesa.</strong></p>
    <p>Cada vez que tocas un botón, el orden <strong>se guarda solo</strong>: el turno que has movido queda resaltado y pone <strong>✓ Orden guardado</strong>.</p>
    <p>Si todavía no has dicho con cuántos te conformas, la app te lleva a esa pregunta: <strong>hasta que no contestes no puedes guardar el orden</strong> (paso 7).</p>
    <p>En gris salen los botones que no hacen nada: <strong>Subir</strong> en el primero y <strong>Bajar</strong> en el último.</p>
    <p>Si el orden que sale ya te va bien, toca <strong>Sí, guardar este orden</strong>.</p>
    <p>Si solo te queda <strong>un turno sin ordenar</strong> y lo quieres al final, toca <strong>Dejarlo el último</strong> en ese turno: se le pone el último número.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e06b-ultimo.png') }}" alt="Turno sin ordenar con el botón Dejarlo el último" loading="lazy"></figure>
</x-guia-paso>

<x-guia-paso numero="7" titulo="Di con cuántos turnos te conformas" img="e09-cuantos.png" movil alt="Pregunta Con cuántos te conformas, con 2 turnos elegidos">
    <p>Debajo de cada lista está la pregunta <strong>¿Con cuántos te conformas?</strong> Es un solo número para todos los turnos de esa lista. Si tienes varios plazos, contesta en cada uno.</p>
    <p>Por ejemplo: te apuntas a 7 turnos para tener más posibilidades, pero con <strong>2</strong> ya te basta. Elige <strong>2 turnos</strong> y, cuando los tengas, <strong>no te tocarán más</strong>.</p>
    <p><strong>Es obligatorio contestar:</strong> mientras no lo hagas no puedes guardar el orden y la pregunta sale en amarillo, con un aviso arriba y otro en <strong>Inicio</strong>. Si los quieres todos, elige <strong>Todos los que me toquen</strong>. Si no contestas, se cuenta que los quieres todos. <strong>Se guarda solo</strong> y lo puedes cambiar <strong>hasta que acabe el plazo</strong>; después, ya no.</p>
    <p>Vale solo para los turnos <strong>de ese plazo</strong>: los que te toquen en otro no restan (sus horas sí cuentan para la prioridad). Es un máximo, no una garantía: te pueden tocar menos.</p>
    <p><strong>Si te apuntas a más turnos de ese plazo, te lo volvemos a preguntar</strong>, porque tu lista ha cambiado. Por ejemplo: dijiste 2 cuando tenías 3 turnos y ahora tienes 6. Los números de los otros plazos no cambian.</p>
    <p><strong>Apuntarte a más turnos no borra tu orden:</strong> el turno nuevo sale el último, como «Sin ordenar», y lo colocas donde quieras.</p>
    <p><strong>Si a un turno le cambian el plazo</strong>, te llega un aviso. Si pasa a la lista de otro plazo, sale allí sin ordenar y te volvemos a preguntar el número de ese plazo. Si un plazo se cierra antes de tiempo, también te avisamos.</p>
</x-guia-paso>

<x-guia-paso numero="8" titulo="Si ya no quieres un turno, toca «Quitarme»" img="e07-quitar.png" alt="Enlace Quitarme de un turno">
    <p>Mientras el plazo esté abierto, te puedes quitar de un turno tocando <strong>Quitarme</strong>. La app te pedirá que lo confirmes.</p>
</x-guia-paso>

<h2 class="guia-part">Tercera parte: el reparto</h2>

<div class="guia-caja guia-info" id="como-se-reparten">
    <p class="guia-caja-titulo">Cómo se reparten</p>
    <p>Cuando acaba un plazo, el administrador reparte los turnos <strong>de ese plazo</strong>, <strong>de uno en uno</strong>. Los de otro plazo se reparten aparte:</p>
    <ol>
        <li>Los agentes se ponen en <strong>orden de prioridad</strong>: primero quien tiene <strong>menos horas extra</strong> este año; si empatan, quien tiene <strong>más antigüedad</strong>.</li>
        <li>Le toca a <strong>quien va primero</strong>, y recibe <strong>un turno</strong>: el de más arriba de su lista que todavía tenga plaza y que pueda hacer (sin pasarse de horas ni de descanso).</li>
        <li>Ese turno le <strong>suma horas</strong> y se vuelve a mirar quién va primero. Y así hasta que no quedan plazas. Quien ya tiene los turnos con los que se conforma (paso 7) deja de recibir.</li>
    </ol>
    <p><strong>Te pueden tocar dos seguidos</strong> si, con las horas del primero, sigues teniendo menos que los demás. De los turnos que ya te dieron en otros repartos solo cuentan las horas.</p>
    <p>Normalmente recibes tu preferido. Si el servicio lo necesita, el administrador te puede asignar otro <strong>de los que tú has elegido</strong>, nunca uno al que no te hayas apuntado. Si un turno se queda sin nadie, también te lo puede asignar aunque ya tengas los que querías; tiene que explicar el motivo.</p>
    <p>Los turnos que dejes <strong>sin ordenar</strong> van al final de tu lista, por fecha.</p>
    <p class="mb-0">Si te toca un turno, te llega un aviso al momento. Si se cubre uno al que te habías apuntado y no te ha tocado, te avisamos cuando se terminan de repartir los turnos de ese plazo o, como tarde, a la mañana siguiente. Toca el aviso para ver el motivo: también está en <strong>Turnos que no te han tocado</strong>, en <strong>Turnos extra</strong>. Si se cierra un turno de otro municipio sin cubrirse, también te avisamos.</p>
</div>

<div class="guia-caja guia-nota" id="suelto-o-todo-el-mes">
    <p class="guia-caja-titulo">¿Un turno suelto o todos los del mes? Qué diferencia hay</p>
    <table class="guia-estados">
        <tr><td>Solo un turno suelto</td><td>Si otra persona con más prioridad también lo quiere y no hay más plazas, <strong>te quedas sin ningún turno</strong> ese mes. No te darán otro, porque no has elegido ninguno más.</td></tr>
        <tr><td>Varios o todos («Apuntarme a todos»)</td><td>Si tu preferido ya se lo ha llevado alguien con más prioridad, <strong>recibes el siguiente de tu lista</strong> que quede libre. Tienes muchas más posibilidades de hacer algún turno.</td></tr>
        <tr><td>Y si los ordenas</td><td>Decides <strong>cuál te dan primero</strong>. Si no los ordenas, el primero es el de fecha más próxima, aunque no sea el que más te interesa.</td></tr>
    </table>
    <p>Apuntarte a todos <strong>no significa que te los den todos</strong>: cada turno que recibes te suma horas y otros agentes pasan delante. Apúntate solo a los turnos que de verdad estás dispuesto a hacer, porque te pueden asignar cualquiera de ellos. Si no quieres hacer tantos, di con cuántos te conformas (paso 7).</p>
</div>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Un ejemplo</p>
    <p>En enero hay tres turnos con una plaza cada uno: el día <strong>5</strong>, el <strong>12</strong> y el <strong>19</strong>. Cada turno son 12 horas. Joan lleva 10 horas extra este año y Maria, 15, así que Joan va primero.</p>
    <ul>
        <li>Joan se apunta a los tres y los ordena así: 12, 5, 19.</li>
        <li><strong>Caso A:</strong> Maria solo se apunta al día 12. Joan recibe el 12 y pasa a 22 horas. Ahora va delante Maria, pero no recibe nada: su único turno ya no tiene plaza. Joan recibe también el 5 y el 19. <span class="guia-rojo">Maria se queda sin ningún turno.</span></li>
        <li><strong>Caso B:</strong> Maria se apunta a los tres y pone primero el 12. Joan recibe el 12 y pasa a 22 horas. Ahora va delante Maria, que recibe el siguiente de su lista que queda libre (el 5) y pasa a 27. Joan vuelve a ir delante y recibe el 19. <strong>Los dos hacen algún turno.</strong></li>
    </ul>
    <p class="mb-0">Por eso, si quieres hacer horas extra un mes, te conviene apuntarte a todos los turnos que podrías hacer y <strong>ordenarlos</strong> en el paso 6.</p>
</div>

<x-guia-paso numero="9" titulo="Consulta tu posición" img="e08-prioridad.png" movil alt="Pantalla Cómputo actual horas extra con tu posición">
    <p>En <strong>Inicio → Cómputo actual horas extra</strong> verás tu <strong>posición</strong> y las horas que llevas este año.</p>
    <p>Para ver una por una tus horas extra del año, con su fecha y su horario, entra en <strong>Turnos extra</strong> y toca <strong>Mi histórico de turnos extra</strong>, en el cuadro de arriba.</p>
    <p>Cada <strong>1 de enero</strong> todos vuelven a empezar de cero.</p>
</x-guia-paso>

@if (\App\Services\HojaHorasExtraService::activa())
<x-guia-paso numero="10" titulo="Cuando empiece el turno, rellena la hoja" img="e10-hoja.png" movil alt="Recuadro de Inicio con el botón Rellenar hoja">
    <p>La puedes rellenar y enviar desde la <strong>hora en que empieza el turno</strong>, en <strong>Mis hojas de horas extra</strong>.</p>
    <p>Si cuando acaba el turno no la has enviado, arriba en <strong>Inicio</strong> y en <strong>Turnos extra</strong> te sale un recuadro con el botón <strong>Rellenar hoja</strong>. Se queda ahí hasta que la envías. También te sale en el aviso de <strong>Mi cuadrante</strong> y recibes una notificación en la campana y, si los tienes activados, en el móvil.</p>
    <p>La fecha y las horas ya salen puestas. Revísalas, completa lo que falte y toca <strong>Enviar</strong>.</p>
    <p>Una vez enviada, en <strong>Mis hojas de horas extra</strong> la puedes cambiar con <strong>Editar</strong> o retirar con <strong>Cancelar envío</strong> (vuelve a borrador). Cuando ya está <strong>Procesada</strong>, solo la corrige el administrador o un responsable del cuadrante. Si te corresponden días u horas libres, se suman a tus <strong>Días de compensación</strong> y te llega un aviso.</p>
</x-guia-paso>
@else
@include('guias._hoja-en-papel', ['numero' => 10, 'cuando' => 'Cuando acaba el turno'])
@endif

<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">¿Y después?</p>
    <ul class="mb-0">
        <li>Recibirás un <strong>aviso</strong> con los turnos que te han asignado. Saldrán en <strong>Tus próximos turnos extra confirmados</strong> y en tu cuadrante.</li>
        @if (app(\App\Support\AppState::class)->moduloVisible('cambios'))
        <li>Si te han dado uno que no te va bien, lo puedes cambiar por el <strong>turno extra de un compañero</strong> en <strong>Cambios de turno</strong>. Por un turno normal, no.</li>
        @endif
        @if (\App\Services\HojaHorasExtraService::activa())
        <li>Desde que empieza el turno, rellena y envía la hoja (paso 10). Si la envías antes de acabar y luego cambian las horas, ábrela en <strong>Mis hojas de horas extra</strong> y corrígela.</li>
        @else
        <li>Cuando lo hayas hecho, rellena la hoja de horas extra en papel (paso 10).</li>
        @endif
    </ul>
</div>

<h2 class="guia-part">Resumen rápido</h2>
<table class="guia-estados">
    <tr><td>Apuntarme</td><td>Dices que quieres hacer el turno. Todavía no está asignado.</td></tr>
    <tr><td>✓ Estás apuntado</td><td>Ya estás en la lista de ese turno.</td></tr>
    <tr><td>Sin ordenar</td><td>Todavía no has dicho qué preferencia tiene. Ordénalo en el paso 6.</td></tr>
    <tr><td>¿Con cuántos te conformas?</td><td>Cuántos quieres, como máximo, de ese plazo. Cuando los tienes, no te tocan más de ese plazo.</td></tr>
    <tr><td>Pendiente de reparto</td><td>El plazo ha acabado y se está repartiendo.</td></tr>
    <tr><td>Quitarme</td><td>Te quitas de ese turno.</td></tr>
</table>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres administrador o responsable del cuadrante</p>
    <p>En <strong>Gestión</strong> hay <strong>tres pasos</strong>, y la app marca por cuál tienes que empezar:</p>
    <ol>
        <li><strong>Publicar turnos:</strong> elige el mes, marca los turnos (o <strong>Seleccionar todos los de…</strong> para marcar todo el mes) y toca <strong>Continuar</strong>. Elige el plazo (<strong>3 días</strong>, <strong>1 semana</strong>, <strong>10 días</strong> o los días que quieras en <strong>O escribe los días</strong>): la fecha de <strong>Apuntarse hasta</strong> se rellena sola y también la puedes cambiar a mano. Comprueba el resumen y publica. La plantilla recibe un solo aviso.</li>
        <li><strong>Turnos abiertos:</strong> ves quién se ha apuntado. Con <strong>Cambiar plazo</strong> pones otro plazo: elige los días, contados <strong>antes del turno</strong> o <strong>desde hoy</strong>, y la fecha se rellena sola. Con <strong>Cerrar este plazo</strong> se cierran en ese momento todos los turnos de ese plazo, para repartir antes. Si a un turno abierto le faltan <strong>10 días o menos</strong> y todavía no está asignado, sale resaltado el aviso <strong>Ojo: se acercan y siguen sin asignar</strong>, con los días que faltan; en <strong>Inicio</strong> también sale, dentro del recuadro de los turnos convocados sin asignar. Los días se pueden cambiar en esta misma pantalla, en <strong>Avisar de los turnos sin asignar desde estos días antes</strong>. Para hacerlo con más de un turno, márcalos (o <strong>Seleccionar todos los de…</strong>) y usa los mismos botones en la barra de abajo.</li>
        <li><strong>Repartir:</strong> cada plazo se reparte por separado, empezando por el que antes acabó. Están los agentes por orden, uno por línea. Al que le toca sale abierto con sus turnos por preferencia: toca <strong>Asignar</strong> en el que le quieres dar y la lista se vuelve a ordenar sola. Para ver los turnos de otro agente, toca su línea. Quien ya tiene los turnos con los que se conforma pasa a <strong>Ya tienen los turnos que querían</strong> y no le toca más. Si te equivocas, toca <strong>Deshacer</strong>. Los turnos de otros municipios se reparten junto con los demás de su plazo.</li>
    </ol>
    <ul class="mb-0">
        <li>Mientras el plazo está abierto, puedes <strong>apuntar a un agente en su nombre</strong>: en <strong>Turnos abiertos</strong>, toca <strong>Quién puede hacerlo</strong> y verás quién puede y quién no, con la razón; toca <strong>Apuntar</strong> al lado del agente. Con <strong>Ver y editar</strong> ves todo el turno. Se comprueban las mismas reglas que si se apuntara él y le llega un aviso. Él se puede quitar.</li>
        <li>En <strong>Consultar turnos</strong> está <strong>Ver por agente</strong>: escribe el número o el nombre y elígelo de la lista para ver los turnos que han generado sus ausencias, los que faltan por publicar y dónde está asignado o apuntado. Debajo están <strong>Todos los turnos convocados</strong>; con el filtro <strong>Inscripción</strong> puedes ver solo los que están <strong>En plazo</strong> o con el <strong>Plazo cerrado</strong>.</li>
        <li><strong>Crear un turno a mano</strong>, debajo de los tres pasos, sirve para un día suelto o para otro municipio.</li>
        <li><strong>Cuadrar con las ausencias</strong> dice cuántos <strong>policías faltan en turnos bajo mínimo</strong> y por qué (vacaciones, AP…). La misma cuenta sale en <strong>Inicio</strong>. Para verlo turno por turno, toca <strong>Desglose</strong>, debajo de <strong>Publicar turnos</strong>: salen los motivos con cuántos policías faltan; toca uno para ver los meses y un mes para ver los turnos y quién falta. Con <strong>Por mes</strong> se agrupa primero por meses.</li>
    </ul>
</div>
@endsection
