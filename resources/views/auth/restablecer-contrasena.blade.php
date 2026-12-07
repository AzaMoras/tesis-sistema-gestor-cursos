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
    <section class="container auth-section" aria-labelledby="restablecimiento-titulo">
        <div class="auth-card">
            <div class="brand auth-brand"><x-marca-aula-verde /></div>
            <h1 id="restablecimiento-titulo">Restablecer contraseña</h1>
            <form method="POST" action="{{ route('password.update') }}" class="auth-form">
                @csrf
                @if ($errors->any())
                    <div class="auth-errors" role="alert">
                        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                <div>
                    <label for="email">Correo electrónico</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" maxlength="255" required @error('email') aria-invalid="true" @enderror>
                </div>
                <div id="recuperacion-codigo">
                    <label for="codigo">Código del correo</label>
                    <input id="codigo" name="codigo" type="text" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="4096" required @error('codigo') aria-invalid="true" @enderror>
                </div>
                <div>
                    <label for="password">Nueva contraseña</label>
                    <p id="password-ayuda">Usa entre 12 y 72 caracteres con mayúsculas, minúsculas, números y símbolos.</p>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required aria-describedby="password-ayuda" @error('password') aria-invalid="true" @enderror>
                </div>
                <div>
                    <label for="password_confirmation">Confirma la nueva contraseña</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" maxlength="72" required @error('password_confirmation') aria-invalid="true" @enderror>
                </div>
                <button class="btn btn-primary" type="submit">Guardar contraseña</button>
            </form>
            <p><a href="{{ route('password.request') }}">Solicitar un enlace nuevo</a></p>
        </div>
    </section>
@endsection
