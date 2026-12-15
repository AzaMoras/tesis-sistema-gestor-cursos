<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class InvitacionCuenta extends Model
{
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
}
