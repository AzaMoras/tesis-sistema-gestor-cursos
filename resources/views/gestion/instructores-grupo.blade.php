@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/academico.css') }}">
@endpush
<section class="academico" id="instructores-grupo" aria-labelledby="titulo-instructores-grupo">
    <h2 id="titulo-instructores-grupo">Instructores del grupo</h2>
    <a class="btn btn-outline" href="{{ route('sesiones.index', [$institucion->id, $registro->id]) }}">Sesiones virtuales del grupo</a>
    @if ($periodoASustituir)
        <p>Elige a quien sustituirá a {{ $periodoASustituir->instructor?->usuario?->name ?? 'la persona asignada' }}.</p>
        <a class="btn btn-outline" href="{{ route('gestion.grupos.show', [$institucion->id, $registro->id, 'instructores' => 'asignados']) }}#instructores-grupo">Volver a asignaciones vigentes</a>
    @endif
    <form method="GET" action="{{ route('gestion.grupos.show', [$institucion->id, $registro->id]) }}#instructores-grupo" class="gestion-filtros">
        @if ($periodoASustituir)
            <input type="hidden" name="sustituir" value="{{ $periodoASustituir->id }}">
        @endif
        <div>
            <label for="nombre_instructor">Buscar por nombre</label>
            <input id="nombre_instructor" name="nombre_instructor" value="{{ $filtrosInstructores['nombre_instructor'] ?? '' }}" maxlength="180">
        </div>
        <div>
            <label for="filtro_instructores">Mostrar</label>
            <select id="filtro_instructores" name="instructores">
                <option value="elegibles">Elegibles sin asignación</option>
                <option value="asignados" @selected(($filtrosInstructores['instructores'] ?? null) === 'asignados')>Asignados al grupo</option>
                <option value="historial" @selected($historialInstructores !== null)>Historial de asignaciones</option>
            </select>
        </div>
        <button type="submit" class="btn btn-outline">Filtrar</button>
    </form>
    @if ($historialInstructores !== null)
        <ul class="gestion-lista">
            @forelse ($historialInstructores as $periodo)
                <li class="surface-card gestion-registro">
                    <strong>{{ $periodo->instructor?->usuario?->name ?? 'Instructor '.$periodo->instructor_id }}</strong>
                    <p>Inicio: {{ $periodo->fecha_asignacion->utc()->format('d/m/Y H:i:s') }} UTC</p>
                    @if ($periodo->finalizada_at)
                        <p>Fin: {{ $periodo->finalizada_at->utc()->format('d/m/Y H:i:s') }} UTC</p>
                        <p>Finalizó: {{ $periodo->finalizador?->name ?? 'Sin identificar' }}</p>
                        <p>Motivo: {{ $periodo->motivo_finalizacion }}</p>
                    @else
                        <p>Vigente</p>
                        @include('gestion.acciones-periodo-instructor', ['instructor' => $periodo->instructor])
                    @endif
                </li>
            @empty
                <li>No hay períodos que coincidan con los filtros.</li>
            @endforelse
        </ul>
        {{ $historialInstructores->links() }}
    @else
    <ul class="gestion-lista">
        @forelse ($instructoresGrupo as $instructor)
            <li class="surface-card gestion-registro">
                <strong>{{ $instructor->usuario?->name }}</strong>
                <span>{{ $instructor->especialidad }}</span>
                @if (($filtrosInstructores['instructores'] ?? null) === 'asignados')
                    @include('gestion.acciones-periodo-instructor', ['periodo' => $instructor->grupos->first()?->pivot])
                @elseif ($instructor->usuario && $instructor->user_id != auth()->id())
                    <form method="POST" class="auth-form" action="{{ $periodoASustituir
                        ? route('gestion.grupos.instructores.sustituir', [$institucion->id, $registro->id, $periodoASustituir->id])
                        : route('gestion.grupos.instructores.store', [$institucion->id, $registro->id]) }}">
                        @csrf
                        <input type="hidden" name="instructor_id" value="{{ $instructor->id }}">
                        @if ($periodoASustituir)
                            <label for="sustituir-{{ $instructor->id }}">Motivo de sustitución</label>
                            <textarea id="sustituir-{{ $instructor->id }}" name="motivo_finalizacion" rows="2" maxlength="500" required></textarea>
                        @endif
                        <button type="submit" class="btn btn-outline" aria-label="{{ $periodoASustituir ? 'Sustituir por' : 'Asignar a' }} {{ $instructor->usuario->name }}">{{ $periodoASustituir ? 'Sustituir' : 'Asignar' }}</button>
                    </form>
                @endif
            </li>
        @empty
            <li>No hay instructores que coincidan con los filtros.</li>
        @endforelse
    </ul>
    {{ $instructoresGrupo->links() }}
    @endif
</section>
