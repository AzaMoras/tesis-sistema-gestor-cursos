<?php

namespace App\Models;

use App\Services\VerificacionCorreo;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    // El estado de cuenta, la verificación y los accesos se asignan explícitamente.

    public function sendEmailVerificationNotification(): void
    {
        if (! config('auth.verification.enabled')) {
            return;
        }

        if (VerificacionCorreo::usaCodigo()) {
            app(VerificacionCorreo::class)->enviar($this);

            return;
        }

        parent::sendEmailVerificationNotification();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'ultimo_acceso_at' => 'datetime',
            'version_acceso' => 'integer',
            'activacion_pendiente' => 'boolean',
        ];
    }

    public function scopeParaCorreoNormalizado(Builder $query, string $correo): void
    {
        $query->whereRaw('LOWER(email) = ?', [$correo]);
    }

    /** Roles vigentes. Para el historial, consultar las asignaciones de UsuarioRol. */
    public function roles(): BelongsToMany
    {
        $roles = $this->belongsToMany(Rol::class, 'usuario_rol', 'user_id', 'rol_id')
            ->using(UsuarioRol::class)
            ->withPivot('id', 'institucion_id', 'asignado_por')
            ->withTimestamps();
        UsuarioRol::filtrarVigentes($roles->getQuery());

        return $roles;
    }

    public function rolesEnInstitucion(int $institucionId): BelongsToMany
    {
        return $this->roles()->withPivotValue('institucion_id', $institucionId);
    }

    /** Consulta de permisos sin mezclar asignaciones de otras instituciones. */
    public function permisosEnInstitucion(int $institucionId): Builder
    {
        return Permiso::query()->whereHas('roles.usuarios', function (Builder $query) use ($institucionId): void {
            $query->where('users.id', $this->getKey())
                ->where('usuario_rol.institucion_id', $institucionId);
        });
    }

    public function instituciones(): BelongsToMany
    {
        $instituciones = $this->belongsToMany(Institucion::class, 'usuario_rol', 'user_id', 'institucion_id')
            ->using(UsuarioRol::class)
            ->withPivot('id', 'rol_id', 'asignado_por')
            ->withTimestamps();
        UsuarioRol::filtrarVigentes($instituciones->getQuery());

        return $instituciones;
    }

    public function participante(): HasOne
    {
        return $this->hasOne(Participante::class, 'user_id');
    }

    public function instructor(): HasOne
    {
        return $this->hasOne(Instructor::class, 'user_id');
    }

    public function rolesAsignados(): HasMany
    {
        return $this->hasMany(UsuarioRol::class, 'asignado_por');
    }

    public function asignacionesInstitucionales(): HasMany
    {
        return $this->hasMany(UsuarioRol::class, 'user_id');
    }

    public function asignacionesGlobales(): HasMany
    {
        return $this->hasMany(UsuarioRolGlobal::class, 'user_id');
    }

    public function invitaciones(): HasMany
    {
        return $this->hasMany(InvitacionCuenta::class, 'destinatario_id')
            ->fromSub(InvitacionCuenta::consultaConDestinatario(), 'invitaciones_cuenta');
    }

    public function ultimaInvitacion(): HasOne
    {
        $posterior = InvitacionCuenta::query()->getQuery()
            ->fromSub(InvitacionCuenta::consultaConDestinatario(), 'posterior')
            ->selectRaw('1')
            ->whereColumn('posterior.destinatario_id', 'invitaciones_cuenta.destinatario_id')
            ->whereColumn('posterior.id', '>', 'invitaciones_cuenta.id');

        return $this->invitaciones()->one()->whereNotExists($posterior);
    }

    public function bajasInstitucionales(): HasMany
    {
        return $this->hasMany(Inactivo::class, 'registro_id')->where('entidad', Inactivo::ACCESO_INSTITUCIONAL);
    }

    public function solicitudesRevisadas(): HasMany
    {
        return $this->hasMany(SolicitudRegistro::class, 'revisado_por');
    }

    public function solicitudesVinculadas(): HasMany
    {
        return $this->hasMany(SolicitudRegistro::class, 'usuario_vinculado_id');
    }

    public function instructoresValidados(): HasMany
    {
        return $this->hasMany(Instructor::class, 'validado_por');
    }

    public function requisitosRevisados(): HasMany
    {
        return $this->hasMany(ParticipanteRequisito::class, 'revisado_por');
    }

    public function bitacoras(): HasMany
    {
        return $this->hasMany(Bitacora::class, 'usuario_id');
    }

    public function desactivaciones(): HasMany
    {
        return $this->hasMany(Inactivo::class, 'desactivado_por');
    }

    public function restauraciones(): HasMany
    {
        return $this->hasMany(Inactivo::class, 'restaurado_por');
    }

    public function evaluacionesCalificadas(): HasMany
    {
        return $this->hasMany(Evaluacion::class, 'calificado_por');
    }

    public function asistenciasRegistradas(): HasMany
    {
        return $this->hasMany(Asistencia::class, 'registrado_por');
    }

    public function pagosVerificados(): HasMany
    {
        return $this->hasMany(Pago::class, 'verificado_por');
    }
}
