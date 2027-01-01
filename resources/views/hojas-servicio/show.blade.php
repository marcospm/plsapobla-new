@extends('layouts.app')

@section('title', 'Hoja de servicio · Policía Local de Sa Pobla')

@section('content')
@php
    $CM = \App\Support\CuadranteMensual::class; $F = \App\Support\Fechas::class;
    $ro = $editar ? '' : ' readonly disabled';
    $yo = (int) auth()->id();
    $miFila = collect($agentes)->firstWhere('policiaId', $yo);
    $ordenesForm = count($ordenes) ? $ordenes : [['ordenId' => null, 'ordenTexto' => '', 'horaInicio' => '', 'horaFinal' => '', 'lugar' => '', 'descripcion' => '']];
    if ($editar) { $ordenesForm[] = ['ordenId' => null, 'ordenTexto' => '', 'horaInicio' => '', 'horaFinal' => '', 'lugar' => '', 'descripcion' => '', 'nueva' => true]; }
@endphp
<div class="container">
    <div class="d-flex justify-content-between mb-3 page-actions no-print" style="flex-wrap:wrap;gap:0.75rem">
        <div>
            <h1>Hoja de servicio</h1>
            <p class="text-muted">{{ $editar ? 'Modo edición · cualquier agente puede completarla' : 'Modo consulta · solo lectura' }}</p>
        </div>
        <div class="hoja-acciones">
            <a href="{{ route('hojas-servicio.show', $h->id) }}" class="btn btn-secondary hoja-accion-modo{{ $editar ? '' : ' is-active-mode' }}">Consultar</a>
            <a href="{{ route('hojas-servicio.edit', $h->id) }}" class="btn btn-primary hoja-accion-modo{{ $editar ? ' is-active-mode' : '' }}">Editar</a>
            <button type="button" class="btn btn-secondary" id="hoja-imprimir">Imprimir / PDF</button>
            @if ($editar)<button type="submit" form="form-hoja" class="btn btn-primary hoja-accion-guardar">Guardar</button>@endif
            <a href="{{ route('hojas-servicio.index') }}" class="btn btn-volver" data-volver>← Volver</a>
        </div>
    </div>

    <form method="POST" action="{{ route('hojas-servicio.update', $h->id) }}" id="form-hoja" data-confirmar-salida>
        @csrf
        <input type="hidden" name="version" value="{{ $h->actualizado_en }}">
    <article class="no-print hoja-tpl{{ $editar ? '' : ' hoja-tpl-consulta' }}" aria-label="Plantilla full de servei">
        <header class="hoja-tpl-cabecera">
            <p class="hoja-tpl-org">Policia Local · Sa Pobla</p>
            <h2 class="hoja-tpl-titulo">Full de servei</h2>
            <div class="hoja-tpl-datos">
                <div class="hoja-tpl-dato"><span class="hoja-tpl-dato-label">Dia</span><span class="hoja-tpl-dato-valor">{{ $F::conDia($h->fecha) }}</span></div>
                <div class="hoja-tpl-dato"><span class="hoja-tpl-dato-label">Torn</span><span class="hoja-tpl-dato-valor">{{ $CM::labelTurno($h->turno) }}</span></div>
                <div class="hoja-tpl-dato"><span class="hoja-tpl-dato-label">Agents</span><span class="hoja-tpl-dato-valor">{{ count($agentes) }}</span></div>
            </div>
        </header>

        <section class="hoja-tpl-agentes">
            <h3 class="hoja-tpl-seccion">Personal de servei · {{ count($agentes) }} agent{{ count($agentes) === 1 ? '' : 's' }}</h3>
            @if (count($agentes))
                <table class="hoja-tpl-tabla-agentes">
                    <thead><tr><th>Núm.</th><th>Signatura</th>@if ($editar)<th class="no-print"></th>@endif</tr></thead>
                    <tbody>
                    @foreach ($agentes as $a)
                        @php $ok = ! empty($a['firmado']); $esMio = (int) $a['policiaId'] === $yo; @endphp
                        <tr>
                            <td class="hoja-tpl-num-agente">{{ $a['numeroInterno'] ?: '—' }}</td>
                            <td>
                                @if ($editar && $esMio && $deTurno)
                                    <input type="hidden" name="firma_presente" value="1">
                                    <label class="hoja-firma-check no-print"><input type="checkbox" class="hoja-firma-checkbox" name="firmar" value="1" @checked($ok)> <span class="hoja-firma-check-text">{{ $ok ? 'Signat' : 'Signar' }}</span></label>
                                @elseif ($ok)
                                    <span class="hoja-firma-estado hoja-firma-estado-ok">Signat</span>
                                @elseif ($esMio && $editar)
                                    <span class="hoja-firma-estado text-muted">No puedes firmar: no estás de turno ese día</span>
                                @else
                                    <span class="hoja-firma-estado text-muted">Pendent</span>
                                @endif
                                <span class="hoja-firma-print">{{ $ok ? 'Signat' : '' }}</span>
                            </td>
                            @if ($editar)
                                <td class="no-print">@if (! $ok && \App\Services\HojaServicioService::puedeQuitarAgentes(auth()->user()))<button type="submit" form="form-agentes" name="policia_id" value="{{ $a['policiaId'] }}" class="btn btn-sm btn-gestion" title="Solo administración y responsables del cuadrante" onclick="document.getElementById('agentes-accion').value='quitar'">Quitar</button>@endif</td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @if ($editar)<p class="hoja-firma-ayuda no-print">Solo puedes firmar tu casilla, y únicamente si estás de turno ese día según el cuadrante. Marca la casilla y pulsa «Guardar».</p>@endif
            @else
                <p class="hoja-tpl-vacio">Sense agents en aquest full.
                    @if ($editar && $faltan) N’hi ha {{ $faltan }} al quadrant per a aquest dia/torn: incorpora’ls amb el botó de sota.
                    @elseif ($editar) El quadrant no té ningú de <strong>{{ $CM::labelTurno($h->turno) }}</strong> el <strong>{{ $F::corta($h->fecha) }}</strong>. Comprova la data/torn o afegeix agents a mà a sota.@endif
                </p>
            @endif

            @if ($editar)
                <div class="hoja-tpl-anadir no-print">
                    <label class="hoja-tpl-desc-label" for="hoja-add-agente">Añadir agente</label>
                    <div class="hoja-tpl-anadir-row">
                        <select id="hoja-add-agente" name="policia_id" form="form-agentes" class="form-control" @disabled($candidatos->isEmpty())>
                            <option value="">{{ $candidatos->isEmpty() ? 'No hay más agentes disponibles' : 'Elegir policía…' }}</option>
                            @foreach ($candidatos as $p)<option value="{{ $p->id }}">{{ $p->numero_interno ?: $p->id }}{{ $p->nombre ? ' · '.$p->nombre : '' }}</option>@endforeach
                        </select>
                        <button type="submit" form="form-agentes" class="btn btn-secondary" @disabled($candidatos->isEmpty()) onclick="document.getElementById('agentes-accion').value='anadir'">Añadir</button>
                        @if ($faltan)<button type="submit" form="form-agentes" class="btn btn-secondary" onclick="document.getElementById('agentes-accion').value='sincronizar'">Incorporar {{ $faltan }} del cuadrante</button>@endif
                    </div>
                    <p class="text-muted" style="font-size:.85rem">Añadir{{ \App\Services\HojaServicioService::puedeQuitarAgentes(auth()->user()) ? ' o quitar' : '' }} agentes guarda al momento; guarda antes lo que hayas escrito.@unless (\App\Services\HojaServicioService::puedeQuitarAgentes(auth()->user())) Para quitar a alguien, pídeselo a un responsable del cuadrante.@endunless</p>
                </div>
            @endif
        </section>

        @if ($previstas->isNotEmpty())
            <section class="hoja-tpl-previsto">
                <h3 class="hoja-tpl-seccion">Previst per al torn · ordres i instruccions del comandament</h3>
                <ul>
                    @foreach ($previstas as $v)
                        <li>
                            @if ($v->orden_id)
                                <span class="hoja-tpl-previsto-tipo">Ordre</span>
                                @if ($v->orden_titulo)<a href="{{ route('ordenes.pdf', $v->orden_id) }}" target="_blank" rel="noopener">{{ $F::corta($v->orden_fecha) }} · {{ $v->orden_titulo }}</a>@else {{ $v->instruccion ?: 'Orden' }} (ya no está en el catálogo) @endif
                            @else
                                <span class="hoja-tpl-previsto-tipo">Instrucció</span>{{ $v->instruccion }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="hoja-tpl-ordenes-ej">
            <h3 class="hoja-tpl-seccion">Ordres de servei</h3>
            @if ($editar)<p class="hoja-tpl-oe-ayuda no-print">Elige una orden del catálogo o escribe una referencia libre. Deja la fila vacía para no añadir nada.</p>@endif
            @foreach ($ordenesForm as $i => $o)
                @if (! $editar && empty($o['ordenId']) && ! trim(($o['ordenTexto'] ?? '').($o['descripcion'] ?? '').($o['lugar'] ?? ''))) @continue @endif
                <div class="hoja-tpl-orden-ej">
                    <div class="hoja-tpl-orden-ej-top">
                        <span class="hoja-tpl-num">{{ $i + 1 }}</span>
                        <select class="hoja-tpl-input hoja-tpl-select" aria-label="Orden {{ $i + 1 }} del catálogo" name="ordenes[{{ $i }}][ordenId]"{!! $ro !!}>
                            <option value="">— Otra / sin catálogo —</option>
                            @if (! empty($o['ordenId']) && ! $catalogo->contains('id', $o['ordenId']))<option value="{{ $o['ordenId'] }}" selected>{{ ($o['ordenTitulo'] ?? '') ?: 'Orden' }} (ya no está en el catálogo)</option>@endif
                            @foreach ($catalogo as $c)<option value="{{ $c->id }}" @selected((int) ($o['ordenId'] ?? 0) === (int) $c->id)>{{ $F::corta($c->fecha) }} · {{ $c->titulo }}</option>@endforeach
                        </select>
                        <input class="hoja-tpl-input" aria-label="Orden {{ $i + 1 }}: referencia o título" name="ordenes[{{ $i }}][ordenTexto]" value="{{ old("ordenes.$i.ordenTexto", $o['ordenTexto'] ?? '') }}" maxlength="200" placeholder="{{ $editar ? 'Referencia / título (si es otra)' : '' }}"{!! $ro !!}>
                    </div>
                    <div class="hoja-tpl-orden-ej-horas">
                        <label class="hoja-tpl-hora-label">Inici <input type="time" class="hoja-tpl-input" name="ordenes[{{ $i }}][horaInicio]" value="{{ old("ordenes.$i.horaInicio", $o['horaInicio'] ?? '') }}"{!! $ro !!}></label>
                        <label class="hoja-tpl-hora-label">Final <input type="time" class="hoja-tpl-input" name="ordenes[{{ $i }}][horaFinal]" value="{{ old("ordenes.$i.horaFinal", $o['horaFinal'] ?? '') }}"{!! $ro !!}></label>
                        <label class="hoja-tpl-hora-label hoja-tpl-lugar-label">Lloc <input class="hoja-tpl-input" name="ordenes[{{ $i }}][lugar]" value="{{ old("ordenes.$i.lugar", $o['lugar'] ?? '') }}" maxlength="200"{!! $ro !!}></label>
                    </div>
                    <textarea class="hoja-tpl-textarea" rows="2" aria-label="Orden {{ $i + 1 }}: lo realizado" name="ordenes[{{ $i }}][descripcion]" maxlength="2000" placeholder="{{ $editar ? 'Descripción de lo realizado…' : '' }}"{!! $ro !!}>{{ old("ordenes.$i.descripcion", $o['descripcion'] ?? '') }}</textarea>
                </div>
            @endforeach
            @if (! $editar && ! count($ordenes))<p class="hoja-tpl-vacio">Cap ordre executada.</p>@endif
            @if ($editar)<p class="text-muted no-print" style="font-size:.85rem">Al guardar aparece una fila nueva vacía para añadir otra orden.</p>@endif
        </section>

        @foreach (['anverso' => 'Anvers · actuacions 1–5', 'reverso' => 'Revers · actuacions 6–14'] as $cara => $titulo)
            @if ($cara === 'reverso')<div class="hoja-tpl-corte" aria-hidden="true">— revers —</div>@endif
            <section class="hoja-tpl-servicios">
                <h3 class="hoja-tpl-seccion">{{ $titulo }}</h3>
                @foreach ($servicios as $i => $s)
                    @continue(($s['cara'] ?? ($i < 5 ? 'anverso' : 'reverso')) !== $cara)
                    <div class="hoja-tpl-servicio">
                        <div class="hoja-tpl-servicio-meta">
                            <span class="hoja-tpl-num">{{ $s['numero'] ?? $i + 1 }}</span>
                            <label class="hoja-tpl-hora-label">Hora <input type="time" class="hoja-tpl-input" name="servicios[{{ $i }}][hora]" value="{{ old("servicios.$i.hora", $s['hora'] ?? '') }}"{!! $ro !!}></label>
                            <label class="hoja-tpl-hora-label hoja-tpl-lugar-label">Lloc <input class="hoja-tpl-input" name="servicios[{{ $i }}][lugar]" value="{{ old("servicios.$i.lugar", $s['lugar'] ?? '') }}" maxlength="200"{!! $ro !!}></label>
                        </div>
                        <div class="hoja-tpl-servicio-body">
                            <label class="hoja-tpl-desc-label" for="serv-desc-{{ $i }}">Actuació</label>
                            <textarea id="serv-desc-{{ $i }}" class="hoja-tpl-textarea hoja-tpl-textarea-servicio" rows="3" maxlength="2000" name="servicios[{{ $i }}][descripcion]" placeholder="{{ $editar ? 'Què s’ha fet…' : '' }}"{!! $ro !!}>{{ old("servicios.$i.descripcion", $s['descripcion'] ?? '') }}</textarea>
                            @if (! empty($s['actualizadoPorId']))<small class="text-muted no-print">Última edición: núm. {{ $nums[$s['actualizadoPorId']] ?? '—' }}</small>@endif
                        </div>
                    </div>
                @endforeach
            </section>
        @endforeach

        <section class="hoja-tpl-notas">
            <h3 class="hoja-tpl-seccion">Observacions</h3>
            <textarea class="hoja-tpl-textarea" aria-label="Notes generals" name="notas" rows="3" maxlength="4000" placeholder="{{ $editar ? 'Notes generals del torn…' : '' }}"{!! $ro !!}>{{ old('notas', $h->notas) }}</textarea>
        </section>

        <footer class="hoja-tpl-pie">
            Creat per núm. {{ $nums[$h->creado_por_id] ?? '—' }} · Darrera edició: {{ $h->actualizado_en ? $F::fechaHora($F::deBd($h->actualizado_en)) : '—' }}@if ($h->actualizado_por_id) per núm. {{ $nums[$h->actualizado_por_id] ?? '—' }}@endif
        </footer>
    </article>
    @if ($editar)
        <div class="hoja-guardar-barra no-print"><button class="btn btn-primary">Guardar</button></div>
    @endif
    </form>

    @if ($editar)
        <form method="POST" action="{{ route('hojas-servicio.agentes', $h->id) }}" id="form-agentes" class="no-print">@csrf<input type="hidden" name="accion" id="agentes-accion" value="anadir"></form>
    @endif
    @if ($puedeEliminar)
        <form method="POST" action="{{ route('hojas-servicio.destroy', $h->id) }}" class="mt-4 no-print" data-confirmar="¿Eliminar esta hoja de servicio? Esta acción no se puede deshacer." data-confirmar-peligro>
            @csrf<button @class(['btn btn-danger btn-sm', 'con-escudo' => (int) $h->creado_por_id !== (int) auth()->id()])>Eliminar hoja</button>
        </form>
    @endif
    @include('hojas-servicio._papel-css')
    <div class="print-only">@include('hojas-servicio._papel')</div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // En papel sale lo guardado: si queda algo sin guardar, se avisa antes.
    var form = document.getElementById('form-hoja'), boton = document.getElementById('hoja-imprimir');
    var texto = function () { return new URLSearchParams(new FormData(form)).toString(); }, guardado = texto();
    boton.addEventListener('click', function () {
        if (texto() === guardado) { window.print(); return; }
        window.confirmarDialogo('Tienes cambios sin guardar y no saldrán impresos.', { boton: 'Imprimir lo guardado', no: 'Volver' }).then(function (si) { if (si) { window.print(); } });
    });
})();
</script>
@endpush
