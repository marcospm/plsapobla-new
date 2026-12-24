@extends('guias._guia')

@section('guia-titulo', 'Guía fácil, paso a paso')
@section('guia-subtitulo', 'Entrar en la app de la Policía Local de Sa Pobla y configurar tu perfil')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Entrar en la app nueva: <strong>policialocalsapobla.es</strong></li>
        <li>Recibir los avisos de la app en tu <strong>Telegram</strong> <span class="guia-rojo">(totalmente opcional: de momento no es necesario)</span>.</li>
        <li>Poner tu <strong>email</strong>, para poder recuperar la contraseña si la olvidas.</li>
        <li>Poner tu <strong>fecha de antigüedad</strong>.</li>
        <li>Tener la app (y, si quieres, la vista directa del cuadrante) como un icono en el móvil.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ol class="mb-0">
        <li>Sigue los pasos en orden.</li>
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</li>
        <li>Si tienes cualquier problema o duda, contacta con <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>.</li>
    </ol>
</div>

<h2 class="guia-part">Antes de empezar</h2>
<div class="guia-caja guia-alerta text-center">
    <p class="guia-caja-titulo">Dirección de la app</p>
    <p style="font-size:1.25rem;font-weight:700">policialocalsapobla.es</p>
</div>
<p>Solo necesitas tu <strong>móvil</strong>. Comprueba que:</p>
<ul>
    <li>Tienes <strong>internet</strong> en el móvil (datos móviles o wifi).</li>
    <li>Sabes qué <strong>email</strong> quieres poner (uno que mires a menudo).</li>
    <li>Si quieres configurar Telegram (opcional): tienes <strong>Telegram</strong> instalado y actualizado y has entrado con tu <strong>número de teléfono</strong>.</li>
</ul>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Tus datos para entrar en la app</p>
    <p class="mb-1">Dirección de la app: <strong>policialocalsapobla.es</strong></p>
    <p class="mb-1">Número de CP interno: <strong>tu número interno</strong> (por ejemplo: <strong>50</strong>)</p>
    <p>Contraseña: <strong>la misma que en la app anterior</strong>. Si no la habías cambiado, es tu número + sapobla, todo junto y en minúsculas (por ejemplo: <strong>50sapobla</strong>).</p>
</div>
<ul class="guia-indice">
    <li><a href="#part-1">Parte 1 · Entrar en la app y poner el email y la antigüedad</a></li>
    <li><a href="#part-2">Parte 2 · Poner la app en la pantalla del móvil</a></li>
    <li><a href="#part-3">Parte 3 · Configurar Telegram</a> <span class="guia-rojo">(TOTALMENTE OPCIONAL · de momento no es necesario)</span></li>
</ul>
<p>La configuración <strong>solo hay que hacerla una vez</strong>: 5 pasos para entrar y poner los datos (parte 1) y 8 más si quieres configurar Telegram (parte 3).</p>

<h2 class="guia-part" id="part-1">Parte 1 · Entrar en la app y poner el email y la antigüedad</h2>
<p>Primero entrarás en la app nueva y pondrás tu <strong>email</strong> y tu <strong>fecha de antigüedad</strong>.</p>

