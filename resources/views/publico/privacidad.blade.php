@extends('layouts.sitio-publico')

@section('titulo', 'Aviso de privacidad')

@section('contenido')
    <article class="container section-space" aria-labelledby="privacidad-titulo">
        <header class="section-heading">
            <h1 id="privacidad-titulo">Aviso de privacidad</h1>
            <p>El contenido del aviso de privacidad está pendiente de revisión y aprobación institucional.</p>
        </header>

        <a class="btn btn-outline" href="{{ route('inicio') }}">Volver al inicio</a>
    </article>
@endsection
