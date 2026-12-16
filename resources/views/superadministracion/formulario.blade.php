@extends('superadministracion.base')
@section('encabezado', $titulo)

@section('gestion')
    <div class="panel-tarjeta panel-formulario">
        @if ($esCuenta && ! $registro)
            <p class="gestion-aviso">La cuenta quedará pendiente de activación. La persona recibirá un enlace válido durante 12 horas para verificar su correo y elegir su propia contraseña.</p>
        @elseif ($esCuenta)
            <p class="gestion-aviso">Cambiar el correo cierra las sesiones y deja pendiente su verificación.</p>
        @endif
        <form class="auth-form" method="POST" action="{{ $accion }}">
            @csrf
            @if ($registro) @method('PATCH') @endif
            <div>
                <label for="nombre">Nombre</label>
                <input id="nombre" name="nombre" type="text" maxlength="{{ $esCuenta ? 255 : 180 }}" required
                    value="{{ old('nombre', $esCuenta ? $registro?->name : $registro?->nombre) }}"
                    @error('nombre') aria-invalid="true" aria-describedby="nombre-error" @enderror>
                @error('nombre')<p id="nombre-error" class="panel-error">{{ $message }}</p>@enderror
            </div>
            @if ($esCuenta)
                <div>
                    <label for="correo">Correo electrónico</label>
                    <input id="correo" name="correo" type="email" maxlength="255" required value="{{ old('correo', $registro?->email) }}"
                        @error('correo') aria-invalid="true" aria-describedby="correo-error" @enderror>
                    @error('correo')<p id="correo-error" class="panel-error">{{ $message }}</p>@enderror
                </div>
            @else
                <div>
                    <label for="slug">Identificador</label>
                    <input id="slug" name="slug" type="text" maxlength="150" required value="{{ old('slug', $registro?->slug) }}"
                        autocapitalize="none" spellcheck="false" aria-describedby="slug-ayuda{{ $errors->has('slug') ? ' slug-error' : '' }}"
                        @error('slug') aria-invalid="true" @enderror>
                    <p id="slug-ayuda" class="text-muted">Usa letras, números y guiones.</p>
                    @error('slug')<p id="slug-error" class="panel-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="correo_contacto">Correo de contacto (opcional)</label>
                    <input id="correo_contacto" name="correo_contacto" type="email" maxlength="190" value="{{ old('correo_contacto', $registro?->correo_contacto) }}"
                        @error('correo_contacto') aria-invalid="true" aria-describedby="correo-contacto-error" @enderror>
                    @error('correo_contacto')<p id="correo-contacto-error" class="panel-error">{{ $message }}</p>@enderror
                </div>
            @endif
            @include('superadministracion.consentimiento', ['texto' => 'Confirmo los datos de este formulario.'])
            <div class="panel-form-acciones">
                <a class="btn btn-outline" href="{{ $volver }}">Cancelar</a>
                <button class="btn btn-primary" type="submit">{{ $registro ? 'Guardar cambios' : $titulo }}</button>
            </div>
        </form>
    </div>
@endsection
