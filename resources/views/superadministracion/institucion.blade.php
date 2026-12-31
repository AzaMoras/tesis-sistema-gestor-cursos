@extends('superadministracion.base')
@section('encabezado', $institucionGlobal->nombre)
@section('descripcion')
    <a class="panel-enlace-secundario" href="{{ route('superadministracion.instituciones.index') }}"><x-icon name="arrow-left" :size="17" />Volver a instituciones</a>
@endsection
@section('accion-cabecera')
    <a class="btn btn-outline" href="{{ route('superadministracion.instituciones.formulario', $institucionGlobal) }}">Editar institución</a>
@endsection

@section('gestion')
    <dl class="panel-tarjeta panel-datos panel-columnas">
        <div><dt>Identificador</dt><dd>{{ $institucionGlobal->slug }}</dd></div>
        <div><dt>Correo de contacto</dt><dd>{{ $institucionGlobal->correo_contacto ?? 'Sin correo de contacto' }}</dd></div>
        <div><dt>Estado</dt><dd>{{ $institucionGlobal->estado === 'activa' ? 'Activa' : 'No activa' }}</dd></div>
    </dl>
    <section class="panel-bloque" aria-labelledby="administradores">
        <div class="panel-subcabecera">
            <h2 id="administradores">Administradores institucionales</h2>
            @if ($institucionGlobal->estado === 'activa')
                <a class="btn btn-primary" href="{{ route('superadministracion.cuentas.index', ['designar_en' => $institucionGlobal->id]) }}"><x-icon name="plus" />Designar administrador</a>
            @endif
        </div>
        @if ($administradores->isEmpty())
            <p class="panel-tarjeta panel-vacio">Esta institución no tiene administradores con una asignación vigente.</p>
        @else
            <div class="panel-tabla">
                <table aria-label="Administradores de la institución" role="table">
                    <thead><tr role="row"><th scope="col">Cuenta</th><th scope="col">Correo</th><th scope="col">Estado global</th><th scope="col">Acciones</th></tr></thead>
                    <tbody>
                        @foreach ($administradores as $usuario)
                            <tr role="row">
                                <td role="cell" class="panel-celda-identidad"><a class="panel-enlace-secundario" href="{{ route('superadministracion.cuentas.detalle', $usuario) }}">{{ $usuario->name }}</a></td>
                                <td role="cell"><span class="panel-columna" aria-hidden="true">Correo</span>{{ $usuario->email }}</td>
                                <td role="cell"><span class="panel-columna" aria-hidden="true">Estado global</span>@include('gestion.usuarios.estado-global')</td>
                                <td role="cell">
                                    @if ($institucionGlobal->estado === 'activa' && ! $usuario->is(auth()->user()))
                                        <a class="btn btn-outline" href="{{ route('superadministracion.roles.institucional.confirmar', [$institucionGlobal, $usuario, 'administrador', 'revocar']) }}" aria-label="Revocar la designación de {{ $usuario->name }}">Revocar</a>
                                    @else
                                        <a class="btn btn-outline" href="{{ route('superadministracion.cuentas.detalle', $usuario) }}" aria-label="Consultar a {{ $usuario->name }}">Consultar</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @include('gestion.paginacion', ['pagina' => $administradores, 'etiqueta' => 'Paginación de administradores'])
    </section>
@endsection
