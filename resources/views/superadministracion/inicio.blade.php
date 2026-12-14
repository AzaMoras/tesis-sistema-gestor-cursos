@extends('superadministracion.base')
@section('encabezado', 'Administración global')

@section('gestion')
    <dl class="panel-indicadores panel-indicadores-globales" aria-label="Indicadores de Aula Verde">
        @foreach ($indicadores as [$etiqueta, $total, $icono])
            <div class="panel-tarjeta panel-indicador">
                <dt>{{ $etiqueta }}</dt>
                <dd>{{ number_format($total) }}</dd>
                <span class="panel-marca"><x-icon :name="$icono" /></span>
            </div>
        @endforeach
    </dl>
    <section class="panel-bloque" aria-labelledby="actividad-global">
        <div class="panel-subcabecera">
            <h2 id="actividad-global">Actividad global reciente</h2>
            <a class="panel-enlace-secundario" href="{{ route('superadministracion.historial') }}">Ver bitácora <x-icon name="arrow-right" :size="16" /></a>
        </div>
        @include('superadministracion.tabla-bitacora', ['conDetalles' => false])
    </section>
@endsection