<x-guia-paso numero="1" titulo="Entra en policialocalsapobla.es" img="b01-login.jpg" alt="Pantalla de iniciar sesión">
    <p>Abre la dirección <strong>policialocalsapobla.es</strong> en el navegador del móvil.</p>
    <p><strong>Número de CP interno</strong>: tu número interno (ej.: 50).</p>
    <p><strong>Contraseña</strong>: la misma de la app anterior (si no la habías cambiado: número + sapobla, ej.: 50sapobla).</p>
    <p>Toca el botón azul <strong>Continuar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Verificación: escribe un número de agente" img="b02-verificacion.jpg" alt="Pantalla de verificación">
    <p>Después de tocar Continuar, saldrá una pantalla de <strong>verificación</strong>.</p>
    <p>En el recuadro <strong>Nº de agente</strong> escribe el número de agente de <strong>cualquier compañero en activo</strong> (el tuyo o el de otro).</p>
    <p>Toca el botón azul <strong>Entrar</strong>.</p>
    <div class="guia-caja guia-info">
        <p class="guia-caja-titulo">Bueno es saberlo</p>
        <p>En este móvil <strong>no te lo volverá a pedir en 30 días</strong>.</p>
    </div>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Toca tu número (Perfil)">
    <p>Ya estás dentro de la app.</p>
    <p>En la barra azul de arriba, toca el botón con el <strong>icono de persona y tu número</strong> (marcado en rojo). Se abrirá <strong>Mi perfil</strong>.</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/b03-barra.jpg') }}" alt="Barra de arriba con el botón del perfil" loading="lazy"></figure>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Escribe tu email y guárdalo" img="b04-email.jpg" alt="Apartado Email de Mi perfil">
    <p>En <strong>Mi perfil</strong>, busca el apartado <strong>Email</strong>.</p>
    <p>Escribe tu <strong>email</strong> y toca el botón <strong>Guardar email</strong>.</p>
    <div class="guia-caja guia-info">
        <p class="guia-caja-titulo">¿Por qué es necesario?</p>
        <p>Si un día olvidas la contraseña, la app te dejará recuperarla <strong>solo por email</strong>. Sin email no podrás recuperarla por tu cuenta.</p>
    </div>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Pon tu fecha de antigüedad y guárdala" img="b05-antiguedad.jpg" alt="Apartado Fecha de antigüedad">
    <p>Más abajo está el apartado <strong>Fecha de antigüedad</strong>.</p>
    <p>Pon el <strong>mes y el año</strong> en que entraste. El día no importa: puedes poner <strong>1</strong> (por ejemplo, 01/01/2026).</p>
    <p>Toca el botón <strong>Guardar antigüedad</strong> y confírmalo.</p>
    <p><strong>Revísala bien antes de guardar:</strong> solo puedes ponerla <strong>una vez</strong>. Después ya no podrás cambiarla tú; si está mal, pide al administrador o a un responsable del cuadrante que la corrija.</p>
</x-guia-paso>

<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">IMPORTANTE</p>
    <p>Cada apartado tiene <strong>su propio botón de guardar</strong>: <strong>Guardar email</strong> (paso 4) y <strong>Guardar antigüedad</strong> (paso 5). Toca los dos.</p>
    <p>Mientras te falte el email o la antigüedad, arriba en la app y en <strong>Mi perfil</strong> te saldrá un aviso que te lo recuerda.</p>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Recomendado: cambia la contraseña</p>
    <p>Si todavía usas la contraseña inicial (número + sapobla), te recomendamos que la cambies por una tuya.</p>
    <p>En <strong>Mi perfil</strong>, al final del todo, está el apartado <strong>Cambiar contraseña</strong>:</p>
    <ul>
        <li><strong>Contraseña actual</strong>: la que usas ahora.</li>
        <li><strong>Nueva contraseña</strong> y <strong>Repetir nueva contraseña</strong>: la nueva, dos veces (mínimo 8 caracteres).</li>
    </ul>
    <p>Toca el botón <strong>Cambiar contraseña</strong>. Si un día la olvidas, podrás recuperarla con el email del paso 4.</p>
</div>
<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">✔ Ya puedes usar la app</p>
    <p>Con esto ya lo tienes todo para usar la app. La parte 3 (Telegram) es <span class="guia-rojo">totalmente opcional y de momento no es necesaria</span>, aunque se recomienda.</p>
</div>

<x-guia-paso numero="?" etiqueta="SI OLVIDAS LA CONTRASEÑA" titulo="Toca «¿Has olvidado tu contraseña?»" img="b06-olvidada.jpg" alt="Enlace ¿Has olvidado tu contraseña?">
    <p>En la pantalla de entrar, toca <strong>¿Has olvidado tu contraseña?</strong>.</p>
    <p>Escribe el email que guardaste en el <strong>paso 4</strong> y sigue las instrucciones que te llegarán al correo.</p>
    <p>Si no pusiste email, contacta con <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>.</p>
