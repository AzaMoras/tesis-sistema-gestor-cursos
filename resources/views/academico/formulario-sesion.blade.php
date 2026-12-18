@php
    $editando = isset($sesion);
    $ruta = $editando ? route('sesiones.editar', [$institucion, $grupo->id, $sesion->id]) : route('sesiones.programar', [$institucion, $grupo->id]);
    $zona = \App\Models\Sesion::ZONA_HORARIA;
@endphp
<form method="POST" action="{{ $ruta }}" class="auth-form">
    @csrf
    <fieldset>
        <legend>{{ $editando ? 'Modificar sesión programada' : 'Programar sesión' }}</legend>
        @if (! $editando && $gestionaGrupo)
            <label for="responsable">Instructor responsable</label>
            <select name="instructor_id" id="responsable" required>
                <option value="">Selecciona un instructor</option>
                @foreach ($candidatos as $candidato)
                    <option value="{{ $candidato->id }}" @selected(old('instructor_id') == $candidato->id)>{{ $candidato->usuario->name }}</option>
                @endforeach
            </select>
        @endif
        <label for="titulo-sesion">Título</label>
        <input id="titulo-sesion" name="titulo" value="{{ old('titulo', $sesion->titulo ?? '') }}" required maxlength="180">
        <p id="ayuda-fecha">Escribe el año con cuatro dígitos.</p>
        <label for="inicio-sesion">Inicio</label>
        <input id="inicio-sesion" name="inicio_at" type="datetime-local" max="9999-12-31T23:59" aria-describedby="ayuda-fecha" value="{{ old('inicio_at', isset($sesion) ? $sesion->inicio_at->copy()->setTimezone($zona)->format('Y-m-d\TH:i') : '') }}" required>
        <label for="fin-sesion">Fin</label>
        <input id="fin-sesion" name="fin_at" type="datetime-local" max="9999-12-31T23:59" aria-describedby="ayuda-fecha" value="{{ old('fin_at', isset($sesion) ? $sesion->fin_at->copy()->setTimezone($zona)->format('Y-m-d\TH:i') : '') }}" required>
        <label for="enlace-sesion">{{ $editando ? 'Nuevo enlace HTTPS (opcional)' : 'Enlace HTTPS (opcional)' }}</label>
        <input id="enlace-sesion" name="enlace_virtual" type="url" maxlength="500">
        @if ($editando && $sesion->enlaceDeReunion())<label class="retirar-enlace"><input name="quitar_enlace" type="checkbox" value="1"> Retirar el enlace actual</label>@endif
        <button class="btn btn-primary" type="submit">{{ $editando ? 'Guardar cambios' : 'Programar sesión' }}</button>
    </fieldset>
</form>
