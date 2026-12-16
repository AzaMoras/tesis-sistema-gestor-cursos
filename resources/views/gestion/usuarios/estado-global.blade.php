@if ($usuario->trashed())
    Baja global
@elseif ($usuario->activacion_pendiente)
    {{ $usuario->estado_cuenta === 'inactiva' ? 'Suspendida · Pendiente de activación' : 'Pendiente de activación' }}
@else
    {{ match ($usuario->estado_cuenta) {
    'activa' => 'Activa',
    'pendiente' => 'Pendiente',
    default => 'No activa',
    } }}
@endif
