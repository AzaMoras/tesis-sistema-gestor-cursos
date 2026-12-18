@extends('gestion.base')
@section('encabezado', 'Requisitos del curso')

@section('gestion')
    <h2>{{ $curso->titulo }}</h2>
    <ul>
        @forelse ($curso->requisitos as $requisito)
            <li>{{ $requisito->nombre }} · {{ $requisito->pivot->obligatorio ? 'Obligatorio' : 'Opcional' }}</li>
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
        <label for="requiere_documento">Solicita evidencia documental</label>
        <select name="requiere_documento" id="requiere_documento">
            <option value="1" @selected(old('requiere_documento', '1') === '1')>Sí</option>
            <option value="0" @selected(old('requiere_documento') === '0')>No, es informativo</option>
        </select>
        <p>Solicita únicamente evidencias necesarias para este curso. Los requisitos informativos no bloquean la inscripción.</p>
        <button type="submit" class="btn btn-primary">Agregar requisito</button>
    </form>
@endsection
