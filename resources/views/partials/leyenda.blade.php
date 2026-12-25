{{--
    Cada color explica qué significa al pasar el ratón o al tocarlo (texto en la línea de abajo y en el title).
    Con sesión iniciada, el círculo de al lado de cada color deja elegir el color propio (ColoresCuadrante): se guarda
    al momento y se aplica en todos sus cuadrantes; solo lo ve él.
    $general: las marcas que solo salen en el cuadrante de toda la plantilla. $notas: las que solo salen en «Mi cuadrante».
--}}
@php
    $leyenda = [
        ['D Día 06–18', 'turno-manana', '', 'Turno de día, de 06:00 a 18:00.', 'dia'],
        ['T Tarde 18–06', 'turno-noche', '', 'Turno de tarde, de 18:00 a 06:00 del día siguiente.', 'tarde'],
        ['E Extra (horas)', 'turno-extra', '', 'Horas extra sueltas, que no son un turno entero de día o de tarde.', 'extra'],
        ['L Libre de ciclo', 'turno-libre', '', 'Día de descanso que toca según el ciclo de turnos del grupo.', 'libre'],
    ];
    if (! empty($conCap)) {
        $leyenda[] = ['CP Cap de Policia', 'turno-cap', '', 'Fila del Cap de Policia, aparte de los grupos.', null];
    }
    $leyenda = array_merge($leyenda, [
        ['V Vacaciones', '', 'background:var(--cuad-vacaciones-bg);color:var(--cuad-vacaciones-text)', 'Vacaciones aprobadas.', 'vacaciones'],
        ['AP Asuntos propios', '', 'background:var(--cuad-ap-bg);color:var(--cuad-ap-text)', 'Día de asuntos propios aprobado.', 'ap'],
        ['DC Compensación', '', 'background:var(--cuad-compensacion-bg);color:var(--cuad-compensacion-text)', 'Día de compensación aprobado.', 'compensacion'],
        ['B Baja', '', 'background:var(--cuad-baja-bg);color:var(--cuad-baja-text)', 'Ese día el agente está de baja.', 'baja'],
        ['P Permiso', '', 'background:var(--cuad-permiso-bg);color:var(--cuad-permiso-text)', 'Permiso aprobado (familiar, mudanza…). No gasta días.', 'permiso'],
        ['D* Día extra', 'turno-manana', '', 'Turno de día que el agente hace por un turno extra.', null],
        ['T* Tarde extra', 'turno-noche', '', 'Turno de tarde que el agente hace por un turno extra.', null],
        ['D+E Dos turnos', '', 'background:linear-gradient(135deg, var(--cuad-manana-bg) 50%, var(--cuad-extra-bg) 50%) border-box;color:#111', 'Dos cosas el mismo día, cada una con su color: por ejemplo, un turno y unas horas extra (D+E, E+T) o día y tarde (D+T).', null],
    ]);
    if (\App\Support\ColoresCuadrante::hayTutor(auth()->user())) {
        $leyenda[] = ['PT Policía tutor', 'turno-tutor', '', 'Día en que el agente hace de policía tutor.', 'tutor'];
    }
    if (! empty($general)) {
        $leyenda[] = ['◷ Otro horario', '', 'background:#fff;color:#111', 'Ese día el turno tiene un horario distinto del normal. Pasa el ratón por el día para verlo.', null];
        // La vista pública no marca los ajustes.
        if (auth()->check()) {
            $leyenda[] = ['Ajuste a mano', '', 'background:#fff;color:#5b21b6;box-shadow:inset 0 0 0 2px #6d28d9', 'Borde morado: el responsable del cuadrante ha cambiado ese día a mano.', null];
        }
        $leyenda[] = ['— Sin cuadrante', '', 'background:#fff;color:#111', 'El agente no tiene cuadrante ese día.', null];
    }
    if (! empty($notas)) {
        $leyenda[] = ['✎ Notas', '', 'background:#fff;color:#111', 'Tienes alguna nota ese día. Toca el día para leerla.', null];
        if (\App\Services\CalendarioExternoService::activo()) {
            $leyenda[] = ['C Tus calendarios', '', 'background:#fff;color:#111', 'Ese día tienes algo en los calendarios que has conectado. Toca el día para verlo.', null];
        }
    }
    $usuarioColores = auth()->user();
@endphp
@if (! empty($plegable))
<details class="leyenda-plegable no-print">
    <summary>Ver leyenda</summary>
