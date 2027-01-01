@extends('layouts.app')

@section('title', 'Configuración web · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div><h1>Configuración web</h1><p class="text-muted">Contenido de la página pública (la que ve cualquiera sin iniciar sesión).</p></div>
        <div class="d-flex gap-2"><a href="{{ route('web.home') }}" target="_blank" class="btn btn-volver">Ver web</a><a href="{{ route('dashboard') }}" class="btn btn-volver" data-volver>← Volver</a></div>
    </div>
    <form method="POST" action="{{ route('web.update') }}" class="card"><div class="card-body">
        @csrf
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            <div class="form-group"><label class="form-label" for="web-brandShort">Marca corta</label><input class="form-control" id="web-brandShort" name="brandShort" value="{{ $w['brandShort'] }}"></div>
            <div class="form-group"><label class="form-label" for="web-intranetLabel">Texto botón intranet</label><input class="form-control" id="web-intranetLabel" name="intranetLabel" value="{{ $w['intranetLabel'] }}"></div>
        </div>
        <fieldset class="form-group"><legend class="form-label">Portada</legend>
            @foreach (['title' => 'Título', 'lead' => 'Subtítulo', 'logoSrc' => 'Logo (ruta o URL)', 'ctaPrimaryLabel' => 'Botón principal (texto)', 'ctaPrimaryTel' => 'Botón principal (teléfono)', 'ctaSecondaryLabel' => 'Botón secundario'] as $k => $l)
                <div class="form-group"><label class="form-label" for="web-hero-{{ $k }}">{{ $l }}</label><input class="form-control" id="web-hero-{{ $k }}" name="hero[{{ $k }}]" value="{{ $w['hero'][$k] }}" @if ($k === 'title') required @endif></div>
            @endforeach
        </fieldset>
        <fieldset class="form-group"><legend class="form-label">Contacto</legend>
            <div class="d-flex gap-2" style="flex-wrap:wrap">
                @foreach (['addressLabel' => 'Etiqueta dirección', 'address' => 'Dirección', 'phoneLabel' => 'Etiqueta teléfono', 'emailLabel' => 'Etiqueta correo', 'email' => 'Correo', 'socialLabel' => 'Etiqueta redes'] as $k => $l)
                    <div class="form-group" style="min-width:14rem;flex:1"><label class="form-label" for="web-contact-{{ $k }}">{{ $l }}</label><input class="form-control" id="web-contact-{{ $k }}" name="contact[{{ $k }}]" value="{{ $w['contact'][$k] }}" @if ($k === 'email') type="email" required @endif></div>
                @endforeach
            </div>
            <div class="form-group"><label class="form-label" for="web-telefonos">Teléfonos (uno por línea: texto | número)</label><textarea class="form-control" id="web-telefonos" name="telefonos" rows="3">{{ collect($w['contact']['phones'])->map(fn ($p) => $p['label'].' | '.$p['tel'])->implode("\n") }}</textarea></div>
            <div class="form-group"><label class="form-label" for="web-redes">Redes y enlaces (uno por línea: texto | https://…)</label><textarea class="form-control" id="web-redes" name="redes" rows="3">{{ collect($w['contact']['social'])->map(fn ($l) => $l['label'].' | '.$l['href'])->implode("\n") }}</textarea></div>
        </fieldset>
        <fieldset class="form-group"><legend class="form-label">Información</legend>
            <div class="form-group"><label class="form-label" for="web-info_title">Título</label><input class="form-control" id="web-info_title" name="info_title" value="{{ $w['info']['title'] }}"></div>
            <div class="form-group"><label class="form-label" for="web-info_lead">Entradilla</label><input class="form-control" id="web-info_lead" name="info_lead" value="{{ $w['info']['lead'] }}"></div>
            <div class="form-group"><label class="form-label" for="web-secciones">Secciones (formato JSON)</label>
                <textarea class="form-control" id="web-secciones" name="secciones" rows="18" style="font-family:monospace;font-size:0.85rem" spellcheck="false">{{ old('secciones', $secciones) }}</textarea>
                <p class="form-help">Cada sección tiene «summary» (título) y «kind»: «bullets» (lista «items»), «rich» («paragraphs», «bullets», «note») o «cards» (lista de {«title», «body»}). Cambia solo los textos entre comillas.</p></div>
        </fieldset>
        <fieldset class="form-group"><legend class="form-label">Pie</legend>
            <div class="form-group"><label class="form-label" for="web-footer-line">Línea</label><input class="form-control" id="web-footer-line" name="footer[line]" value="{{ $w['footer']['line'] }}"></div>
            <div class="form-group"><label class="form-label" for="web-footer-meta">Datos</label><input class="form-control" id="web-footer-meta" name="footer[meta]" value="{{ $w['footer']['meta'] }}"></div>
        </fieldset>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Guardar</button></div>
    </div></form>
</div>
@endsection
