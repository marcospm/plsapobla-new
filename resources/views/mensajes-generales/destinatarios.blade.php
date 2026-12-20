{{--
    Casillas para elegir a qué agentes les sale el mensaje. $marcados: ids marcados (null = todos). $clave: sufijo
    único de los id del formulario.
--}}
@php
    $marcados = $marcados === null ? $plantilla->pluck('id')->map(fn ($i) => (int) $i)->all() : array_map('intval', $marcados);
@endphp
<fieldset class="form-group mg-destinatarios" data-mg-destinatarios style="border:1px solid var(--border-color, #e5e7eb);border-radius:.5rem;padding:.5rem .75rem .6rem">
    <input type="hidden" name="elegir_destinatarios" value="1">
    <legend class="form-label" style="padding:0 .35rem;margin:0">A quién le sale <small class="text-muted mg-destinatarios-cuenta" data-mg-cuenta>({{ count(array_intersect($marcados, $plantilla->pluck('id')->map(fn ($i) => (int) $i)->all())) }} de {{ $plantilla->count() }})</small></legend>
    <div class="d-flex gap-2 mb-2" style="flex-wrap:wrap">
        <button type="button" class="btn btn-sm btn-secondary" data-mg-marcar="1">Marcar todos</button>
        <button type="button" class="btn btn-sm btn-secondary" data-mg-marcar="0">Desmarcar todos</button>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(13rem,1fr));gap:.25rem .75rem;max-height:16rem;overflow:auto;padding:.25rem 0">
        @foreach ($plantilla as $p)
            <label style="display:flex;gap:.4rem;align-items:center;margin:0;font-weight:normal">
                <input type="checkbox" name="destinatarios[]" value="{{ $p->id }}" id="mg-dest-{{ $clave }}-{{ $p->id }}" @checked(in_array((int) $p->id, $marcados, true))>
                <span>Nº {{ $p->numero_interno ?: $p->username }}@if ($p->nombre) · {{ $p->nombre }}@endif</span>
            </label>
        @endforeach
    </div>
    <p class="form-help m-0">Solo les sale a los agentes marcados.</p>
</fieldset>
