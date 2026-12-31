@if ($menuPanel)
    <nav class="panel-nav" aria-label="Navegación institucional">
        <a href="{{ route('gestion.panel', $institucion) }}" @if (request()->routeIs('gestion.panel')) aria-current="page" @endif>
            <x-icon name="grid" />{{ $menuPanel['usuarios'] ? 'Panel principal' : 'Panel académico' }}
        </a>
    @if (auth()->user()->permisosEnInstitucion($institucion->id)->where('permisos.clave', 'reportes.consultar')->exists())
        <a href="{{ route('gestion.reportes', $institucion) }}" @if (request()->routeIs('gestion.reportes')) aria-current="page" @endif><x-icon name="chart" />Reportes</a>
    @endif
    @if (config('operacion.pagos_simulados') && auth()->user()->permisosEnInstitucion($institucion->id)->where('permisos.clave', 'pagos.verificar')->exists())
        <a href="{{ route('gestion.pagos-simulados', $institucion) }}" @if (request()->routeIs('gestion.pagos-simulados')) aria-current="page" @endif><x-icon name="credit-card" />Pagos simulados</a>
    @endif
    @if (config('operacion.requisitos_documentales') && auth()->user()->permisosEnInstitucion($institucion->id)->where('permisos.clave', 'requisitos.revisar')->exists())
        <a href="{{ route('gestion.requisitos.evidencias', $institucion) }}" @if (request()->routeIs('gestion.requisitos.evidencias')) aria-current="page" @endif><x-icon name="file-check" />Evidencias de requisitos</a>
    @endif
    @if ($menuPanel['usuarios'])
            <p>Administración</p>
            <a href="{{ route('gestion.usuarios.index', $institucion) }}" @if (request()->routeIs('gestion.usuarios.*') && ! request()->routeIs('gestion.usuarios.create')) aria-current="page" @endif>
                <x-icon name="users" />Usuarios y accesos
            </a>
            @if ($menuPanel['alta'])
                <a href="{{ route('gestion.usuarios.create', $institucion) }}" @if (request()->routeIs('gestion.usuarios.create')) aria-current="page" @endif>
                    <x-icon name="plus" />Alta de personal
                </a>
            @endif
            <a href="{{ route('gestion.historial', $institucion) }}" @if (request()->routeIs('gestion.historial')) aria-current="page" @endif>
                <x-icon name="clock" />Historial administrativo
            </a>
        @endif
        @if ($menuPanel['oferta'])
            <p>Operación académica</p>
            @foreach (['categorias' => ['Categorías', 'layers'], 'cursos' => ['Cursos', 'book'], 'ediciones' => ['Ediciones', 'calendar'], 'grupos' => ['Grupos', 'users'], 'contenido' => ['Contenido', 'file']] as $seccion => [$nombre, $icono])
                <a href="{{ route('gestion.'.$seccion.'.index', $institucion) }}" @if (request()->routeIs('gestion.'.$seccion.'.*') && ! request()->routeIs('gestion.grupos.inscripciones.*')) aria-current="page" @endif>
                    <x-icon :name="$icono" />{{ $nombre }}
                </a>
            @endforeach
            @if ($menuPanel['inscripciones'])
                <a href="{{ route('gestion.grupos.index', $institucion) }}#listado-grupos" @if (request()->routeIs('gestion.grupos.inscripciones.*')) aria-current="page" @endif>
                    <x-icon name="file" />Inscripciones por grupo
                </a>
            @endif
        @endif
    </nav>
@endif
