@extends('gestion.base')
@section('sobre_encabezado', $contexto['rol'])
@section('encabezado', $resumen ? 'Panel principal' : 'Panel académico')
@section('descripcion_panel', $resumen ? 'Consulta los accesos y las operaciones de tu institución.' : 'Gestiona la oferta virtual, los grupos y el contenido de tu institución.')
@section('accion_cabecera')
    @if ($altaDisponible)
        <a class="btn btn-primary" href="{{ route('gestion.usuarios.create', $institucion) }}"><x-icon name="plus" />Alta de personal</a>
    @elseif ($contexto['oferta'])
        <a class="btn btn-primary" href="{{ route('gestion.cursos.create', $institucion) }}"><x-icon name="plus" />Crear curso</a>
    @endif
@endsection

@section('gestion')
    @php
        $indicadores = $resumen
            ? [['Cuentas vinculadas', $resumen['cuentas'], 'users'], ['Acceso vigente', $resumen['vigentes'], 'check'], ['Acceso suspendido', $resumen['suspendidas'], 'shield']]
            : [['Cursos', $academico['cursos'], 'book'], ['Ediciones abiertas', $academico['ediciones'], 'calendar'], ['Grupos abiertos', $academico['grupos'], 'users']];
    @endphp
    <dl class="panel-indicadores" aria-label="Resumen de la institución">
        @foreach ($indicadores as [$etiqueta, $valor, $icono])
            <div class="panel-tarjeta panel-indicador">
                <dt>{{ $etiqueta }}</dt><dd>{{ number_format($valor) }}</dd><span class="panel-marca"><x-icon :name="$icono" /></span>
            </div>
        @endforeach
    </dl>

    <section class="panel-bloque" aria-labelledby="accesos-panel">
        <h2 id="accesos-panel">{{ $resumen ? 'Accesos rápidos' : 'Módulos académicos' }}</h2>
        @php
            $accesos = $resumen ? [
                ['gestion.usuarios.index', 'Usuarios y accesos', 'Cuentas, roles y accesos institucionales', 'users'],
                ['gestion.historial', 'Historial administrativo', 'Consulta las operaciones de la institución', 'clock'],
            ] : [];
            if ($contexto['oferta']) {
                array_push($accesos,
                    ['gestion.categorias.index', 'Categorías', 'Clasificación de la oferta', 'layers'],
                    ['gestion.cursos.index', 'Cursos', 'Oferta institucional', 'book'],
                    ['gestion.ediciones.index', 'Ediciones', 'Fechas y condiciones de inscripción', 'calendar'],
                    ['gestion.grupos.index', 'Grupos', 'Cupos y ediciones asociadas', 'users'],
                    ['gestion.contenido.index', 'Contenido académico', 'Módulos y materiales', 'file'],
                );
            }
        @endphp
        <ul class="panel-accesos">
            @foreach ($accesos as [$ruta, $etiqueta, $detalle, $icono])
                <li>
                    <a class="panel-tarjeta panel-acceso" href="{{ route($ruta, $institucion) }}">
                        <span class="panel-marca"><x-icon :name="$icono" /></span>
                        <span><strong>{{ $etiqueta }}</strong><small>{{ $detalle }}</small></span>
                        <x-icon name="arrow-right" :size="17" />
                    </a>
                </li>
            @endforeach
            @if ($contexto['inscripciones'])
                <li><a class="panel-tarjeta panel-acceso" href="{{ route('gestion.grupos.index', $institucion) }}#listado-grupos">
                    <span class="panel-marca"><x-icon name="shield" /></span>
                    <span><strong>Inscripciones</strong><small>Consulta y gestión por grupo</small></span><x-icon name="arrow-right" :size="17" />
                </a></li>
            @endif
        </ul>
    </section>

    @if ($resumen)
        <section class="panel-bloque" aria-labelledby="actividad-panel">
            <div class="panel-subcabecera">
                <h2 id="actividad-panel">Operaciones recientes</h2>
                <a class="panel-enlace-secundario" href="{{ route('gestion.historial', $institucion) }}">Ver historial completo <x-icon name="arrow-right" :size="16" /></a>
            </div>
            @if ($resumen['operaciones']->isEmpty())
                <p class="panel-tarjeta panel-vacio">Todavía no hay operaciones administrativas registradas.</p>
            @else
                @include('gestion.usuarios.tabla-historial', ['registros' => $resumen['operaciones'], 'mostrarDetalles' => false])
            @endif
        </section>
    @endif
@endsection
