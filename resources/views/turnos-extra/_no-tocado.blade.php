{{-- $noTocado: por qué no le ha tocado este turno al agente que lo mira (AvisosTurnosExtraService::noTocado()). --}}
@if ($noTocado)
    <div class="alert alert-info" id="no-tocado" style="margin-bottom:1rem">
        <strong>No te ha tocado este turno.</strong>
        {{ $noTocado['quien'] !== '' ? 'Es para '.$noTocado['quien'].'.' : 'Ya está cubierto.' }}
        {{ $noTocado['motivo'] ?? 'Si quieres saber por qué, pregunta al responsable del cuadrante.' }}
    </div>
@endif
