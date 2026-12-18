<section id="inscripciones-grupo" aria-labelledby="inscripciones-grupo-titulo">
    <h2 id="inscripciones-grupo-titulo">Inscripciones del grupo</h2>
    <form method="GET" class="gestion-filtros" action="{{ route('gestion.grupos.show', [$institucion->id, $registro->id]) }}#inscripciones-grupo">
        <div>
            <label for="buscar-participante">Buscar por nombre</label>
            <input id="buscar-participante" type="search" name="q" value="{{ $filtrosInscripcion['q'] ?? '' }}" maxlength="180">
        </div>
        <div>
            <label for="estado-inscripcion">Estado</label>
            <select id="estado-inscripcion" name="estado">
                <option value="">Todos</option>
                @foreach ($estadosInscripcion as $clave => $etiqueta)
                    <option value="{{ $clave }}" @selected(($filtrosInscripcion['estado'] ?? '') === $clave)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary">Filtrar</button>
    </form>
    @if ($inscripcionesGrupo->isEmpty())
        <p role="status">{{ $inscripcionesGrupo->currentPage() > 1 ? 'No hay inscripciones en esta página.' : 'No hay inscripciones que coincidan con los filtros.' }}</p>
        @if ($inscripcionesGrupo->currentPage() > 1)
            <a class="btn btn-outline" href="{{ $inscripcionesGrupo->url(1) }}">Volver a la primera página</a>
        @endif
    @else
        <ul class="gestion-lista">
            @foreach ($inscripcionesGrupo as $inscripcion)
                @php($nombre = $inscripcion->participante?->usuario?->name ?? 'Participante no disponible')
                <li class="gestion-registro">
                    <div class="gestion-registro-cabecera">
                        <h3>{{ $nombre }}</h3>
                        <span class="gestion-estado">{{ $estadosInscripcion[$inscripcion->estado] ?? 'Estado sin identificar' }}</span>
                    </div>
                    @if ($inscripcion->fecha_cancelacion)
                        <p class="text-muted">Cancelada el {{ $inscripcion->fecha_cancelacion->format('d/m/Y H:i') }} ({{ config('app.timezone') }}).</p>
                    @endif
                    @if ($inscripcion->estado === 'confirmada' && $inscripcion->acceso_inicia_at === null && $registro->edicion->tipo_vigencia)
                        <form method="POST" action="{{ route('gestion.inscripciones.activar-acceso', [$institucion->id, $registro->id, $inscripcion->id]) }}">
                            @csrf
                            <button class="btn btn-outline" type="submit">Activar acceso académico</button>
                        </form>
                    @endif
                    @if (in_array($inscripcion->id, $cancelables, true))
                        <a class="btn btn-outline" href="{{ route('gestion.grupos.inscripciones.cancelar', [$institucion->id, $registro->id, $inscripcion->id]) }}"
                            aria-label="Cancelar inscripción de {{ $nombre }}">Cancelar inscripción</a>
                    @endif
                    @if ($inscripcion->estado === 'confirmada' && $registro->edicion->calificacion_minima !== null && $puedeEmitirConstancia)
                        <form method="POST" action="{{ route('gestion.inscripciones.constancia', [$institucion->id, $registro->id, $inscripcion->id]) }}">
                            @csrf
                            <button class="btn btn-outline" type="submit">Emitir constancia interna</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if ($inscripcionesGrupo->isNotEmpty() && $inscripcionesGrupo->hasPages())
        <nav class="gestion-toolbar" aria-label="Paginación de inscripciones del grupo">
            @if ($inscripcionesGrupo->previousPageUrl())<a class="btn btn-outline" href="{{ $inscripcionesGrupo->previousPageUrl() }}" rel="prev">Anterior</a>@endif
            <span>Página {{ $inscripcionesGrupo->currentPage() }} de {{ $inscripcionesGrupo->lastPage() }}</span>
            @if ($inscripcionesGrupo->hasMorePages())<a class="btn btn-outline" href="{{ $inscripcionesGrupo->nextPageUrl() }}" rel="next">Siguiente</a>@endif
        </nav>
    @endif
</section>
