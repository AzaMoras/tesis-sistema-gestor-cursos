@extends('layouts.sitio-publico')
@section('titulo', 'Mis cursos')

@section('contenido')
    @if (config('operacion.lista_espera'))
        <p class="container"><a href="{{ route('lista-espera.index') }}">Consultar lista de espera</a></p>
    @endif
    <section class="container catalogo-presentacion" aria-labelledby="mis-cursos-titulo">
        <p class="eyebrow">TU FORMACIÓN VIRTUAL</p><h1 id="mis-cursos-titulo">Mis cursos</h1>
        <p>Consulta tus inscripciones y su estado. Los registros cancelados se conservan como historial.</p>
        <p class="text-muted">Fechas en dd/mm/aaaa y horas de 24 horas en {{ config('app.timezone') }}@if (config('app.timezone') === 'UTC') (tiempo universal coordinado; la hora local de México es diferente)@endif.</p>
        <div class="button-row"><a class="btn btn-primary" href="{{ route('cursos.index') }}">Explorar cursos <x-icon name="arrow-right" :size="18" /></a><a class="btn btn-outline" href="{{ route('cuenta') }}">Mi cuenta</a><a class="btn btn-outline" href="{{ route('avisos.index') }}">Avisos académicos</a></div>
    </section>
    <section class="container catalogo-contenido" aria-label="Tus inscripciones">
        @if ($inscripciones->isEmpty())
            <div class="surface-card catalog-empty">
                <span class="icon-bubble"><x-icon name="book" :size="26" /></span>
                <div>
                    @if ($inscripciones->total() > 0)
                        <h2>Página fuera de rango</h2>
                        <p>Tus inscripciones se encuentran en otras páginas.</p>
                    @else
                        <h2>Todavía no tienes inscripciones</h2>
                        <p>Explora el catálogo y consulta las condiciones de los grupos gratuitos abiertos antes de confirmar tu inscripción.</p>
                    @endif
                    @if ($inscripciones->currentPage() > $inscripciones->lastPage())
                        <a class="btn btn-outline" href="{{ $inscripciones->url(1) }}">Volver a la primera página</a>
                    @endif
                </div>
            </div>
        @else
            <div class="catalogo-tarjetas">
                @foreach ($inscripciones as $inscripcion)
                    @php
                        $grupo = $inscripcion->grupo;
                        $edicion = $grupo?->edicion;
                        $curso = $edicion?->curso;
                        $estadoInscripcion = match ($inscripcion->estado) {
                            'confirmada' => 'confirmada',
                            'cancelada' => 'cancelada',
                            'pendiente_pago' => 'pendiente de pago',
                            default => 'estado sin identificar',
                        };
                        $accesoAula = $accesosAula[$inscripcion->id];
                    @endphp
                    <article class="curso-publico mis-cursos-tarjeta">
                        <span class="tag">Estado de inscripción: {{ $estadoInscripcion }}</span>
                        <h2>{{ $curso?->titulo ?? 'Curso no disponible' }}</h2>
                        <p class="curso-institucion">{{ $curso?->institucion?->nombre ?? 'Institución no disponible' }}</p>
                        <dl class="mis-cursos-datos">
                            <div><dt>Edición</dt><dd>{{ $edicion?->clave ?? 'No disponible' }}</dd></div>
                            <div><dt>Grupo</dt><dd>{{ $grupo?->codigo ?? 'No disponible' }}</dd></div>
                            <div><dt>Modalidad virtual</dt><dd>{{ \App\Services\CatalogoCursosService::MODALIDADES[$edicion?->modalidad] ?? 'Por confirmar' }}</dd></div>
                            <div><dt>Fecha de inscripción ({{ config('app.timezone') }})</dt><dd>{{ $inscripcion->fecha_inscripcion?->format('d/m/Y H:i') ?? 'Sin fecha registrada' }}</dd></div>
                            @if ($inscripcion->fecha_cancelacion)<div><dt>Fecha de cancelación ({{ config('app.timezone') }})</dt><dd>{{ $inscripcion->fecha_cancelacion->format('d/m/Y H:i') }}</dd></div>@endif
                        </dl>
                        <div>
                            <p><strong>{{ $accesoAula['permitido'] ? 'Aula disponible' : 'Aula no disponible' }}</strong></p>
                            <p class="text-muted">{{ $accesoAula['mensaje'] }}</p>
                        </div>
                        @if ($accesoAula['permitido'])
                            <a class="btn btn-primary" href="{{ route('aula.show', $inscripcion->id) }}"><x-icon name="book" :size="18" />Entrar al aula</a>
                        @endif
                        @if ($inscripcion->acceso_inicia_at !== null)
                            <a class="btn btn-outline" href="{{ route('aula.actividades', $inscripcion->id) }}">Actividades y resultados</a>
                        @endif
                        @if ($inscripcion->estado === 'confirmada' && $inscripcion->prorroga_gratuita_dias > 0 && ! $inscripcion->prorroga_gratuita_aplicada_at)
                            <form method="POST" action="{{ route('aula.prorrogar', $inscripcion->id) }}">
                                @csrf
                                <button class="btn btn-outline" type="submit">Solicitar prórroga gratuita de {{ $inscripcion->prorroga_gratuita_dias }} días</button>
                            </form>
                        @endif
                        @if (config('operacion.pagos_simulados') && $curso && $inscripcion->precio_acordado > 0)
                            <a class="btn btn-outline" href="{{ route('pagos.simulados.mostrar', $inscripcion->id) }}">Consultar pago simulado</a>
                        @endif
                        @if ($curso && $cursosPublicos->contains($curso->id))
                            <a class="btn btn-outline" href="{{ route('cursos.show', $curso->id) }}">Ver detalles del curso <x-icon name="arrow-right" :size="18" /></a>
                        @else
                            <p class="text-muted">El detalle público de este curso ya no está disponible. Tu registro se conserva.</p>
                        @endif
                        @if (in_array($inscripcion->id, $cancelables, true))
                            <a class="btn btn-outline" href="{{ route('inscripciones.cancelar', $inscripcion->id) }}"
                                aria-label="Cancelar inscripción a {{ $curso->titulo }}, grupo {{ $grupo->codigo }}">Cancelar inscripción</a>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif
        @if ($inscripciones->isNotEmpty() && $inscripciones->hasPages())
            <nav class="catalogo-paginacion" aria-label="Paginación de mis cursos">
                @if ($inscripciones->previousPageUrl())<a class="btn btn-outline" href="{{ $inscripciones->previousPageUrl() }}" rel="prev">Anterior</a>@endif
                <span>Página {{ $inscripciones->currentPage() }} de {{ $inscripciones->lastPage() }}</span>
                @if ($inscripciones->hasMorePages())<a class="btn btn-outline" href="{{ $inscripciones->nextPageUrl() }}" rel="next">Siguiente</a>@endif
            </nav>
        @endif
    </section>
@endsection
