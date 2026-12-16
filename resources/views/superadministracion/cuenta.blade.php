@extends('superadministracion.base')
@section('encabezado', $usuario->name)
@section('descripcion')
    <a class="panel-enlace-secundario" href="{{ route('superadministracion.cuentas.index') }}"><x-icon name="arrow-left" :size="17" />Volver a usuarios</a>
@endsection
@section('accion-cabecera')
    @if ($operable)
        <a class="btn btn-outline" href="{{ route('superadministracion.cuentas.formulario', $usuario) }}">Editar cuenta</a>
    @endif
@endsection

@section('gestion')
    <div class="panel-detalle-grid">
        <section class="panel-tarjeta" aria-labelledby="acceso-cuenta">
            <h2 id="acceso-cuenta">Cuenta y acceso global</h2>
            <dl class="panel-datos">
                <div><dt>Correo</dt><dd>{{ $usuario->email }}</dd></div>
                <div><dt>Estado</dt><dd>@include('gestion.usuarios.estado-global')</dd></div>
                @if ($usuario->activacion_pendiente && ! $usuario->trashed() && $usuario->ultimaInvitacion)
                    <div><dt>Invitación</dt><dd><x-estado-invitacion :usuario="$usuario" /></dd></div>
                @endif
                <div><dt>Rol global</dt><dd>{{ ! $rolGlobal ? 'Sin asignación' : ($rolGlobal->revocado_at ? 'Superadministrador revocado' : 'Superadministrador') }}</dd></div>
            </dl>
            @if ($operable)
                <div class="panel-grupo-acciones">
                    @if ($usuario->estado_cuenta !== 'inactiva')
                        <a class="btn btn-outline" href="{{ route('superadministracion.cuentas.confirmar', [$usuario, 'desactivar']) }}">Desactivar cuenta</a>
                    @endif
                    @if ($usuario->estado_cuenta !== 'activa')
                        @if (! $usuario->activacion_pendiente || $usuario->estado_cuenta === 'inactiva')
                            <a class="btn btn-outline" href="{{ route('superadministracion.cuentas.confirmar', [$usuario, 'activar']) }}">{{ $usuario->activacion_pendiente ? 'Levantar suspensión' : 'Activar cuenta' }}</a>
                        @endif
                    @endif
                    @if ($puedeReenviar)
                        <a class="btn btn-outline" href="{{ route('superadministracion.cuentas.confirmar', [$usuario, 'reenviar-invitacion']) }}">Reenviar invitación</a>
                    @endif
                    @if ($rolGlobal && ! $rolGlobal->revocado_at)
                        <a class="btn btn-outline" href="{{ route('superadministracion.cuentas.confirmar', [$usuario, 'revocar-global']) }}">Revocar Superadministrador</a>
                    @elseif ($usuario->estado_cuenta === 'activa')
                        <a class="btn btn-outline" href="{{ route('superadministracion.cuentas.confirmar', [$usuario, 'asignar-global']) }}">Asignar Superadministrador</a>
                    @endif
                </div>
            @elseif ($usuario->is(auth()->user()))
                <p class="text-muted">Los privilegios y el estado de tu cuenta están protegidos.</p>
            @endif
        </section>
        <section class="panel-tarjeta" aria-labelledby="roles-institucionales">
            <h2 id="roles-institucionales">Roles institucionales</h2>
            <ul class="panel-detalle-lista">
                @forelse ($usuario->asignacionesInstitucionales as $asignacion)
                    @php
                        $institucion = $asignacion->institucion;
                        $clave = $asignacion->rol->clave;
                        $retirado = in_array($clave, \App\Models\Rol::EXCLUIDOS_DEL_AMBITO_INSTITUCIONAL, true);
                    @endphp
                    <li>
                        <div>
                            <strong>{{ \App\Services\ConsultaAdministracionGlobal::ROLES[$clave] ?? $asignacion->rol->nombre }}</strong>
                            <div class="text-muted">{{ $institucion->nombre }}</div>
                        </div>
                        <span class="gestion-estado" data-estado="{{ $retirado || $asignacion->revocada ? 'revocado' : 'activa' }}">
                            {{ $retirado ? 'Retirado' : ($asignacion->revocada ? 'Revocado' : 'Asignado') }}
                        </span>
                        @if ($operable && ! $retirado && ! $asignacion->revocada && ! $institucion->trashed() && $institucion->estado === 'activa'
                            && in_array($clave, ['administrador', ...\App\Services\AdministracionUsuariosService::ROLES_GESTIONABLES], true))
                            <a class="btn btn-outline" href="{{ route('superadministracion.roles.institucional.confirmar', [$institucion, $usuario, $clave, 'revocar']) }}" aria-label="Revocar {{ $asignacion->rol->nombre }} en {{ $institucion->nombre }}">Revocar</a>
                        @endif
                    </li>
                @empty
                    <li>Esta cuenta todavía no tiene roles institucionales.</li>
                @endforelse
            </ul>
            @if ($operable && $instituciones->isNotEmpty())
                <form class="auth-form" method="GET" action="{{ route('superadministracion.roles.preparar', $usuario) }}">
                    <div class="panel-columnas">
                        <div>
                            <label for="institucion">Institución</label>
                            <select id="institucion" name="institucion" required>
                                <option value="">Selecciona una institución</option>
                                @foreach ($instituciones as $institucion)
                                    <option value="{{ $institucion->id }}">{{ $institucion->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="rol">Rol</label>
                            <select id="rol" name="rol" required>
                                <option value="">Selecciona un rol</option>
                                @foreach ($rolesAsignables as $clave)
                                    <option value="{{ $clave }}">{{ \App\Services\ConsultaAdministracionGlobal::ROLES[$clave] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="panel-form-acciones"><button class="btn btn-primary" type="submit">Revisar asignación</button></div>
                </form>
            @endif
        </section>
    </div>
@endsection
