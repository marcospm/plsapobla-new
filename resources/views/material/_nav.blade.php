@php
    $svcM = app(\App\Services\MaterialService::class);
    $resp = $svcM->esResponsable($tipo, auth()->user());
    $nPend = $resp ? \Illuminate\Support\Facades\DB::table(\App\Services\MaterialService::TIPOS[$tipo]['tabla'])->where('estado', 'pendiente_aprobacion')->count() : 0;
@endphp
<div class="d-flex gap-2 mb-3" style="flex-wrap:wrap">
    <a href="{{ route('material.index', $tipo) }}" class="btn btn-sm {{ $activa === 'mias' ? 'btn-primary' : 'btn-secondary' }}">Mis peticiones</a>
    <a href="{{ route('material.create', $tipo) }}" class="btn btn-sm {{ $activa === 'nueva' ? 'btn-primary' : 'btn-secondary' }}">Nueva petición</a>
    @if ($resp)<a href="{{ route('material.index', [$tipo, 'vista' => 'pendientes']) }}" class="btn btn-sm btn-gestion {{ $activa === 'pendientes' ? 'btn-gestion-activo' : '' }}" title="Solo administración y responsables">Pendientes{{ $nPend ? " ({$nPend})" : '' }}</a>@endif
    @if ($svcM->puedeVerHistorial($tipo, auth()->user()))<a href="{{ route('material.index', [$tipo, 'vista' => 'historial']) }}" class="btn btn-sm btn-gestion {{ $activa === 'historial' ? 'btn-gestion-activo' : '' }}" title="Solo administración y responsables">Historial</a>@endif
    @if ($svcM->puedeEditarArticulos($tipo, auth()->user()))<a href="{{ route('material.articulos', $tipo) }}" class="btn btn-sm btn-gestion {{ $activa === 'articulos' ? 'btn-gestion-activo' : '' }}" title="Solo administración y responsables">Artículos</a>@endif
</div>
