{{-- «Quién puede hacerlo»: quién puede apuntarse a un turno abierto y quién no, con la razón. Parámetros: $pueden, $no, $ref, $anio, $abierto (el plazo sigue abierto). --}}
<details class="te-quien-grupo" open>
    <summary><h3>Pueden apuntarse ({{ count($pueden) }})</h3></summary>
    @if ($pueden)<p class="text-muted">Por orden de prioridad: primero quien lleva menos horas extra en {{ $anio }}.</p>@endif
    <ul>
        @forelse ($pueden as $f)
            <li>
                <span><strong>Nº {{ $f['policia']->numero_interno ?: $f['policia']->username }}</strong> {{ $f['policia']->nombre }} <small>{{ \App\Support\Prioridad::formatoHoras($f['horas']) }} h</small></span>
                @if ($f['apuntado'])
                    <span class="badge badge-success">Ya apuntado</span>
                @elseif ($abierto)
                    <form method="POST" action="{{ route('turnos-extra.accion', [$ref, 'apuntar']) }}">@csrf
                        <input type="hidden" name="policia_id" value="{{ $f['policia']->id }}">
                        <input type="hidden" name="volver" value="abiertos">
                        <button class="btn btn-sm btn-gestion" type="submit" aria-label="Apuntar a Nº {{ $f['policia']->numero_interno ?: $f['policia']->username }}" data-confirmar="¿Apuntar a Nº {{ $f['policia']->numero_interno ?: $f['policia']->username }} a este turno? Se le avisará." data-confirmar-boton="Apuntar">Apuntar</button>
                    </form>
                @endif
            </li>
        @empty
            <li>Nadie puede hacerlo.</li>
        @endforelse
    </ul>
</details>
{{-- En el teléfono empieza plegada (_gestion-js). --}}
<details class="te-quien-grupo" data-te-plegar open>
    <summary><h3>No pueden ({{ count($no) }})</h3></summary>
    <ul>
        @forelse ($no as $f)
            <li>
                <span><strong>Nº {{ $f['policia']->numero_interno ?: $f['policia']->username }}</strong> {{ $f['policia']->nombre }}@if ($f['apuntado']) <span class="badge badge-warning">Apuntado</span>@endif
                    <small class="te-quien-motivo">{{ $f['motivo'] }}.</small></span>
            </li>
        @empty
            <li>Todos pueden hacerlo.</li>
        @endforelse
    </ul>
</details>
<button type="button" class="btn btn-volver te-quien-cerrar">Cerrar lista</button>
