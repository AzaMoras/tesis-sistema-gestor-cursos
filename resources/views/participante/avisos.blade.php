@extends('layouts.sitio-publico')
@section('titulo', 'Avisos académicos')
@section('contenido')
    <div class="container catalogo-contenido">
        <p><a href="{{ route('mis-cursos') }}">Mis cursos</a></p>
        <h1>Avisos académicos</h1>
        <ul>
            @forelse ($avisos as $aviso)
                <li>
                    <p>{{ $aviso->data['mensaje'] }} · {{ $aviso->created_at->format('d/m/Y H:i') }}</p>
                    <a href="{{ route('aula.actividades', $aviso->data['inscripcion']) }}">Consultar el expediente</a>
                    @if ($aviso->unread())
                        <form method="POST" action="{{ route('avisos.leer', $aviso->id) }}">
                            @csrf
                            <button class="btn btn-outline" type="submit">Marcar como leído</button>
                        </form>
                    @endif
                </li>
            @empty
                <li>Aún no tienes avisos académicos.</li>
            @endforelse
        </ul>
        {{ $avisos->links() }}
    </div>
@endsection