@endif
<div class="cuadrante-mensual-leyenda {{ $clase ?? '' }}" data-leyenda>
    @foreach ($leyenda as [$texto, $claseColor, $estilo, $explica, $claveColor])
        <span class="leyenda-par">
            <button type="button" class="turno-badge leyenda-item {{ $claseColor }}" @if ($estilo) style="{{ $estilo }}" @endif title="{{ $explica }}" data-explica="{{ $texto }} — {{ $explica }}" aria-pressed="false">{{ $texto }}</button>
            @if ($usuarioColores && $claveColor)
                <input type="color" class="leyenda-color-elegir no-print" data-color-clave="{{ $claveColor }}"
                       value="{{ \App\Support\ColoresCuadrante::color($usuarioColores, $claveColor) }}"
                       title="Elegir tu color para «{{ \App\Support\ColoresCuadrante::ELEMENTOS[$claveColor][1] }}»"
                       aria-label="Elegir tu color para {{ \App\Support\ColoresCuadrante::ELEMENTOS[$claveColor][1] }}">
            @endif
        </span>
    @endforeach
    @if (!empty($dotacion))
        <span class="leyenda-dotacion">@php($minDot = app(\App\Support\Reglas::class)->textoDotacionMinima()){{ !empty($puedeCrearExtra) ? "! Menos de {$minDot} policías. Pulsa el aviso para crear un turno extra" : "! Menos de {$minDot} policías de servicio en Día o Tarde" }}</span>
    @endif
    <p class="leyenda-explica no-print" aria-live="polite" data-pista="Pasa el ratón o toca un color para ver qué significa.">Pasa el ratón o toca un color para ver qué significa.</p>
    @if ($usuarioColores)
        <p class="leyenda-colores-ayuda no-print">
            Puedes elegir tus propios colores: toca el círculo que hay al lado de cada uno. Solo los ves tú, en todos tus cuadrantes.
            <button type="button" class="leyenda-colores-defecto" data-colores-defecto @if (\App\Support\ColoresCuadrante::elegidos($usuarioColores) === []) hidden @endif>Volver a los colores de siempre</button>
        </p>
    @endif
</div>

@if (! empty($plegable))
</details>
@endif
@once
    @push('scripts')
        <script>
            (function () {
                document.querySelectorAll('[data-leyenda]').forEach(function (leyenda) {
                    var caja = leyenda.querySelector('.leyenda-explica');
                    var fijo = null;
                    var mostrar = function (b) {
                        caja.textContent = b ? b.dataset.explica : caja.dataset.pista;
                        caja.classList.toggle('activa', !!b);
                    };
                    leyenda.querySelectorAll('.leyenda-item').forEach(function (b) {
                        b.addEventListener('mouseenter', function () { mostrar(b); });
                        b.addEventListener('mouseleave', function () { mostrar(fijo); });
                        b.addEventListener('focus', function () { mostrar(b); });
                        b.addEventListener('click', function () {
                            if (fijo) { fijo.setAttribute('aria-pressed', 'false'); }
                            fijo = fijo === b ? null : b;
                            if (fijo) { fijo.setAttribute('aria-pressed', 'true'); }
                            mostrar(fijo);
                        });
                    });
                });

                // Colores propios: se guardan al elegirlos y se aplican al momento en toda la página.
                var estilo = document.getElementById('colores-cuadrante');
                var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '{{ csrf_token() }}';
                var guardar = function (datos) {
                    return fetch(@json(route('perfil.colores-cuadrante')), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                        body: JSON.stringify(datos)
                    }).then(function (r) { return r.ok ? r.json() : Promise.reject(r); }).then(function (res) {
                        if (estilo) { estilo.textContent = res.css; }
                        document.querySelectorAll('[data-color-clave]').forEach(function (i) {
                            if (res.colores[i.dataset.colorClave]) { i.value = res.colores[i.dataset.colorClave]; }
                        });
                        document.querySelectorAll('[data-colores-defecto]').forEach(function (b) { b.hidden = res.css === ''; });
                    }).catch(function () { alert('No se ha podido guardar el color. Inténtalo de nuevo.'); });
                };
                document.querySelectorAll('[data-color-clave]').forEach(function (input) {
                    input.addEventListener('change', function () { guardar({ clave: input.dataset.colorClave, color: input.value }); });
                });
                document.querySelectorAll('[data-colores-defecto]').forEach(function (b) {
                    b.addEventListener('click', function () { guardar({ todos: true }); });
                });
            })();
        </script>
    @endpush
@endonce
