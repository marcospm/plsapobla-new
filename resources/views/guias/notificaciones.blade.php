@extends('guias._guia')

@section('guia-titulo', 'Las notificaciones')
@section('guia-subtitulo', 'Los avisos de la app, los mensajes generales y qué avisos quieres recibir')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Ver los <strong>avisos</strong> que te envía la app (aprobaciones, turnos extra, órdenes…).</li>
        <li>Marcarlos como leídos y borrar los viejos.</li>
        <li>Elegir <strong>qué avisos quieres recibir</strong>, en la app y en el móvil.</li>
        <li>Recibir los avisos <strong>en el móvil</strong>, como los de cualquier app.</li>
        <li>Entender los <strong>mensajes generales</strong> de la administración.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <p class="mb-0">En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</p>
</div>

<h2 class="guia-part">Ver los avisos</h2>

<x-guia-paso numero="1" titulo="La campana de arriba" img="n02-campana.png" alt="Campana de notificaciones con el número de avisos sin leer">
    <p>Arriba en cualquier pantalla hay una <strong>campana</strong>. El número rojo es cuántos avisos tienes <strong>sin leer</strong>.</p>
    <p>Tócala para abrir <strong>Mis notificaciones</strong>. También llegas desde <strong>Inicio → Mi cuenta → Mis notificaciones</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="El panel de Inicio" img="n06-panel.png" alt="Panel Ver mis notificaciones desplegado en Inicio">
    <p>Si tienes alguna sin leer, arriba en <strong>Inicio</strong> también sale <strong>Ver mis notificaciones</strong>. Tócalo para desplegarlo: son las mismas de la campana. Toca un aviso para abrirlo o pulsa <strong>Marcar como leída</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="La lista de avisos" img="n03-lista.png" movil alt="Lista Mis notificaciones con filtros">
    <p>En <strong>Avisos recibidos</strong> tienes la lista. Arriba, plegado, está <strong>Ajustes de las notificaciones</strong>: tócalo para elegir qué recibes. Si te queda alguno por leer, el botón <strong>Ver … sin leer</strong> te lleva directo.</p>
    <p>Los avisos salen agrupados por día, los más nuevos arriba. Los que no has leído llevan la marca <strong>Nueva</strong>.</p>
    <p><strong>Toca un aviso</strong> para ir a la pantalla donde está lo que te explica (por ejemplo, tu solicitud de vacaciones), con el texto del aviso arriba (<strong>Tu aviso</strong>). Al abrirlo, queda leído.</p>
    <p>Con <strong>Sin leer</strong> ves solo los que no has leído, y con los botones de cada tipo (Vacaciones, Turnos extra…) los filtras por tema.</p>
    <p><strong>Marcar todo leído</strong> los marca todos como leídos, y <strong>Borrar leídas</strong> quita de tu lista los que ya has leído. A ti dejan de salirte; la administración sigue viendo que se te enviaron.</p>
</x-guia-paso>

<h2 class="guia-part">Elegir qué avisos quieres recibir</h2>

<x-guia-paso numero="4" titulo="«Qué avisos quiero recibir»" img="n04-preferencias.png" movil alt="Tabla de preferencias de avisos con las columnas App y Móvil">
    <p>Arriba en <strong>Mis notificaciones</strong>, toca <strong>Ajustes de las notificaciones</strong> y, dentro, <strong>Qué avisos quiero recibir</strong>. Solo salen los temas que te afectan a ti, con dos columnas:</p>
    <ul>
        <li><strong>App</strong>: la campana.</li>
        <li><strong>Móvil</strong>: solo llegan si has activado tu móvil (parte siguiente). Con <strong>Desmarcar todos los del móvil</strong> los quitas de golpe y marcas solo los que quieras.</li>
    </ul>
    <p>De entrada está <strong>todo marcado</strong>: desmarca lo que no quieras.</p>
    <p>Si eres <strong>supervisor</strong>, tienes también <strong>Cambios de turno de los demás</strong>: son los de agentes que no dependen de ti. De entrada los ves en la app, pero no te llegan al móvil. Si los quieres, marca su casilla de <strong>Móvil</strong>.</p>
    <p>Si gestionas el cuadrante, en los temas en los que pone <strong>Lo tuyo y lo que piden los agentes</strong> la casilla vale para las dos cosas.</p>
    <p>Si desmarcas <strong>Recibir avisos en la aplicación</strong>, no recibirás ninguno en la campana.</p>
    <p>Toca <strong>Guardar preferencias</strong>.</p>
