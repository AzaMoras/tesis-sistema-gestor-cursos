@extends('layouts.sitio-publico')
@section('titulo', 'Actividades y resultados')
@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/aula.css') }}">
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
@endpush
@section('contenido')
<div class="container aula">
    <nav aria-label="Navegación académica"><a href="{{ route('mis-cursos') }}">Mis cursos</a> · <a href="{{ route('aula.show', $inscripcion->id) }}">Materiales</a></nav>
    <h1>Actividades y resultados</h1>
    <p>{{ $inscripcion->grupo->edicion->curso->titulo }}</p>
    @include('academico.mensajes')
    @if ($avance['configurado'])
        <section aria-labelledby="avance-titulo">
            <h2 id="avance-titulo">Avance de módulos obligatorios</h2>
            <ul>
                @foreach ($avance['modulos'] as $modulo)
                    <li>{{ $modulo['titulo'] }} · {{ $modulo['acreditado'] ? 'Acreditado' : 'Pendiente' }}@if ($modulo['calificacion'] !== null) · {{ $modulo['calificacion'] }} de 100 @endif</li>
                @endforeach
            </ul>
        </section>
    @endif
    @if ($inscripcion->constancia()->where('estado', 'emitida')->exists())
        <p><a class="btn btn-primary" href="{{ route('aula.constancia', $inscripcion->id) }}">Descargar constancia PDF</a></p>
    @endif
    @if (! $vigente)
        <p>La entrega de actividades requiere acceso académico vigente. Aquí puedes consultar tu historial.</p>
    @endif
    @forelse ($actividades as $actividad)
        <article class="aula-modulo">
            <h2>{{ $actividad->titulo }}</h2>
            <p>{{ $actividad->modulo?->titulo }} · {{ \App\Services\ActividadesAcademicas::TIPOS[$actividad->tipo] ?? $actividad->tipo }}</p>
            @php($configuracion = $actividad->configuracion_json)
            @php($historial = $entregas->get($actividad->id, collect()))
            @php($final = $actividad->tipo === 'final')
            @php($ultimo = $historial->first())
            @php($abierto = $ultimo?->estado === 'en_curso' && isset($ultimo->respuestas_json['limite']) && now()->lt(\Carbon\CarbonImmutable::parse($ultimo->respuestas_json['limite'])))
            @if ($vigente && $actividad->estado === 'publicada')
                @if (! $final || $abierto)
                    <p>{{ $configuracion['instrucciones'] }}</p>
                    @if ($configuracion['criterios'] ?? null) <p>{{ $configuracion['criterios'] }}</p> @endif
                @endif
                @if ($actividad->plazo_dias) <p>Plazo de {{ $actividad->plazo_dias }} días desde la activación.</p> @endif
                @if ($final && ! $abierto)
                    <form method="POST" action="{{ route('aula.actividades.iniciar', [$inscripcion->id, $actividad->id]) }}">
                        @csrf
                        <p>{{ $configuracion['minutos'] ?? 30 }} minutos a partir del inicio.</p>
                        <button class="btn btn-outline" type="submit">Iniciar intento</button>
                    </form>
                @endif
                @if ($final ? $abierto : $historial->count() < $actividad->intentos_maximos)
                    <form method="POST" enctype="multipart/form-data" class="auth-form" action="{{ route('aula.actividades.entregar', [$inscripcion->id, $actividad->id]) }}">
                        @csrf
                        @if ($final)<p>Hora límite: {{ \Carbon\CarbonImmutable::parse($ultimo->respuestas_json['limite'])->setTimezone(config('app.timezone'))->format('d/m/Y H:i T') }}</p>@endif
                        @if ($configuracion['formato'] === 'archivo')
                            <label for="evidencia-{{ $actividad->id }}">Adjuntar PDF, JPG o PNG de hasta 5 MB</label>
                            <input id="evidencia-{{ $actividad->id }}" type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png" required>
                        @elseif ($configuracion['formato'] === 'cuestionario')
                            @foreach ($configuracion['preguntas'] as $indice => $pregunta)
                                <fieldset>
                                    <legend>{{ $pregunta['enunciado'] }}</legend>
                                    @foreach ([1 => 'a', 2 => 'b', 3 => 'c'] as $opcion => $clave)
                                        <label><input type="radio" name="opciones[{{ $indice }}]" value="{{ $opcion }}" required> {{ $pregunta[$clave] }}</label>
                                    @endforeach
                                </fieldset>
                            @endforeach
                        @else
                            <label for="respuesta-{{ $actividad->id }}">{{ $configuracion['formato'] === 'enlace' ? 'Enlace HTTPS' : 'Tu respuesta' }}</label>
                            <textarea id="respuesta-{{ $actividad->id }}" name="respuesta" maxlength="20000" required></textarea>
                        @endif
                        <button class="btn btn-primary" type="submit">Enviar entrega</button>
                    </form>
                @endif
            @endif
            <ul>
                @foreach ($historial as $entrega)
                    <li>Intento {{ $entrega->numero_intento }} · {{ $entrega->evaluacion ? $entrega->evaluacion->calificacion.' de 100' : match ($entrega->estado) {
                        'en_curso' => $abierto ? 'En curso' : 'Plazo agotado',
                        'vencida' => 'Vencido',
                        default => 'Pendiente de revisión',
                    } }}
                        @if ($entrega->ruta_evidencia)
                            · <a href="{{ route('aula.entregas.archivo', [$inscripcion->id, $entrega->id]) }}">Descargar mi evidencia</a>
                        @endif
                        @if ($entrega->evaluacion?->retroalimentacion) <p>{{ $entrega->evaluacion->retroalimentacion }}</p> @endif
                    </li>
                @endforeach
            </ul>
        </article>
    @empty
        <p>No hay actividades publicadas para este grupo.</p>
    @endforelse
    {{ $actividades->links() }}
</div>
@endsection
