@extends('layouts.sitio-publico')

@section('titulo', 'Verificar correo')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
@endpush

@section('contenido')
    @php($usaCodigo = \App\Services\VerificacionCorreo::usaCodigo())
    <section class="container auth-section" aria-labelledby="verificacion-titulo">
        <div class="auth-card">
            <div class="brand auth-brand"><x-marca-aula-verde /></div>
            <h1 id="verificacion-titulo">Verifica tu correo</h1>
            <p>Enviamos {{ $usaCodigo ? 'un código' : 'un enlace' }} de verificación a <strong>{{ auth('web')->user()->email }}</strong>. Revisa también tu carpeta de correo no deseado.</p>
            <p>Hasta verificar tu correo, las funciones académicas estarán restringidas. Puedes solicitar otro correo si el primero venció.</p>
            @if ($usaCodigo)
                <form method="POST" action="{{ route('verification.confirmar') }}" class="auth-form">
                    @csrf
                    <div id="recuperacion-codigo">
                        <label for="codigo">Código de verificación</label>
                        <input id="codigo" name="codigo" type="text" maxlength="1024" autocomplete="off" required>
                        @error('codigo') <p role="alert">{{ $message }}</p> @enderror
                    </div>
                    <button class="btn btn-primary" type="submit">Confirmar mi correo</button>
                </form>
            @endif
            <form method="POST" action="{{ route('verification.send') }}" class="auth-form">
                @csrf
                <button class="btn btn-primary" type="submit">Reenviar correo de verificación</button>
            </form>
            <p>@if ($usaCodigo) Puedes recibir hasta {{ config('auth.verification.deliveries_per_account_hour') }} correos de verificación por hora. @else Puedes solicitar hasta tres reenvíos por minuto. @endif</p>
            <div class="button-row"><a class="btn btn-outline" href="{{ route('cuenta') }}">Volver a mi cuenta</a></div>
        </div>
    </section>
@endsection
