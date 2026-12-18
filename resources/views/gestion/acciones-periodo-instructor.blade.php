@if ($periodo && $instructor?->user_id != auth()->id())
    <form method="POST" class="auth-form" action="{{ route('gestion.grupos.instructores.finalizar', [$institucion->id, $registro->id, $periodo->id]) }}">
        @csrf
        <label for="finalizar-{{ $periodo->id }}">Motivo de finalización</label>
        <textarea id="finalizar-{{ $periodo->id }}" name="motivo_finalizacion" rows="2" maxlength="500" required></textarea>
        <button type="submit" class="btn btn-outline" aria-label="Finalizar asignación de {{ $instructor?->usuario?->name ?? 'instructor '.$periodo->instructor_id }}">Finalizar asignación</button>
    </form>
    <a class="btn btn-outline" href="{{ route('gestion.grupos.show', [$institucion->id, $registro->id, 'sustituir' => $periodo->id]) }}#instructores-grupo">Elegir sustituto</a>
@endif
