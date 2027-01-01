<table class="parte-actuacio">
    <tr><td rowspan="2" class="parte-n">{{ $n }}</td><th>Hora</th><td class="parte-hora">{{ $a['hora'] ?? '' }}</td><th class="parte-lloc-rotulo">Lloc</th><td class="parte-gris parte-lloc">{{ $a['lloc'] ?? '' }}</td></tr>
    <tr class="parte-cuerpo"><th><span>Actuació</span></th><td colspan="3" class="parte-texto">{{ $a['text'] ?? '' }}</td></tr>
</table>
