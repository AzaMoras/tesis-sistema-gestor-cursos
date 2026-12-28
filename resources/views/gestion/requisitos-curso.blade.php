@extends('gestion.base')
@section('encabezado', 'Requisitos del curso')

@section('gestion')
    <h2>{{ $curso->titulo }}</h2>
    <ul>
        @forelse ($curso->requisitos as $requisito)
            <li>
                {{ $requisito->nombre }} · {{ $requisito->pivot->obligatorio ? 'Obligatorio' : 'Opcional' }}
                @if ($requisito->internos->isNotEmpty())
                    <p>Basta con acreditar una de estas alternativas.</p>
                    @foreach ($requisito->internos as $alternativa)
                        @php($edicionOrigen = $alternativa->grupo?->edicion)
                        @continue(! $edicionOrigen?->curso)
                        <h3>{{ $edicionOrigen->curso->titulo }} · {{ $edicionOrigen->clave }} · Grupo {{ $alternativa->grupo->codigo }}</h3>
                        <p>{{ $alternativa->modulo?->titulo ?? 'Curso completo' }}</p>
                        <ul>
                            @foreach ($alternativa->versiones->groupBy('actividad_id') as $versionesAceptadas)
                                <li>{{ $versionesAceptadas->first()->actividad?->titulo }} · Revisiones {{ $versionesAceptadas->pluck('id')->join(', ') }}</li>
                            @endforeach
                        </ul>
                        @if ($requisito->cursos_count === 1 && $curso->estado !== 'inactiva')
                            @php($disponibles = $alternativa->versiones->pluck('actividad_id')->unique()
                                ->flatMap(fn ($id) => $revisiones->get($id, collect()))
                                ->whereNotIn('id', $alternativa->versiones->modelKeys()))
                            @if ($disponibles->isNotEmpty())
                                <form method="POST" class="auth-form" action="{{ route('gestion.requisitos.alternativas.versiones', [$institucion, $curso, $requisito, $alternativa]) }}">
                                    @csrf
                                    <fieldset>
                                        <legend>Revisiones compatibles adicionales</legend>
                                        @foreach ($disponibles as $version)
                                            <label>
                                                <input type="checkbox" name="actividad_version_ids[]" value="{{ $version->id }}">
                                                {{ $alternativa->versiones->firstWhere('actividad_id', $version->actividad_id)->actividad->titulo }}
                                                · Revisión {{ $version->id }} · {{ $version->publicada_at->format('d/m/Y') }}
                                            </label>
                                        @endforeach
                                    </fieldset>
                                    <label for="motivo-versiones-{{ $alternativa->id }}">Motivo de compatibilidad</label>
                                    <textarea id="motivo-versiones-{{ $alternativa->id }}" name="motivo" maxlength="4000" rows="2" required></textarea>
                                    <button type="submit" class="btn btn-outline">Autorizar revisiones seleccionadas</button>
                                </form>
                            @endif
                        @endif
                    @endforeach
                    @if ($requisito->cursos_count === 1 && $curso->estado !== 'inactiva')
                        <form method="POST" class="auth-form" action="{{ route('gestion.requisitos.alternativas.agregar', [$institucion, $curso, $requisito]) }}">
                            @csrf
                            <fieldset>
                                <legend>Añadir alternativa de acreditación</legend>
                                @include('gestion.origen-requisito-interno', ['prefijo' => 'requisito-'.$requisito->id, 'obligarGrupo' => true])
                            </fieldset>
                            <label for="motivo-alternativa-{{ $requisito->id }}">Motivo de la alternativa</label>
                            <textarea id="motivo-alternativa-{{ $requisito->id }}" name="motivo" maxlength="4000" rows="2" required></textarea>
                            <button type="submit" class="btn btn-outline">Autorizar alternativa</button>
                        </form>
                    @elseif ($requisito->cursos_count > 1)
                        <p>Este requisito se comparte entre cursos y conserva su configuración.</p>
                    @endif
                @endif
            </li>
        @empty
            <li>Este curso no tiene requisitos.</li>
        @endforelse
    </ul>
    <form method="POST" class="auth-form" action="{{ route('gestion.requisitos.agregar', [$institucion, $curso]) }}">
        @csrf
        <label for="nombre">Nombre del requisito académico</label>
        <input id="nombre" name="nombre" value="{{ old('nombre') }}" maxlength="160" required>
        <label for="descripcion">Descripción y evidencia pertinente</label>
        <textarea id="descripcion" name="descripcion" maxlength="4000" rows="3" required>{{ old('descripcion') }}</textarea>
        <label for="obligatorio">Obligatorio para inscribirse</label>
        <select name="obligatorio" id="obligatorio">
            <option value="1" @selected(old('obligatorio', '1') === '1')>Sí</option>
            <option value="0" @selected(old('obligatorio') === '0')>No</option>
        </select>
        @if (config('operacion.requisitos_documentales'))
            <label for="requiere_documento">Solicita evidencia documental</label>
            <select name="requiere_documento" id="requiere_documento">
                <option value="1" @selected(in_array(old('requiere_documento', '1'), [1, '1'], true))>Sí</option>
                <option value="0" @selected(in_array(old('requiere_documento'), [0, '0'], true))>No</option>
            </select>
        @else
            <input type="hidden" name="requiere_documento" value="0">
        @endif
        <fieldset>
            <legend>Acreditación interna</legend>
            @include('gestion.origen-requisito-interno', ['prefijo' => 'nuevo-requisito', 'obligarGrupo' => false])
            <p>Para exigir una acreditación interna, selecciona el grupo y elige «No» en evidencia documental si aparece esa opción. Se fijarán las revisiones publicadas al guardar.</p>
        </fieldset>
        <button type="submit" class="btn btn-primary">Agregar requisito</button>
    </form>
@endsection
