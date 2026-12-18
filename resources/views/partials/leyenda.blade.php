{{-- Cada color explica qué significa al pasar el ratón o al tocarlo (texto en la línea de abajo y en el title). --}}
@php
    $leyenda = [
        ['D Día 06–18', 'turno-manana', '', 'Turno de día, de 06:00 a 18:00.'],
        ['T Tarde 18–06', 'turno-noche', '', 'Turno de tarde, de 18:00 a 06:00 del día siguiente.'],
        ['E Extra (horas)', 'turno-extra', '', 'Horas extra sueltas, que no son un turno entero de día o de tarde.'],
        ['L Libre de ciclo', 'turno-libre', '', 'Día de descanso que toca según el ciclo de turnos del grupo.'],
    ];
    if (! empty($conCap)) {
        $leyenda[] = ['CP Cap de Policia', 'turno-cap', '', 'Fila del Cap de Policia, aparte de los grupos.'];
    }
    $leyenda = array_merge($leyenda, [
        ['V Vacaciones', '', 'background:var(--cuad-vacaciones-bg)', 'Vacaciones aprobadas.'],
        ['AP Asuntos propios', '', 'background:var(--cuad-ap-bg)', 'Día de asuntos propios aprobado.'],
        ['DC Compensación', '', 'background:var(--cuad-compensacion-bg);color:var(--cuad-compensacion-text)', 'Día de compensación aprobado.'],
        ['B Baja', '', 'background:var(--cuad-baja-bg)', 'Ese día el agente está de baja.'],
        ['D* Extra', 'turno-manana', '', 'Día o tarde que el agente hace por un turno extra.'],
    ]);
    if (! empty($vacantes)) {
        $leyenda[] = ['Vacante', 'leyenda-vacante', '', 'Turno extra publicado que todavía no tiene a nadie asignado.'];
    }
@endphp
<div class="cuadrante-mensual-leyenda {{ $clase ?? '' }}" data-leyenda>
    @foreach ($leyenda as [$texto, $claseColor, $estilo, $explica])
        <button type="button" class="turno-badge leyenda-item {{ $claseColor }}" @if ($estilo) style="{{ $estilo }}" @endif title="{{ $explica }}" data-explica="{{ $texto }} — {{ $explica }}" aria-pressed="false">{{ $texto }}</button>
    @endforeach
    <span class="text-muted" style="font-size:0.85rem">D+T = día y tarde el mismo día · D+E / E+T = turno y extra</span>
    @if (!empty($dotacion))
        <span class="leyenda-dotacion">@php($minDot = app(\App\Support\Reglas::class)->textoDotacionMinima()){{ !empty($puedeCrearExtra) ? "! Menos de {$minDot} policías. Pulsa el aviso para crear un turno extra" : "! Menos de {$minDot} policías de servicio en Día o Tarde" }}</span>
    @endif
    <p class="leyenda-explica no-print" aria-live="polite" data-pista="Pasa el ratón o toca un color para ver qué significa.">Pasa el ratón o toca un color para ver qué significa.</p>
</div>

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
            })();
        </script>
    @endpush
@endonce
