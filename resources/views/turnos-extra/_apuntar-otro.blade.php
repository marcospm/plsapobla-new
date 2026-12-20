{{--
    «Apuntar a un agente»: el administrador o un responsable del cuadrante apunta a otro agente mientras el plazo está
    abierto, con las mismas reglas que si se apuntara él. Parámetros: $agentes, $excluir (ids ya apuntados o asignados), $hidden.
--}}
@php $libres = $agentes->reject(fn ($a) => in_array((int) $a->id, $excluir, true)); @endphp
<div class="card mb-4 acciones-gestion" id="apuntar-agente"><div class="card-body">
    <h2 style="font-size:1.05rem;margin:0 0 0.5rem"><span class="etiqueta-gestion">Gestión</span> Apuntar a un agente</h2>
    @if ($libres->isEmpty())
        <p class="text-muted" style="margin:0">Ya están apuntados todos los agentes.</p>
    @else
        <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'apuntar']) }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            @csrf {!! $hidden !!}
            <div style="min-width:220px;flex:1">
                <label class="form-label" for="apuntar-policia">Agente</label>
                <select class="form-control" name="policia_id" id="apuntar-policia" required>
                    <option value="">— Elige agente —</option>
                    @foreach ($libres as $a)
                        <option value="{{ $a->id }}" @selected((string) old('policia_id') === (string) $a->id)>Nº {{ $a->numero_interno ?: $a->username }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-gestion" type="submit">Apuntar</button>
        </form>
        <p class="form-help" style="margin-bottom:0">Queda apuntado como si lo hubiera hecho él (mismas reglas y se reparte igual, por prioridad) y se le avisa. Él se puede desapuntar.</p>
    @endif
</div></div>
