<label for="{{ $prefijo }}-grupo">Grupo de origen</label>
<select name="grupo_origen_id" id="{{ $prefijo }}-grupo" @required($obligarGrupo)>
    <option value="">{{ $obligarGrupo ? 'Selecciona un grupo' : 'Sin acreditación interna' }}</option>
    @foreach ($gruposOrigen as $grupo)
        <option value="{{ $grupo->id }}" @selected(in_array(old('grupo_origen_id'), [$grupo->id, (string) $grupo->id], true))>
            {{ $grupo->edicion->curso->titulo }} · {{ $grupo->edicion->clave }} · {{ $grupo->codigo }}
        </option>
    @endforeach
</select>
<label for="{{ $prefijo }}-modulo">Módulo de origen</label>
<select name="modulo_origen_id" id="{{ $prefijo }}-modulo">
    <option value="">Curso completo</option>
    @foreach ($gruposOrigen->pluck('edicion.curso')->unique('id') as $origen)
        <optgroup label="{{ $origen->titulo }}">
            @foreach ($origen->modulos as $modulo)
                <option value="{{ $modulo->id }}" @selected(in_array(old('modulo_origen_id'), [$modulo->id, (string) $modulo->id], true))>{{ $modulo->titulo }}</option>
            @endforeach
        </optgroup>
    @endforeach
</select>
