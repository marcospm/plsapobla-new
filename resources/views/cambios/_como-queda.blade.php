{{--
    Cómo queda un cambio de turno. $queda: CambioTurnoService::comoQueda(); $veDotacion: enseña además si cumple las reglas y la
    dotación de los dos turnos (a quien aprueba o lo mira desde fuera).
--}}
@php
    use App\Support\CuadranteMensual as CM;
    use App\Support\Fechas as F;
    $veDotacion ??= false;
    $festivo = fn (?string $f) => $f ? ' <span class="badge-dia-especial" title="'.e($f).'">★ '.e(\Illuminate\Support\Str::before($f, ':')).'</span>' : '';
    $letras = ['D', 'L', 'M', 'X', 'J', 'V', 'S'];
    $bajan = collect($queda['dotacion'])->filter(fn ($d) => $d['despues'] < $d['antes'] && $d['despues'] < $d['minimo']);
    $igual = collect($queda['dotacion'])->every(fn ($d) => $d['despues'] === $d['antes']);
@endphp
@if ($veDotacion && $queda['impedimento'])
    <x-aviso tipo="error" titulo="Ahora mismo no se puede aprobar" id="cambio-veredicto">{{ $queda['impedimento'] }}</x-aviso>
@elseif ($veDotacion && $bajan->isNotEmpty())
    <x-aviso tipo="aviso" titulo="Deja un turno bajo mínimo" id="cambio-veredicto">
        @foreach ($bajan as $d)<div>{{ ucfirst(F::conDia($d['fecha'])) }}, {{ CM::labelTurno($d['turno']) }}: quedarían {{ $d['despues'] }} de {{ $d['minimo'] }} policías.</div>@endforeach
    </x-aviso>
@elseif ($veDotacion && $queda['dotacion'])
    <x-aviso tipo="ok" id="cambio-veredicto">Cumple las reglas de descanso y jornada. {{ $igual ? 'La dotación queda igual que ahora.' : 'Ningún turno baja del mínimo por este cambio.' }}</x-aviso>
@endif

@if ($queda['extra'])
    <x-aviso tipo="info" id="cambio-de-extras">Es un cambio de un turno extra por otro. Cada uno suma las horas del que acaba haciendo.</x-aviso>
@endif

<div class="cambio-agentes">
    @foreach ($queda['agentes'] as $a)
        <section class="cambio-agente">
            <h3 class="tarjeta-titulo">Nº {{ $a['num'] }}@if ($a['nombre'] !== '') · {{ $a['nombre'] }}@endif <small>({{ $a['papel'] }})</small></h3>
            <dl class="cambio-lados">
                @foreach (['cede' => 'Cede', 'recibe' => 'Recibe'] as $clave => $titulo)
                    <div>
                        <dt>{{ $titulo }}</dt>
                        <dd>{{ ucfirst(F::conDia($a[$clave]['fecha'])) }}</dd>
                        <dd><span class="turno-badge turno-{{ CM::normalizar($a[$clave]['turno']) }}">{{ \App\Services\CambioTurnoService::etiquetaTurno($a[$clave]['turno'], $queda['extra']) }}</span>{!! $festivo($a[$clave]['festivo']) !!}</dd>
                        @if ($a['horas'])<dd>{{ $clave === 'cede' ? 'Deja de sumar' : 'Suma' }} {{ $a['horas'][$clave] }}</dd>@endif
                    </div>
                @endforeach
            </dl>
            @if ($a['tramos'])<h4 class="cambio-subtitulo">Sus turnos esos días</h4>@endif
            @foreach ($a['tramos'] as $tramo)
                <table class="mini-cuadrante cambio-tramo" aria-label="Nº {{ $a['num'] }}, del {{ F::corta($tramo[0]['fecha']) }} al {{ F::corta(end($tramo)['fecha']) }}: ahora y con el cambio">
                    <tr><th scope="col"><span class="sr-only">Día</span></th>@foreach ($tramo as $c)<th scope="col" title="{{ F::conDia($c['fecha']) }}">{{ $letras[F::diaSemana($c['fecha'])] ?? '' }}<br>{{ (int) substr($c['fecha'], 8, 2) }}/{{ (int) substr($c['fecha'], 5, 2) }}</th>@endforeach</tr>
                    @foreach (['antes' => 'Ahora', 'despues' => 'Quedará'] as $clave => $titulo)
                        <tr><th scope="row" class="mini-nombre">{{ $titulo }}</th>@foreach ($tramo as $c)<td @class([$c[$clave]['clase'], 'es-dia-elegido' => $clave === 'despues' && $c['cambia']])>{{ $c[$clave]['codigo'] }}</td>@endforeach</tr>
                    @endforeach
                </table>
            @endforeach
        </section>
    @endforeach
</div>

@if ($veDotacion && $queda['dotacion'])
    <section class="cambio-agente" id="dotacion-cambio">
        <h3 class="tarjeta-titulo">Policías en cada turno con el cambio</h3>
        <ul class="cambio-dotacion">
            @foreach ($queda['dotacion'] as $d)
                @php $tono = fn ($n) => 'dotacion-'.\App\Services\PanelInicioService::estado($n, $d['minimo']); @endphp
                <li>
                    <strong>{{ ucfirst(F::conDia($d['fecha'])) }}</strong>
                    <span class="turno-badge turno-{{ $d['turno'] }}">{{ CM::labelTurno($d['turno']) }}</span>
                    <div class="text-muted">Sale Nº {{ $d['sale'] }} · Entra Nº {{ $d['entra'] }}</div>
                    <div class="cambio-dotacion-cifras">
                        <span>Ahora <span class="cifra-dotacion {{ $tono($d['antes']) }}">{{ $d['antes'] }}/{{ $d['minimo'] }}</span></span>
                        <span>Quedará <span class="cifra-dotacion {{ $tono($d['despues']) }}">{{ $d['despues'] }}/{{ $d['minimo'] }}</span></span>
                    </div>
                    @if ($d['despues'] < $d['minimo'])<div class="texto-error">{{ $d['despues'] === $d['antes'] ? 'Bajo mínimo, igual que ahora' : 'Bajo mínimo' }}</div>@endif
                </li>
            @endforeach
        </ul>
        <p class="text-muted texto-peq mt-2 mb-0">Policías de servicio frente al mínimo. No cuentan AP, vacaciones, baja, compensación, permiso ni policía tutor.</p>
    </section>
@endif
