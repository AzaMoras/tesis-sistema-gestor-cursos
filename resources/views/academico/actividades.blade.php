@extends('layouts.sitio-publico')
@section('titulo', 'Actividades del grupo')
@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
    <link rel="stylesheet" href="{{ asset('css/gestion.css') }}">
@endpush
@section('contenido')
<div class="container gestion">
    <a href="{{ route('cuenta') }}">Mi cuenta</a>
    <h1>Actividades de {{ $grupo->codigo }}</h1>
    <p>{{ $grupo->edicion->curso->titulo }}</p>
    @include('academico.mensajes')
    <form method="GET" class="auth-form">
        <label for="q">Buscar por título</label><input id="q" name="q" value="{{ request('q') }}" maxlength="180">
        <button class="btn btn-outline" type="submit">Buscar</button>
    </form>
    <ul class="gestion-lista">
        @forelse ($actividades as $actividad)
            <li class="gestion-registro">
                <h2>{{ $actividad->versionPublicada?->titulo ?? $actividad->titulo }}</h2>
                <p>{{ $actividad->modulo?->titulo }} · {{ \App\Services\ActividadesAcademicas::TIPOS[$actividad->tipo] ?? $actividad->tipo }} · {{ $actividad->estado === 'borrador_academico' ? 'Borrador' : ucfirst($actividad->estado) }}</p>
                @if ($califica)
                    <a href="{{ route('academico.entregas', [$institucion, $grupo->id, $actividad->id]) }}">Ver entregas</a>
                @endif
                @if ($gestiona && $actividad->estado !== 'archivada')
                    <a href="{{ route('academico.actividades', [$institucion, $grupo->id, 'editar' => $actividad->id]) }}#editar-actividad">{{ $actividad->estado === 'publicada' ? 'Preparar nueva versión' : 'Editar borrador' }}</a>
                @endif
                @if ($gestiona && $actividad->estado !== 'archivada')
                    @php($publicar = $actividad->estado === 'borrador_academico')
                    <form method="POST" action="{{ route('academico.actividades.estado', [$institucion, $grupo->id, $actividad->id, $publicar ? 'publicar' : 'archivar']) }}">
                        @csrf
                        <button class="btn btn-outline" type="submit">{{ $publicar ? 'Publicar actividad' : 'Archivar actividad' }}</button>
                    </form>
                @endif
            </li>
        @empty
            <li>No hay actividades con estos filtros.</li>
        @endforelse
    </ul>
    {{ $actividades->links() }}
    @if ($gestiona)
        @php($publicada = $borrador?->estado === 'publicada')
        @php($version = $publicada ? $borrador->versionPublicada : $borrador?->versionBorrador)
        @php($configuracion = $version?->datosFormulario() ?? $borrador?->configuracion_json ?? [])
        <section id="editar-actividad" aria-labelledby="titulo-editar-actividad">
            <h2 id="titulo-editar-actividad">{{ $publicada ? 'Nueva versión' : ($borrador ? 'Editar borrador' : 'Crear actividad') }}</h2>
            <form class="auth-form" method="POST" action="{{ $borrador ? route('academico.actividades.editar', [$institucion, $grupo->id, $borrador->id]) : route('academico.actividades.crear', [$institucion, $grupo->id]) }}">
                @csrf
                @if ($borrador) @method('PUT') @endif
                @if ($publicada)
                    <input type="hidden" name="version_base" value="{{ $version?->id ?? 0 }}">
                    <input type="hidden" name="modulo_id" value="{{ $borrador->modulo_id }}">
                    <input type="hidden" name="tipo" value="{{ $borrador->tipo }}">
                    <input type="hidden" name="obligatoria" value="{{ (int) $borrador->esObligatoria() }}">
                @endif
                <label for="modulo_id">Módulo</label>
                <select id="modulo_id" name="modulo_id" required @disabled($publicada)>
                    @foreach ($grupo->edicion->curso->modulos()->orderBy('orden')->get() as $modulo)
                        <option value="{{ $modulo->id }}" @selected(old('modulo_id', $borrador?->modulo_id) == $modulo->id)>{{ $modulo->titulo }}</option>
                    @endforeach
                </select>
                <label for="titulo">Título</label><input id="titulo" name="titulo" value="{{ old('titulo', $version?->titulo ?? $borrador?->titulo) }}" maxlength="180" required>
                <label for="tipo">Tipo</label>
                <select id="tipo" name="tipo" @disabled($publicada)>
                    @foreach (\App\Services\ActividadesAcademicas::TIPOS as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected(old('tipo', $borrador?->tipo) === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
                <label for="instrucciones">Instrucciones</label><textarea id="instrucciones" name="instrucciones" maxlength="10000" required>{{ old('instrucciones', $configuracion['instrucciones'] ?? '') }}</textarea>
                <label for="criterios">Criterios de revisión</label><textarea id="criterios" name="criterios" maxlength="4000">{{ old('criterios', $configuracion['criterios'] ?? '') }}</textarea>
                <label for="formato">Formato de la entrega</label>
                <select id="formato" name="formato">
                    @foreach (['texto' => 'Texto', 'enlace' => 'Enlace HTTPS', 'archivo' => 'PDF, JPG o PNG, hasta 5 MB', 'cuestionario' => 'Cuestionario con calificación automática'] as $valor => $formato)
                        <option value="{{ $valor }}" @selected(old('formato', $configuracion['formato'] ?? '') === $valor)>{{ $formato }}</option>
                    @endforeach
                </select>
                <details @if (old('formato', $configuracion['formato'] ?? '') === 'cuestionario') open @endif>
                    <summary>Configurar preguntas para un cuestionario</summary>
                    @for ($indice = 0; $indice < min(10, max(5, count($configuracion['preguntas'] ?? []))); $indice++)
                        <fieldset>
                            <legend>Pregunta {{ $indice + 1 }}</legend>
                            @foreach (['enunciado' => 'Enunciado', 'a' => 'Opción A', 'b' => 'Opción B', 'c' => 'Opción C'] as $campo => $etiqueta)
                                <label for="pregunta-{{ $indice }}-{{ $campo }}">{{ $etiqueta }}</label>
                                <input id="pregunta-{{ $indice }}-{{ $campo }}" name="preguntas[{{ $indice }}][{{ $campo }}]" maxlength="{{ $campo === 'enunciado' ? 500 : 250 }}"
                                    value="{{ old("preguntas.$indice.$campo", $configuracion['preguntas'][$indice][$campo] ?? '') }}">
                            @endforeach
                            <label for="correcta-{{ $indice }}">Respuesta correcta</label>
                            <select id="correcta-{{ $indice }}" name="preguntas[{{ $indice }}][correcta]">
                                @foreach ([1 => 'A', 2 => 'B', 3 => 'C'] as $valor => $etiqueta)
                                    <option value="{{ $valor }}" @selected(old("preguntas.$indice.correcta", $configuracion['preguntas'][$indice]['correcta'] ?? 1) == $valor)>{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                        </fieldset>
                    @endfor
                </details>
                <label for="intentos">Intentos evaluables (máximo 3)</label><input id="intentos" name="intentos" type="number" min="1" max="3" value="{{ old('intentos', min(3, $version?->intentos_maximos ?? $borrador?->intentos_maximos ?? 3)) }}">
                <label for="minutos">Minutos por intento de evaluación final</label><input id="minutos" name="minutos" type="number" min="1" max="180" value="{{ old('minutos', $configuracion['minutos'] ?? 30) }}">
                <label for="plazo_dias">Plazo opcional en días desde la activación</label><input id="plazo_dias" name="plazo_dias" type="number" min="1" max="365" value="{{ old('plazo_dias', $version ? $version->plazo_dias : $borrador?->plazo_dias) }}">
                <label><input type="checkbox" name="obligatoria" value="1" @checked(old('obligatoria', $configuracion['obligatoria'] ?? false)) @disabled($publicada)> Actividad obligatoria para acreditar el módulo</label>
                <button class="btn btn-primary" type="submit">{{ $publicada ? 'Publicar nueva versión' : 'Guardar borrador' }}</button>
            </form>
        </section>
    @endif
</div>
@endsection
