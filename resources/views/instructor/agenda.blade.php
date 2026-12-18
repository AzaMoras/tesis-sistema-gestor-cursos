@extends('layouts.sitio-publico')
@section('titulo', 'Agenda del instructor')
@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/academico.css') }}">
    <link rel="stylesheet" href="{{ asset('css/gestion.css') }}">
@endpush
@section('contenido')
    <div class="container gestion academico">
        <h1>Agenda del instructor</h1>
        <nav class="gestion-nav" aria-label="Navegación de la agenda">
            <a href="{{ route('cuenta') }}">Mi cuenta</a>
            @isset($institucion)<a href="{{ route('agenda.instituciones') }}">Cambiar institución</a>@endisset
        </nav>

        @isset($instituciones)
            <h2>Elige una institución</h2>
            <ul class="gestion-lista">
                @foreach ($instituciones as $opcion)
                    <li><a class="btn btn-outline" href="{{ route('agenda.show', $opcion->id) }}">{{ $opcion->nombre }}</a></li>
                @endforeach
            </ul>
        @else
            <p>{{ $institucion->nombre }}</p>
            <section id="grupos-asignados" aria-labelledby="titulo-grupos-asignados">
                <h2 id="titulo-grupos-asignados">Mis grupos asignados</h2>
                <ul class="gestion-lista">
                    @forelse ($grupos as $grupo)
                        <li class="surface-card gestion-registro">
                            <a href="{{ route('sesiones.index', [$institucion->id, $grupo->id]) }}">{{ $grupo->edicion->curso->titulo }} · {{ $grupo->codigo }}</a>
                            @if ($institucion && (auth()->user()->permisosEnInstitucion($institucion->id)->whereIn('clave', ['actividades.gestionar', 'evaluaciones.calificar'])->exists()))
                                <a href="{{ route('academico.actividades', [$institucion->id, $grupo->id]) }}">Actividades y entregas</a>
                            @endif
                        </li>
                    @empty
                        <li>No tienes grupos asignados en esta institución.</li>
                    @endforelse
                </ul>
                {{ $grupos->links() }}
            </section>

            <section id="sesiones-virtuales" aria-labelledby="titulo-sesiones-virtuales">
                <h2 id="titulo-sesiones-virtuales">Mis sesiones virtuales</h2>
                <p>Hora de Ciudad de México.</p>
                @if ($errors->any())
                    <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                @endif
                <form method="GET" action="{{ route('agenda.show', $institucion->id) }}#sesiones-virtuales" class="gestion-filtros">
                    <div><label for="q">Buscar por título</label><input id="q" name="q" value="{{ $filtros['q'] ?? '' }}" maxlength="180"></div>
                    <div>
                        <label for="estado">Estado de la sesión</label>
                        <select id="estado" name="estado">
                            <option value="">Todos</option>
                            @foreach (\App\Models\Sesion::ESTADOS as $valor => $etiqueta)
                                <option value="{{ $valor }}" @selected(($filtros['estado'] ?? null) === $valor)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="btn btn-outline" type="submit">Filtrar</button>
                </form>
                <ul class="gestion-lista">
                    @forelse ($sesiones as $sesion)
                        <li class="surface-card gestion-registro">
                            <x-sesion-virtual :sesion="$sesion" :mostrar-grupo="true" />
                            <a class="btn btn-outline" href="{{ route('sesiones.detalle', [$institucion->id, $sesion->grupo_id, $sesion->id]) }}">Ver detalle</a>
                        </li>
                    @empty
                        <li>No hay sesiones que coincidan con los filtros.</li>
                    @endforelse
                </ul>
                {{ $sesiones->links() }}
            </section>
        @endisset
    </div>
@endsection
