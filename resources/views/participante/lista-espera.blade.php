@extends('layouts.sitio-publico')
@section('titulo', 'Lista de espera')

@section('contenido')
    <section class="container catalogo-contenido" aria-labelledby="espera-titulo">
        <p><a href="{{ route('mis-cursos') }}">Volver a Mis cursos</a></p>
        <h1 id="espera-titulo">Lista de espera</h1>
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        @forelse ($solicitudes as $solicitud)
            <article class="surface-card">
                <h2>{{ $solicitud->grupo?->edicion?->curso?->titulo ?? 'Curso no disponible' }}</h2>
                <p>Grupo {{ $solicitud->grupo?->codigo ?? 'sin disponibilidad' }} · Posición asignada {{ $solicitud->posicion }}</p>
                <p>Estado: {{ $solicitud->estado === 'ofrecida' && $solicitud->oferta_vence_at?->isPast() ? 'vencida' : str_replace('_', ' ', $solicitud->estado) }}</p>
                @if ($solicitud->estado === 'ofrecida' && $solicitud->oferta_vence_at?->isFuture())
                    <p>Vence el {{ $solicitud->oferta_vence_at->format('d/m/Y H:i') }} {{ config('app.timezone') }}.</p>
                    <form method="POST" action="{{ route('lista-espera.decidir', $solicitud) }}" class="button-row">
                        @csrf
                        <button name="decision" value="aceptar" type="submit" class="btn btn-primary">Aceptar oferta</button>
                        <button name="decision" value="rechazar" type="submit" class="btn btn-outline">Rechazar oferta</button>
                    </form>
                @endif
            </article>
        @empty
            <p>Todavía no tienes solicitudes en la lista de espera.</p>
        @endforelse
        {{ $solicitudes->links() }}
    </section>
@endsection
