@php($cursoAcceso = request()->routeIs('cursos.show') ? (int) request()->route('curso') : null)
<header class="public-header">
    <nav class="container public-nav" aria-label="Navegación principal">
        <a class="brand" href="{{ route('inicio') }}"><x-marca-aula-verde /></a>
        <div class="desktop-links">
            <a href="{{ route('inicio') }}" class="{{ request()->routeIs('inicio') ? 'is-active' : '' }}" @if(request()->routeIs('inicio')) aria-current="page" @endif>Inicio</a>
            <a href="{{ route('cursos.index') }}" class="{{ request()->routeIs('cursos.index', 'cursos.show') ? 'is-active' : '' }}" @if(request()->routeIs('cursos.index')) aria-current="page" @endif>Cursos</a>
            <a href="{{ route('inicio') }}#como-funciona">Cómo funciona</a>
            <a href="{{ route('inicio') }}#contacto">Contacto</a>
            @if (config('institucional.privacidad.habilitado') === true)
                <a href="{{ route('privacidad') }}" class="{{ request()->routeIs('privacidad') ? 'is-active' : '' }}" @if(request()->routeIs('privacidad')) aria-current="page" @endif>Aviso de privacidad</a>
            @endif
        </div>
        <details class="public-mobile-menu" data-public-mobile-menu>
            <summary aria-label="Mostrar navegación"><x-icon name="menu" :size="22" /></summary>
            <div class="mobile-links">
                <a href="{{ route('inicio') }}" class="{{ request()->routeIs('inicio') ? 'is-active' : '' }}" @if(request()->routeIs('inicio')) aria-current="page" @endif>Inicio</a>
                <a href="{{ route('cursos.index') }}" class="{{ request()->routeIs('cursos.index', 'cursos.show') ? 'is-active' : '' }}" @if(request()->routeIs('cursos.index')) aria-current="page" @endif>Cursos</a>
                <a href="{{ route('inicio') }}#como-funciona">Cómo funciona</a>
                <a href="{{ route('inicio') }}#contacto">Contacto</a>
                @if (config('institucional.privacidad.habilitado') === true)
                    <a href="{{ route('privacidad') }}" class="{{ request()->routeIs('privacidad') ? 'is-active' : '' }}" @if(request()->routeIs('privacidad')) aria-current="page" @endif>Aviso de privacidad</a>
                @endif
                <x-acceso-publico en-menu :curso="$cursoAcceso" />
            </div>
        </details>
        <div class="header-actions">
            <x-acceso-publico :curso="$cursoAcceso" />
            <button class="btn btn-outline btn-sm theme-toggle" type="button" data-theme-toggle aria-pressed="false" hidden><x-icon name="theme" :size="19" /><span data-theme-label>Modo oscuro</span></button>
        </div>
    </nav>
</header>
