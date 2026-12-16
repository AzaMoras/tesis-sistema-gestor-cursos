@extends('layouts.sitio-publico')

@section('titulo', 'Activa tu cuenta')
@section('recursos_locales', '1')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
@endpush

@push('scripts_cabecera')
    <script src="{{ asset('js/recuperacion.js') }}" defer></script>
@endpush

@section('contenido')
    <section class="container auth-section" aria-labelledby="activacion-titulo">
        <div class="auth-card">
            <div class="brand auth-brand"><x-marca-aula-verde /></div>
            <h1 id="activacion-titulo">Activa tu cuenta</h1>
            <p class="text-muted">Elige la contraseña con la que entrarás a Aula Verde. Al guardar, verificarás tu correo y activarás tu cuenta.</p>
            <form method="POST" action="{{ route('invitaciones.confirmar') }}" class="auth-form">
                @csrf
                @if ($errors->any())
                    <div class="auth-errors" role="alert">
                        <p><strong>Revisa los datos para activar tu cuenta.</strong></p>
                        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif
                <div id="recuperacion-codigo">
                    <label for="codigo">Código de invitación</label>
                    <p id="codigo-ayuda" class="text-muted">Si abriste el enlace antes, copia el código del correo.</p>
                    <input id="codigo" name="codigo" type="text" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="64" required aria-describedby="codigo-ayuda" @error('codigo') aria-invalid="true" @enderror>
                </div>
                <div>
                    <label for="password">Contraseña</label>
                    <p id="password-ayuda">Usa al menos 12 caracteres con mayúsculas, minúsculas, números y símbolos.</p>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required aria-describedby="password-ayuda" @error('password') aria-invalid="true" @enderror>
                </div>
                <div>
                    <label for="password_confirmation">Confirma la contraseña</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" maxlength="72" required @if ($errors->has('password_confirmation') || $errors->has('password')) aria-invalid="true" @endif>
                </div>
                <button class="btn btn-primary" type="submit">Verificar correo y activar cuenta</button>
            </form>
            <p class="text-muted">Si el enlace venció, solicita un reenvío a quien creó tu cuenta.</p>
        </div>
    </section>
@endsection