</x-guia-paso>

<h2 class="guia-part" id="part-2">Parte 2 · Poner la app en la pantalla del móvil</h2>
<p>Así tendrás la app como un icono más en el móvil y no tendrás que escribir la dirección cada vez. <strong>Solo hay que hacerlo una vez.</strong></p>
<p><strong>Si tenías el icono de la app antigua</strong>, bórralo: ya no funciona.</p>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Nota sobre las fotos</p>
    <p>En las capturas de esta parte se ve la dirección antigua (<strong>plsapobla.netlify.app</strong>). Esa dirección <strong>ya no se usa</strong>: hemos reutilizado las imágenes para hacer la guía. Tú tienes que abrir <strong>policialocalsapobla.es</strong>. Los pasos son exactamente los mismos.</p>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Dos iconos posibles</p>
    <p>Puedes poner <strong>dos iconos diferentes</strong> en la pantalla del móvil, según lo que quieras. Los pasos para añadirlos son los mismos (iPhone o Android, a continuación); solo cambia la dirección que abres:</p>
    <p class="mb-1"><strong>1. La app completa</strong>: <strong>policialocalsapobla.es</strong></p>
    <p>Para hacerlo todo (perfil, cuadrante, permisos…). Hay que iniciar sesión.</p>
    <p class="mb-1"><strong>2. Vista directa del cuadrante</strong>: <strong>policialocalsapobla.es/vista</strong></p>
    <p>Para consultar rápidamente el cuadrante del mes <strong>sin iniciar sesión</strong>, con un <strong>PIN</strong>. Es la misma página que ves en la app en Cuadrante mensual y se actualiza sola cada minuto.</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/b07-vista.png') }}" alt="Vista directa del cuadrante" loading="lazy"></figure>
    <p class="text-muted texto-peq">Así se ve la vista directa del cuadrante (policialocalsapobla.es/vista).</p>
</div>
<div class="guia-caja guia-nota" id="pin-vista">
    <p class="guia-caja-titulo">La vista directa pide un PIN</p>
    <p>La primera vez que abras <strong>policialocalsapobla.es/vista</strong> te pedirá un <strong>PIN</strong>. Escríbelo y toca <strong>Ver cuadrante</strong>. En el mismo móvil <strong>no te lo volverá a pedir</strong> (solo si el PIN cambia).</p>
    <p>El PIN se lo tienes que pedir a <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>. Si ya has iniciado sesión en la app, no hace falta ponerlo.</p>
</div>

<h3 class="guia-sub">Si tienes iPhone</h3>
<x-guia-paso numero="1" titulo="Toca el botón de compartir" img="b-ios-1.jpg" alt="Botón de compartir en el iPhone" movil>
    <p>Abre en el navegador la dirección que quieras poner como icono (<strong>policialocalsapobla.es</strong> o <strong>policialocalsapobla.es/vista</strong>).</p>
    <p>Arriba, al lado de la dirección, toca el <strong>botón de compartir</strong> (un cuadrado con una flecha hacia arriba).</p>
    <p>(Si usas Safari, ese botón está <strong>abajo</strong> en la pantalla.)</p>
</x-guia-paso>
<x-guia-paso numero="2" titulo="Toca «Ver más»" img="b-ios-2.jpg" alt="Menú de compartir con Ver más" movil>
    <p>Se abrirá un menú.</p>
    <p>Abajo a la derecha, toca <strong>Ver más</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="3" titulo="Toca «Añadir a pantalla de inicio»" img="b-ios-3.jpg" alt="Opción Añadir a pantalla de inicio" movil>
    <p>En la lista, toca <strong>Añadir a pantalla de inicio</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="4" titulo="Toca «Añadir»">
    <p>Arriba a la derecha, toca <strong>Añadir</strong>.</p>
    <div class="guia-caja guia-ok">
        <p class="guia-caja-titulo">✔ LO HAS HECHO BIEN SI…</p>
        <p>…en la pantalla de tu móvil aparece un <strong>icono nuevo de la Policía Local</strong>. A partir de ahora, tócalo para entrar en la app.</p>
    </div>
