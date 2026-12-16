@props(['usuario'])

@if ($usuario->activacion_pendiente && ! $usuario->trashed() && $usuario->ultimaInvitacion)
    @php([$estado, $etiqueta] = $usuario->ultimaInvitacion->estadoEnPanel())
    <span class="gestion-estado" data-estado="{{ $estado }}">{{ $etiqueta }}</span>
@endif
