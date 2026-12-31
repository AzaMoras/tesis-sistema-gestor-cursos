@extends('superadministracion.base')
@section('encabezado', $designarEn ? 'Designar administrador institucional' : 'Usuarios')

@section('descripcion')
    @if ($designarEn)
        <p>Selecciona una cuenta para administrar {{ $designarEn->nombre }}.</p>
    @endif
@endsection

@section('accion-cabecera')
    @if ($designarEn)
        <a class="btn btn-outline" href="{{ route('superadministracion.instituciones.detalle', $designarEn) }}">Volver a la institución</a>
    @elseif ($altaDisponible)
        <a class="btn btn-primary" href="{{ route('superadministracion.cuentas.nueva') }}"><x-icon name="plus" />Crear cuenta</a>
    @endif
@endsection

@section('gestion')
    <form class="gestion-filtros panel-filtros panel-filtros-globales" method="GET" action="{{ route('superadministracion.cuentas.index') }}" aria-label="Filtrar usuarios">
        @if ($designarEn)<input type="hidden" name="designar_en" value="{{ $designarEn->id }}">@endif
        <div><label for="q">Nombre o correo</label><input id="q" name="q" type="search" maxlength="255" value="{{ $filtros['q'] ?? '' }}"></div>
        <div>
            <label for="institucion">Institución</label>
            <select id="institucion" name="institucion">
                <option value="">Todas</option>
                @foreach ($instituciones as $institucion)
                    <option value="{{ $institucion->id }}" @selected((string) ($filtros['institucion'] ?? '') === (string) $institucion->id)>{{ $institucion->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="rol">Rol asignado</label>
            <select id="rol" name="rol">
                <option value="">Todos</option>
                @foreach ($roles as $clave => $nombre)
                    <option value="{{ $clave }}" @selected(($filtros['rol'] ?? '') === $clave)>{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="estado">Estado global</label>
            <select id="estado" name="estado">
                <option value="">Todos</option>
                @foreach (\App\Services\ConsultaAdministracionGlobal::ESTADOS as $clave => $estado)
                    <option value="{{ $clave }}" @selected(($filtros['estado'] ?? '') === $clave)>{{ $estado }}</option>
                @endforeach
            </select>
        </div>
        <div class="panel-filtros-acciones">
            <button class="btn btn-primary" type="submit"><x-icon name="search" :size="17" />Filtrar</button>
            @if (array_filter(\Illuminate\Support\Arr::except($filtros, 'designar_en')))
                <a class="btn btn-outline" href="{{ route('superadministracion.cuentas.index', $designarEn ? ['designar_en' => $designarEn->id] : []) }}">Limpiar</a>
            @endif
        </div>
    </form>
    @if ($usuarios->isEmpty())
        <p class="panel-tarjeta panel-vacio">No hay usuarios que coincidan con los filtros.</p>
    @else
        <div class="panel-tabla">
            <table aria-label="Directorio global de usuarios" role="table">
                <thead><tr role="row"><th scope="col">Cuenta</th><th scope="col">Correo</th><th scope="col">Instituciones</th><th scope="col">Estado global</th><th scope="col">Acciones</th></tr></thead>
                <tbody>
                    @foreach ($usuarios as $usuario)
                        <tr role="row">
                            <td role="cell" class="panel-celda-identidad">
                                <strong>{{ $usuario->name }}</strong>
                                @if ($usuario->tiene_rol_global)<small class="text-muted">Superadministrador</small>@endif
                            </td>
                            <td role="cell"><span class="panel-columna" aria-hidden="true">Correo</span>{{ $usuario->email }}</td>
                            <td role="cell"><span class="panel-columna" aria-hidden="true">Instituciones</span>{{ $usuario->instituciones_count }}</td>
                            <td role="cell"><span class="panel-columna" aria-hidden="true">Estado global</span><span class="gestion-estado" data-estado="{{ $usuario->estado_cuenta }}">@include('gestion.usuarios.estado-global')</span> <x-estado-invitacion :usuario="$usuario" /></td>
                            <td role="cell">
                                @if ($designarEn && ! $usuario->trashed() && ! $usuario->is(auth()->user()))
                                    <a class="btn btn-outline" href="{{ route('superadministracion.roles.institucional.confirmar', [$designarEn, $usuario, 'administrador', 'asignar']) }}" aria-label="Designar a {{ $usuario->name }}">Designar</a>
                                @else
                                    <a class="btn btn-outline" href="{{ route('superadministracion.cuentas.detalle', $usuario) }}" aria-label="Consultar a {{ $usuario->name }}">Consultar</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="panel-total text-muted">Mostrando {{ $usuarios->firstItem() }}–{{ $usuarios->lastItem() }} de {{ $usuarios->total() }} cuentas</p>
    @endif
    @include('gestion.paginacion', ['pagina' => $usuarios, 'etiqueta' => 'Paginación de usuarios'])
@endsection
