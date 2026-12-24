<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as Consulta;

final class InvitacionCuenta extends Model
{
    public const CAMPOS_PANEL = ['invitaciones_cuenta.id', 'invitaciones_cuenta.destinatario_id', 'asignacion_id', 'expira_en', 'revocada_at', 'enviada_at'];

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

    public static function consultaConDestinatario(): Consulta
    {
        return (new self)->newModelQuery()->getQuery()
            ->leftJoin('usuario_rol as origen_invitacion', 'origen_invitacion.id', '=', 'invitaciones_cuenta.asignacion_id')
            ->select('invitaciones_cuenta.*')
            ->selectRaw('COALESCE(invitaciones_cuenta.user_id, origen_invitacion.user_id) as destinatario_id');
    }

    public function scopeDestinatarioDirecto(Builder $consulta, int $usuario): Builder
    {
        return $consulta->where('invitaciones_cuenta.user_id', $usuario);
    }

    public function scopeDestinatarioInstitucional(Builder $consulta, int $usuario): Builder
    {
        return $consulta->whereIn('invitaciones_cuenta.asignacion_id', UsuarioRol::query()->select('id')->where('user_id', $usuario));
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
