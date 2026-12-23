{{-- Solo el administrador: quién recibe el aviso «pendiente de tu aprobación» de este apartado, en la app y por Telegram. --}}
@php($DA = \App\Support\DestinatariosAvisos::class)
@if ($DA::puedeConfigurar(auth()->user()) && isset($DA::APARTADOS[$apartado]))
    @php($candidatos = $DA::candidatos())
    <div class="card card-gestion mt-4" id="destinatarios-avisos"><div class="card-body">
        <details @if (session('destinatarios_guardados') === $apartado) open @endif>
            <summary><span class="etiqueta-gestion">Administración</span> <strong>Quién recibe el aviso para aprobar</strong> <span class="form-help" style="margin:0">(solo lo ve el administrador)</span></summary>
            <p class="form-help" style="margin-top:.5rem">Administradores y responsables del cuadrante: son quienes aprueban en «{{ $DA::APARTADOS[$apartado][0] }}». Por defecto todos reciben el aviso; desmarca a quien no quieras avisar. Solo cambia a quién se avisa, no quién puede aprobar.
                Si desmarcas a todos en una columna, por ese canal no se avisa a nadie. Si hay marcados pero en una solicitud no puede aprobar ninguno de ellos (por ejemplo, el único marcado es quien la pide), se avisa a todos los que pueden, para que nunca se quede sin aviso. Telegram además depende de los interruptores de Configuraciones → Telegram.@if ($apartado === 'cambios') Los supervisores no salen aquí: reciben aparte un aviso solo para leer.@endif</p>
            @if ($candidatos->isEmpty())
                <p class="text-muted">Ahora mismo no hay administradores ni responsables del cuadrante activos.</p>
            @else
                <form method="POST" action="{{ route('destinatarios-avisos.guardar', $apartado) }}">
                    @csrf
                    <table class="table">
                        <thead><tr><th>Agente</th><th>Puede aprobar como</th>@foreach ($DA::CANALES as $canal => $etiqueta)<th style="text-align:center">{{ $etiqueta }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach ($candidatos as $c)
                            <tr>
                                <td data-label="Agente">Nº {{ $c['policia']->numero_interno ?: $c['policia']->id }}{{ trim((string) $c['policia']->nombre) !== '' ? ' · '.$c['policia']->nombre : '' }}</td>
                                <td data-label="Puede aprobar como">{{ $c['motivo'] }}</td>
                                @foreach ($DA::CANALES as $canal => $etiqueta)
                                    <td data-label="{{ $etiqueta }}" style="text-align:center">
                                        <input type="checkbox" name="{{ $canal }}[]" value="{{ $c['policia']->id }}" aria-label="{{ $etiqueta }}: Nº {{ $c['policia']->numero_interno }}" @checked($DA::marcado($apartado, $canal, (int) $c['policia']->id))>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                    <button type="submit" class="btn btn-primary">Guardar quién recibe el aviso</button>
                </form>
            @endif
        </details>
    </div></div>
@endif
