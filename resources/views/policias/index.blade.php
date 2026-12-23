@extends('layouts.app')

@section('title', 'Gestión de policías · Policía Local de Sa Pobla')

@php
    $cupoCelda = function (array $lista, string $campo) {
        $h = '';
        foreach ($lista as $c) {
            $n = $c[$campo];
            if (! ($campo === 'ap' ? $c['apConCupo'] : $c['conCupo']) && $campo !== 'compensacion') {
                $h .= '<div style="white-space:nowrap" title="Aprobados y pendientes. La app no lleva el cupo de '.$c['anio'].', así que no sabe cuántos le quedan"><span class="text-muted">'.$c['anio'].' </span>'.\App\Support\AnioCupo::gastados($n['usados']).'</div>';

                continue;
            }
            $cero = $n['restantes'] <= 0;
            $h .= '<div style="white-space:nowrap" title="'.$c['anio'].': '.$n['usados'].' usados de '.$n['total'].'"><span class="text-muted">'.$c['anio'].' </span>'
                .'<span style="'.($cero ? 'color:#b91c1c;font-weight:700' : '').'">'.$n['restantes'].'</span><span class="text-muted">/'.$n['total'].'</span></div>';
        }

        return $h;
    };
@endphp

@section('content')
<div class="container-wide">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div>
            <h1>Gestión de policías</h1>
            <p class="text-muted">{{ $edita ? 'Alta, edición y baja lógica de usuarios.' : 'Datos y días de cada agente. Los cambios en las fichas los hace el administrador; tú puedes cambiar los AP que quedan del año anterior.' }}</p>
        </div>
        <div class="d-flex gap-2" style="flex-wrap:wrap">
            @if ($edita)
            <a href="{{ route('policias.grupos') }}" target="_blank" rel="noopener" class="btn btn-secondary">Imprimir / PDF grupos</a>
            <a href="{{ route('policias.create') }}" class="btn btn-primary">Nuevo policía</a>
            @endif
            <a href="{{ route('dashboard') }}" class="btn btn-volver">← Volver</a>
        </div>
    </div>

    @if ($edita && $datosQueFaltan->isNotEmpty())
        <div class="alert alert-warning policia-datos-que-faltan">
            <strong>A {{ $datosQueFaltan->count() === 1 ? '1 agente le faltan' : $datosQueFaltan->count().' agentes les faltan' }} datos en la ficha.</strong>
            Pulsa en cada uno para completarlos:
            <ul class="m-0" style="padding-left:1.2rem;margin-top:.35rem">
                @foreach ($datosQueFaltan as $f)
                    <li><a href="{{ route('policias.edit', $f['policia']->id) }}">Nº {{ $f['policia']->numero_interno ?: $f['policia']->username }}@if ($f['policia']->nombre) · {{ $f['policia']->nombre }}@endif</a>
                        <span class="text-muted">— {{ count($f['faltan']) > 1 ? 'faltan' : 'falta' }} {{ implode(' y ', $f['faltan']) }}</span></li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card policia-gestion-page">
        <div class="card-body">
            <div class="policia-filtros" id="policia-filtros">
                <div class="policia-filtro-field policia-filtro-search">
                    <label class="form-label" for="pol-q">Buscar</label>
                    <input class="form-control" type="search" id="pol-q" placeholder="Nº, usuario, nombre, Telegram…" autocomplete="off">
                </div>
                <div class="policia-filtro-field">
                    <label class="form-label" for="pol-grupo">Grupo</label>
                    <select class="form-control" id="pol-grupo"><option value="">Todos</option><option value="ninguno">Sin grupo</option>
                        @foreach ($grupos as $g)<option value="{{ $g }}">Grupo {{ $g }}</option>@endforeach</select>
                </div>
                <div class="policia-filtro-field">
                    <label class="form-label" for="pol-cat">Categoría</label>
                    <select class="form-control" id="pol-cat"><option value="">Todas</option>
                        @foreach (['Policía', 'Oficial', 'Subinspector'] as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select>
                </div>
                <div class="policia-filtro-field">
                    <label class="form-label" for="pol-rol">Rol</label>
                    <select class="form-control" id="pol-rol">
                        <option value="">Todos</option><option value="usuario">Usuario</option><option value="supervisor">Supervisor</option><option value="admin">Admin</option><option value="jefe">Jefe de policía</option>
                        <option value="vestuario">Vestuario</option><option value="armamento">Armamento</option><option value="tutor">Policía tutor</option>
                    </select>
                </div>
                <div class="policia-filtro-field">
                    <label class="form-label" for="pol-activo">Activo</label>
                    <select class="form-control" id="pol-activo"><option value="">Todos</option><option value="si">Sí</option><option value="no">No</option></select>
                </div>
                <div class="policia-filtro-field">
                    <label class="form-label" for="pol-tg">Telegram</label>
                    <select class="form-control" id="pol-tg"><option value="">Todos</option><option value="si">Con chat ID</option><option value="no">Sin chat ID</option></select>
                </div>
                <div class="policia-filtro-field policia-filtro-reset">
                    <label class="form-label">&nbsp;</label>
                    <button type="button" class="btn btn-secondary" id="pol-reset">Limpiar</button>
                </div>
            </div>
            <p class="text-muted policia-filtro-meta" id="pol-meta">{{ $lista->count() }} policía{{ $lista->count() === 1 ? '' : 's' }}. AP, compensación y vacaciones: restantes/total de cada año (de los años sin cupo en la app, los gastados).</p>
            <div class="policia-gestion-table-wrap">
                <table class="table table-policia table-stack-mobile">
                    <thead>
                        <tr>
                            <th>Nº interno</th><th>Usuario</th><th>Nombre</th><th>Grupo</th><th>Categoría</th><th>Rol</th><th>Depende de</th><th>Telegram</th><th>Activo</th><th title="Última vez que entró en la aplicación">Último acceso</th>
                            <th title="Asuntos propios restantes en el año">AP</th><th title="Días de compensación restantes en el año">Comp.</th><th title="Vacaciones restantes en el año">Vac.</th><th></th>
                        </tr>
                    </thead>
                    <tbody id="policia-tbody">
                    @foreach ($lista as $p)
                        @php
                            $roles = $p->roles();
                            $rol = in_array('ROLE_ADMIN', $roles, true) ? 'admin' : (in_array('ROLE_SUPERVISOR', $roles, true) ? 'supervisor' : 'usuario');
                            $vest = in_array((int) $p->id, $resp['vestuario'], true);
                            $arma = in_array((int) $p->id, $resp['armamento'], true);
                            $tutor = in_array('ROLE_POLICIA_TUTOR', $roles, true);
                            $jefe = in_array('ROLE_JEFE_POLICIA', $roles, true);
                            $tg = trim((string) $p->telegram_chat_id);
                            $activo = (bool) $p->activo;
                            $busca = mb_strtolower(implode(' ', [$p->numero_interno, $p->username, $p->nombre, $tg, $p->email, $p->numero_autonomica]));
                        @endphp
                        <tr data-policia-row data-q="{{ $busca }}" data-grupo="{{ $p->grupo }}" data-cat="{{ $p->categoria }}" data-rol="{{ $rol }}"
                            data-vest="{{ $vest ? 1 : 0 }}" data-arma="{{ $arma ? 1 : 0 }}" data-tutor="{{ $tutor ? 1 : 0 }}" data-jefe="{{ $jefe ? 1 : 0 }}" data-activo="{{ $activo ? 'si' : 'no' }}" data-tg="{{ $tg !== '' ? 'si' : 'no' }}">
                            <td data-label="Nº interno">{{ $p->numero_interno }}</td>
                            <td data-label="Usuario">{{ $p->username }}</td>
                            <td data-label="Nombre">{{ $p->nombre ?: '—' }}@if ($p->en_practicas) <span class="badge badge-warning">Prácticas</span>@endif @if ($cuotaPropia($p)) <span class="badge badge-warning">Cuota propia</span>@endif
                                @unless ($p->getAuthPassword()) <span class="badge badge-secondary" title="Todavía no puede iniciar sesión: ponle una contraseña en su ficha">Sin acceso</span>@endunless</td>
                            <td data-label="Grupo">@if ($p->grupo !== null){{ $p->grupo }}@else<span class="text-muted">—</span>@endif</td>
                            <td data-label="Categoría">{{ $p->categoria ?: '—' }}</td>
                            <td data-label="Rol">@if ($rol === 'admin')<span class="badge badge-admin">Admin</span>@elseif ($rol === 'supervisor')<span class="badge badge-info">Supervisor</span>@else<span class="badge badge-secondary">Usuario</span>@endif
                                @if ($jefe) <span class="badge badge-info">Jefe de policía</span>@endif @if ($vest) <span class="badge badge-warning">Vestuario</span>@endif @if ($arma) <span class="badge badge-warning">Armamento</span>@endif @if ($tutor) <span class="badge badge-success">Tutor</span>@endif</td>
                            <td data-label="Depende de">{{ $p->depende_de_id ? ($nums[$p->depende_de_id] ?? '—') : '—' }}</td>
                            <td data-label="Telegram">@if ($tg !== ''){{ $tg }}@else<span class="text-muted">—</span>@endif</td>
                            <td data-label="Activo">@if ($activo)<span class="badge badge-success">Sí</span>@else<span class="badge badge-danger">No</span>@endif</td>
                            <td data-label="Último acceso" style="white-space:nowrap">@if ($p->ultimo_login){{ (new DateTimeImmutable((string) $p->ultimo_login))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}@else<span class="text-muted">Nunca</span>@endif</td>
                            <td data-label="AP restantes">{!! $cupoCelda($cupos[$p->id] ?? [], 'ap') !!}</td>
                            <td data-label="Compensación restante">{!! $cupoCelda($cupos[$p->id] ?? [], 'compensacion') !!}</td>
                            <td data-label="Vacaciones restantes">{!! $cupoCelda($cupos[$p->id] ?? [], 'vacaciones') !!}</td>
                            <td data-label="" class="actions">
                                @if (! $edita && $arrastrado)
                                <a href="{{ route('policias.apArrastrados', $p->id) }}" class="btn btn-sm btn-secondary">AP de {{ $arrastrado }}</a>
                                @endif
                                @if ($edita)
                                <a href="{{ route('policias.edit', $p->id) }}" class="btn btn-sm btn-secondary">Editar</a>
                                @if ($activo && (int) $p->id !== $yo && strtolower((string) $p->username) !== 'admin')
                                    <button class="btn btn-sm btn-admin" type="submit" form="imp-{{ $p->id }}" data-confirmar="¿Entrar como {{ $p->numero_interno ?: $p->username }}?&#10;&#10;Verás y usarás la aplicación igual que esa persona. Quedará registrado en Auditoría.">Entrar como</button>
                                @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    <tr id="pol-vacio" hidden><td colspan="14" class="text-muted" style="text-align:center;padding:1.25rem">Nadie coincide con los filtros.</td></tr>
                    </tbody>
                </table>
            </div>
            <div id="pol-pager"></div>
            @foreach ($edita ? $lista : [] as $p)
                <form method="POST" action="{{ route('policias.impersonar', $p->id) }}" id="imp-{{ $p->id }}" hidden>@csrf</form>
            @endforeach
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var POR_PAGINA = 10, pagina = 1;
    var filas = [].slice.call(document.querySelectorAll('tr[data-policia-row]')), total = filas.length;
    var f = { q: document.getElementById('pol-q'), grupo: document.getElementById('pol-grupo'), cat: document.getElementById('pol-cat'), rol: document.getElementById('pol-rol'), activo: document.getElementById('pol-activo'), tg: document.getElementById('pol-tg') };
    var meta = document.getElementById('pol-meta'), pager = document.getElementById('pol-pager'), vacio = document.getElementById('pol-vacio');
    var NOTA = ' AP, compensación y vacaciones: restantes/total de cada año (de los años sin cupo en la app, los gastados).';
    try { var g = JSON.parse(sessionStorage.getItem('pol-filtros') || '{}'); Object.keys(f).forEach(function (k) { if (g[k] != null) f[k].value = g[k]; }); pagina = g.pagina || 1; } catch (e) {}
    function pasa(tr) {
        var d = tr.dataset, q = f.q.value.trim().toLowerCase(), gr = f.grupo.value, rol = f.rol.value;
        if (q && d.q.indexOf(q) < 0) return false;
        if (gr === 'ninguno' ? d.grupo !== '' : gr && d.grupo !== gr) return false;
        if (f.cat.value && d.cat !== f.cat.value) return false;
        if (rol === 'vestuario' ? d.vest !== '1' : rol === 'armamento' ? d.arma !== '1' : rol === 'tutor' ? d.tutor !== '1' : rol === 'jefe' ? d.jefe !== '1' : rol && d.rol !== rol) return false;
        if (f.activo.value && d.activo !== f.activo.value) return false;
        if (f.tg.value && d.tg !== f.tg.value) return false;
        return true;
    }
    function pintar() {
        var ok = filas.filter(pasa), paginas = Math.max(1, Math.ceil(ok.length / POR_PAGINA));
        pagina = Math.min(Math.max(1, pagina), paginas);
        var desde = (pagina - 1) * POR_PAGINA;
        filas.forEach(function (tr) { tr.hidden = true; });
        ok.slice(desde, desde + POR_PAGINA).forEach(function (tr) { tr.hidden = false; });
        vacio.hidden = ok.length > 0;
        meta.textContent = (ok.length === total ? total + ' policía' + (total === 1 ? '' : 's') + '.' : ok.length + ' de ' + total + ' policías.') + NOTA;
        if (ok.length <= POR_PAGINA) pager.innerHTML = ok.length ? '<p class="pager-meta text-muted">' + ok.length + ' resultado(s)</p>' : '';
        else pager.innerHTML = '<div class="pager"><button type="button" class="btn btn-sm btn-secondary" data-p="-1"' + (pagina <= 1 ? ' disabled' : '') + '>Anterior</button>' +
            '<span class="pager-meta">' + (desde + 1) + '–' + Math.min(desde + POR_PAGINA, ok.length) + ' de ' + ok.length + ' · pág. ' + pagina + '/' + paginas + '</span>' +
            '<button type="button" class="btn btn-sm btn-secondary" data-p="1"' + (pagina >= paginas ? ' disabled' : '') + '>Siguiente</button></div>';
        var g = { pagina: pagina }; Object.keys(f).forEach(function (k) { g[k] = f[k].value; });
        try { sessionStorage.setItem('pol-filtros', JSON.stringify(g)); } catch (e) {}
    }
    pager.addEventListener('click', function (e) { var b = e.target.closest('[data-p]'); if (b) { pagina += +b.dataset.p; pintar(); } });
    var t; f.q.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { pagina = 1; pintar(); }, 120); });
    ['grupo', 'cat', 'rol', 'activo', 'tg'].forEach(function (k) { f[k].addEventListener('change', function () { pagina = 1; pintar(); }); });
    document.getElementById('pol-reset').onclick = function () { Object.keys(f).forEach(function (k) { f[k].value = ''; }); pagina = 1; pintar(); f.q.focus(); };
    pintar();
})();
</script>
@endpush
