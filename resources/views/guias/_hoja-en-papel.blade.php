{{-- La hoja de horas extra mientras está apagada en Configuraciones → Complementos: $numero de paso y $cuando llega el aviso. --}}
<x-guia-paso :numero="$numero" titulo="Rellena la hoja de horas extra, como siempre">
    <p>La hoja <strong>no se hace en la app</strong>: rellénala en papel y entrégasela al responsable.</p>
    <p>{{ $cuando }}, recibes un aviso para que no se te olvide: «Recuerda rellenar la hoja de horas extra, como siempre».</p>
</x-guia-paso>
