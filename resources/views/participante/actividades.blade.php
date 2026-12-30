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
            @php($historial = $entregas->get($actividad->id, collect()))
            @php($final = $actividad->tipo === 'final')
            @php($ultimo = $historial->first())
            @php($abierto = $ultimo?->intentoAbierto())
            @php($version = $abierto ? $ultimo->versionActividad : $actividad->versionPublicada)
            @php($configuracion = $actividad->configuracion_json ?? [])
            @php($formato = $version?->formato ?? $configuracion['formato'] ?? null)
            @php($plazo = $version ? $version->plazo_dias : $actividad->plazo_dias)
            <h2>{{ $version?->titulo ?? $actividad->titulo }}</h2>
            <p>{{ $actividad->modulo?->titulo }} · {{ \App\Services\ActividadesAcademicas::TIPOS[$actividad->tipo] ?? $actividad->tipo }}</p>
            @if ($vigente && ($abierto || $actividad->estado === 'publicada') && $formato)
                @if (! $final || $abierto)
                    <p>{{ $version ? $version->instrucciones : ($configuracion['instrucciones'] ?? '') }}</p>
                    @if ($criterios = $version ? $version->criterios : ($configuracion['criterios'] ?? null)) <p>{{ $criterios }}</p> @endif
                @endif
                @if ($plazo) <p>Plazo de {{ $plazo }} días desde la activación.</p> @endif
                @if (! $abierto && ($final || $historial->count() < ($version?->intentos_maximos ?? $actividad->intentos_maximos)))
                    <form method="POST" action="{{ route('aula.actividades.iniciar', [$inscripcion->id, $actividad->id]) }}">
                        @csrf
                        @if ($final)<p>{{ $version?->minutos ?? $configuracion['minutos'] ?? 30 }} minutos a partir del inicio.</p>@endif
                        <button class="btn btn-outline" type="submit">Iniciar intento</button>
                    </form>
                @endif
                @if ($abierto)
                    <form method="POST" enctype="multipart/form-data" class="auth-form" action="{{ route('aula.actividades.entregar', [$inscripcion->id, $actividad->id]) }}">
                        @csrf
                        <input type="hidden" name="intento_id" value="{{ $ultimo->id }}">
                        @if ($limite = $ultimo->limiteIntento())<p>Hora límite: {{ $limite->setTimezone(config('app.timezone'))->format('d/m/Y H:i T') }}</p>@endif
                        @if ($formato === 'archivo')
                            <label for="evidencia-{{ $actividad->id }}">Adjuntar PDF, JPG o PNG de hasta 5 MB</label>
                            <input id="evidencia-{{ $actividad->id }}" type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png" required>
                        @elseif ($formato === 'cuestionario')
                            @foreach ($version?->preguntas() ?? ($configuracion['preguntas'] ?? []) as $indice => $pregunta)
                                <fieldset>
                                    <legend>{{ $pregunta['enunciado'] }}</legend>
                                    @foreach ($pregunta['opciones'] ?? [1 => $pregunta['a'], 2 => $pregunta['b'], 3 => $pregunta['c']] as $opcion => $texto)
                                        <label><input type="radio" name="opciones[{{ $indice }}]" value="{{ $opcion }}" required> {{ $texto }}</label>
                                    @endforeach
                                </fieldset>
                            @endforeach
                        @else
                            <label for="respuesta-{{ $actividad->id }}">{{ $formato === 'enlace' ? 'Enlace HTTPS' : 'Tu respuesta' }}</label>
                            <textarea id="respuesta-{{ $actividad->id }}" name="respuesta" maxlength="20000" required></textarea>
                        @endif
                        <button class="btn btn-primary" type="submit">Enviar entrega</button>
                    </form>
                @endif
            @endif
            <ul>
                @foreach ($historial as $entrega)
                    <li>Intento {{ $entrega->numero_intento }} · {{ $entrega->evaluacion ? $entrega->evaluacion->calificacion.' de '.(float) ($entrega->versionActividad?->puntaje_maximo ?? 100) : match ($entrega->estado) {
                        'en_curso' => $abierto ? 'En curso' : 'Plazo agotado',
                        'vencida' => 'Vencido',
                        default => 'Pendiente de revisión',
                    } }}
                        @php($respuestas = $entrega->respuestas_json ?? [])
                        @php($tipoEvidencia = $entrega->versionActividad?->formato)
                        {{-- Sin versión, solo se reconocen las claves históricas de evidencia individual. --}}
                        @php($historica = $entrega->actividad_version_id === null && !isset($respuestas['opciones']))
                        @if ($entrega->ruta_evidencia)
                            · <a href="{{ route('aula.entregas.archivo', [$inscripcion->id, $entrega->id]) }}">Descargar mi evidencia</a>
                        @elseif (($tipoEvidencia === 'texto' || $historica) && is_string($respuestas['texto'] ?? null))
                            <p>Texto enviado: {{ $respuestas['texto'] }}</p>
                        @elseif (($tipoEvidencia === 'enlace' || $historica) && \App\Services\Soporte\UrlMaterial::segura($respuestas['enlace'] ?? null))
                            <p>Enlace enviado: <a href="{{ $respuestas['enlace'] }}" rel="noreferrer">{{ $respuestas['enlace'] }}</a></p>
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
