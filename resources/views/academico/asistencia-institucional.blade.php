@extends('layouts.sitio-publico')
@section('titulo', 'Asistencia institucional')
@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/gestion.css') }}">
@endpush
@section('contenido')
    <div class="container gestion">
        <h1>Asistencia institucional</h1>
        <nav class="gestion-nav" aria-label="Navegación de asistencia"><a href="{{ route('cuenta') }}">Mi cuenta</a></nav>
        @if ($errors->any())
            <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
        <form method="GET" class="gestion-filtros">
            <div><label for="institucion">Institución</label><select id="institucion" name="institucion">
                @foreach ($instituciones as $opcion)
                    <option value="{{ $opcion->id }}" @selected($opcion->id === $institucion->id)>{{ $opcion->nombre }}</option>
                @endforeach
            </select></div>
            <div><label for="q">Buscar por código de grupo</label><input id="q" name="q" maxlength="180" value="{{ $filtros['q'] ?? '' }}"></div>
            <button class="btn btn-outline" type="submit">Filtrar</button>
        </form>
        <ul class="gestion-lista">
            @forelse ($grupos as $grupo)
                <li class="surface-card gestion-registro">
                    <a href="{{ route('sesiones.index', [$institucion->id, $grupo->id]) }}">{{ $grupo->codigo }} · {{ $grupo->edicion->curso->titulo }}</a>
                </li>
            @empty
                <li>No hay grupos acompañados que coincidan.</li>
            @endforelse
        </ul>
        {{ $grupos->links() }}
    </div>
@endsection
