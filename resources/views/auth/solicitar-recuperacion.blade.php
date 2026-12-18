@extends('layouts.sitio-publico')

@section('titulo', 'Recuperar contraseña')
@section('recursos_locales', '1')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
@endpush

@section('contenido')
    <section class="container auth-section auth-credentials auth-recovery-request" aria-labelledby="recuperacion-titulo">
        <div class="auth-card">
            <div class="brand auth-brand"><x-marca-aula-verde /></div>
            <h1 id="recuperacion-titulo">Recuperar contraseña</h1>
            <p class="text-muted">Escribe el correo con el que accedes a Aula Verde.</p>
            <form method="POST" action="{{ route('password.email') }}" class="auth-form">
                @csrf
                <div>
                    <label for="email">Correo electrónico</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" maxlength="255" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')<p class="auth-field-error" id="email-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <button class="btn btn-primary" type="submit">Solicitar código</button>
            </form>
            <p class="auth-secondary"><a href="{{ route('password.reset') }}">Ya tengo un código</a></p>
            <p class="auth-secondary"><a href="{{ route('login') }}">Volver a iniciar sesión</a></p>
        </div>
    </section>
@endsection
