@extends('gestion.base')
@section('encabezado', 'Evidencias de requisitos')

@section('gestion')
    <form method="GET" class="gestion-filtros">
        <div>
            <label for="estado">Estado</label>
            <select name="estado" id="estado">
                @foreach (['pendiente', 'validado', 'rechazado'] as $valor)
                    <option value="{{ $valor }}" @selected($estado === $valor)>{{ ucfirst($valor) }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-outline">Filtrar</button>
    </form>
    <ul class="gestion-lista">
        @forelse ($evidencias as $evidencia)
            <li class="surface-card gestion-registro">
                <h2>{{ $evidencia->requisito->nombre }}</h2>
                <p>{{ $evidencia->curso->titulo }} · Participante {{ $evidencia->participante_id }}</p>
                <p>{{ ucfirst($evidencia->estado) }}</p>
                <p><a href="{{ route('gestion.requisitos.archivo', [$institucion, $evidencia]) }}">Descargar archivo {{ strtoupper($evidencia->formato) }}</a></p>
                @if ($evidencia->estado === 'pendiente')
                    <form method="POST" action="{{ route('gestion.requisitos.revision', [$institucion, $evidencia]) }}" class="auth-form">
                        @csrf
                        <label for="motivo-{{ $evidencia->id }}">Motivo de la decisión</label>
                        <textarea id="motivo-{{ $evidencia->id }}" name="motivo" rows="3" maxlength="4000" required></textarea>
                        <label><input type="checkbox" name="confirmacion" value="1" required> Confirmo la revisión.</label>
                        <div class="button-row">
                            <button type="submit" name="estado" value="validado" class="btn btn-primary">Aprobar evidencia</button>
                            <button type="submit" name="estado" value="rechazado" class="btn btn-outline">Rechazar evidencia</button>
                        </div>
                    </form>
                @elseif ($evidencia->motivo_revision)
                    <p>{{ $evidencia->motivo_revision }}</p>
                @endif
            </li>
        @empty
            <li>No hay evidencias con el estado seleccionado.</li>
        @endforelse
    </ul>
    {{ $evidencias->links() }}
@endsection
