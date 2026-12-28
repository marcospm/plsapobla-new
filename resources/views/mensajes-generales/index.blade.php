@extends('layouts.app')

@section('title', 'Mensajes generales · Policía Local de Sa Pobla')

@section('content')
@php $F = \App\Support\Fechas::class; @endphp
<div class="container">
    <x-cabecera titulo="Mensajes generales" ayuda="Un aviso que sale en una ventana al entrar en la app." :volver="route('dashboard')">
        <x-slot:mas>Un aviso para toda la plantilla o solo para los agentes que marques en «A quién le sale»: a cada uno le sale en una ventana al entrar en la app, y no desaparece hasta que pulsa «Marcar como leído». Si tiene varios sin leer, le salen de uno en uno. En «Ver quién lo ha leído», con «Quitar leído» haces que a un agente le vuelva a salir.</x-slot:mas>
    </x-cabecera>

    <div class="card mb-4">
        <form method="POST" action="{{ route('mensajes-generales.store') }}" class="card-body">
            @csrf
            <h2 class="h5" style="margin-top:0">Nuevo mensaje</h2>
            <div class="form-group">
                <label class="form-label" for="mg-titulo">Título</label>
                <input class="form-control" id="mg-titulo" name="titulo" required maxlength="150" value="{{ old('titulo') }}" placeholder="Cambio en el horario del vestuario">
            </div>
            <div class="form-group">
                <label class="form-label" for="mg-texto">Mensaje</label>
                @include('mensajes-generales.editor', ['id' => 'mg-texto', 'valor' => old('mg_id') ? '' : (string) old('texto')])
            </div>
            @include('mensajes-generales.destinatarios', ['clave' => 'nuevo', 'marcados' => old('elegir_destinatarios') && ! old('mg_id') ? (array) old('destinatarios', []) : null])
            <button class="btn btn-primary" type="submit">Publicar mensaje</button>
        </form>
    </div>

    <div class="card"><div class="card-body">
        <h2 class="h5" style="margin-top:0">Mensajes publicados</h2>
        @forelse ($lista as $m)
            @php
                $soloA = $elegidos[$m->id] ?? null;
                $lectores = ($leidos[$m->id] ?? collect())->when($soloA !== null, fn ($l) => $l->filter(fn ($x) => in_array((int) $x->policia_id, $soloA, true))->values());
                $sinLeer = $plantilla->when($soloA !== null, fn ($pl) => $pl->filter(fn ($p) => in_array((int) $p->id, $soloA, true)))
                    ->reject(fn ($p) => $lectores->contains('policia_id', $p->id));
                $agente = fn ($p) => ($p->numero_interno ? 'Nº '.$p->numero_interno : $p->username).($p->nombre ? ' · '.$p->nombre : '');
            @endphp
            <div class="mb-4" id="mg-{{ $m->id }}" style="border-top:1px solid var(--border-color, #e5e7eb);padding-top:.75rem">
                <div class="d-flex justify-content-between gap-2" style="flex-wrap:wrap;align-items:flex-start">
                    <div>
                        <strong>{{ $m->titulo }}</strong>
                        @if ($m->activo)<span class="badge badge-success">Publicado</span>@else<span class="badge badge-secondary">Retirado</span>@endif
                        <br><small class="text-muted">{{ (new DateTimeImmutable($m->created_at))->setTimezone($F::tz())->format('d/m/Y H:i') }} · {{ $soloA === null ? 'Para todos' : 'Para '.count($soloA).' '.(count($soloA) === 1 ? 'agente' : 'agentes') }} · Leído por {{ $lectores->count() }} de {{ $lectores->count() + $sinLeer->count() }} agentes @if ($m->editado_en ?? null) · editado el {{ (new DateTimeImmutable($m->editado_en))->setTimezone($F::tz())->format('d/m/Y H:i') }}@endif</small>
                    </div>
                    <div class="d-flex gap-2">
                        <form method="POST" action="{{ route('mensajes-generales.activar', $m->id) }}">@csrf<button class="btn btn-sm btn-secondary" type="submit">{{ $m->activo ? 'Retirar' : 'Volver a publicar' }}</button></form>
                        <form method="POST" action="{{ route('mensajes-generales.destroy', $m->id) }}" onsubmit="return confirm('¿Borrar este mensaje? No se puede deshacer.')">@csrf<button class="btn btn-sm btn-danger" type="submit">Borrar</button></form>
                    </div>
                </div>
                <div class="mg-texto" style="margin:.5rem 0 0">{!! \App\Support\TextoConFormato::html($m->texto) !!}</div>
                <details class="mt-2 mg-editar" @if (old('mg_id') == $m->id) open @endif>
                    <summary class="btn btn-sm btn-secondary">Editar</summary>
                    <form method="POST" action="{{ route('mensajes-generales.update', $m->id) }}" class="card" style="margin-top:.5rem"><div class="card-body">
                        @csrf
                        <input type="hidden" name="mg_id" value="{{ $m->id }}">
                        <div class="form-group">
                            <label class="form-label" for="mg-titulo-{{ $m->id }}">Título</label>
                            <input class="form-control" id="mg-titulo-{{ $m->id }}" name="titulo" required maxlength="150" value="{{ old('mg_id') == $m->id ? old('titulo') : $m->titulo }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="mg-texto-{{ $m->id }}">Mensaje</label>
                            @include('mensajes-generales.editor', ['id' => 'mg-texto-'.$m->id, 'valor' => old('mg_id') == $m->id ? (string) old('texto') : $m->texto])
                        </div>
                        @include('mensajes-generales.destinatarios', ['clave' => $m->id, 'marcados' => old('mg_id') == $m->id && old('elegir_destinatarios') ? (array) old('destinatarios', []) : $soloA])
                        <p class="form-help">Quien aún no lo ha leído verá el texto nuevo al momento. A quien ya lo marcó como leído no le vuelve a salir.</p>
                        <button class="btn btn-primary" type="submit">Guardar cambios</button>
                    </div></form>
                </details>
                <details class="mt-2">
                    <summary style="cursor:pointer">Ver quién lo ha leído</summary>
                    <div class="d-flex gap-4 mt-2" style="flex-wrap:wrap;align-items:flex-start">
                        <div style="min-width:220px;flex:1">
                            <strong>Lo han leído ({{ $lectores->count() }})</strong>
                            @if ($lectores->isEmpty())
                                <p class="text-muted m-0"><small>Nadie todavía.</small></p>
                            @else
                                <ul class="m-0" style="padding-left:1.2rem">
                                    @foreach ($lectores as $l)
                                        <li style="margin-bottom:.25rem">{{ $agente($l) }} <small class="text-muted">· {{ (new DateTimeImmutable($l->leido_en))->setTimezone($F::tz())->format('d/m/Y H:i') }}</small>
                                            <form method="POST" action="{{ route('mensajes-generales.quitar-leido', [$m->id, $l->policia_id]) }}" style="display:inline"
                                                  data-confirmar="¿Quitar el «Leído» de {{ $agente($l) }}? Le volverá a salir el mensaje al entrar." data-confirmar-boton="Quitar leído">
                                                @csrf<button class="btn btn-sm btn-secondary mg-quitar-leido" type="submit" style="padding:.1rem .5rem;font-size:.8rem">Quitar leído</button>
                                            </form>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                        <div style="min-width:220px;flex:1">
                            <strong>Aún no lo han leído ({{ $sinLeer->count() }})</strong>
                            @if ($sinLeer->isEmpty())
                                <p class="text-muted m-0"><small>Todos lo han leído.</small></p>
                            @else
                                <ul class="m-0" style="padding-left:1.2rem">
                                    @foreach ($sinLeer as $p)
                                        <li>{{ $agente($p) }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    </div>
                </details>
            </div>
        @empty
            <p class="text-muted m-0">Aún no hay mensajes.</p>
        @endforelse
    </div></div>
</div>
<script>
    document.querySelectorAll('[data-mg-destinatarios]').forEach(function (caja) {
        var casillas = caja.querySelectorAll('input[name="destinatarios[]"]');
        var cuenta = caja.querySelector('[data-mg-cuenta]');
        var contar = function () {
            var marcadas = Array.prototype.filter.call(casillas, function (c) { return c.checked; }).length;
            cuenta.textContent = '(' + marcadas + ' de ' + casillas.length + ')';
            casillas[0] && casillas[0].setCustomValidity(marcadas ? '' : 'Marca al menos un agente al que le salga el mensaje.');
        };
        caja.querySelectorAll('[data-mg-marcar]').forEach(function (b) {
            b.addEventListener('click', function () {
                casillas.forEach(function (c) { c.checked = b.dataset.mgMarcar === '1'; });
                contar();
            });
        });
        casillas.forEach(function (c) { c.addEventListener('change', contar); });
        contar();
    });

    // Editor con formato: la barra aplica el formato a lo seleccionado y al enviar se copia al campo «texto».
    document.querySelectorAll('[data-mg-editor]').forEach(function (editor) {
        var area = editor.querySelector('.mg-editor-area');
        var campo = editor.querySelector('textarea[name="texto"]');
        var form = editor.closest('form');
        var copiar = function () { campo.value = area.innerHTML; };
        var aplicar = function (cmd, valor) {
            area.focus();
            document.execCommand('styleWithCSS', false, false);
            document.execCommand(cmd, false, valor);
            copiar();
        };
        // Sin perder la selección del texto al pulsar un botón.
        editor.querySelectorAll('.mg-editor-barra button').forEach(function (b) {
            b.addEventListener('mousedown', function (e) { e.preventDefault(); });
        });
        editor.querySelectorAll('[data-mg-cmd]').forEach(function (b) {
            b.addEventListener('click', function () {
                var cmd = b.dataset.mgCmd;
                if (cmd === 'createLink') {
                    var url = window.prompt('Dirección del enlace (https://…):', 'https://');
                    if (!url || url === 'https://') { return; }
                    if (!/^(https?:\/\/|mailto:)/i.test(url)) { url = 'https://' + url; }
                    aplicar('createLink', url);
                    return;
                }
                if (cmd === 'removeFormat') {
                    aplicar('removeFormat');
                    aplicar('unlink');
                    return;
                }
                aplicar(cmd);
            });
        });
        editor.querySelectorAll('[data-mg-color]').forEach(function (b) {
            b.addEventListener('click', function () { aplicar('foreColor', b.dataset.mgColor); });
        });
        area.addEventListener('input', copiar);
        form.addEventListener('submit', function (e) {
            copiar();
            if (!area.innerText.trim()) {
                e.preventDefault();
                e.stopImmediatePropagation();
                alert('Escribe el mensaje.');
                area.focus();
            }
        }, true);
    });
</script>
@endsection
