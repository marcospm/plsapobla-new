<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Política de privacitat · {{ $w['hero']['title'] }}</title>
    <link rel="icon" href="{{ \App\Support\Recurso::url('favicon.ico') }}" sizes="any">
    <link rel="stylesheet" href="{{ \App\Support\Recurso::url('css/app.css') }}">
    <link rel="stylesheet" href="{{ \App\Support\Recurso::url('css/extra.css') }}">
</head>
<body>
@php $logo = preg_match('#^https?://#', $w['hero']['logoSrc']) ? $w['hero']['logoSrc'] : \App\Support\Recurso::url($w['hero']['logoSrc']); @endphp
<div class="pl-home">
    <header class="pl-home-top" style="position:static;background:#0f2d5c">
        <a class="pl-home-top-brand" href="{{ route('web.home') }}"><img src="{{ $logo }}" alt="" width="40" height="40"><span>{{ $w['brandShort'] }}</span></a>
    </header>
    <main class="pl-home-info">
        <div class="pl-home-section-inner">
            <h1 class="pl-home-info-title">Política de privacitat de «Copias plsapobla»</h1>
            <p class="pl-home-section-lead">Aquesta pàgina explica com fa servir Google Drive la connexió «Copias plsapobla», que desa còpies de seguretat d'aquesta aplicació.</p>
            <div class="pl-home-acc-body">
                <h2>Qui la fa servir</h2>
                <p>Només l'administrador de l'aplicació, amb el seu compte de Google. Els agents i els visitants de la web no hi han de connectar cap compte.</p>
                <h2>A què accedeix</h2>
                <p>Només als fitxers i carpetes de Google Drive que crea la mateixa connexió (permís «drive.file»). No pot veure la resta de fitxers del Drive.</p>
                <h2>Per a què</h2>
                <p>Exclusivament per pujar les còpies de seguretat de la base de dades, comprovar-les i esborrar les antigues. Les còpies s'envien per una connexió segura (HTTPS).</p>
                <h2>Amb qui es comparteixen les dades</h2>
                <p>Les dades obtingudes de Google no es venen, no es fan servir per a publicitat i no se cedeixen a tercers. Les còpies queden al Google Drive de l'administrador.</p>
                <h2>Com es retira el permís</h2>
                <p>L'administrador el pot retirar quan vulgui a <a href="https://myaccount.google.com/connections" rel="noopener noreferrer">les connexions del seu compte de Google</a> i esborrar les còpies del seu Drive.</p>
                <h2>Contacte</h2>
                <p><a href="mailto:{{ $w['contact']['email'] }}">{{ $w['contact']['email'] }}</a></p>
            </div>
        </div>
    </main>
    <footer class="pl-home-footer"><p>{{ $w['footer']['line'] }}</p></footer>
</div>
</body>
</html>
