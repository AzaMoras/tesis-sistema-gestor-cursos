@extends('superadministracion.base')
@section('encabezado', $titulo)

@section('gestion')
    <div class="panel-tarjeta panel-formulario panel-confirmar">
        <dl class="panel-datos">
            <div><dt>Cuenta</dt><dd>{{ $usuario->name }} <span class="text-muted">({{ $usuario->email }})</span></dd></div>
            @isset($institucionGlobal)<div><dt>Institución</dt><dd>{{ $institucionGlobal->nombre }}</dd></div>@endisset
            @isset($rol)<div><dt>Rol</dt><dd>{{ $rol }}</dd></div>@endisset
        </dl>
        <p id="efecto-global" class="gestion-aviso">{{ $efecto }}</p>
        <form method="POST" action="{{ $accion }}" class="auth-form" aria-describedby="efecto-global">
            @csrf
            @if ($metodo !== 'POST') @method($metodo) @endif
            @if ($motivo)
                <div>
                    <label for="motivo">Motivo</label>
                    <textarea id="motivo" name="motivo" rows="4" maxlength="4000" required @error('motivo') aria-invalid="true" aria-describedby="motivo-error" @enderror>{{ old('motivo') }}</textarea>
                    @error('motivo')<p id="motivo-error" class="panel-error">{{ $message }}</p>@enderror
                </div>
            @endif
            @include('superadministracion.consentimiento')
            <div class="panel-form-acciones">
                <a class="btn btn-outline" href="{{ $volver }}">Cancelar</a>
                <button class="btn btn-primary" type="submit">{{ $titulo }}</button>
            </div>
        </form>
    </div>
@endsection
