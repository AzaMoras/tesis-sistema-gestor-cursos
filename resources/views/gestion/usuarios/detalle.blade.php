@extends('gestion.base')
@section('encabezado'){{ $usuario->name }}@endsection
@section('descripcion_panel', 'Cuenta global, roles y acceso en la institución seleccionada.')
@inject('consultaUsuarios', 'App\Services\ConsultaAdministracionInstitucional')

@section('gestion')
    <a class="panel-enlace-secundario" href="{{ route('gestion.usuarios.index', $institucion) }}"><x-icon name="arrow-left" :size="17" />Volver al listado de usuarios</a>
    <div class="panel-detalle-grid">
        <section class="panel-tarjeta" aria-labelledby="cuenta-global">
            <div class="panel-subcabecera"><h2 id="cuenta-global">Datos de la cuenta global</h2><span class="gestion-estado">Solo lectura</span></div>
            <dl class="panel-datos">
                <div><dt>Nombre completo</dt><dd>{{ $usuario->name }}</dd></div>
                <div><dt>Correo electrónico</dt><dd>{{ $usuario->email }}</dd></div>
                <div><dt>Estado global</dt><dd>@include('gestion.usuarios.estado-global')</dd></div>
                @if ($usuario->activacion_pendiente && ! $usuario->trashed() && $usuario->ultimaInvitacion)
                    <div><dt>Invitación</dt><dd><x-estado-invitacion :usuario="$usuario" /></dd></div>
                @endif
            </dl>
            @if ($puedeReenviar)
                <a class="btn btn-outline" href="{{ route('gestion.usuarios.confirmar', [$institucion, $usuario, 'reenviar-invitacion']) }}">Reenviar invitación</a>
            @endif
            @unless ($gestionable)
                <p class="gestion-aviso">Los roles y accesos de esta cuenta son de solo lectura para tu perfil.</p>
            @endunless
        </section>
        <div class="panel-detalle-derecha">
            <section class="panel-tarjeta" aria-labelledby="roles-cuenta">
                <div class="panel-subcabecera">
                    <h2 id="roles-cuenta">Roles en esta institución</h2>
                    @if ($gestionable && $consultaUsuarios->rolesParaAsignar($usuario)->isNotEmpty())
                        <a class="btn btn-outline" href="{{ route('gestion.usuarios.confirmar', [$institucion, $usuario, 'asignar']) }}"><x-icon name="plus" :size="17" />Asignar rol</a>
                    @endif
                </div>
                <ul class="panel-detalle-lista">
                    @foreach ($usuario->asignacionesInstitucionales as $asignacion)
                        @php
                            [$estadoRol, $etiquetaRol] = match (true) {
                                $asignacion->rol->clave === \App\Models\Rol::RECEPCION_RETIRADA => ['retirado', 'Retirado'],
                                $asignacion->revocada => ['revocado', 'Revocado'],
                                default => ['activa', 'Asignado'],
                            };
                        @endphp
                        <li>
                            <strong>{{ $consultaUsuarios::ROLES[$asignacion->rol->clave] ?? $asignacion->rol->clave }}</strong>
                            <span class="gestion-estado" data-estado="{{ $estadoRol }}">{{ $etiquetaRol }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($gestionable && $consultaUsuarios->rolesParaRevocar($usuario)->isNotEmpty())
                    <a class="btn btn-outline" href="{{ route('gestion.usuarios.confirmar', [$institucion, $usuario, 'revocar']) }}">Revocar rol</a>
                @endif
            </section>
            @php([$estado, $etiquetaAcceso] = $consultaUsuarios->acceso($usuario))
            <section class="panel-tarjeta" aria-labelledby="acceso-cuenta">
                <div class="panel-subcabecera">
                    <h2 id="acceso-cuenta">Acceso institucional</h2>
                    <span class="gestion-estado" data-estado="{{ $estado }}">{{ $etiquetaAcceso }}</span>
                </div>
                @if ($gestionable)
                    <a class="btn btn-outline" href="{{ route('gestion.usuarios.confirmar', [$institucion, $usuario, $usuario->acceso_suspendido ? 'reactivar' : 'suspender']) }}">
                        {{ $usuario->acceso_suspendido ? 'Reactivar acceso' : 'Suspender acceso' }}
                    </a>
                @endif
            </section>
        </div>
    </div>
    @php($revocaciones = $usuario->asignacionesInstitucionales->flatMap(fn ($asignacion) => $asignacion->revocaciones->map(fn ($baja) => [$consultaUsuarios::ROLES[$asignacion->rol->clave] ?? $asignacion->rol->clave, $baja])))
    @if ($revocaciones->isNotEmpty() || $usuario->bajasInstitucionales->isNotEmpty())
        <section class="panel-tarjeta panel-bloque" aria-labelledby="historial-cuenta">
            <h2 id="historial-cuenta">Historial de roles y acceso</h2>
            <ul class="panel-detalle-lista">
                @foreach ($revocaciones->concat($usuario->bajasInstitucionales->map(fn ($baja) => ['Acceso institucional', $baja]))->sortByDesc(fn ($evento) => $evento[1]->desactivado_en) as [$etiqueta, $baja])
                    <li>
                        <div>
                            <strong>{{ $etiqueta }}</strong>
                            <p class="text-muted">{{ $baja->desactivado_en->toImmutable()->setTimezone($consultaUsuarios::ZONA_HISTORIAL)->format('d/m/Y H:i') }} · {{ $baja->desactivador?->name ?? 'Cuenta no disponible' }}</p>
                            <p>{{ $baja->motivo }}</p>
                        </div>
                        <span class="gestion-estado">
                            @if ($baja->restaurado_en)
                                Restaurado el {{ $baja->restaurado_en->toImmutable()->setTimezone($consultaUsuarios::ZONA_HISTORIAL)->format('d/m/Y H:i') }}
                            @else
                                {{ $baja->entidad === \App\Models\Inactivo::ACCESO_INSTITUCIONAL ? 'Suspensión activa' : 'Rol revocado' }}
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
