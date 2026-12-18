<nav class="panel-nav" aria-label="Administración global">
    @foreach ([
        ['superadministracion.inicio', 'superadministracion.inicio', 'grid', 'Panel global'],
        ['superadministracion.cuentas.index', 'superadministracion.cuentas.*', 'users', 'Usuarios'],
        ['superadministracion.instituciones.index', 'superadministracion.instituciones.*', 'institution', 'Instituciones'],
        ['superadministracion.historial', 'superadministracion.historial', 'clock', 'Bitácora'],
        ['superadministracion.reportes', 'superadministracion.reportes', 'file', 'Reportes'],
    ] as [$ruta, $patron, $icono, $texto])
        <a href="{{ route($ruta) }}" @if (request()->routeIs($patron)) aria-current="page" @endif>
            <x-icon :name="$icono" :size="19" />{{ $texto }}
        </a>
    @endforeach
</nav>
