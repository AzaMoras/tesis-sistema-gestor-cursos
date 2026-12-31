@extends('layouts.app-base')
@section('clase_cuerpo', 'sitio-publico pagina-gestion panel-admin')

@inject('panelInstitucional', 'App\Services\PanelInstitucional')
@php
    $global = $esPanelGlobal ?? false;
    $menuPanel = $contexto ?? (isset($institucion) ? $panelInstitucional->contexto(auth()->user(), $institucion) : null);
    $navegacion = $global ? 'superadministracion.navegacion' : 'gestion.navegacion-panel';
    $rolPanel = $global ? 'Superadministrador' : ($menuPanel['rol'] ?? 'Gestión institucional');
@endphp

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
    <link rel="stylesheet" href="{{ asset('css/gestion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/panel-admin.css') }}">
@endpush
@push('scripts_cabecera')
    <script src="{{ asset('js/tema-publico.js') }}"></script>
    <script src="{{ asset('js/panel-admin.js') }}" defer></script>
@endpush

@section('estructura')
    <a class="skip-link" href="#contenido-panel">Saltar al contenido</a>
    <header class="panel-cabecera">
        <details class="panel-menu-movil" data-panel-menu>
            <summary class="btn btn-outline"><x-icon name="menu" :size="19" />Menú</summary>
            <div class="panel-menu-contenido">
                <strong>{{ auth()->user()->name }}</strong>
                <p class="text-muted">{{ $rolPanel }}</p>
                @include($navegacion)
                <div class="panel-cuenta-movil">
                    <a class="btn btn-outline" href="{{ route('cuenta') }}">Mi cuenta</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn btn-outline logout-button" type="submit">Cerrar sesión</button>
                    </form>
                </div>
            </div>
        </details>
        <a class="brand" href="{{ route($global ? 'superadministracion.inicio' : 'gestion.instituciones') }}"><x-marca-aula-verde /></a>
        @if ($menuPanel && ! $global)
            <a class="panel-institucion" href="{{ route('gestion.instituciones') }}" aria-label="Cambiar institución. Actual: {{ $institucion->nombre }}">
                <x-icon name="institution" :size="19" />
                <span><small>Institución seleccionada</small><strong>{{ $institucion->nombre }}</strong></span>
                <x-icon name="arrow-right" :size="16" />
            </a>
        @endif
        <div class="panel-controles">
            <div class="panel-identidad">
                <span class="panel-avatar"><x-icon name="user" :size="19" /></span>
                <span><strong>{{ auth()->user()->name }}</strong><small>{{ $rolPanel }}</small></span>
            </div>
            <a class="btn btn-outline panel-cuenta" href="{{ route('cuenta') }}">Mi cuenta</a>
            <form method="POST" action="{{ route('logout') }}" class="panel-salida">
                @csrf
                <button class="btn btn-outline logout-button" type="submit">Cerrar sesión</button>
            </form>
            <button class="btn btn-outline panel-tema" type="button" data-theme-toggle data-theme-current hidden>
                <x-icon name="theme" :size="19" /><span><span class="panel-tema-prefijo">Modo </span><span data-theme-label>claro</span></span>
            </button>
        </div>
    </header>

    <div class="panel-estructura{{ $global || $menuPanel ? '' : ' panel-sin-navegacion' }}">
        @if ($global || $menuPanel)
            <aside class="panel-lateral" aria-label="Secciones del panel">
                @include($navegacion)
            </aside>
        @endif
        <main id="contenido-panel" class="panel-contenido" tabindex="-1">
            @if (session('status'))
                <p class="aviso-flash" role="status">{{ session('status') }}</p>
            @endif
            @yield('contenido-panel')
        </main>
    </div>
@endsection
