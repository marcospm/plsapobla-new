{{-- Hoja mensual de horas extra, como la del tablón: $relacion (RelacionHorasExtra::hoja). --}}
<style>
.rel-hoja { font-family: Arial, Helvetica, sans-serif; color: #111; }
.rel-titulo { border: 1px solid #333; background: #e3e3e3; text-align: center; font-weight: 700; font-size: 14px; padding: 4px; margin: 0 0 8px; }
.rel-columnas { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 18px; align-items: start; }
.rel-tabla { width: 100%; border-collapse: collapse; table-layout: fixed; border: 1px solid #333; margin: 0 0 9px; break-inside: avoid; }
.rel-tabla th, .rel-tabla td { font-size: 11px; line-height: 1.25; padding: 2px 4px; text-align: center; overflow-wrap: anywhere; vertical-align: middle; }
.rel-tabla th { border: 1px solid #333; background: #e3e3e3; font-weight: 700; }
.rel-tabla .rel-agente { width: 17%; text-align: left; }
.rel-tabla .rel-dia { width: 22%; }
.rel-tabla .rel-horas { width: 17%; }
@media screen and (max-width: 800px) { .rel-columnas { grid-template-columns: minmax(0, 1fr); } .rel-columna + .rel-columna .rel-cabecera { display: none; } }
@media print { .rel-titulo, .rel-tabla th { print-color-adjust: exact; -webkit-print-color-adjust: exact; } }
</style>
<div class="rel-hoja" lang="ca">
    <div class="rel-titulo">{{ $relacion['titulo'] }}</div>
    <div class="rel-columnas">
        @foreach ($relacion['columnas'] as $bloques)
            <div class="rel-columna">
                <table class="rel-tabla rel-cabecera"><thead><tr><th class="rel-agente">AGENT</th><th class="rel-dia">DIA</th><th>TORN</th><th class="rel-horas">TOTAL HORES</th></tr></thead></table>
                @foreach ($bloques as $lineas)
                    <table class="rel-tabla"><tbody>
                        @foreach ($lineas as $l)
                            <tr><td class="rel-agente">{{ $l['agente'] }}</td><td class="rel-dia">{{ $l['dia'] }}</td><td>{{ $l['torn'] }}</td><td class="rel-horas">{{ $P::formatoHoras($l['horas']) }}</td></tr>
                        @endforeach
                    </tbody></table>
                @endforeach
            </div>
        @endforeach
    </div>
</div>
