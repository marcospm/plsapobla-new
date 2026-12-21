{{--
    Cada color explica qué significa al pasar el ratón o al tocarlo (texto en la línea de abajo y en el title).
    Con sesión iniciada, el círculo de al lado de cada color deja elegir el color propio (ColoresCuadrante): se guarda
    al momento y se aplica en todos sus cuadrantes; solo lo ve él.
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
        ['D* Extra', 'turno-manana', '', 'Día o tarde que el agente hace por un turno extra.', null],
    ]);
    if (\App\Support\ColoresCuadrante::hayTutor(auth()->user())) {
        $leyenda[] = ['PT Policía tutor', 'turno-tutor', '', 'Día en que el agente hace de policía tutor.', 'tutor'];
    }
    if (! empty($vacantes)) {
        $leyenda[] = ['Vacante', 'leyenda-vacante', '', 'Turno extra publicado que todavía no tiene a nadie asignado.', null];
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
