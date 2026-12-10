<!DOCTYPE html>
<html lang="es-MX">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#1E352F">
    <meta name="description" content="Plataforma de gestión de cursos y aprendizaje virtual.">
    <title>@yield('titulo', 'Plataforma de cursos') · @yield('marca', 'Aula Verde')</title>
    @if (! view()->hasSection('recursos_locales'))
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Noto+Serif:wght@500;600;700&display=swap" rel="stylesheet">
    @endif
    @if (is_file(public_path('build/manifest.json')) || (! view()->hasSection('recursos_locales') && is_file(public_path('hot'))))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
    <link rel="stylesheet" href="{{ asset('css/tesis-ui.css') }}">
    @stack('estilos')
    @stack('scripts_cabecera')
</head>
<body class="@yield('clase_cuerpo')">
    @yield('estructura')
    @stack('scripts')
</body>
</html>
