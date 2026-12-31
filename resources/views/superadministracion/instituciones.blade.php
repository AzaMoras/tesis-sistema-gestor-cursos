@extends('superadministracion.base')
@section('encabezado', 'Instituciones')
@section('accion-cabecera')
    <a class="btn btn-primary" href="{{ route('superadministracion.instituciones.nueva') }}"><x-icon name="plus" />Crear institución</a>
@endsection

@section('gestion')
    <form class="gestion-filtros panel-filtros" method="GET" action="{{ route('superadministracion.instituciones.index') }}" aria-label="Filtrar instituciones">
        <div><label for="q">Nombre o identificador</label><input id="q" name="q" type="search" maxlength="180" value="{{ $filtros['q'] ?? '' }}"></div>
        <div>
            <label for="estado">Estado</label>
            <select id="estado" name="estado">
                <option value="">Todos</option>
                <option value="activa" @selected(($filtros['estado'] ?? '') === 'activa')>Activa</option>
                <option value="inactiva" @selected(($filtros['estado'] ?? '') === 'inactiva')>Inactiva</option>
            </select>
        </div>
        <div class="panel-filtros-acciones">
            <button class="btn btn-primary" type="submit"><x-icon name="search" :size="17" />Filtrar</button>
            @if (array_filter($filtros))<a class="btn btn-outline" href="{{ route('superadministracion.instituciones.index') }}">Limpiar</a>@endif
        </div>
    </form>
    @if ($instituciones->isEmpty())
        <p class="panel-tarjeta panel-vacio">No hay instituciones que coincidan con los filtros.</p>
    @else
        <div class="panel-tabla">
            <table aria-label="Instituciones de Aula Verde" role="table">
                <thead><tr role="row"><th scope="col">Institución</th><th scope="col">Estado</th><th scope="col">Administradores asignados</th><th scope="col">Acción</th></tr></thead>
                <tbody>
                    @foreach ($instituciones as $institucion)
                        <tr role="row">
                            <td role="cell" class="panel-celda-identidad"><strong>{{ $institucion->nombre }}</strong><small class="text-muted">{{ $institucion->slug }}</small></td>
                            <td role="cell"><span class="panel-columna" aria-hidden="true">Estado</span><span class="gestion-estado" data-estado="{{ $institucion->estado }}">{{ $institucion->estado === 'activa' ? 'Activa' : 'No activa' }}</span></td>
                            <td role="cell"><span class="panel-columna" aria-hidden="true">Administradores asignados</span>{{ $institucion->administradores_count }}</td>
                            <td role="cell"><a class="btn btn-outline" href="{{ route('superadministracion.instituciones.detalle', $institucion) }}" aria-label="Consultar {{ $institucion->nombre }}">Consultar</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @include('gestion.paginacion', ['pagina' => $instituciones, 'etiqueta' => 'Paginación de instituciones'])
@endsection
