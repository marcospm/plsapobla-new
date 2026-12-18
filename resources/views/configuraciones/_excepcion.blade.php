{{-- Una excepción por fechas de jornada, descanso y dotación. $i: índice de la fila («__I__» en la plantilla); $e: valores guardados o null. --}}
@php $id = 'exc-'.$i; @endphp
<div class="exc-fila" data-exc>
    <div class="form-group exc-fecha"><label class="form-label" for="{{ $id }}-desde">Desde</label>
        <input class="form-control" type="datetime-local" id="{{ $id }}-desde" name="exc[{{ $i }}][desde]" value="{{ $e ? str_replace(' ', 'T', $e['desde']) : '' }}" required></div>
    <div class="form-group exc-fecha"><label class="form-label" for="{{ $id }}-hasta">Hasta</label>
        <input class="form-control" type="datetime-local" id="{{ $id }}-hasta" name="exc[{{ $i }}][hasta]" value="{{ $e ? str_replace(' ', 'T', $e['hasta']) : '' }}" required></div>
    <div class="form-group"><label class="form-label" for="{{ $id }}-max">Jornada máx. (h)</label>
        <input class="form-control" type="number" min="1" max="24" id="{{ $id }}-max" name="exc[{{ $i }}][maxHoras]" value="{{ $e['maxHoras'] ?? '' }}" placeholder="{{ $fijas['maxHoras'] }}"></div>
    <div class="form-group"><label class="form-label" for="{{ $id }}-descanso">Descanso mín. (h)</label>
        <input class="form-control" type="number" min="0" max="24" id="{{ $id }}-descanso" name="exc[{{ $i }}][minHorasDescanso]" value="{{ $e['minHorasDescanso'] ?? '' }}" placeholder="{{ $fijas['minHorasDescanso'] }}"></div>
    <div class="form-group"><label class="form-label" for="{{ $id }}-dot">Policías mín.</label>
        <input class="form-control" type="number" min="1" max="50" id="{{ $id }}-dot" name="exc[{{ $i }}][minPoliciasTurno]" value="{{ $e['minPoliciasTurno'] ?? '' }}" placeholder="{{ $fijas['minPoliciasTurno'] }}"></div>
    <div class="form-group exc-motivo"><label class="form-label" for="{{ $id }}-motivo">Motivo (opcional)</label>
        <input class="form-control" type="text" maxlength="120" id="{{ $id }}-motivo" name="exc[{{ $i }}][motivo]" value="{{ $e['motivo'] ?? '' }}" placeholder="Ej.: Fiestas de Sant Jaume"></div>
    <div class="exc-quitar"><button type="button" class="btn btn-outline-danger btn-sm" data-exc-quitar>Quitar</button></div>
</div>
