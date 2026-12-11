@extends('layouts.gestion-institucional')
@section('titulo')@yield('encabezado', 'Gestión institucional')@endsection

@push('scripts')
    <script src="{{ asset('js/gestion.js') }}" defer></script>
@endpush

@section('contenido-panel')
    <section class="gestion" aria-labelledby="gestion-titulo">
        <div class="panel-encabezado">
            <div>
                <p class="eyebrow">@yield('sobre_encabezado', 'Gestión institucional · 100 % virtual')</p>
                <h1 id="gestion-titulo">@yield('encabezado', 'Oferta de cursos')</h1>
                @hasSection('descripcion_panel')
                    <p class="text-muted">@yield('descripcion_panel')</p>
                @endif
            </div>
            @yield('accion_cabecera')
        </div>
        @if ($errors->any())
            <div role="alert" class="auth-errors"><p>Revisa los datos:</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @yield('gestion')
    </section>
@endsection
