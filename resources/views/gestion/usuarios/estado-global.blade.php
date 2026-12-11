{{ $usuario->trashed() ? 'Baja global' : match ($usuario->estado_cuenta) {
    'activa' => 'Activa',
    'pendiente' => 'Pendiente',
    default => 'No activa',
} }}
