@extends('layouts.sitio-publico')

@section('titulo', 'Restablecer contraseña')
@section('recursos_locales', '1')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
@endpush

@push('scripts_cabecera')
    <script src="{{ asset('js/recuperacion.js') }}" defer></script>
@endpush

@section('contenido')
    <section class="container auth-section auth-credentials" aria-labelledby="restablecimiento-titulo">
        <div class="auth-card">
            <div class="brand auth-brand"><x-marca-aula-verde /></div>
            <h1 id="restablecimiento-titulo">Restablecer contraseña</h1>
            <form method="POST" action="{{ route('password.update') }}" class="auth-form">
                @csrf
                @if ($errors->any())
                    <div class="auth-errors">
                        <p class="auth-errors-title" role="alert">No pudimos guardar la contraseña. Revisa los errores del formulario.</p>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div>
                    <label for="email">Correo electrónico</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" maxlength="255" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')<p class="auth-field-error" id="email-error">{{ $message }}</p>@enderror
                </div>
                <div id="recuperacion-codigo">
                    <label for="codigo">Código del correo</label>
                    <input id="codigo" name="codigo" type="text" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="4096" required aria-describedby="{{ $errors->has('codigo') ? 'codigo-ayuda codigo-error' : 'codigo-ayuda' }}" @error('codigo') aria-invalid="true" @enderror>
                    <p class="auth-field-help" id="codigo-ayuda">Si el enlace no completó el código, copia el que aparece en el correo de recuperación y pégalo aquí.</p>
                    @error('codigo')<p class="auth-field-error" id="codigo-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password">Nueva contraseña</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required aria-describedby="{{ $errors->has('password') ? 'password-ayuda password-error' : 'password-ayuda' }}" @error('password') aria-invalid="true" @enderror>
                    <p class="auth-field-help" id="password-ayuda">Usa entre 12 y 72 caracteres con mayúsculas, minúsculas, números y símbolos.</p>
                    @error('password')<p class="auth-field-error" id="password-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation">Confirma la nueva contraseña</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" maxlength="72" required @error('password_confirmation') aria-invalid="true" aria-describedby="confirmation-error" @enderror>
                    @error('password_confirmation')<p class="auth-field-error" id="confirmation-error">{{ $message }}</p>@enderror
                </div>
                <button class="btn btn-primary" type="submit">Guardar contraseña</button>
            </form>
            <p class="auth-secondary"><a href="{{ route('password.request') }}">Solicitar un enlace nuevo</a></p>
        </div>
    </section>
@endsection
