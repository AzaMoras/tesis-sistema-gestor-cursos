@extends('layouts.app-base')

@section('clase_cuerpo', 'sitio-publico')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/catalogo.css') }}">
@endpush

@push('scripts_cabecera')
    <script src="{{ asset('js/tema-publico.js') }}"></script>
    <script src="{{ asset('js/navegacion-publica.js') }}" defer></script>
@endpush

@section('estructura')
    <a class="skip-link" href="#contenido-principal">Saltar al contenido</a>
    @include('partials.navegacion-publica')
    <main id="contenido-principal" tabindex="-1">
        @if (session('status'))
            <div class="container">
                <p class="aviso-flash" role="status">{{ session('status') }}</p>
            </div>
        @endif
        @yield('contenido')
    </main>
    @include('partials.pie-publico')
@endsection
