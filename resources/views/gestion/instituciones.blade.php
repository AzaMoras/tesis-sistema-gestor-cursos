@extends('gestion.base')
@section('encabezado', 'Selecciona una institución')
@section('descripcion_panel', 'Elige el contexto en el que quieres trabajar.')
@section('gestion')
    <ul class="gestion-lista gestion-instituciones">
        @forelse ($contextos as $opcion)
            <li>
                <a class="gestion-institucion" href="{{ route('gestion.panel', $opcion['institucion']) }}">
                    <span class="icon-bubble"><x-icon name="institution" :size="22" /></span>
                    <span class="gestion-institucion-texto">
                        <strong>{{ $opcion['institucion']->nombre }}</strong>
                        <span>{{ $opcion['rol'] }}</span>
                    </span>
                    <span class="gestion-institucion-flecha"><x-icon name="arrow-right" :size="20" /></span>
                </a>
                @if ($opcion['oferta'])
                    <a class="panel-enlace-secundario" href="{{ route('gestion.cursos.index', $opcion['institucion']) }}">Ir a oferta de cursos</a>
                @endif
            </li>
        @empty
            <li>No tienes instituciones con acceso a gestión. Solicita la asignación al personal autorizado.</li>
        @endforelse
    </ul>
    <a class="btn btn-outline gestion-volver-cuenta" href="{{ route('cuenta') }}"><x-icon name="arrow-left" :size="18" />Volver a mi cuenta</a>
@endsection
