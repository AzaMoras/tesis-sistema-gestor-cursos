@extends('layouts.sitio-publico')
@section('titulo', 'Entregas de la actividad')
@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
    <link rel="stylesheet" href="{{ asset('css/gestion.css') }}">
@endpush
@section('contenido')
<div class="container gestion">
    <a href="{{ route('academico.actividades', [$institucion, $grupo->id]) }}">Volver a actividades del grupo</a>
    <h1>Entregas de {{ $actividad->versionPublicada?->titulo ?? $actividad->titulo }}</h1>
    @include('academico.mensajes')
    <ul class="gestion-lista">
        @forelse ($entregas as $entrega)
            @php($maximo = (float) ($entrega->versionActividad?->puntaje_maximo ?? $actividad->puntaje_maximo))
            <li class="gestion-registro">
                <h2>{{ $entrega->inscripcion?->participante?->usuario?->name ?? 'Participante' }}</h2>
                <p>Intento {{ $entrega->numero_intento }} · {{ $entrega->fecha_entrega->format('d/m/Y H:i') }}</p>
                @if ($entrega->versionActividad)
                    <p>{{ $entrega->versionActividad->titulo }} · Versión {{ $entrega->versionActividad->id }}</p>
                    @if ($entrega->versionActividad->criterios)<p>{{ $entrega->versionActividad->criterios }}</p>@endif
                @endif
                @if ($entrega->ruta_evidencia)
                    <a href="{{ route('academico.entregas.archivo', [$institucion, $grupo->id, $actividad->id, $entrega->id]) }}">Descargar evidencia</a>
                @else
                    <p>{{ $entrega->respuestas_json['texto'] ?? $entrega->respuestas_json['enlace'] ?? '' }}</p>
                @endif
                @if ($entrega->evaluacion)
                    <p>Calificación {{ $entrega->evaluacion->calificacion }} de {{ $maximo }}</p>
                    <p>{{ $entrega->evaluacion->retroalimentacion }}</p>
                @elseif (($actividad->estado === 'publicada' || $entrega->versionActividad) && $entrega->estado === 'enviada')
                    <form method="POST" class="auth-form" action="{{ route('academico.entregas.calificar', [$institucion, $grupo->id, $actividad->id, $entrega->id]) }}">
                        @csrf
                        <label for="calificacion-{{ $entrega->id }}">Calificación de 0 a {{ $maximo }}</label>
                        <input id="calificacion-{{ $entrega->id }}" name="calificacion" type="number" min="0" max="{{ $maximo }}" step="0.01" required>
                        <label for="retroalimentacion-{{ $entrega->id }}">Retroalimentación</label><textarea id="retroalimentacion-{{ $entrega->id }}" name="retroalimentacion" maxlength="4000"></textarea>
                        <button class="btn btn-primary" type="submit">Guardar calificación</button>
                    </form>
                @endif
            </li>
        @empty
            <li>Aún no hay entregas.</li>
        @endforelse
    </ul>
    {{ $entregas->links() }}
</div>
@endsection
