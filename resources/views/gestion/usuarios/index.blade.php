@extends('gestion.base')
@section('encabezado', 'Usuarios y accesos')
@section('descripcion_panel', 'Consulta las cuentas vinculadas, sus roles y su acceso a esta institución.')
@section('accion_cabecera')
    @if ($altaDisponible)
        <a class="btn btn-primary" href="{{ route('gestion.usuarios.create', $institucion) }}"><x-icon name="plus" />Alta de personal</a>
    @endif
@endsection

@inject('consultaUsuarios', 'App\Services\ConsultaAdministracionInstitucional')

@section('gestion')
    <form class="gestion-filtros panel-filtros" method="GET" action="{{ route('gestion.usuarios.index', $institucion) }}" aria-label="Filtrar usuarios">
        <div>
            <label for="q">Buscar por nombre o correo</label>
            <input type="search" name="q" id="q" maxlength="255" value="{{ $filtros['q'] ?? '' }}">
        </div>
        <div>
            <label for="rol">Rol institucional</label>
            <select name="rol" id="rol">
                <option value="">Todos los roles</option>
                @foreach (\App\Services\AdministracionUsuariosService::ROLES_GESTIONABLES as $rol)
                    <option value="{{ $rol }}" @selected(($filtros['rol'] ?? '') === $rol)>{{ $consultaUsuarios::ROLES[$rol] }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="acceso">Acceso institucional</label>
            <select name="acceso" id="acceso">
                <option value="">Todos los estados</option>
                @foreach ($consultaUsuarios::ACCESOS as $clave => $etiqueta)
                    <option value="{{ $clave }}" @selected(($filtros['acceso'] ?? '') === $clave)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-primary" type="submit"><x-icon name="search" :size="17" />Filtrar</button>
        @if (array_filter($filtros))
            <a class="btn btn-outline" href="{{ route('gestion.usuarios.index', $institucion) }}">Limpiar</a>
        @endif
    </form>
    @if ($usuarios->isEmpty())
        <div class="panel-tarjeta panel-vacio">
            <span class="panel-marca"><x-icon name="users" /></span>
            <h2>{{ array_filter($filtros) ? 'Sin usuarios que coincidan' : 'Todavía no hay cuentas vinculadas' }}</h2>
            @if (array_filter($filtros))
                <p>Ajusta los filtros o vuelve a la primera página.</p>
            @endif
        </div>
    @else
        <div class="panel-tabla">
            <table aria-label="Usuarios de la institución" role="table">
                <thead>
                    <tr role="row"><th scope="col">Nombre y cuenta global</th><th scope="col">Correo</th><th scope="col">Roles institucionales</th><th scope="col">Acceso</th><th scope="col">Acción</th></tr>
                </thead>
                <tbody>
                    @foreach ($usuarios as $usuario)
                        @php
                            [$estado, $etiquetaAcceso] = $consultaUsuarios->acceso($usuario);
                        @endphp
                        <tr role="row">
                            <td role="cell" class="panel-celda-identidad">
                                <strong>{{ $usuario->name }}</strong>
                                <small class="text-muted">Cuenta global: @include('gestion.usuarios.estado-global')</small>
                                <x-estado-invitacion :usuario="$usuario" />
                            </td>
                            <td role="cell"><span class="panel-columna" aria-hidden="true">Correo</span>{{ $usuario->email }}</td>
                            <td role="cell">
                                <span class="panel-columna" aria-hidden="true">Roles</span>
                                <ul class="panel-roles">
                                    @foreach ($usuario->asignacionesInstitucionales as $asignacion)
                                        @php
                                            $sufijoRol = match (true) {
                                                $asignacion->rol->clave === \App\Models\Rol::RECEPCION_RETIRADA => ' (retirado)',
                                                $asignacion->revocada => ' (revocado)',
                                                default => '',
                                            };
                                        @endphp
                                        <li>{{ $consultaUsuarios::ROLES[$asignacion->rol->clave] ?? $asignacion->rol->clave }}{{ $sufijoRol }}</li>
                                    @endforeach
                                </ul>
                            </td>
                            <td role="cell"><span class="panel-columna" aria-hidden="true">Acceso</span><span class="gestion-estado" data-estado="{{ $estado }}">{{ $etiquetaAcceso }}</span></td>
                            <td role="cell"><a class="btn btn-outline" href="{{ route('gestion.usuarios.show', [$institucion, $usuario]) }}" aria-label="Consultar a {{ $usuario->name }}">Consultar</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="panel-total text-muted">Mostrando {{ $usuarios->firstItem() }}–{{ $usuarios->lastItem() }} de {{ $usuarios->total() }} cuentas</p>
    @endif
    @include('gestion.paginacion', ['pagina' => $usuarios, 'etiqueta' => 'Paginación de usuarios'])
@endsection
