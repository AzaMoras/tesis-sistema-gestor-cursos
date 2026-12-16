@extends('gestion.base')
@section('encabezado', $titulo)

@section('gestion')
    <a class="panel-enlace-secundario" href="{{ route('gestion.usuarios.show', [$institucion, $usuario]) }}"><x-icon name="arrow-left" :size="17" />Volver al detalle de la cuenta</a>
    <div class="panel-formulario panel-tarjeta panel-confirmar">
        <dl class="panel-datos">
            <div><dt>Cuenta</dt><dd>{{ $usuario->name }}</dd></div>
            <div><dt>Institución</dt><dd>{{ $institucion->nombre }}</dd></div>
            @if ($accion === 'reenviar-invitacion')
                <div><dt>Correo de destino</dt><dd>{{ $usuario->email }}</dd></div>
            @endif
        </dl>
        @if ($disponible)
            <p id="efecto-operacion" class="gestion-aviso">
                {{ $efecto }}
                @if ($accion === 'asignar' && $roles->contains('instructor'))
                    Al confirmar el rol Instructor, validas su perfil docente en esta institución.
                @endif
            </p>
            @if ($accion === 'reactivar' && $roles->isNotEmpty())
                <p><strong>Roles que seguirán revocados</strong></p>
                <ul>
                    @foreach ($roles as $rol)
                        <li>{{ \App\Services\ConsultaAdministracionInstitucional::ROLES[$rol] }}</li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('gestion.usuarios.operar', [$institucion, $usuario, $accion]) }}" class="auth-form" aria-describedby="efecto-operacion">
                @csrf
                @if (in_array($accion, ['asignar', 'revocar'], true))
                    <div>
                        <label for="rol">Rol en esta institución</label>
                        <select id="rol" name="rol" required @error('rol') aria-invalid="true" aria-describedby="rol-error" @enderror>
                            <option value="">Selecciona un rol</option>
                            @foreach ($roles as $rol)
                                <option value="{{ $rol }}" @selected(old('rol') === $rol)>{{ \App\Services\ConsultaAdministracionInstitucional::ROLES[$rol] }}</option>
                            @endforeach
                        </select>
                        @error('rol')<p id="rol-error" class="panel-error">{{ $message }}</p>@enderror
                    </div>
                @endif
                @if (in_array($accion, ['revocar', 'suspender'], true))
                    <div>
                        <label for="motivo">Motivo de la operación</label>
                        <textarea id="motivo" name="motivo" rows="4" maxlength="4000" required @error('motivo') aria-invalid="true" aria-describedby="motivo-error" @enderror>{{ old('motivo') }}</textarea>
                        @error('motivo')<p id="motivo-error" class="panel-error">{{ $message }}</p>@enderror
                    </div>
                @endif
                @include('gestion.usuarios.casilla-confirmacion', ['texto' => 'Confirmo esta operación para la cuenta y la institución indicadas.'])
                <div class="panel-form-acciones">
                    <a class="btn btn-outline" href="{{ route('gestion.usuarios.show', [$institucion, $usuario]) }}">Volver</a>
                    <button class="btn btn-primary" type="submit">{{ $titulo }}</button>
                </div>
            </form>
        @else
            <p class="gestion-aviso" role="status">Esta operación ya no está disponible para el estado actual de la cuenta.</p>
        @endif
    </div>
@endsection
