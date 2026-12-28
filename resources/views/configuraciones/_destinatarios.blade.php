{{-- Solo el administrador: quién recibe el aviso «pendiente de tu aprobación» de cada apartado. Cada uno se guarda con su botón. --}}
@php($DA = \App\Support\DestinatariosAvisos::class)
@php($candidatos = $DA::candidatos())
{{-- Lo que se toca aquí no cuenta como «cambios sin guardar» de Configuraciones. --}}
<div class="card cfg-card" data-cfg-card id="destinatarios-avisos" oninput="event.stopPropagation()" onchange="event.stopPropagation()"><div class="card-body">
    <h3 class="cfg-card-titulo">Quién recibe el aviso para aprobar</h3>
    <p class="form-help">Por defecto lo reciben todos los que pueden aprobar. Desmarca a quien no quieras avisar: solo cambia a quién se avisa, no quién puede aprobar.</p>
    <x-ayuda>
        <p>Si desmarcas a todos, no se avisa a nadie. Si hay marcados pero en una solicitud no puede aprobar ninguno de ellos (por ejemplo, el único marcado es quien la pide), se avisa a todos los que pueden, para que nunca se quede sin aviso.</p>
        <p>Los supervisores no salen aquí: reciben aparte un aviso solo para leer.</p>
    </x-ayuda>
    @if ($candidatos->isEmpty())
        <p class="text-muted">Ahora mismo no hay administradores ni responsables del cuadrante activos.</p>
    @else
        @foreach ($DA::APARTADOS as $apartado => [$nombreApartado])
            @php($reciben = $candidatos->filter(fn ($c) => $DA::marcado($apartado, 'app', (int) $c['policia']->id))->count())
            <details class="destinatarios-apartado" id="destinatarios-{{ $apartado }}" @if (session('destinatarios_guardados') === $apartado) open @endif>
                <summary><strong>{{ $nombreApartado }}</strong> <span class="text-muted">{{ $reciben === $candidatos->count() ? 'Lo reciben todos' : ($reciben === 0 ? 'No lo recibe nadie' : "Lo reciben {$reciben} de {$candidatos->count()}") }}</span></summary>
                <div class="destinatarios-lista">
                    @foreach ($candidatos as $c)
                        <label class="destinatarios-persona"><input type="checkbox" name="app[]" form="form-destinatarios-{{ $apartado }}" value="{{ $c['policia']->id }}" aria-label="{{ $DA::CANALES['app'] }}: Nº {{ $c['policia']->numero_interno }}" @checked($DA::marcado($apartado, 'app', (int) $c['policia']->id))>
                            <span>Nº {{ $c['policia']->numero_interno ?: $c['policia']->id }}{{ trim((string) $c['policia']->nombre) !== '' ? ' · '.$c['policia']->nombre : '' }} <small class="text-muted">{{ $c['motivo'] }}</small></span></label>
                    @endforeach
                    <button type="submit" form="form-destinatarios-{{ $apartado }}" class="btn btn-primary btn-sm">Guardar {{ $nombreApartado }}</button>
                </div>
            </details>
        @endforeach
    @endif
</div></div>
