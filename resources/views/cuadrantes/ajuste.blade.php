@extends('layouts.app')

@php
    $tipoTxt = ['libre' => 'Libre', 'ap' => 'AP', 'baja' => 'Baja', 'vacaciones' => 'Vacaciones', 'compensacion' => 'Compensación', 'permiso' => 'Permiso'];
    $F = \App\Support\Fechas::class;
    $CM = \App\Support\CuadranteMensual::class;
    $modos = \App\Services\CuadranteAdminService::MODOS;
    $titulos = ['trabajar' => 'Ponerle a trabajar', 'turno' => 'Cambiar turno u horario', 'ausencia' => 'Poner una ausencia', 'libre' => 'Dejarlo libre'];
    $titulo = $titulos[$accion] ?? ($p ? 'Cambiar un día' : 'Ajustar días a mano');
    $datosDia = ['policia' => $p?->id, 'fecha' => $fecha];
@endphp

@section('title', $titulo.' · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera :titulo="$titulo" ayuda="Cambia lo que hace un agente un día concreto." :volver="route('cuadrante', ['mes' => substr($fecha, 0, 7)])">
        @if (in_array($accion, ['trabajar', 'turno', null], true))
            <x-slot:mas>Día o Tarde cambian el turno que tiene ese día. Si ese día libra, cuenta como turno extra (12 h, o las del horario que pongas), salvo que sea un turno suyo que mueves de otro día: eliges cuál y ese día queda libre. Con «Otro horario» pones las horas de la jornada (por ejemplo, de 14:00 a 18:00) y si cuenta como Día o como Tarde: hasta 12 h no suma horas extra; lo que pase de 12 h se suma solo a sus horas extra. Se comprueban el descanso y las horas máximas: si no se cumplen, te lo dice y puedes marcar «Asignar igualmente».</x-slot:mas>
        @endif
        @if (in_array($accion, ['ausencia', null], true))
            <x-slot:mas>AP, vacaciones, compensación, baja y permiso se registran como si los pidieras en nombre del agente desde su apartado, con las mismas reglas (antelación, días que le quedan, dotación mínima, otras ausencias…): si no se cumple alguna, no se pone y te dice por qué. Si se cumplen, quedan aprobadas, salen en su lista, gastan días y se avisa al agente; para quitarlas, cancélalas desde la lista. El AP y la baja piden motivo (mínimo 5 caracteres); el permiso, su tipo (el documento no hace falta). Si el día tiene varios turnos, elige de cuál es el AP o la compensación. En las vacaciones puedes elegir de qué año son los días; en el AP lo pone la app: primero los que le quedan del año anterior.</x-slot:mas>
        @endif
        <x-slot:mas>Todo queda en auditoría. Si pones otra cosa en un día que tenía un AP, vacaciones, compensación o baja aprobada, esa solicitud deja de cubrir ese día. «Quitar ajuste» devuelve el día a como estaba antes del primer cambio; si entonces tenía una ausencia que ya se ha anulado, vuelve su turno de trabajo.</x-slot:mas>
    </x-cabecera>
    @foreach ($plazasLibres as $libre)
        <div class="alert alert-warning mb-4" id="plaza-libre-{{ $libre['id'] }}">
            <p><strong>Ha quedado libre el turno extra {{ $CM::labelTurno($libre['turno']) }} del {{ $F::conDia($libre['fecha']) }}.</strong> Pon hasta cuándo se pueden apuntar y queda abierto: se avisa a la plantilla. Si no hace falta cubrirlo, no hagas nada.</p>
            <form method="POST" action="{{ route('cuadrantes.abrirPlaza', $libre['id']) }}" class="d-flex gap-2 flex-wrap items-end">@csrf
                <input type="hidden" name="policia_id" value="{{ $p?->id }}"><input type="hidden" name="fecha" value="{{ $fecha }}">
                @foreach ($plazasLibres as $otra) @if ($otra['id'] !== $libre['id'])<input type="hidden" name="quedan[]" value="{{ $otra['id'] }}">@endif @endforeach
                <div><label class="form-label" for="pl-plazo-{{ $libre['id'] }}">Plazo para apuntarse</label><input class="form-control" type="datetime-local" id="pl-plazo-{{ $libre['id'] }}" name="inscripcion_hasta" value="{{ $libre['plazo'] }}" required></div>
                <button class="btn btn-primary" type="submit">Abrir y avisar a la plantilla</button>
                <a class="btn btn-secondary" href="{{ route('turnos-extra.show', 'local-'.$libre['id']) }}">Ver el turno extra</a>
            </form>
        </div>
    @endforeach

    @if ($p)
        <div class="card mb-4"><div class="card-body">
            <p><strong>Nº {{ $p->numero_interno }}</strong> {{ $p->nombre }} · {{ $F::conDia($fecha) }} · Ahora:
                <strong>{{ $dias->isEmpty() ? 'sin cuadrante' : $dias->map(fn ($d) => $d->tipo === 'trabajo' ? $CM::labelTurno($CM::conHorario($d->turno, $d->hora_inicio ?? null, $d->hora_fin ?? null)) : ($tipoTxt[$d->tipo] ?? $d->tipo))->implode(' + ') }}</strong>
                @if ($aj)<span class="badge badge-warning">Ajuste manual{{ $aj['motivo'] ? ': '.$aj['motivo'] : '' }}</span>@endif
                @if ($tutor)<span class="badge badge-warning">Policía tutor {{ $tutor->hora_inicio }}–{{ $tutor->hora_fin }}</span>@endif
                @if ($esp = app(\App\Support\Reglas::class)->etiquetaDiaEspecial($fecha))<span class="badge-dia-especial">★ {{ $esp }}</span>@endif</p>

            @if ($contexto && count($contexto['alrededor']))
                <h2 class="tarjeta-titulo mt-3">Sus días alrededor</h2>
                <table class="mini-cuadrante" aria-label="Nº {{ $p->numero_interno }}: 3 días antes y 3 después">
                    <tr>@foreach ($contexto['alrededor'] as $c)<th>{{ substr($F::corta($c['fecha']), 0, 5) }}</th>@endforeach</tr>
                    <tr>@foreach ($contexto['alrededor'] as $c)<td class="{{ $c['clase'] }} {{ $c['elegido'] ? 'es-dia-elegido' : '' }}" @if ($c['elegido']) aria-current="date" @endif>{{ $c['codigo'] }}</td>@endforeach</tr>
                </table>
            @endif

            @if ($computo)<p class="computo-dia mt-3 {{ str_starts_with($computo, 'Suma') ? 'suma' : '' }}" id="aj-computo-ahora">Ahora: {{ $computo }}</p>@endif

            {{-- Qué se puede hacer con el día según lo que lleva; cada opción abre solo lo suyo. --}}
            @if (! $accion)
                <h2 class="tarjeta-titulo mt-3">¿Qué quieres hacer?</h2>
                <div class="acciones-dia" id="aj-acciones">
                    @if ($estado === 'sin')
                        <p class="m-0">No tiene cuadrante ese día: no se puede cambiar.</p>
                    @endif
                    @if ($solicitud)<a class="btn btn-primary" href="{{ $solicitud }}">Ver la solicitud<small>Para consultarla o cancelarla</small></a>@endif
                    @if ($estado === 'trabaja')
                        <a class="btn btn-primary" id="aj-anadir-horas" href="{{ route('cuadrantes.horas', $datosDia) }}">Añadir horas extra<small>Horas de más, además de su turno</small></a>
                        <a class="btn btn-secondary" href="{{ route('cuadrantes.ajuste', $datosDia + ['accion' => 'turno']) }}">Cambiar turno u horario<small>Día, Tarde u otras horas</small></a>
                    @elseif ($estado !== 'sin')
                        <a class="btn {{ $solicitud ? 'btn-secondary' : 'btn-primary' }}" href="{{ route('cuadrantes.ajuste', $datosDia + ['accion' => 'trabajar']) }}">Ponerle a trabajar<small>Turno extra, horas sueltas o un turno que se mueve</small></a>
                    @endif
                    {{-- En un día libre no: ninguna ausencia se puede poner donde no hay turno. --}}
                    @if (in_array($estado, ['trabaja', 'ausente'], true))
                        <a class="btn btn-secondary" href="{{ route('cuadrantes.ajuste', $datosDia + ['accion' => 'ausencia']) }}">Poner {{ $estado === 'ausente' ? 'otra' : 'una' }} ausencia<small>Baja, AP, vacaciones, compensación o permiso</small></a>
                    @endif
                    @if (in_array($estado, ['trabaja', 'ausente'], true))
                        <a class="btn btn-secondary" href="{{ route('cuadrantes.ajuste', $datosDia + ['accion' => 'libre']) }}">Dejarlo libre<small>Sin servicio ese día</small></a>
                    @endif
                </div>
            @endif

            <div id="aj-accion" @if (! $accion) hidden @endif>
            <form method="POST" action="{{ route('cuadrantes.aplicarAjuste') }}" id="form-ajuste" class="mt-3">
                @csrf
                <input type="hidden" name="policia_id" value="{{ $p->id }}"><input type="hidden" name="fecha" value="{{ $fecha }}">
                @php
                    $trabajos = $dias->where('tipo', 'trabajo');
                    // Sin los turnos extra: su turno de ese día. Si la jornada pasa de 12 h, sus horas son las de toda la jornada.
                    $propios = $trabajos->reject(fn ($d) => $extras->has(trim((string) $d->turno)));
                    $turnoHoy = $propios->count() === 1 ? $CM::normalizar($propios->first()->turno) : null;
                    $jornada = $deMas->isNotEmpty() ? ($aj['jornada'] ?? null) : null;
                    // «Cambiar turno u horario»: «Otro horario» ya elegido, con las horas que tiene a la vista.
                    $pideHorario = $accion === 'turno' && in_array($turnoHoy, ['dia', 'noche'], true);
                    $modoInicial = old('policias') ? null : old('modo', $pideHorario ? 'horario' : ($accion === 'libre' ? 'libre' : null));
                    $conHorario = $dias->first(fn ($d) => $d->tipo === 'trabajo' && ! empty($d->hora_inicio));
                    $esTurno = in_array($modoInicial, ['dia', 'noche', 'horario'], true);
                    // Con otro horario, si cuenta como Día o como Tarde: de entrada, el turno que tiene.
                    $cuentaComo = old('policias') ? $turnoHoy : old('horario_turno', $turnoHoy);
                    $deTrabajo = in_array($accion, ['trabajar', 'turno'], true);
                    // Solo si la app ya ha dicho que no cumple el descanso o las horas máximas.
                    $haceFaltaForzar = ! old('policias') && str_contains((string) $errors->first('ajuste'), 'Asignar igualmente');
                @endphp
                <fieldset class="form-group" id="aj-grupo-turno" @if (! $deTrabajo) hidden disabled @endif><legend class="form-label">Turno</legend>
                    <div class="opciones-dia">
                        @foreach (['dia', 'noche'] as $k)
                            <label class="opcion-caja"><input type="radio" name="modo" value="{{ $k }}" required @checked($modoInicial === $k)> <span><strong>{{ $modos[$k][0] }}</strong><br><small class="text-muted">{{ $modos[$k][1] }}</small></span></label>
                        @endforeach
                        <label class="opcion-caja"><input type="radio" name="modo" value="horario" required @checked($modoInicial === 'horario')> <span><strong>Otro horario</strong><br><small class="text-muted">Un Día o una Tarde con otras horas</small></span></label>
                        @if (! $tutor && $esTutor)
                            <label class="opcion-caja"><input type="radio" name="modo" value="tutor" required @checked($modoInicial === 'tutor')> <span><strong>Policía tutor</strong><br><small class="text-muted">Se ve «PT» y el turno deja de contar</small></span></label>
                        @endif
                        @if ($accion === 'trabajar' && $estado === 'libre')
                            <a class="opcion-caja" id="aj-otras-horas" href="{{ route('cuadrantes.horas', $datosDia) }}"><span><strong>Otras horas</strong><br><small class="text-muted">Horas extra sueltas</small></span></a>
                        @endif
                    </div>
                </fieldset>
                <fieldset class="form-group" id="aj-grupo-ausencia" @if ($accion !== 'ausencia') hidden disabled @endif><legend class="form-label">Ausencia</legend>
                    <div class="opciones-dia">
                        @foreach (['baja', 'ap', 'vacaciones', 'compensacion', 'permiso'] as $k)
                            <label class="opcion-caja"><input type="radio" name="modo" value="{{ $k }}" required @checked($modoInicial === $k)> <strong>{{ $modos[$k][0] }}</strong></label>
                        @endforeach
                    </div>
                    <p class="form-help">Restantes {{ substr($fecha, 0, 4) }}: AP {{ $cupos['ap']['restantes'] ?? \App\Support\AnioCupo::gastados($cupos['ap']['usados']).' ('.\App\Support\AnioCupo::SIN_CUPO.')' }} · vacaciones {{ $cupos['vacaciones']['restantes'] ?? \App\Support\AnioCupo::gastados($cupos['vacaciones']['usados']).' ('.\App\Support\AnioCupo::SIN_CUPO.')' }} · compensación (no caduca) {{ isset($cupos['compensacion']) ? \App\Services\DiasCompensacionService::texto($cupos['compensacion']['restantes'], $cupos['compensacion']['minutos']) : '—' }}</p>
                </fieldset>
                <fieldset id="aj-grupo-libre" class="form-group" style="border:0;padding:0;margin-inline:0" @if ($accion !== 'libre') hidden disabled @endif>
                    <input type="radio" name="modo" value="libre" hidden @checked($modoInicial === 'libre')>
                    <p class="m-0">Ese día queda <strong>{{ $modos['libre'][0] }}</strong>, sin servicio.
                        @if ($extras->isNotEmpty())<strong class="texto-error">Pierde también el turno extra {{ $extras->keys()->map(fn ($t) => $CM::labelTurno($t))->implode(' y ') }}</strong> y se le avisa.@endif
                        @if ($solicitud) La ausencia que tiene aprobada deja de cubrir ese día.@endif</p>
                </fieldset>
                <div id="aj-horario" class="mb-3" @if ($modoInicial !== 'horario') hidden @endif>
                    <div class="d-flex gap-2 flex-wrap">
                        <div class="form-group"><label class="form-label" for="aj-ji">Empieza</label><input class="form-control" type="time" id="aj-ji" name="jornada_inicio" value="{{ old('policias') ? '' : old('jornada_inicio', $jornada[0] ?? $conHorario->hora_inicio ?? '') }}"></div>
                        <div class="form-group"><label class="form-label" for="aj-jf">Termina</label><input class="form-control" type="time" id="aj-jf" name="jornada_fin" value="{{ old('policias') ? '' : old('jornada_fin', $jornada[1] ?? $conHorario->hora_fin ?? '') }}"></div>
                        <div class="form-group"><label class="form-label" for="aj-horario-turno">Cuenta como</label>
                            <select class="form-control" id="aj-horario-turno" name="horario_turno"><option value="">— Elige —</option>
                                @foreach (['dia' => 'Día', 'noche' => 'Tarde'] as $k => $nombreTurno)<option value="{{ $k }}" @selected($cuentaComo === $k)>{{ $nombreTurno }}</option>@endforeach
                            </select></div>
                    </div>
                    <p class="form-help">«Cuenta como»: si en el cuadrante sale como D o como T (letra y color) y en qué turno suma como policía de servicio. Si termina antes de empezar, acaba al día siguiente. Lo que pase de 12 h son horas extra. Con menos horas de jornada, el agente tiene más margen de descanso para turnos extra.</p>
                </div>
                @if ($seriaExtra && $estado !== 'trabaja')
                    <fieldset id="aj-extra" class="form-group" @if (! $esTurno) hidden @endif><legend class="form-label">Ese día libra. ¿Qué es?</legend>
                        <label class="d-flex gap-2 casilla-texto mb-2"><input type="radio" name="como" value="extra" @checked(old('como', 'extra') === 'extra')> Un turno extra: se suma a sus horas extra</label>
                        <label class="d-flex gap-2 casilla-texto mb-2"><input type="radio" name="como" value="mover" @checked(old('como') === 'mover') @disabled(! $paraMover)> Un turno suyo que se mueve de otro día: no suma horas extra</label>
                        <div id="aj-mover" @if (old('como') !== 'mover') hidden @endif>
                            <label class="form-label" for="aj-mover-de">Qué día deja de trabajar</label>
                            <select class="form-control" id="aj-mover-de" name="mover_de"><option value="">— Elige —</option>
                                @foreach ($paraMover as $dia => $t)<option value="{{ $dia }}" @selected(old('mover_de') === $dia)>{{ $F::conDia($dia) }} · {{ $CM::labelTurno($t) }}</option>@endforeach
                            </select>
                            <p class="form-help">Ese día queda libre.</p>
                        </div>
                    </fieldset>
                @endif
                @if ($haceFaltaForzar)
                    <label class="d-flex gap-2 casilla-texto mb-3" id="aj-forzar"><input type="checkbox" name="forzar" value="1" @checked(old('forzar'))> Asignar igualmente aunque no cumpla el descanso o las horas máximas</label>
                @endif
                <div id="aj-permiso" class="form-group" @if ($modoInicial !== 'permiso') hidden @endif>
                    <label class="form-label" for="aj-tipo-permiso">Tipo de permiso</label>
                    <select class="form-control" id="aj-tipo-permiso" name="tipo_permiso_id">
                        <option value="">— Elige —</option>
                        @foreach ($tiposPermiso as $idTipo => $nombreTipo)<option value="{{ $idTipo }}" @selected((string) old('tipo_permiso_id') === (string) $idTipo)>{{ $nombreTipo }}</option>@endforeach
                    </select>
                </div>
                @if ($trabajos->count() > 1)
                    <div id="aj-turno" class="form-group" @if (! in_array($modoInicial, ['ap', 'compensacion'], true)) hidden @endif>
                        <label class="form-label" for="aj-turno-elegido">Turno</label>
                        <select class="form-control" id="aj-turno-elegido" name="turno">
                            <option value="">— Elige —</option>
                            @foreach ($trabajos->pluck('turno')->unique() as $tt)<option value="{{ $tt }}" @selected(old('turno') === $tt)>{{ $CM::labelTurno($tt) }}</option>@endforeach
                        </select>
                        <p class="form-help">Tiene varios turnos ese día: elige cuál.</p>
                    </div>
                @endif
                @foreach ($anios as $modoAnio => $opciones)
                    <div class="form-group" data-aj-anio="{{ $modoAnio }}" @if ($modoInicial !== $modoAnio) hidden @endif>
                        <label class="form-label" for="aj-anio-{{ $modoAnio }}">{{ $modoAnio === 'ap' ? 'Año de los AP' : 'Año de las vacaciones' }}</label>
                        @if ($modoAnio === 'ap')
                            <div><output id="aj-anio-ap"><strong>{{ reset($opciones) }}</strong></output></div>
                        @else
                            <select class="form-control" id="aj-anio-{{ $modoAnio }}" name="anio" @disabled($modoInicial !== $modoAnio)>
                                @foreach ($opciones as $y => $texto)<option value="{{ $y }}" @selected((int) old('anio', substr($fecha, 0, 4)) === $y)>{{ $texto }}</option>@endforeach
                            </select>
                        @endif
                    </div>
                @endforeach
                @isset($cupos['compensacion'])
                    @php $sc = $cupos['compensacion']; @endphp
                    <div id="aj-compensacion" class="mb-3" @if ($modoInicial !== 'compensacion') hidden @endif>
                        @if ($sc['ya'])
                            <p class="m-0">Este día ya lo tiene como compensación.</p>
                        @elseif ($sc['restantes'] > 0)
                            <p class="m-0">Le quedan <strong>{{ \App\Services\DiasCompensacionService::texto($sc['restantes'], $sc['minutos']) }}</strong> de compensación. Al aplicarlo gasta <strong>un día</strong>.</p>
                        @else
                            <p class="m-0"><strong class="texto-error">No le llega para un día de compensación:</strong> tiene {{ \App\Services\DiasCompensacionService::texto(0, $sc['minutos']) }}. Primero <a href="{{ route('compensacion.dias', ['para' => $p->id, 'fecha' => $fecha]) }}#anadir-dias">añádele días u horas</a> y vuelves aquí.</p>
                        @endif
                    </div>
                @endisset
                <div id="aj-tutor" @if ($modoInicial !== 'tutor') hidden @endif>
                    <div class="d-flex gap-2 flex-wrap">
                        <div class="form-group"><label class="form-label" for="aj-hi">Hora inicio</label><input class="form-control" type="time" id="aj-hi" name="hora_inicio" value="{{ old('hora_inicio', '08:00') }}"></div>
                        <div class="form-group"><label class="form-label" for="aj-hf">Hora fin</label><input class="form-control" type="time" id="aj-hf" name="hora_fin" value="{{ old('hora_fin', '15:00') }}"></div>
                    </div>
                    <label class="d-flex gap-2 casilla-texto mb-3"><input type="checkbox" name="publicar_extras" value="1"> Si tapa un turno de trabajo, crear ahora el turno extra para cubrirlo</label>
                </div>
                @if ($trabajos->isNotEmpty())
                    @include('partials.cubrir-baja', ['agentes' => $agentes, 'excluir' => $p->id, 'delDia' => $turnosDelDia,
                        'turnos' => $trabajos->map(fn ($d) => $CM::conHorario($d->turno, $d->hora_inicio ?? null, $d->hora_fin ?? null))->unique()->mapWithKeys(fn ($t) => [$t => $CM::labelTurno($t)])->all()])
                @endif
                {{-- Al elegir, antes de guardar: si suma horas extra y cuántas. --}}
                <p class="computo-dia mb-3" id="aj-computo" role="status" data-seria-extra="{{ $seriaExtra ? 1 : 0 }}"
                    data-extras="{{ $extras->isEmpty() ? '' : \App\Support\Prioridad::formatoHoras($extras->sum(fn ($v) => \App\Support\Prioridad::horasExtraLocal($v->turno))) }}"
                    data-extras-aparte="{{ ($aparte = $extras->reject(fn ($v) => $deMas->contains('id', $v->id))->sum(fn ($v) => \App\Support\Prioridad::horasExtraLocal($v->turno))) > 0 ? \App\Support\Prioridad::formatoHoras($aparte) : '' }}"
                    data-de-mas="{{ $deMas->isEmpty() ? '' : \App\Support\Prioridad::formatoHoras($deMas->sum(fn ($v) => \App\Support\Prioridad::horasExtraLocal($v->turno))) }}" hidden></p>
                <div class="form-group"><label class="form-label" for="aj-motivo">Motivo <small class="text-muted">{{ $accion === 'ausencia' ? '(obligatorio para baja y AP)' : '(opcional)' }}</small></label><input class="form-control" id="aj-motivo" name="motivo" maxlength="300" value="{{ old('policias') ? '' : old('motivo') }}"></div>
                <div class="actions d-flex gap-2 flex-wrap">
                    <button class="btn btn-primary" type="submit">Aplicar</button>
                    <a class="btn btn-secondary" href="{{ route('cuadrantes.ajuste', $datosDia) }}">Otras opciones</a>
                </div>
            </form>

            @if ($contexto && count($contexto['dotacion']))
                <div id="aj-impacto" class="mt-4" data-dotacion='@json($contexto['dotacion'])' data-cuenta='@json($contexto['cuenta'])'>
                    <h2 class="tarjeta-titulo">Dotación de ese día</h2>
                    <table class="tabla-dotacion">
                        <thead><tr><th>Turno</th><th>Ahora</th><th>Con el ajuste</th></tr></thead>
                        <tbody>
                        @foreach ($contexto['dotacion'] as $t => $d)
                            <tr data-turno="{{ $t }}"><td>{{ $CM::labelTurno($t) }}</td>
                                <td>@if ($d['programado'])<span class="cifra-dotacion dotacion-{{ \App\Services\PanelInicioService::estado($d['disponibles'], $d['minimo']) }}">{{ $d['disponibles'] }}/{{ $d['minimo'] }}</span>@else<span class="text-muted" title="Nadie programado en este turno">—</span>@endif</td>
                                <td class="aj-despues text-muted">Elige qué poner</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            </div>

            @if ($tutor)
                <form method="POST" action="{{ route('cuadrantes.quitarTutor', $tutor->id) }}" class="d-flex gap-2 items-center flex-wrap mt-4">@csrf
                    <input type="hidden" name="fecha" value="{{ $fecha }}">
                    <span class="text-muted">Policía tutor
                        @if (substr($tutor->fecha_inicio, 0, 10) !== substr($tutor->fecha_fin, 0, 10)) del {{ $F::corta($tutor->fecha_inicio) }} al {{ $F::corta($tutor->fecha_fin) }}@endif.</span>
                    <button class="btn btn-sm btn-secondary" type="submit" data-confirmar="¿Quitar el policía tutor de este día? Su turno vuelve a contar." data-confirmar-peligro>Quitar policía tutor este día</button>
                </form>
            @endif
            @if ($aj && ! $accion)
                <form method="POST" action="{{ route('cuadrantes.quitarAjuste') }}" class="mt-4">@csrf
                    <input type="hidden" name="policia_id" value="{{ $p->id }}"><input type="hidden" name="fecha" value="{{ $fecha }}">
                    <button class="btn btn-sm btn-outline-danger" type="submit" data-confirmar="¿Quitar el ajuste y devolver el día a como estaba?{{ $deMas->isNotEmpty() ? ' Las horas extra que tiene por alargar la jornada se quitan y se avisa al agente.' : '' }}" data-confirmar-peligro>Quitar ajuste (volver al ciclo)</button>
                </form>
            @endif

            <details class="ayuda-plegable mt-4" id="historial-dia" @if (count($historial) && ! $accion) open @endif>
                <summary>Historial de este día ({{ count($historial) }})</summary>
                <div class="ayuda-plegable-cuerpo">
                    @forelse ($historial as $h)
                        <div class="texto-peq mb-2"><span class="text-muted">{{ $h['cuando'] }}</span> · @if ($h['url'])<a href="{{ $h['url'] }}">{{ $h['texto'] }}</a>@else{{ $h['texto'] }}@endif</div>
                    @empty
                        <p class="m-0">Sin ajustes ni solicitudes para este día.</p>
                    @endforelse
                </div>
            </details>
        </div></div>
    @endif

    <details class="card mb-4 te-plegable" id="aj-buscar" @if (! $p) open @endif>
        <summary><span>{{ $p ? 'Cambiar agente o fecha' : 'Elige agente y fecha' }}</span></summary>
        <form method="GET" class="te-plegable-body d-flex gap-2 flex-wrap items-end">
            <div class="form-group"><label class="form-label" for="aj-agente">Agente</label><select class="form-control" id="aj-agente" name="policia" required><option value="">— Elige —</option>@foreach ($agentes as $a)<option value="{{ $a->id }}" @selected($p && $p->id === $a->id)>Nº {{ $a->numero_interno }} {{ $a->nombre }}</option>@endforeach</select></div>
            <div class="form-group"><label class="form-label" for="aj-fecha">Fecha</label><input class="form-control" type="date" id="aj-fecha" name="fecha" value="{{ $fecha }}" required></div>
            <button class="btn btn-secondary" type="submit">Ver día</button>
        </form>
    </details>

    {{-- Varios a la vez: mismos agentes y/o un tramo de días. --}}
    @if (! $accion)
    <details class="card mt-4 te-plegable" id="ajuste-varios" @if (old('policias')) open @endif>
        <summary><span>Ajustar varios días o agentes</span> <span class="text-muted te-plegable-meta">El mismo cambio para un tramo de días y uno o varios agentes</span></summary>
        <div class="te-plegable-body">
            <form method="POST" action="{{ route('cuadrantes.aplicarVarios') }}" data-confirmar="¿Aplicar el mismo ajuste a todos los días y agentes marcados? Queda en auditoría." data-confirmar-boton="Aplicar">
                @csrf
                <input type="hidden" name="volver_policia" value="{{ $p?->id }}"><input type="hidden" name="volver_fecha" value="{{ $fecha }}">
                <div class="form-group">
                    <label class="form-label" for="av-buscar">Agentes</label>
                    <input class="form-control mb-2 ancho-campo" type="search" id="av-buscar" placeholder="Buscar por número o nombre" aria-label="Buscar agente">
                    <div class="filtros-chips" id="av-agentes">
                        @foreach ($agentes as $a)
                            <label class="chip"><input type="checkbox" name="policias[]" value="{{ $a->id }}" @checked(in_array((string) $a->id, (array) old('policias', $p ? [(string) $p->id] : []), true))> Nº {{ $a->numero_interno }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="d-flex gap-2 flex-wrap items-end">
                    <div class="form-group"><label class="form-label" for="av-desde">Desde</label><input class="form-control" type="date" id="av-desde" name="desde" value="{{ old('desde', $fecha) }}" required></div>
                    <div class="form-group"><label class="form-label" for="av-hasta">Hasta</label><input class="form-control" type="date" id="av-hasta" name="hasta" value="{{ old('hasta', $fecha) }}" required></div>
                    <div class="form-group"><label class="form-label" for="av-modo">Poner</label>
                        <select class="form-control" id="av-modo" name="modo" required><option value="">— Elige —</option>@foreach ($modos as $k => [$l])<option value="{{ $k }}" @selected(old('modo') === $k && old('policias'))>{{ $l }}</option>@endforeach</select></div>
                    <div class="form-group"><label class="form-label" for="av-ji">Empieza <small class="text-muted">(opcional)</small></label><input class="form-control" type="time" id="av-ji" name="jornada_inicio" value="{{ old('policias') ? old('jornada_inicio') : '' }}" title="Solo para Día o Tarde: deja vacío para el horario normal"></div>
                    <div class="form-group"><label class="form-label" for="av-jf">Termina <small class="text-muted">(opcional)</small></label><input class="form-control" type="time" id="av-jf" name="jornada_fin" value="{{ old('policias') ? old('jornada_fin') : '' }}" title="Solo para Día o Tarde: deja vacío para el horario normal"></div>
                    <div class="form-group" id="av-permiso" @if (old('modo') !== 'permiso' || ! old('policias')) hidden @endif><label class="form-label" for="av-tipo-permiso">Tipo de permiso</label>
                        <select class="form-control" id="av-tipo-permiso" name="tipo_permiso_id"><option value="">— Elige —</option>@foreach ($tiposPermiso as $idTipo => $nombreTipo)<option value="{{ $idTipo }}" @selected(old('policias') && (string) old('tipo_permiso_id') === (string) $idTipo)>{{ $nombreTipo }}</option>@endforeach</select></div>
                    <div class="form-group" id="av-anio-caja" @if (! old('policias') || old('modo') !== 'vacaciones') hidden @endif><label class="form-label" for="av-anio">Año de las vacaciones</label>
                        <select class="form-control" id="av-anio" name="anio"><option value="">El de la fecha</option>@foreach ($aniosVarios as $y)<option value="{{ $y }}" @selected(old('policias') && (int) old('anio') === $y)>{{ $y }}</option>@endforeach</select></div>
                    <div class="form-group flex-1"><label class="form-label" for="av-motivo">Motivo</label><input class="form-control" id="av-motivo" name="motivo" maxlength="300" value="{{ old('policias') ? old('motivo') : '' }}"></div>
                </div>
                <label class="d-flex gap-2 casilla-texto mt-2" id="av-forzar" @if (! old('policias') || ! in_array(old('modo'), ['dia', 'noche'], true)) hidden @endif><input type="checkbox" name="forzar" value="1" @checked(old('policias') && old('forzar'))> Asignar igualmente aunque no cumpla el descanso o las horas máximas</label>
                <button class="btn btn-primary mt-2" type="submit">Aplicar a todos</button>
                <p class="form-help mt-2">Con Día o Tarde puedes poner otro horario de jornada (por ejemplo, 14:00–18:00); vacío, el horario normal. Día y Tarde se saltan los días libres y te avisa, así que no suman horas extra: si alguien va a trabajar un día libre, toca su día en el cuadrante y elige «Ponerle a trabajar». Como mucho 62 días seguidos. Si una baja la va a cubrir otro agente por urgencia, ponla desde su día. Si un día no se puede (por ejemplo, sin cuadrante), se salta y se avisa al terminar. Vacaciones, baja y permiso se registran como una sola solicitud del tramo para cada agente; AP y compensación, una por cada día de trabajo (los días libres se saltan; los que tienen varios turnos se ponen de uno en uno, eligiendo el turno). Cada compensación gasta un día de la cuenta del agente: si no le quedan, ese día se salta y se avisa. En vacaciones, los días son del año de la fecha si no eliges otro; los AP gastan primero los que quedan del año anterior. Todas con las reglas de su apartado.</p>
            </form>
        </div>
    </details>
    @endif

    @if (auth()->user()->isAdmin())<p class="mt-4"><a href="{{ route('cuadrantes.admin') }}" class="btn btn-secondary">Gestión de cuadrantes</a></p>@endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var radios = document.querySelectorAll('#form-ajuste input[name=modo]');
    var impacto = document.getElementById('aj-impacto');
    var dot = impacto ? JSON.parse(impacto.getAttribute('data-dotacion')) : null;
    var cuenta = impacto ? JSON.parse(impacto.getAttribute('data-cuenta')) : null;
    // Qué turnos pasa a cubrir cada opción.
    var pone = { dia: ['dia'], noche: ['noche'] };
    // Día o Tarde, también cuando se elige «Otro horario» (el de «Cuenta como»); si no, lo que se haya marcado.
    var cuentaComo = document.getElementById('aj-horario-turno');
    function modoDe(marcado) {
        if (!marcado) return '';
        return marcado.value === 'horario' ? cuentaComo.value : marcado.value;
    }
    // Si lo elegido suma horas extra (las mismas horas que cuenta Prioridad al guardarlo).
    function pintarComputo(marcado) {
        var caja = document.getElementById('aj-computo');
        if (!caja) return;
        var modo = modoDe(marcado), texto = '', suma = false, yaTiene = caja.dataset.extras, minutos = 720;
        if (marcado && marcado.value === 'horario') {
            var m = function (id) { var h = document.getElementById(id).value.split(':'); return h.length < 2 ? NaN : h[0] * 60 + Number(h[1]); };
            minutos = (m('aj-jf') - m('aj-ji') + 1440) % 1440;
        }
        var horas = function (min) { return String(Math.round(min / 6) / 10).replace('.', ',') + ' h'; };
        var mover = document.querySelector('#aj-extra input[value=mover]');
        if (modo === 'dia' || modo === 'noche') {
            if (caja.dataset.seriaExtra !== '1' && minutos > 720) {
                suma = true;
                texto = 'Suma ' + horas(minutos - 720) + ' extra: es lo que pasa de las 12 h de su turno.';
            } else if (caja.dataset.seriaExtra !== '1') {
                texto = 'No suma horas extra: es su turno de ese día.' + (caja.dataset.deMas ? ' Se quitan las ' + caja.dataset.deMas + ' h extra que tenía por alargarla.' : '')
                    + (caja.dataset.extrasAparte ? ' Las ' + caja.dataset.extrasAparte + ' h extra que tiene aparte siguen contando.' : '');
            } else if (mover && mover.checked) {
                texto = 'No suma horas extra: es un turno suyo que cambia de día.';
            } else {
                suma = minutos > 0;
                texto = suma ? 'Suma horas extra: este turno cuenta ' + horas(minutos) + '.' : '';
            }
        } else if (modo === 'tutor') {
            texto = 'No suma horas extra: es servicio de policía tutor.';
        } else if (modo === 'libre') {
            texto = yaTiene ? 'Deja de sumar las ' + yaTiene + ' h extra que tenía ese día.' : 'No cambia sus horas extra.';
        } else if (modo === 'baja' && document.querySelector('#cubrir-baja input[name=cubrir][value="1"]:checked')) {
            texto = 'A quien la cubre le suma horas extra.';
            suma = true;
        }
        caja.textContent = texto;
        caja.hidden = !texto;
        caja.classList.toggle('suma', suma);
    }
    function pintar() {
        var marcado = document.querySelector('#form-ajuste input[name=modo]:checked');
        var caja = document.getElementById('aj-tutor');
        if (caja) caja.hidden = !marcado || marcado.value !== 'tutor';
        var permiso = document.getElementById('aj-permiso');
        if (permiso) {
            permiso.hidden = !marcado || marcado.value !== 'permiso';
            document.getElementById('aj-tipo-permiso').required = !permiso.hidden;
        }
        if (window.verCubrirBaja) verCubrirBaja(!!marcado && marcado.value === 'baja');
        var comp = document.getElementById('aj-compensacion');
        if (comp) comp.hidden = !marcado || marcado.value !== 'compensacion';
        var turno = document.getElementById('aj-turno');
        if (turno) {
            turno.hidden = !marcado || (marcado.value !== 'ap' && marcado.value !== 'compensacion');
            document.getElementById('aj-turno-elegido').required = !turno.hidden;
        }
        // Solo las vacaciones llevan select «anio»: se envía si es el modo elegido.
        document.querySelectorAll('[data-aj-anio]').forEach(function (caja) {
            caja.hidden = !marcado || marcado.value !== caja.dataset.ajAnio;
            var elige = caja.querySelector('select');
            if (elige) elige.disabled = caja.hidden;
        });
        var otroHorario = !!marcado && marcado.value === 'horario';
        var esTurno = !!marcado && ['dia', 'noche', 'horario'].indexOf(marcado.value) >= 0;
        var extra = document.getElementById('aj-extra');
        if (extra) {
            extra.hidden = !esTurno;
            var mover = extra.querySelector('input[value=mover]').checked;
            document.getElementById('aj-mover').hidden = !mover;
            document.getElementById('aj-mover-de').required = esTurno && mover;
        }
        var horario = document.getElementById('aj-horario');
        if (horario) {
            horario.hidden = !otroHorario;
            // Propone el horario normal del turno que tiene, para editarlo.
            var ji = document.getElementById('aj-ji'), jf = document.getElementById('aj-jf');
            if (otroHorario && cuentaComo.value && !ji.value && !jf.value) {
                ji.value = cuentaComo.value === 'dia' ? '06:00' : '18:00';
                jf.value = cuentaComo.value === 'dia' ? '18:00' : '06:00';
            }
            ji.required = jf.required = cuentaComo.required = otroHorario;
        }
        pintarComputo(marcado);
        if (!impacto || !marcado) return;
        // Una baja cubierta por otro agente no baja la dotación de su turno.
        var cubierta = marcado.value === 'baja' && !!document.querySelector('#cubrir-baja input[name=cubrir][value="1"]:checked');
        impacto.querySelectorAll('tr[data-turno]').forEach(function (tr) {
            var t = tr.getAttribute('data-turno'), d = dot[t];
            var despues = d.disponibles - (cuenta[t] && !cubierta ? 1 : 0) + ((pone[modoDe(marcado)] || []).indexOf(t) >= 0 ? 1 : 0);
            var tono = despues < d.minimo ? 'bajo' : (despues === d.minimo ? 'justo' : 'ok');
            var celda = tr.querySelector('.aj-despues');
            celda.className = 'aj-despues';
            if (!d.programado && despues === 0) { celda.innerHTML = '<span class="text-muted">—</span>'; return; }
            celda.innerHTML = '<span class="cifra-dotacion dotacion-' + tono + '">' + despues + '/' + d.minimo + '</span>'
                + (despues < d.minimo ? ' <strong class="texto-error">bajo mínimo</strong>' : (despues === d.disponibles ? ' <span class="text-muted">sin cambios</span>' : ''));
        });
    }
    radios.forEach(function (r) {
        r.addEventListener('change', pintar);
    });
    document.querySelectorAll('#cubrir-baja input[name=cubrir]').forEach(function (r) { r.addEventListener('change', pintar); });
    document.querySelectorAll('#aj-extra input[name=como]').forEach(function (r) { r.addEventListener('change', pintar); });
    if (cuentaComo) {
        cuentaComo.addEventListener('change', pintar);
        ['aj-ji', 'aj-jf'].forEach(function (id) {
            document.getElementById(id).addEventListener('input', function () { pintarComputo(document.querySelector('#form-ajuste input[name=modo]:checked')); });
        });
    }
    pintar();
    if (location.hash === '#ajuste-varios') {
        var varios = document.getElementById('ajuste-varios');
        if (varios) { varios.open = true; varios.scrollIntoView(); }
    }
    var avModo = document.getElementById('av-modo'), avPermiso = document.getElementById('av-permiso');
    if (avModo && avPermiso) {
        var verAvPermiso = function () {
            avPermiso.hidden = avModo.value !== 'permiso';
            document.getElementById('av-tipo-permiso').required = !avPermiso.hidden;
            document.getElementById('av-forzar').hidden = avModo.value !== 'dia' && avModo.value !== 'noche';
            var avAnio = document.getElementById('av-anio-caja');
            avAnio.hidden = avModo.value !== 'vacaciones';
            document.getElementById('av-anio').disabled = avAnio.hidden;
        };
        avModo.addEventListener('change', verAvPermiso);
        verAvPermiso();
    }
    var buscar = document.getElementById('av-buscar');
    if (buscar) {
        buscar.addEventListener('input', function () {
            var q = buscar.value.trim().toLowerCase();
            document.querySelectorAll('#av-agentes label').forEach(function (l) { l.hidden = q !== '' && l.textContent.toLowerCase().indexOf(q) < 0; });
        });
        buscar.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    }
})();
</script>
@endpush
