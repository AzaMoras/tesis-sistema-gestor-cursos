@extends('layouts.sitio-publico')
@section('titulo', 'Pago simulado')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
@endpush

@section('contenido')
    <section class="container catalogo-contenido" aria-labelledby="pago-titulo">
        <p><a href="{{ route('mis-cursos') }}">Volver a Mis cursos</a></p>
        <h1 id="pago-titulo">Pago simulado</h1>
        <p>{{ $inscripcion->grupo->edicion->curso->titulo }} · {{ $inscripcion->grupo->codigo }}</p>
        <dl class="edicion-datos">
            <div><dt>Importe simulado</dt><dd>{{ $inscripcion->precio_acordado }} {{ $inscripcion->grupo->edicion->moneda }}</dd></div>
            <div><dt>Inscripción</dt><dd>{{ str_replace('_', ' ', $inscripcion->estado) }}</dd></div>
            @if ($inscripcion->reserva_vence_at)
                <div><dt>Fin de la reserva</dt><dd>{{ $inscripcion->reserva_vence_at->format('d/m/Y H:i') }} {{ config('app.timezone') }}</dd></div>
            @endif
        </dl>
        <p>Esta operación registra una simulación. El acceso al aula requiere que la institución apruebe el pago mientras la reserva siga vigente.</p>
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        <h2>Historial de pagos simulados</h2>
        <ul>
            @forelse ($historial as $pago)
                <li>{{ $pago->monto }} {{ $pago->moneda }} · {{ $pago->estado }}</li>
            @empty
                <li>Todavía no hay registros de pago.</li>
            @endforelse
        </ul>
        @if ($inscripcion->estado === 'pendiente_pago' && $inscripcion->reserva_vence_at?->isFuture()
            && ! $historial->whereIn('estado', ['pendiente', 'verificado'])->isNotEmpty())
            <form method="POST" action="{{ route('pagos.simulados.registrar', $inscripcion) }}" class="auth-form">
                @csrf
                <input type="hidden" name="referencia" value="{{ $referencia }}">
                <label><input type="checkbox" name="confirmacion" value="1" required> Confirmo el registro sin cargo monetario.</label>
                <button class="btn btn-primary" type="submit">Registrar pago simulado</button>
            </form>
        @endif
    </section>
@endsection
