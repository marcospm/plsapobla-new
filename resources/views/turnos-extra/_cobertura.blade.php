{{-- ¿Hay gente suficiente para un turno abierto? $c: RepartoExtraService::cobertura(). Solo orienta a quien gestiona. --}}
@if ($c['nivel'] === 'falta')
    <span class="badge badge-danger">✕ {{ $c['faltan'] === 1 ? 'Falta 1 agente' : 'Faltan '.$c['faltan'].' agentes' }}</span>
@elseif ($c['nivel'] === 'justo')
    <span class="badge badge-warning">! Puede faltar gente</span>
    <small>Sus apuntados también cuentan para otros turnos y puede que no lleguen para todos.</small>
@else
    <span class="badge badge-success">✓ Gente suficiente</span>
@endif
@if ($c['noPueden'])
    <small>{{ $c['noPueden'] === 1 ? 'No se cuenta a 1 apuntado: ya no puede hacerlo o ya tiene los turnos que quería.' : 'No se cuenta a '.$c['noPueden'].' apuntados: ya no pueden hacerlo o ya tienen los turnos que querían.' }}</small>
@endif
