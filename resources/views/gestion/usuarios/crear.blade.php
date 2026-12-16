@extends('gestion.base')
@section('encabezado', 'Alta de personal')
@section('descripcion_panel', 'Crea una cuenta de Coordinador o Instructor para la institución seleccionada.')

@section('gestion')
    <a class="panel-enlace-secundario" href="{{ route('gestion.usuarios.index', $institucion) }}"><x-icon name="arrow-left" :size="17" />Volver al listado de usuarios</a>
    <div class="panel-formulario">
        <p class="gestion-aviso" id="alta-efecto">La cuenta quedará pendiente de activación. La persona recibirá un enlace válido durante 12 horas para verificar su correo y elegir su propia contraseña. Usa un correo disponible.</p>
        @if ($roles->isEmpty())
            <p class="panel-tarjeta panel-vacio">Los roles de personal todavía no están configurados.</p>
        @else
            <form class="auth-form panel-tarjeta" method="POST" action="{{ route('gestion.usuarios.store', $institucion) }}" data-alta-personal aria-describedby="alta-efecto">
                @csrf
                <div class="panel-columnas">
                    <div>
                        <label for="nombre">Nombre completo</label>
                        <input id="nombre" name="nombre" type="text" maxlength="255" required value="{{ old('nombre') }}" @error('nombre') aria-invalid="true" aria-describedby="nombre-error" @enderror>
                        @error('nombre')<p id="nombre-error" class="panel-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="correo">Correo electrónico</label>
                        <input id="correo" name="correo" type="email" maxlength="255" required value="{{ old('correo') }}" @error('correo') aria-invalid="true" aria-describedby="correo-error" @enderror>
                        @error('correo')<p id="correo-error" class="panel-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <fieldset class="panel-opciones" @error('rol') aria-describedby="rol-error" @enderror>
                    <legend>Rol en esta institución</legend>
                    <div class="panel-columnas">
                        @foreach ($roles as $rol)
                            <label class="panel-opcion">
                                <input type="radio" name="rol" value="{{ $rol }}" required @checked(old('rol') === $rol)>
                                <span><strong>{{ \App\Services\ConsultaAdministracionInstitucional::ROLES[$rol] }}</strong>
                                    <small>{{ $rol === 'instructor' ? 'Al confirmar el alta, validas el perfil docente en esta institución.' : 'Gestión de la operación académica según sus permisos.' }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    @error('rol')<p id="rol-error" class="panel-error">{{ $message }}</p>@enderror
                </fieldset>
                <div data-especialidad>
                    <label for="especialidad">Especialidad docente</label>
                    <input id="especialidad" name="especialidad" type="text" maxlength="180" value="{{ old('especialidad') }}" aria-describedby="especialidad-ayuda{{ $errors->has('especialidad') ? ' especialidad-error' : '' }}" @error('especialidad') aria-invalid="true" @enderror>
                    <p class="gestion-ayuda" id="especialidad-ayuda">Obligatoria para Instructor.</p>
                    @error('especialidad')<p id="especialidad-error" class="panel-error">{{ $message }}</p>@enderror
                </div>
                @include('gestion.usuarios.casilla-confirmacion', ['texto' => 'Confirmo el alta de esta cuenta en '.$institucion->nombre.'.'])
                <div class="panel-form-acciones">
                    <a class="btn btn-outline" href="{{ route('gestion.usuarios.index', $institucion) }}">Volver</a>
                    <button class="btn btn-primary" type="submit">Crear cuenta de personal</button>
                </div>
            </form>
        @endif
    </div>
@endsection
