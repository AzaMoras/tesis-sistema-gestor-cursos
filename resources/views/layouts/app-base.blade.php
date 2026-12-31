<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1E352F">
    <meta name="description" content="Plataforma de gestión de cursos y aprendizaje virtual.">
    <title>@yield('titulo', 'Plataforma de cursos') · @yield('marca', 'Aula Verde')</title>
    <link rel="stylesheet" href="{{ asset('css/manrope.css') }}">
    @if (is_file(public_path('build/manifest.json')) || (! view()->hasSection('recursos_locales') && is_file(public_path('hot'))))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    <link rel="stylesheet" href="{{ asset('css/tesis-ui.css') }}">
    @stack('estilos')
    <link rel="stylesheet" href="{{ asset('css/nervadura.css') }}">
    @stack('scripts_cabecera')
</head>
<body class="@yield('clase_cuerpo')">
    @yield('estructura')
    @stack('scripts')
</body>
</html>
