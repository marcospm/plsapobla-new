<section class="inicio-bloque{{ $clase ? ' inicio-bloque-'.$clase : '' }}" @if ($titulo) aria-label="{{ $titulo }}" @endif>
    @if ($titulo)
        <h2 class="inicio-bloque-titulo">{{ $titulo }}</h2>
    @endif
    <div class="inicio-columnas">
        @foreach ($secciones as $sec)
            <section class="inicio-grupo" aria-label="{{ $sec['titulo'] }}">
                <h3 class="inicio-grupo-titulo">{{ $sec['titulo'] }}</h3>
                <div class="inicio-botones">
                    @foreach ($sec['botones'] as $b)
                        <a href="{{ $b['href'] }}" class="btn {{ $b['clase'] }}">{{ $b['label'] }}@unless ($b['migrado']) ⏳@endunless</a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</section>
