<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class UsuarioRolGlobal extends Model
{
    protected $table = 'usuario_rol_global';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['revocado_at' => 'datetime'];
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }
}
