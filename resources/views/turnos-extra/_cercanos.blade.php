{{-- Aviso del paso 2: turnos abiertos a los que les quedan pocos días y siguen sin asignar. $cercanos: RepartoExtraService::cercanosSinAsignar(). --}}
@if ($cercanos)
    <x-aviso tipo="aviso" titulo="Ojo: se acercan y siguen sin asignar" class="te-cercanos">
        <ul>
            @foreach ($cercanos as $c)
                <li>{{ $c['texto'] }}</li>
            @endforeach
        </ul>
    </x-aviso>
@endif
