@props(['curso', 'grupo', 'opcion', 'grupoConfirmado' => false])
@php
    $ayudaId = 'inscripcion-grupo-'.$grupo->id;
    $errorConfirmacionId = 'confirmacion-error-'.$grupo->id;
    $errorConfirmacion = $grupoConfirmado && $errors->has('confirmacion');
    $orientacionEnAviso = $grupoConfirmado && in_array($opcion['mensaje'], $errors->all(), true);
    $pago = $opcion['pago'] ?? false;
@endphp
<div class="inscripcion-gratuita">
    @if ($grupoConfirmado && $errors->any())
        <div class="catalogo-aviso inscripcion-error" id="inscripcion-aviso-{{ $grupo->id }}" role="alert">
            <p><strong>No se completó la inscripción</strong></p>
            <ul>
                @foreach ($errors->getMessages() as $campo => $mensajes)
                    <li @if ($campo === 'confirmacion') id="{{ $errorConfirmacionId }}" @endif>{{ implode(' ', $mensajes) }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @unless ($orientacionEnAviso)
        <p id="{{ $ayudaId }}" class="inscripcion-orientacion">{{ $opcion['mensaje'] }}</p>
    @endunless
    @if ($opcion['permitida'])
        @guest('web')
            <div class="button-row">
                <a class="btn btn-primary" href="{{ route('cursos.acceso', ['curso' => $curso->id]) }}">Iniciar sesión para inscribirme</a>
                <a class="btn btn-outline" href="{{ route('cursos.acceso', ['curso' => $curso->id, 'destino' => 'register']) }}">Crear cuenta</a>
            </div>
        @else
            <form method="POST" action="{{ route($pago ? 'pagos.simulados.reservar' : 'inscripciones.gratuitas.store', ['curso' => $curso->id, 'grupo' => $grupo->id]) }}" aria-describedby="{{ $ayudaId }}">
                @csrf
                <label class="inscripcion-confirmacion" for="confirmacion-{{ $grupo->id }}">
                    <input id="confirmacion-{{ $grupo->id }}" type="checkbox" name="confirmacion" value="1" required
                        aria-describedby="{{ $ayudaId }}{{ $errorConfirmacion ? ' '.$errorConfirmacionId : '' }}"
                        @if ($errorConfirmacion) aria-invalid="true" @endif
                        @checked($grupoConfirmado && old('confirmacion'))>
                    <span>{{ $pago ? 'Confirmo que deseo reservar un lugar con pago simulado en el grupo' : 'Confirmo que deseo inscribirme gratuitamente al grupo' }} {{ $grupo->codigo }} y he revisado los requisitos y condiciones de esta edición.</span>
                </label>
                <button class="btn btn-primary" type="submit">{{ $pago ? 'Reservar para pago simulado' : 'Inscribirme gratis' }} <x-icon name="arrow-right" :size="18" /></button>
            </form>
        @endguest
    @else
        @if (config('operacion.lista_espera') && ($opcion['sin_cupo'] ?? false) && $grupo->cupo_maximo > 0)
            @auth('web')
                <form method="POST" action="{{ route('lista-espera.solicitar', [$curso, $grupo]) }}">
                    @csrf
                    <button class="btn btn-outline" type="submit">Solicitar lugar en lista de espera</button>
                </form>
            @else
                <a class="btn btn-outline" href="{{ route('cursos.acceso', ['curso' => $curso->id]) }}">Iniciar sesión para solicitar lugar</a>
            @endauth
        @endif
        <button class="btn btn-outline" type="button" disabled aria-describedby="{{ $orientacionEnAviso ? 'inscripcion-aviso-'.$grupo->id : $ayudaId }}">Inscribirme · No disponible</button>
    @endif
</div>
