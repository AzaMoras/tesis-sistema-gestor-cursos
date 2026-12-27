@extends('layouts.sitio-publico')
@section('titulo', 'Evidencias de inscripción')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
@endpush

@section('contenido')
    <section class="container catalogo-contenido" aria-labelledby="evidencias-titulo">
        <p><a href="{{ route('cursos.show', $curso) }}">Volver al curso</a></p>
        <h1 id="evidencias-titulo">Evidencias de inscripción</h1>
        <p>{{ $curso->titulo }}</p>
        <p>Adjunta un archivo PDF, JPG o PNG de hasta 5 MB por requisito. El archivo queda en almacenamiento privado.</p>
        @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())<ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
        @forelse ($requisitos as $requisito)
            @php($historial = $evidencias->get($requisito->id, collect()))
            <article class="surface-card">
                <h2>{{ $requisito->nombre }}</h2>
                <p>{{ $requisito->descripcion }}</p>
                @if ($historial->isNotEmpty())
                    <ul>
                        @foreach ($historial as $item)
                            <li>{{ ucfirst($item->estado) }} · {{ $item->created_at->format('d/m/Y H:i') }} {{ config('app.timezone') }}
                                @if ($item->motivo_revision)<p>{{ $item->motivo_revision }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($historial->isEmpty() || $historial->first()->estado === 'rechazado')
                    <form action="{{ route('requisitos.entregar', [$curso, $requisito]) }}" method="POST" enctype="multipart/form-data" class="auth-form">
                        @csrf
                        <label for="evidencia-{{ $requisito->id }}">Archivo de evidencia</label>
                        <input id="evidencia-{{ $requisito->id }}" type="file" name="evidencia" accept="application/pdf,image/jpeg,image/png" required>
                        <button type="submit" class="btn btn-primary">Entregar evidencia</button>
                    </form>
                @endif
            </article>
        @empty
            <p>Este curso no solicita evidencias documentales.</p>
        @endforelse
    </section>
@endsection
