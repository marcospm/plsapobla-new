{{-- Quién se ha apuntado ya a un turno abierto, para que el agente lo tenga en cuenta. $inscritos: ids; $nums y $yo, de la página. --}}
@php
    $otros = collect($inscritos)->reject(fn ($i) => $i === $yo)->map(fn ($i) => (string) ($nums[$i] ?? $i))->sort(SORT_NATURAL)->map(fn ($n) => "Nº {$n}");
    $quienes = in_array($yo, $inscritos, true) ? $otros->prepend('tú') : $otros;
@endphp
<span class="te-tarjeta-apuntados">@if ($quienes->isEmpty())Todavía no se ha apuntado nadie.@else<strong>Apuntados ({{ $quienes->count() }}):</strong> {{ $quienes->implode(', ') }}@endif</span>
