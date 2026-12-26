@extends('gestion.base')
@section('encabezado', 'Pagos simulados')

@section('gestion')
    <form method="GET" action="{{ route('gestion.pagos-simulados', $institucion) }}" class="gestion-filtros">
        <div>
            <label for="estado">Estado</label>
            <select name="estado" id="estado">
                @foreach (['pendiente', 'verificado', 'rechazado'] as $opcion)
                    <option value="{{ $opcion }}" @selected($estado === $opcion)>{{ ucfirst($opcion) }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn btn-outline" type="submit">Filtrar</button>
    </form>
    <ul class="gestion-lista">
        @forelse ($pagos as $pago)
            <li class="surface-card gestion-registro">
                <h2>{{ $pago->inscripcion->grupo->edicion->curso->titulo }}</h2>
                <p>Grupo {{ $pago->inscripcion->grupo->codigo }} · Inscripción {{ $pago->inscripcion_id }}</p>
                <p>{{ $pago->monto }} {{ $pago->moneda }} · {{ ucfirst($pago->estado) }}</p>
                @if ($pago->estado === 'pendiente')
                    <form method="POST" class="auth-form" action="{{ route('gestion.pagos-simulados.revisar', [$institucion, $pago]) }}">
                        @csrf
                        <label for="motivo-{{ $pago->id }}">Motivo de la revisión</label>
                        <textarea id="motivo-{{ $pago->id }}" name="motivo" rows="3" maxlength="4000" required></textarea>
                        <label><input type="checkbox" name="confirmacion" value="1" required> Confirmo esta decisión.</label>
                        <div class="button-row">
                            <button class="btn btn-primary" type="submit" name="decision" value="aprobar">Aprobar y confirmar inscripción</button>
                            <button class="btn btn-outline" type="submit" name="decision" value="rechazar">Rechazar pago</button>
                        </div>
                    </form>
                @endif
            </li>
        @empty
            <li class="gestion-registro">No hay pagos simulados con el estado seleccionado.</li>
        @endforelse
    </ul>
    {{ $pagos->links() }}
@endsection
