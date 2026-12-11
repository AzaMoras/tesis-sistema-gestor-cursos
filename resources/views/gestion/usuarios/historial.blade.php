@extends('gestion.base')
@section('encabezado', 'Historial administrativo')
@section('descripcion_panel', 'Consulta las operaciones registradas en esta institución. Fechas en '.\App\Services\ConsultaAdministracionInstitucional::ZONA_HISTORIAL.'.')

@section('gestion')
    <form class="gestion-filtros panel-filtros" method="GET" action="{{ route('gestion.historial', $institucion) }}" aria-label="Filtrar historial">
        <div>
            <label for="accion">Tipo de operación</label>
            <select id="accion" name="accion">
                <option value="">Todas las operaciones</option>
                @foreach (\App\Services\ConsultaAdministracionInstitucional::OPERACIONES as $clave => $etiqueta)
                    <option value="{{ $clave }}" @selected(($filtros['accion'] ?? '') === $clave)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="desde">Desde</label>
            <input id="desde" name="desde" type="date" value="{{ $filtros['desde'] ?? '' }}">
        </div>
        <div>
            <label for="hasta">Hasta</label>
            <input id="hasta" name="hasta" type="date" value="{{ $filtros['hasta'] ?? '' }}">
        </div>
        <button class="btn btn-primary" type="submit"><x-icon name="search" :size="17" />Filtrar</button>
        @if (array_filter($filtros))
            <a class="btn btn-outline" href="{{ route('gestion.historial', $institucion) }}">Limpiar</a>
        @endif
    </form>
    @if ($registros->isEmpty())
        <div class="panel-tarjeta panel-vacio">
            <span class="panel-marca"><x-icon name="clock" /></span>
            <h2>{{ array_filter($filtros) ? 'Sin operaciones que coincidan' : 'Todavía no hay operaciones administrativas' }}</h2>
            @if (array_filter($filtros))<p>Ajusta los filtros o vuelve a la primera página.</p>@endif
        </div>
    @else
        @include('gestion.usuarios.tabla-historial', ['mostrarDetalles' => true])
        <p class="panel-total text-muted">Mostrando {{ $registros->firstItem() }}–{{ $registros->lastItem() }} de {{ $registros->total() }} operaciones</p>
    @endif
    @include('gestion.paginacion', ['pagina' => $registros, 'etiqueta' => 'Paginación del historial'])
@endsection