</x-guia-paso>

<h2 class="guia-part">Recibir los avisos en el móvil</h2>

<p>Los avisos te saltan en el móvil como los de cualquier app, aunque tengas la web cerrada. Es opcional: <strong>no te llegan hasta que activas tu móvil</strong>.</p>

<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Si tienes un iPhone</p>
    <p>Primero tienes que poner la app en la pantalla de inicio (lo explica la parte 2 de <a href="{{ route('guias.show', 'pasos-basicos') }}">Pasos básicos</a>) y abrirla <strong>desde ese icono</strong>. Hace falta iOS 16.4 o posterior.</p>
    <p class="mb-0">Si ya tenías el icono y no te sale el botón para activarlos, bórralo y vuelve a ponerlo.</p>
</div>

<x-guia-paso numero="5" titulo="Toca «Activar en este móvil»" img="n07-activar-movil.png" movil alt="Apartado Avisos en el móvil con el botón Activar en este móvil">
    <p>En <strong>Mis notificaciones</strong> → <strong>Ajustes de las notificaciones</strong>, o en <strong>Mi perfil</strong>, busca el apartado <strong>Avisos en el móvil</strong> y toca <strong>Activar en este móvil</strong>.</p>
    <p>El móvil te pregunta si dejas que la web te envíe avisos: toca <strong>Permitir</strong>.</p>
    <p>Ya está: desde ese momento te llegan <strong>todos</strong> los avisos (a los supervisores, menos los cambios de turno de los demás). Si alguno no lo quieres, desmárcalo en la columna <strong>Móvil</strong> (paso 4).</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Haz la prueba" img="n08-probar-movil.png" movil alt="Botón Probar en 1 minuto y lista de dispositivos activados">
    <p>Toca <strong>Probar en 1 minuto</strong> y bloquea el móvil o cambia de app. En menos de un minuto te llega un aviso de prueba.</p>
    <p>Al tocar un aviso se abre la app en lo que te explica, con el texto del aviso arriba (<strong>Tu aviso</strong>). Si la sesión se ha cerrado, primero tendrás que entrar y después se abre el aviso.</p>
    <p>En <strong>Dispositivos activados</strong> ves dónde los recibes. Con <strong>Quitar</strong> dejas de recibirlos en ese dispositivo.</p>
</x-guia-paso>

<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">Se ven con el móvil bloqueado</p>
    <p class="mb-0">El texto del aviso puede salir en la pantalla de bloqueo y te sigue llegando aunque cierres la sesión. Actívalo solo en <strong>tu</strong> móvil, no en uno compartido.</p>
</div>

<h2 class="guia-part">Los mensajes generales</h2>

<x-guia-paso numero="7" titulo="Léelo y toca «Marcar como leído»" img="n05-mensaje-general.png" alt="Mensaje general en una ventana con el botón Marcar como leído">
    <p>Cuando la administración publica un aviso para toda la plantilla, te sale <strong>en una ventana encima de cualquier pantalla</strong> y no puedes hacer nada más hasta que lo marcas como leído. También le sale a quien lo ha escrito.</p>
    <p>Si lo modifican antes de que lo leas, verás directamente el texto nuevo.</p>
    <p>Toca <strong>Marcar como leído</strong> y ya no te volverá a salir. Si tienes más de uno sin leer, salen de uno en uno (abajo te dice cuántos tienes): al tocar <strong>Marcar como leído</strong> sale el siguiente. La administración ve quién lo ha leído y cuándo, y te lo puede volver a mostrar (te volverá a salir hasta que toques otra vez <strong>Marcar como leído</strong>).</p>
</x-guia-paso>
@endsection
