{{-- Si se recuerda el informe de fin de semana, qué día y a qué hora. En Configuraciones y en la pantalla del informe. --}}
@php($rec = app(\App\Support\Reglas::class)->recordatorioInforme())
<p class="form-help">Se avisa a los agentes que están trabajando a esa hora de que hay que hacer el informe, salvo que el de ese fin de semana ya esté notificado. De lunes a jueves cuenta el fin de semana que acaba de pasar.</p>
<div class="form-group"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="recordatorio[enviar]" value="1" @checked($rec['enviar'])> Enviar el recordatorio</label></div>
<div class="d-flex gap-2" style="flex-wrap:wrap">
    <div class="form-group"><label class="form-label" for="rec-dia">Día de la semana</label>
        <select class="form-control" id="rec-dia" name="recordatorio[dia]">
            @foreach ([1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 0 => 'Domingo'] as $n => $nombreDia)<option value="{{ $n }}" @selected($rec['dia'] === $n)>{{ $nombreDia }}</option>@endforeach
        </select></div>
    <div class="form-group"><label class="form-label" for="rec-hora">Hora</label>
        <select class="form-control" id="rec-hora" name="recordatorio[hora]">
            @foreach (\App\Support\Reglas::horasRecordatorio() as $hora)<option value="{{ $hora }}" @selected($rec['hora'] === $hora)>{{ $hora }}</option>@endforeach
        </select></div>
</div>
