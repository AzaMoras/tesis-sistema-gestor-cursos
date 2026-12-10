@extends('layouts.sitio-publico')
@section('titulo', 'Cancelar inscripción')
@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
@endpush

@section('contenido')
    <section class="container auth-section" aria-labelledby="cancelacion-titulo">
        <div class="auth-card">
            <h1 id="cancelacion-titulo">Cancelar inscripción</h1>
            <p><strong>{{ $inscripcion->grupo->edicion->curso->titulo }}</strong> · Grupo {{ $inscripcion->grupo->codigo }}</p>
            @if ($inscripcion->relationLoaded('participante'))
                <p>Participante: {{ $inscripcion->participante?->usuario?->name ?? 'No disponible' }}</p>
            @endif
            @if ($bloqueo || $errors->hasAny(['inscripcion', 'solicitud']))
                <div class="auth-errors cancelacion-aviso" role="alert">{{ $bloqueo ?? ($errors->first('inscripcion') ?: $errors->first('solicitud')) }}</div>
            @endif
            @if (! $bloqueo)
                <p id="cancelacion-consecuencia">La cancelación libera el cupo y conserva la inscripción en el historial. Una futura reinscripción al mismo grupo no está garantizada.</p>
                <form method="POST" action="{{ $formulario }}" class="auth-form cancelacion-formulario" aria-describedby="cancelacion-consecuencia">
                    @csrf
                    <div>
                        <label for="motivo">Motivo de la cancelación</label>
                        <textarea id="motivo" name="motivo" rows="4" maxlength="{{ \App\Services\InscripcionService::MAX_MOTIVO_CANCELACION }}"
                            required @error('motivo') aria-invalid="true" aria-describedby="motivo-error" @enderror>{{ old('motivo') }}</textarea>
                        @error('motivo')<p id="motivo-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="inscripcion-confirmacion" for="confirmacion">
                            <input id="confirmacion" name="confirmacion" type="checkbox" value="1" required
                                aria-describedby="cancelacion-consecuencia{{ $errors->has('confirmacion') ? ' confirmacion-error' : '' }}"
                                @error('confirmacion') aria-invalid="true" @enderror>
                            <span>Confirmo que deseo cancelar esta inscripción.</span>
                        </label>
                        @error('confirmacion')<p id="confirmacion-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <button class="btn btn-primary" type="submit">Confirmar cancelación</button>
                </form>
            @endif
            <p class="cuenta-volver"><a class="btn btn-outline" href="{{ $regreso }}">Volver a las inscripciones</a></p>
        </div>
    </section>
@endsection
