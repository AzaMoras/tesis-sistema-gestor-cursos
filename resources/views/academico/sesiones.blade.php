@extends('layouts.sitio-publico')
@section('titulo', 'Sesiones virtuales')
@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/academico.css') }}">
    <link rel="stylesheet" href="{{ asset('css/auth.css') }}">
    <link rel="stylesheet" href="{{ asset('css/gestion.css') }}">
@endpush
@section('contenido')
    <div class="container gestion academico">
        <h1>Sesiones virtuales · {{ $grupo->codigo }}</h1>
        <p>{{ $grupo->edicion->curso->titulo }} · Hora de Ciudad de México.</p>
        <nav class="gestion-nav" aria-label="Navegación de sesiones">
            @if ($gestionaGrupo)<a href="{{ route('gestion.grupos.show', [$institucion, $grupo->id]) }}">Grupo</a>@endif
            @if ($personal && $asistencia)<a href="{{ route('asistencia.institucional', ['institucion' => $institucion]) }}">Asistencia institucional</a>@endif
            @if ($responsable)<a href="{{ route('agenda.show', $institucion) }}">Mi agenda</a>@endif
            @isset($sesion)<a href="{{ route('sesiones.index', [$institucion, $grupo->id]) }}">Sesiones del grupo</a>@endisset
        </nav>
        @if ($errors->any())
            <div role="alert" class="auth-errors"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        @isset($sesion)
            <section class="surface-card gestion-registro" aria-label="Detalle de la sesión">
                <x-sesion-virtual :sesion="$sesion" :mostrar-enlace="$mostrarEnlace" :nivel-encabezado="2" />
                <p>Responsable: {{ $sesion->instructor?->usuario?->name ?? 'Sin identificar' }}</p>
                @if ($motivo)<p>Motivo de cancelación: {{ $motivo }}</p>@endif
            </section>
            @if ($puedeGestionar && $sesion->estado === 'programada')
                @if ($sesion->inicio_at->isFuture())
                    @include('academico.formulario-sesion')
                    @if ($gestionaGrupo && $candidatos->isNotEmpty())
                        <form class="auth-form" method="POST" action="{{ route('sesiones.transferir', [$institucion, $grupo->id, $sesion->id]) }}">
                            @csrf
                            <label for="receptor">Instructor receptor</label>
                            <select id="receptor" name="instructor_id" required>
                                <option value="">Selecciona un instructor</option>
                                @foreach ($candidatos as $candidato)<option value="{{ $candidato->id }}">{{ $candidato->usuario->name }}</option>@endforeach
                            </select>
                            <label for="motivo-transferencia">Motivo de transferencia</label>
                            <textarea id="motivo-transferencia" name="motivo" required maxlength="500"></textarea>
                            <button class="btn btn-outline" type="submit">Transferir sesión</button>
                        </form>
                    @endif
                @endif
                <form class="auth-form" method="POST" action="{{ route('sesiones.cancelar', [$institucion, $grupo->id, $sesion->id]) }}">
                    @csrf
                    <label for="motivo-cancelacion">Motivo de cancelación</label>
                    <textarea id="motivo-cancelacion" name="motivo" required maxlength="500"></textarea>
                    <button class="btn btn-outline" type="submit">Cancelar sesión</button>
                </form>
                @if ($sesion->fin_at->lte(now()))
                    <form method="POST" action="{{ route('sesiones.realizar', [$institucion, $grupo->id, $sesion->id]) }}">
                        @csrf
                        <button class="btn btn-primary" type="submit">Marcar como realizada</button>
                    </form>
                @endif
            @endif
            @if ($puedeRegistrar && $sesion->inicio_at->lte(now()) && in_array($sesion->estado, ['programada', 'realizada'], true))
                <section aria-labelledby="titulo-asistencia">
                    <h2 id="titulo-asistencia">Asistencia</h2>
                    <ul class="gestion-lista">
                        @forelse ($inscripciones as $inscripcion)
                            @php
                                $registroAsistencia = $inscripcion->asistencias->first();
                                $errorFila = session('inscripcion_asistencia_error') === $inscripcion->id
                                    ? $errors->asistenciaFila->first('inscripcion_id') : null;
                            @endphp
                            <li id="asistencia-{{ $inscripcion->id }}" class="surface-card gestion-registro" tabindex="-1">
                                <p>{{ $inscripcion->participante?->usuario?->name }} · Inscripción {{ $inscripcion->id }}</p>
                                @if ($errorFila)
                                    <p id="error-asistencia-{{ $inscripcion->id }}" class="auth-errors" role="alert">{{ $errorFila }}</p>
                                @endif
                                <form class="auth-form" method="POST" action="{{ route($registroAsistencia ? 'sesiones.asistencia.corregir' : 'sesiones.asistencia', [$institucion, $grupo->id, $sesion->id, 'pagina_asistencia' => $inscripciones->currentPage()]) }}">
                                    @csrf
                                    <input type="hidden" name="inscripcion_id" value="{{ $inscripcion->id }}">
                                    <label for="estado-asistencia-{{ $inscripcion->id }}">Estado de asistencia</label>
                                    <select id="estado-asistencia-{{ $inscripcion->id }}" name="estado" required @if ($errorFila) aria-describedby="error-asistencia-{{ $inscripcion->id }}" @endif>
                                        <option value="">Selecciona un estado</option>
                                        @foreach (\App\Services\AsistenciaVirtualService::ESTADOS as $estado)
                                            <option value="{{ $estado }}" @selected($estado === $registroAsistencia?->estado)>{{ ucfirst($estado) }}</option>
                                        @endforeach
                                    </select>
                                    @if ($registroAsistencia)
                                        <label for="motivo-asistencia-{{ $inscripcion->id }}">Motivo de corrección</label>
                                        <textarea id="motivo-asistencia-{{ $inscripcion->id }}" name="motivo" required maxlength="500"></textarea>
                                    @endif
                                    <button class="btn btn-outline" type="submit">{{ $registroAsistencia ? 'Corregir asistencia' : 'Registrar asistencia' }}</button>
                                </form>
                            </li>
                        @empty
                            <li>No hay inscripciones en este grupo.</li>
                        @endforelse
                    </ul>
                    {{ $inscripciones->links() }}
                </section>
            @endif
        @else
            @if ($puedeGestionar && (! $gestionaGrupo || $candidatos->isNotEmpty()))
                @include('academico.formulario-sesion')
            @elseif ($gestionaGrupo)
                <p>Asigna un instructor elegible para programar una sesión.</p>
            @endif
            <form class="gestion-filtros" method="GET">
                <div><label for="q">Buscar por título</label><input id="q" name="q" maxlength="180" value="{{ $filtros['q'] ?? '' }}"></div>
                <div><label for="estado-sesion">Estado</label><select id="estado-sesion" name="estado">
                    <option value="">Todos</option>
                    @foreach (\App\Models\Sesion::ESTADOS as $estado => $etiqueta)
                        <option value="{{ $estado }}" @selected(($filtros['estado'] ?? null) === $estado)>{{ $etiqueta }}</option>
                    @endforeach
                </select></div>
                <button class="btn btn-outline" type="submit">Filtrar</button>
            </form>
            <ul class="gestion-lista">
                @forelse ($sesionesGrupo as $registro)
                    <li class="surface-card gestion-registro">
                        <x-sesion-virtual :sesion="$registro" :mostrar-enlace="false" :nivel-encabezado="2" />
                        <a class="btn btn-outline" href="{{ route('sesiones.detalle', [$institucion, $grupo->id, $registro->id]) }}">Ver detalle</a>
                    </li>
                @empty
                    <li>No hay sesiones para mostrar.</li>
                @endforelse
            </ul>
            {{ $sesionesGrupo->links() }}
        @endisset
    </div>
@endsection
