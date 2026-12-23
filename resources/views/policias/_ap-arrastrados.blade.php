{{-- AP que le quedan del año anterior al primero con cupo, y hasta cuándo se pueden pedir. Temporal. $apArr: PoliciaAdminService::apArrastrados() --}}
<div class="cuota-year-box">
    <p class="cuota-year-title">AP pendientes de {{ $apArr['anio'] }}</p>
    <p class="form-help">Los que le quedan por gastar. Cada AP de {{ $apArr['anio'] }} que pida o que se le registre se descuenta de aquí.</p>
    <input type="hidden" name="ap_arrastrados_antes" value="{{ old('ap_arrastrados_antes', $apArr['quedan']) }}">
    <div class="form-group"><label class="form-label" for="f-ap-arr">AP que le quedan de {{ $apArr['anio'] }}</label>
        <input class="form-control" type="number" min="0" max="366" id="f-ap-arr" name="ap_arrastrados" value="{{ old('ap_arrastrados', $apArr['quedan']) }}"></div>
    <div class="form-group"><label class="form-label" for="f-ap-arr-hasta">Último día para pedirlos</label>
        <input class="form-control" type="date" id="f-ap-arr-hasta" name="ap_arrastrados_hasta" value="{{ old('ap_arrastrados_hasta', $apArr['hasta']) }}" required>
        <p class="form-help">Después de ese día no los puede pedir ni registrar nadie.</p></div>
</div>
