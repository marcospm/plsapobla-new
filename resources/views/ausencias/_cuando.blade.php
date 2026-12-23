{{-- Fechas (o día y turno) de una solicitud pendiente, en los bloques de arriba del listado. --}}
@if ($cfg['modo'] === 'rango')
    {{ \App\Support\Fechas::corta($s->fecha_inicio) }}@if (substr((string) $s->fecha_fin, 0, 10) !== substr((string) $s->fecha_inicio, 0, 10)) — {{ \App\Support\Fechas::corta($s->fecha_fin) }}@endif
    @if ($cfg['clave'] === 'vacaciones') <span class="text-muted">· días de {{ \App\Services\VacacionesService::anioDe($s) }}</span>@endif
@else
    {{ \App\Support\Fechas::conDia($s->fecha) }} · {{ \App\Support\CuadranteMensual::labelTurno($s->turno) }}
    @if ($cfg['clave'] === 'ap') <span class="text-muted">· AP de {{ \App\Services\ApService::anioDe($s) }}</span>@endif
    @if ($cfg['clave'] === 'ap' && ($especial = app(\App\Support\Reglas::class)->etiquetaDiaEspecial((string) $s->fecha)))
        <span class="badge-dia-especial" title="Marcado en Configuraciones → Festivos y eventos">★ {{ $especial }}</span>
    @endif
@endif
