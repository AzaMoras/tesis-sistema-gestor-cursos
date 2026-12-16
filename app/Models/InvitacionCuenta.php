<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InvitacionCuenta extends Model
{
    public const CAMPOS_PANEL = ['invitaciones_cuenta.id', 'invitaciones_cuenta.user_id', 'asignacion_id', 'expira_en', 'revocada_at', 'enviada_at'];

    protected $table = 'invitaciones_cuenta';

    protected $hidden = ['token_hash', 'correo_hash'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'emitida_en' => 'integer',
            'expira_en' => 'integer',
            'aceptada_at' => 'datetime',
            'revocada_at' => 'datetime',
            'enviada_at' => 'datetime',
        ];
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(UsuarioRol::class, 'asignacion_id');
    }

    public function disponible(): bool
    {
        return $this->aceptada_at === null && $this->revocada_at === null && now()->timestamp < $this->expira_en;
    }

    public function estadoEnPanel(): array
    {
        return match (true) {
            $this->revocada_at !== null => ['pendiente', 'Pendiente de reenvío'],
            $this->expira_en <= now()->timestamp => ['inactiva', 'Invitación vencida'],
            $this->enviada_at === null => ['pendiente', 'Invitación en proceso de envío'],
            default => ['activa', 'Invitación vigente'],
        };
    }
}