</x-guia-paso>

<h3 class="guia-sub">Si tienes Android</h3>
<x-guia-paso numero="1" titulo="Toca los tres puntos ⋮" img="b-and-1.jpg" alt="Menú de tres puntos en Chrome" movil>
    <p>Abre con el navegador <strong>Chrome</strong> la dirección que quieras poner como icono (<strong>policialocalsapobla.es</strong> o <strong>policialocalsapobla.es/vista</strong>).</p>
    <p>Arriba a la derecha, toca los <strong>tres puntos ⋮</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="2" titulo="Toca «Instalar y crear acceso directo»" img="b-and-2.jpg" alt="Opción Instalar y crear acceso directo" movil>
    <p>Se abrirá un menú.</p>
    <p>Toca <strong>Instalar y crear acceso directo</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="3" titulo="Toca «Crear acceso directo»" img="b-and-3.jpg" alt="Opción Crear acceso directo" movil>
    <p>Abajo saldrán dos opciones.</p>
    <p>Toca <strong>Crear acceso directo</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="4" titulo="Toca «Añadir»" img="b-and-4.jpg" alt="Botón Añadir con el nombre de la app" movil>
    <p>Saldrá el nombre <strong>Policia Local de Sa Pobla</strong>.</p>
    <p>Toca <strong>Añadir</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="5" titulo="Toca «Añadir» otra vez" img="b-and-5.jpg" alt="Confirmación Añadir" movil>
    <p>El móvil te pide confirmación.</p>
    <p>Toca <strong>Añadir</strong>.</p>
    <div class="guia-caja guia-ok">
        <p class="guia-caja-titulo">✔ LO HAS HECHO BIEN SI…</p>
        <p>…en la pantalla de tu móvil aparece un <strong>icono nuevo de la Policía Local</strong>. A partir de ahora, tócalo para entrar en la app.</p>
    </div>
</x-guia-paso>

<h2 class="guia-part" id="part-3">Parte 3 · Configurar Telegram (TOTALMENTE OPCIONAL)</h2>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">⚠ ESTA PARTE ES TOTALMENTE OPCIONAL</p>
    <p><strong>De momento NO es necesario hacerla.</strong> La app funciona y se puede usar perfectamente sin configurar Telegram.</p>
    <p>Aun así, se recomienda: si lo configuras, aprovecharás mejor la app, porque los avisos te llegarán directamente al móvil, sin tener que entrar en la app para ver si hay novedades.</p>
    <p>Si quieres configurarlo, son 8 pasos cortos y solo hay que hacerlo una vez.</p>
</div>
<p>Ahora conseguiremos un número que identifica tu Telegram (el «ID») y saludaremos al bot de la Policía. La app lo necesita para poder enviarte avisos.</p>

<x-guia-paso numero="6" titulo="Abre Telegram y busca «myidbot»" img="b-tg-06.jpg" alt="Barra de búsqueda de Telegram" movil>
    <p>Abre la aplicación <strong>Telegram</strong>.</p>
    <p>Arriba del todo está la <strong>barra de búsqueda</strong> (marcada en rojo). Tócala.</p>
    <p>Escribe: <strong>myidbot</strong></p>
</x-guia-paso>
<x-guia-paso numero="7" titulo="Toca «IDBot»" img="b-tg-07.jpg" alt="Resultado IDBot" movil>
    <p>Saldrá una lista.</p>
    <p>Toca <strong>IDBot</strong>: es el que tiene el <strong>icono azul con una huella dactilar</strong>.</p>
    <div class="guia-caja guia-alerta">
        <p class="guia-caja-titulo">⚠ ATENCIÓN</p>
        <p>Hay otros nombres parecidos (MyIdBot, @myidbot…). Elige <strong>IDBot</strong>, el del icono azul.</p>
    </div>
