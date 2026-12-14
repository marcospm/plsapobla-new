{{--
    Próximos días con turno del agente, para elegir la fecha de una petición con un toque.
    En un día libre no se pide nada (ni AP, ni compensación, ni cambio de turno).
    Uso: @include('partials.dias-con-turno', ['dias' => $diasConTurno, 'para' => 'id-del-input-fecha'])
--}}
@if (count($dias))
    <div class="dias-turno" data-para="{{ $para }}">
        <span class="dias-turno-titulo">Tus próximos días con turno</span>
        <div class="dias-turno-lista">
            @foreach ($dias as $d)
                <button type="button" class="dias-turno-btn" data-fecha="{{ $d['fecha'] }}">
                    <span>{{ $d['corta'] }}</span><strong>{{ $d['turnos'] }}</strong>
                </button>
            @endforeach
        </div>
    </div>
    @once
        @push('scripts')
        <script>
        document.querySelectorAll('.dias-turno').forEach(function (caja) {
            var input = document.getElementById(caja.getAttribute('data-para'));
            if (!input) return;
            function marcar() {
                caja.querySelectorAll('.dias-turno-btn').forEach(function (b) { b.classList.toggle('is-activo', b.getAttribute('data-fecha') === input.value); });
            }
            caja.addEventListener('click', function (e) {
                var b = e.target.closest('.dias-turno-btn');
                if (!b) return;
                input.value = b.getAttribute('data-fecha');
                input.dispatchEvent(new Event('change', { bubbles: true }));
                marcar();
            });
            input.addEventListener('change', marcar);
            marcar();
        });
        </script>
        @endpush
    @endonce
@else
    <p class="form-help turno-hint-warning">No tienes días con turno próximamente en el cuadrante: no hay nada que pedir.</p>
@endif
