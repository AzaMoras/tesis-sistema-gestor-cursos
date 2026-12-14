@extends('superadministracion.base')
@section('encabezado', 'Bitácora global')
@section('descripcion')
    <p>Fechas en horario de Ciudad de México.</p>
@endsection

@section('gestion')
    <form class="gestion-filtros panel-filtros panel-filtros-globales" method="GET" action="{{ route('superadministracion.historial') }}" aria-label="Filtrar la bitácora">
        <div>
            <label for="ambito">Ámbito</label>
            <select id="ambito" name="ambito">
                <option value="">Todos los ámbitos</option>
                <option value="global" @selected(($filtros['ambito'] ?? '') === 'global')>Global</option>
                @foreach ($instituciones as $institucion)
                    <option value="{{ $institucion->id }}" @selected(($filtros['ambito'] ?? '') === (string) $institucion->id)>{{ $institucion->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="accion">Operación</label>
            <select id="accion" name="accion">
                <option value="">Todas las operaciones</option>
                @foreach ($acciones as $accion)
                    <option value="{{ $accion }}" @selected(($filtros['accion'] ?? '') === $accion)>{{ \App\Services\ConsultaAdministracionGlobal::OPERACIONES[$accion] ?? $accion }}</option>
                @endforeach
            </select>
        </div>
        <div><label for="desde">Desde</label><input type="date" id="desde" name="desde" value="{{ $filtros['desde'] ?? '' }}"></div>
        <div><label for="hasta">Hasta</label><input type="date" id="hasta" name="hasta" value="{{ $filtros['hasta'] ?? '' }}"></div>
        <div class="panel-filtros-acciones">
            <button class="btn btn-primary" type="submit"><x-icon name="search" :size="17" />Filtrar</button>
            @if (array_filter($filtros))<a class="btn btn-outline" href="{{ route('superadministracion.historial') }}">Limpiar</a>@endif
        </div>
    </form>
    @include('superadministracion.tabla-bitacora', ['conDetalles' => true])
    @include('gestion.paginacion', ['pagina' => $actividad, 'etiqueta' => 'Paginación de la bitácora'])
@endsection
