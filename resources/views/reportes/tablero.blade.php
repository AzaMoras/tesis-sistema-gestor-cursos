@extends('layouts.gestion-institucional')
@section('titulo', 'Reportes')

@push('scripts_cabecera')
    <script src="{{ asset('js/reportes-ocupacion.js') }}" defer></script>
@endpush

@section('contenido-panel')
    @php
        $prefijoReportes = $esPanelGlobal ? 'superadministracion.reportes' : 'gestion.reportes';
        $parametrosReportes = $institucion ? ['institucion' => $institucion->id] + $filtros : $filtros;
    @endphp
    <div class="gestion">
        <h1>Reportes</h1>
        <form method="GET" class="gestion-filtros" aria-label="Filtrar reportes">
            @if ($esPanelGlobal)
                <div><label for="institucion_filtro">Institución</label><select name="institucion_filtro" id="institucion_filtro">
                    <option value="">Todas</option>
                    @foreach ($instituciones as $opcion)<option value="{{ $opcion->id }}" @selected(($filtros['institucion_filtro'] ?? null) == $opcion->id)>{{ $opcion->nombre }}</option>@endforeach
                </select></div>
            @endif
            <div><label for="curso">Curso</label><select name="curso" id="curso">
                <option value="">Todos</option>
                @foreach ($cursos as $curso)<option value="{{ $curso->id }}" @selected(($filtros['curso'] ?? null) == $curso->id)>{{ $curso->titulo }}</option>@endforeach
            </select></div>
            <div><label for="modalidad">Modalidad</label><select name="modalidad" id="modalidad">
                <option value="">Todas</option>
                @foreach (['autogestionado' => 'Autogestionada', 'acompanada' => 'Acompañada'] as $valor => $texto)
                    <option value="{{ $valor }}" @selected(($filtros['modalidad'] ?? null) === $valor)>{{ $texto }}</option>
                @endforeach
            </select></div>
            <div><label for="estado">Estado de inscripción</label><select name="estado" id="estado">
                <option value="">Todos</option>
                @foreach (['confirmada' => 'Confirmada', 'pendiente_pago' => 'Pendiente de pago', 'cancelada' => 'Cancelada'] as $valor => $texto)
                    <option value="{{ $valor }}" @selected(($filtros['estado'] ?? null) === $valor)>{{ $texto }}</option>
                @endforeach
            </select></div>
            <div><label for="desde">Desde</label><input type="date" name="desde" id="desde" value="{{ $filtros['desde'] ?? '' }}"></div>
            <div><label for="hasta">Hasta</label><input type="date" name="hasta" id="hasta" value="{{ $filtros['hasta'] ?? '' }}"></div>
            <button type="submit" class="btn btn-primary">Aplicar filtros</button>
        </form>
        @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        <p class="gestion-ayuda">Las fechas filtran inscripciones, pagos y avance por fecha de registro, en horario UTC. Ocupación y oferta muestran el estado actual. Los lugares disponibles son el cupo libre de los grupos abiertos, aunque su plazo de inscripción haya terminado. Las entregas incluyen solo las enviadas. El importe registrado no representa ingresos cobrados.</p>
        <div class="panel-bloque">
            <dl class="panel-indicadores">
                @foreach ($tablas as $tabla)
                    <div class="panel-tarjeta panel-indicador"><dt>{{ $tabla['medida'] }}</dt><dd @if ($loop->index === 1) data-total-ocupados @endif>{{ $tabla['total'] }}</dd></div>
                @endforeach
            </dl>
        </div>
        @foreach ($tablas as $clave => $tabla)
            <section class="panel-bloque" aria-labelledby="titulo-{{ $clave }}">
                <div class="panel-subcabecera">
                    <h2 id="titulo-{{ $clave }}">{{ $tabla['titulo'] }}</h2>
                    @if ($clave === 'inscripciones')
                        <p><a class="btn btn-outline" href="{{ route($prefijoReportes.'.csv', $parametrosReportes) }}">Descargar inscripciones (CSV)</a></p>
                    @elseif ($clave === 'ocupacion')
                        <p><button type="button" class="btn btn-outline" data-actualizar-ocupacion="{{ route($prefijoReportes.'.ocupacion', $parametrosReportes) }}" hidden>Actualizar indicador de ocupación</button></p>
                    @endif
                </div>
                @if ($clave === 'ocupacion')
                    <p class="text-muted" data-estado-ocupacion role="status"></p>
                @endif
                @if ($tabla['resultados']->isEmpty())
                    <p>No hay registros para los filtros seleccionados.</p>
                @else
                    <div class="panel-tabla" tabindex="0" role="region" aria-labelledby="titulo-{{ $clave }}">
                        <table role="table">
                            <thead role="rowgroup"><tr role="row">@foreach ($tabla['columnas'] as $titulo)<th scope="col" role="columnheader">{{ $titulo }}</th>@endforeach</tr></thead>
                            <tbody role="rowgroup">@foreach ($tabla['resultados'] as $fila)
                                <tr role="row">@foreach ($tabla['columnas'] as $campo => $titulo)<td role="cell" data-label="{{ $titulo }}">{{ $fila->$campo ?? 'Sin configurar' }}</td>@endforeach</tr>
                            @endforeach</tbody>
                        </table>
                    </div>
                    {{ $tabla['resultados']->links() }}
                @endif
            </section>
        @endforeach
    </div>
@endsection
