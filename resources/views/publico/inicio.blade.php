@extends('layouts.sitio-publico')

@section('titulo', 'Formación 100 % virtual')

@section('contenido')
    <div class="inicio-publico">
        <section class="hero-section" aria-labelledby="presentacion-titulo">
            <div class="container hero-grid">
                <div>
                    <p class="eyebrow"><span class="eyebrow-line"></span> FORMACIÓN 100 % VIRTUAL</p>
                    <h1 id="presentacion-titulo">Aprende algo nuevo.</h1>
                    <p class="hero-lead">Aula Verde es un proyecto académico para gestionar cursos e inscripciones de capacitación 100 % virtual. Las instituciones participantes pueden organizar su oferta de cursos en la plataforma.</p>
                    <div class="button-row">
                        <a class="btn btn-primary" href="{{ route('cursos.index') }}">Explorar cursos <x-icon name="arrow-right" :size="18" /></a>
                        <a class="btn btn-outline" href="#como-funciona">Cómo funciona</a>
                    </div>
                </div>
                <div class="inicio-imagen">
                    <img src="{{ asset('images/estudio-virtual.jpg') }}" alt="" width="1200" height="720" fetchpriority="high">
                </div>
            </div>
        </section>

        <section class="container section-space" id="modalidades" aria-labelledby="modalidades-titulo">
            <div class="section-heading">
                <h2 id="modalidades-titulo">Dos formas de aprender en línea</h2>
            </div>
            <div class="feature-grid inicio-modalidades">
                <x-beneficio icono="book" titulo="Aprendizaje autogestionado">Estudia en línea de forma independiente. Consulta los contenidos disponibles según las fechas y condiciones del curso.</x-beneficio>
                <x-beneficio icono="users" titulo="Con instructor">Estudia en línea con la orientación que contemple la edición. La disponibilidad de contenidos y los horarios de las sesiones virtuales, cuando se programen, dependen de cada edición.</x-beneficio>
            </div>
        </section>

        <section class="container" id="beneficios" aria-labelledby="beneficios-titulo">
            <div class="section-heading">
                <h2 id="beneficios-titulo">Ventajas de la formación virtual</h2>
            </div>
            <div class="feature-grid">
                <x-beneficio icono="home" titulo="Sin desplazamientos">Estudia desde un lugar con conexión a internet y un dispositivo compatible.</x-beneficio>
                <x-beneficio icono="clock" titulo="Organización de tu tiempo">Ten en cuenta las fechas del curso al planificar tu estudio.</x-beneficio>
                <x-beneficio icono="layers" titulo="Un recorrido claro">Consulta tu inscripción y el acceso al aula desde Mis cursos.</x-beneficio>
            </div>
        </section>

        <section class="process-section" id="como-funciona" aria-labelledby="proceso-titulo">
            <div class="container section-space">
                <div class="section-heading">
                    <h2 id="proceso-titulo">Cómo funciona</h2>
                </div>
                <ol class="feature-grid process-list" role="list">
                    <li class="feature-card"><h3>Explora los cursos</h3><p>Revisa los objetivos, requisitos y fechas publicados en el catálogo.</p></li>
                    <li class="feature-card"><h3>Accede a tu cuenta</h3><p>Inicia sesión o crea una cuenta para inscribirte.</p></li>
                    <li class="feature-card"><h3>Confirma tu inscripción</h3><p>Elige un grupo gratuito habilitado y confirma tu inscripción si cumples sus requisitos.</p></li>
                    <li class="feature-card"><h3>Comienza a aprender</h3><p>Cuando el aula esté disponible, ábrela desde Mis cursos para consultar los módulos y sus materiales externos.</p></li>
                </ol>
            </div>
        </section>

        <section class="container section-space" id="cursos" aria-labelledby="cursos-titulo">
            <div class="inicio-cursos-cabecera">
                <div class="section-heading">
                    <h2 id="cursos-titulo">Cursos destacados</h2>
                </div>
                <a class="btn btn-outline" href="{{ route('cursos.index') }}">Ver todos los cursos <x-icon name="arrow-right" :size="18" /></a>
            </div>
            @if ($cursos->isNotEmpty())
                <div class="catalogo-tarjetas">
                    @foreach ($cursos as $curso)
                        <x-curso-publico :curso="$curso" />
                    @endforeach
                </div>
            @else
                <div class="surface-card catalog-empty">
                    <span class="icon-bubble"><x-icon name="book" :size="26" /></span>
                    <div><h3>Todavía no hay cursos publicados.</h3><p>Vuelve más adelante para conocer la oferta virtual.</p></div>
                </div>
            @endif
        </section>

        <section class="container inicio-contacto" id="contacto" aria-labelledby="contacto-titulo">
            @php
                $correo = trim((string) config('institucional.contacto.correo'));
                $telefono = trim((string) config('institucional.contacto.telefono'));
                $numero = preg_replace('/[\s().-]+/', '', $telefono);
                $horario = trim((string) config('institucional.contacto.horario'));
                $zonaHoraria = trim((string) config('institucional.contacto.zona_horaria'));
                $canalPrivacidad = trim((string) config('institucional.contacto.canal_privacidad'));
                $correoValido = filter_var($correo, FILTER_VALIDATE_EMAIL) !== false;
                $telefonoValido = preg_match('/\A\+?[0-9]+\z/', $numero) === 1;
            @endphp
            <div class="section-heading">
                <h2 id="contacto-titulo">Información y contacto</h2>
                @if (! $correoValido && ! $telefonoValido && $horario === '' && $canalPrivacidad === '')
                    <p>Los canales oficiales de contacto y los horarios de atención institucional están pendientes de confirmación.</p>
                @else
                    <dl>
                        @if ($correoValido)
                            <dt>Correo institucional</dt>
                            <dd><a class="btn btn-outline" href="mailto:{{ str_replace('%40', '@', rawurlencode($correo)) }}">{{ $correo }}</a></dd>
                        @endif
                        @if ($telefonoValido)
                            <dt>Teléfono</dt>
                            <dd><a class="btn btn-outline" href="tel:{{ $numero }}">{{ $telefono }}</a></dd>
                        @endif
                        @if ($horario !== '')
                            <dt>Horario de atención</dt>
                            <dd>{{ $horario }}@if ($zonaHoraria !== '') ({{ $zonaHoraria }})@endif</dd>
                        @endif
                        @if ($canalPrivacidad !== '')
                            <dt>Solicitudes de privacidad</dt>
                            <dd>{{ $canalPrivacidad }}</dd>
                        @endif
                    </dl>
                @endif
            </div>
            <div class="feature-grid">
                <article class="feature-card">
                    <h3>Antes de elegir un curso</h3>
                    <p>Abre la ficha del curso en el catálogo para consultar su modalidad, requisitos y fechas publicadas.</p>
                    <a class="btn btn-outline" href="{{ route('cursos.index') }}">Consultar el catálogo <x-icon name="arrow-right" :size="18" /></a>
                </article>
                <article class="feature-card">
                    <h3>Antes de inscribirte</h3>
                    <p>Revisa cómo crear tu cuenta y en qué casos puedes confirmar una inscripción.</p>
                    <a class="btn btn-outline" href="#como-funciona">Consultar el proceso <x-icon name="arrow-right" :size="18" /></a>
                </article>
            </div>
        </section>
    </div>
@endsection
