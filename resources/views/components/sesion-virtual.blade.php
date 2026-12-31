@props(['sesion', 'mostrarGrupo' => false, 'mostrarEnlace' => true, 'nivelEncabezado' => 3])

@php
    $zona = \App\Models\Sesion::ZONA_HORARIA;
    $inicio = $sesion->inicio_at->copy()->setTimezone($zona);
    $fin = $sesion->fin_at->copy()->setTimezone($zona);
    $enlace = $mostrarEnlace ? $sesion->enlaceDeReunion() : null;
@endphp
<div class="sesion-virtual">
    @if ($nivelEncabezado === 2)
        <h2>{{ $sesion->titulo }}</h2>
    @else
        <h3>{{ $sesion->titulo }}</h3>
    @endif
    @if ($mostrarGrupo)
        <p>{{ $sesion->grupo?->edicion?->curso?->titulo }} · {{ $sesion->grupo?->codigo }}</p>
    @endif
    <p class="estado-sesion">{{ \App\Models\Sesion::ESTADOS[$sesion->estado] }}</p>
    <p class="horario-sesion">
        <span>Inicio <time datetime="{{ $inicio->toIso8601String() }}">{{ $inicio->format('d/m/Y H:i') }}</time></span>
        <span>Fin <time datetime="{{ $fin->toIso8601String() }}">{{ $fin->format('d/m/Y H:i') }}</time></span>
    </p>
    @if ($enlace)
        <a class="btn btn-primary" href="{{ $enlace }}" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer" aria-label="Abrir reunión de {{ $sesion->titulo }} en una pestaña nueva">Abrir reunión</a>
    @endif
</div>
