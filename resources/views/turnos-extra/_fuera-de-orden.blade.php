{{-- Si la plaza $v se asignó fuera de orden: la marca y, para quien reparte, por qué y a quién le tocaba. --}}
@if ($fo = \App\Services\TurnoExtraService::fueraDeOrden($v))
    <span class="badge badge-warning" title="{{ $fo['motivo'] }}">Fuera de orden</span>
    @if ($puedeAsignar)
        <small class="text-muted te-fuera-orden-detalle">{{ $fo['tocabaId'] ? 'Le tocaba a Nº '.($nums[$fo['tocabaId']] ?? $fo['tocabaId']).'. ' : '' }}Motivo: {{ $fo['motivo'] }}{{ $v->asignado_por_id ? ' · Asignó Nº '.($nums[$v->asignado_por_id] ?? $v->asignado_por_id) : '' }}{{ $v->asignado_en ? ' el '.\App\Support\Fechas::corta(substr((string) $v->asignado_en, 0, 10)) : '' }}</small>
    @endif
@endif
