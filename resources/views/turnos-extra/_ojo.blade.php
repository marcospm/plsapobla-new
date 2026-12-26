{{-- Lo que conviene mirar antes de darle un turno a un agente, en un solo recuadro. $avisos: título => texto (los vacíos no salen). --}}
@if ($avisos = array_filter($avisos))
    <div class="te-ojo" role="note">
        <strong class="te-ojo-titulo"><x-icono nombre="aviso" /> Ojo si le das este turno</strong>
        <dl>
            @foreach ($avisos as $titulo => $aviso)
                <div><dt>{{ $titulo }}</dt><dd>{{ $aviso }}</dd></div>
            @endforeach
        </dl>
    </div>
@endif
