@extends('layouts.gestion-institucional', ['esPanelGlobal' => true])

@section('titulo')
    @yield('encabezado')
@endsection

@section('contenido-panel')
    <div class="gestion">
        <header class="panel-encabezado">
            <div>
                <h1>@yield('encabezado')</h1>
                @yield('descripcion')
            </div>
            @yield('accion-cabecera')
        </header>
        @if ($errors->any())
            <div class="auth-errors panel-tarjeta" role="alert">
                <strong>Revisa los datos</strong>
                <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('gestion')
    </div>
@endsection
