<x-estado :valor="in_array($estado ?? '', ['procesada', 'enviada', 'borrador'], true) ? $estado : 'sin_rellenar'" />