</x-guia-paso>
<x-guia-paso numero="8" titulo="Toca el botón «Start»" img="b-tg-08.jpg" alt="Botón Start" movil>
    <p>Abajo en la pantalla hay un botón azul que dice <strong>Start</strong>.</p>
    <p>Tócalo.</p>
</x-guia-paso>
<x-guia-paso numero="9" titulo="Escribe /getid y apunta el número" img="b-tg-09.jpg" alt="Respuesta del bot con el ID" movil>
    <p>En el cuadro de mensaje escribe: <strong>/getid</strong> (con la barra / delante y todo junto).</p>
    <p>Envía el mensaje.</p>
    <p>El bot responderá: «Your own ID is:» y un número largo. Ese es <strong>tu ID</strong>.</p>
    <div class="guia-caja guia-nota">
        <p class="guia-caja-titulo">IMPORTANTE</p>
        <p>Apúntate ese número o cópialo: lo necesitarás en el <strong>paso 12</strong>.</p>
    </div>
</x-guia-paso>
<x-guia-paso numero="10" titulo="Busca «plsapobla»" img="b-tg-10.jpg" alt="Resultado plsapobla">
    <p>Igual que en el paso 6, toca la barra de búsqueda de Telegram.</p>
    <p>Ahora escribe: <strong>plsapobla</strong></p>
    <p>Toca <strong>plsapobla</strong> (el del escudo de la Policía).</p>
</x-guia-paso>
<x-guia-paso numero="11" titulo="Envía un mensaje a plsapobla" img="b-tg-11.jpg" alt="Mensaje hola a plsapobla" movil>
    <p>Dentro del chat de plsapobla, escribe cualquier mensaje, por ejemplo: <strong>hola</strong></p>
    <p>Envía el mensaje.</p>
    <div class="guia-caja guia-alerta">
        <p class="guia-caja-titulo">⚠ ATENCIÓN</p>
        <p>Este paso es <strong>imprescindible</strong>: si no envías ningún mensaje a plsapobla, la app no podrá enviarte avisos, aunque guardes bien el ID.</p>
    </div>
</x-guia-paso>
<x-guia-paso numero="12" titulo="Vuelve a la app y guarda tu ID de Telegram" img="b-tg-12.jpg" alt="Apartado Telegram de Mi perfil">
    <p>Vuelve a la app, a <strong>Mi perfil</strong> (como en el paso 3).</p>
    <p>Busca el apartado <strong>Telegram</strong>.</p>
    <p>En el recuadro <strong>Chat ID</strong> escribe el número que apuntaste en el paso 9.</p>
    <p>Toca el botón <strong>Guardar chat ID</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="13" titulo="Haz la prueba: toca «Probar Telegram»" img="b-tg-13.jpg" alt="Botón Probar Telegram">
    <p>En el mismo apartado <strong>Telegram</strong>, toca el botón <strong>Probar Telegram</strong>.</p>
    <div class="guia-caja guia-ok">
        <p class="guia-caja-titulo">✔ LO HAS HECHO BIEN SI…</p>
        <p>…en Telegram, en el chat de plsapobla, te llega un mensaje de prueba como este.</p>
        <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/b-tg-13b.jpg') }}" alt="Mensaje de prueba en Telegram" loading="lazy"></figure>
    </div>
    <p>Si no te llega, comprueba que has hecho el paso 11 (enviar «hola» a plsapobla) y que el número del paso 12 es correcto.</p>
</x-guia-paso>

<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">¡Enhorabuena! Ya lo tienes todo configurado.</p>
    <p>No tendrás que volver a hacerlo. A partir de ahora, la app te enviará los avisos por Telegram.</p>
</div>
@endsection
