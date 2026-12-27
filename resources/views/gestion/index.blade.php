@extends('gestion.base')
@section('encabezado', ['categorias' => 'Categorías', 'cursos' => 'Cursos', 'ediciones' => 'Ediciones', 'grupos' => 'Grupos'][$tipo])
@section('gestion')
    @php($singular = ['categorias' => 'categoría', 'cursos' => 'curso', 'ediciones' => 'edición', 'grupos' => 'grupo'][$tipo])
    <div class="gestion-toolbar">
        <p class="text-muted">{{ $registros->total() }} {{ $registros->total() === 1 ? 'registro' : 'registros' }} en esta institución</p>
        <a class="btn btn-primary" data-gestion-crear href="{{ route('gestion.'.$tipo.'.create', $institucion->id) }}"><x-icon name="plus" :size="18" />Crear {{ $singular }}</a>
    </div>
    <form method="GET" class="gestion-filtros">
        <div><label for="q">Buscar por nombre o clave</label><input id="q" name="q" value="{{ request('q') }}" maxlength="180"></div>
        <div><label for="estado">Estado</label><select id="estado" name="estado">
            <option value="">Todos</option>
            @foreach (['activa', 'borrador', 'publicado', 'abierta'] as $estado)<option @selected(request('estado') === $estado)>{{ $estado }}</option>@endforeach
            <option value="inactiva" @selected(request('estado') === 'inactiva')>Inactiva</option>
        </select></div>
        <button type="submit" class="btn btn-outline">Filtrar</button>
        <a class="btn btn-outline btn-limpiar" href="{{ route('gestion.'.$tipo.'.index', $institucion->id) }}"><x-icon name="broom" :size="18" />Limpiar</a>
    </form>
    <ul class="gestion-lista" @if ($tipo === 'grupos') id="listado-grupos" @endif>
        @forelse ($registros as $registro)
            <li class="surface-card gestion-registro">
                @php($nombreRegistro = $registro->nombre ?? $registro->titulo ?? $registro->clave ?? $registro->codigo)
                <div class="gestion-registro-cabecera">
                    <h2>{{ $nombreRegistro }}</h2>
                    <span class="gestion-estado" data-estado="{{ $registro->estado }}">{{ ucfirst($registro->estado) }}</span>
                </div>
                <div class="gestion-secundaria">
                @if ($tipo === 'categorias')<p>{{ $registro->descripcion ?: 'Sin descripción adicional.' }}</p>@endif
                @if ($tipo === 'cursos')<p>Categoría: {{ $registro->categoria->nombre }} · {{ \Illuminate\Support\Str::limit($registro->descripcion, 220) }}</p>@endif
                @if ($tipo === 'ediciones')
                    <p>Curso: {{ $registro->curso->titulo }} · {{ $registro->modalidad === 'autogestionado' ? 'Autogestionado virtual' : 'Acompañado virtual' }}</p>
                    <p>{{ $registro->fecha_inicio->format('d/m/Y') }} a {{ $registro->fecha_fin->format('d/m/Y') }} · {{ $registro->precio }} {{ $registro->moneda }}</p>
                @endif
                @if ($tipo === 'grupos')<p>Curso: {{ $registro->edicion->curso->titulo }} · Edición: {{ $registro->edicion->clave }} · Cupo: {{ $registro->cupo_maximo ?? 'Sin definir' }}</p>@endif
                <p class="gestion-identificador">Identificador: {{ $registro->id }}</p>
                </div>
                <div class="gestion-acciones" role="group" aria-label="Acciones de {{ $nombreRegistro }}">
                    @if ($tipo === 'cursos')
                        <a class="btn btn-outline" href="{{ route('gestion.contenido.curso', [$institucion->id, $registro->id]) }}"><x-icon name="layers" :size="18" />Contenido del curso</a>
                        @if (config('operacion.requisitos_documentales'))
                            <a class="btn btn-outline" href="{{ route('gestion.requisitos.curso', [$institucion, $registro]) }}">Requisitos</a>
                        @endif
                    @endif
                    <a class="btn btn-outline" href="{{ route('gestion.'.$tipo.'.show', [$institucion->id, $registro->id]) }}" aria-label="Ver detalles de {{ $nombreRegistro }}"><x-icon name="eye" :size="18" />Ver detalles</a>
                    @if ($puedeGestionarInscripciones)
                        <a class="btn btn-outline" href="{{ route('gestion.grupos.show', [$institucion->id, $registro->id]) }}#inscripciones-grupo" aria-label="Inscripciones de {{ $nombreRegistro }}">Inscripciones</a>
                    @endif
                    @if ($oferta->editable($tipo, $registro))
                        <a class="btn btn-primary" href="{{ route('gestion.'.$tipo.'.edit', [$institucion->id, $registro->id]) }}" aria-label="Editar {{ $nombreRegistro }}"><x-icon name="edit" :size="18" />Editar</a>
                    @endif
                    @if ($oferta->estadoDesactivable($tipo, $registro))
                        <a class="btn btn-outline" href="{{ route('gestion.'.$tipo.'.show', [$institucion->id, $registro->id]) }}#desactivar" aria-label="Desactivar {{ $nombreRegistro }}">Desactivar</a>
                    @endif
                    @if ($tipo !== 'categorias' && $registro->estado === 'borrador')
                        <form method="POST" action="{{ route('gestion.'.$tipo.'.publish', [$institucion->id, $registro->id]) }}">
                            @csrf
                            <button class="btn btn-outline" type="submit"><x-icon name="check" :size="18" />{{ ['cursos' => 'Publicar curso', 'ediciones' => 'Abrir edición', 'grupos' => 'Abrir grupo'][$tipo] }}</button>
                        </form>
                    @endif
                </div>
            </li>
        @empty
            <li class="gestion-registro">
                @if ($registros->total() > 0)
                    <p>La página solicitada está fuera del rango de resultados.</p>
                @elseif (request('q') || request('estado'))
                    <p>No hay registros que coincidan con la búsqueda o los filtros. Usa Limpiar para volver al listado completo.</p>
                @else
                    <p>Todavía no hay registros de este tipo en esta institución. Usa el botón Crear para añadir el primero.</p>
                @endif
                @if ($registros->currentPage() > $registros->lastPage())
                    <a class="btn btn-outline" href="{{ $registros->url(1) }}">Volver a la primera página</a>
                @endif
            </li>
        @endforelse
    </ul>
    @if ($registros->isNotEmpty())
        {{ $registros->links() }}
    @endif
@endsection
