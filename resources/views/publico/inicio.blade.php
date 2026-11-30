@extends('layouts.sitio-publico')

@section('titulo', 'Formación 100 % virtual')

@section('contenido')
    <div class="inicio-publico">
        <section class="hero-section" aria-labelledby="presentacion-titulo">
            <div class="container hero-grid">
                <div>
                    <p class="eyebrow"><span class="eyebrow-line"></span> FORMACIÓN 100 % VIRTUAL</p>
                    <h1 id="presentacion-titulo">Aprende algo nuevo.</h1>
                    <p class="hero-lead">Explora cursos en línea y elige cómo estudiar: de forma autogestionada o con la orientación de un instructor.</p>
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
                <x-beneficio icono="book" titulo="Aprendizaje autogestionado">Organiza tu estudio de manera independiente y completa las actividades dentro de las fechas y condiciones del curso.</x-beneficio>
                <x-beneficio icono="users" titulo="Con instructor">Realiza las actividades con orientación de un instructor y participa en las sesiones virtuales cuando el programa las contemple.</x-beneficio>
            </div>
        </section>

        <section class="container" id="beneficios" aria-labelledby="beneficios-titulo">
            <div class="section-heading">
                <h2 id="beneficios-titulo">Ventajas de la formación virtual</h2>
            </div>
            <div class="feature-grid">
                <x-beneficio icono="home" titulo="Sin desplazamientos">Estudia desde un lugar con conexión a internet y un dispositivo compatible.</x-beneficio>
                <x-beneficio icono="clock" titulo="Organización de tu tiempo">Planifica tu estudio según los plazos y, cuando corresponda, los horarios de las sesiones virtuales.</x-beneficio>
                <x-beneficio icono="layers" titulo="Un recorrido claro">Consulta los objetivos, requisitos y fechas publicados antes de elegir un curso.</x-beneficio>
            </div>
        </section>

        <section class="process-section" id="como-funciona" aria-labelledby="proceso-titulo">
            <div class="container section-space">
                <div class="section-heading">
                    <h2 id="proceso-titulo">Cómo funciona</h2>
                    <p>Consulta el catálogo antes de crear una cuenta y revisa las condiciones del grupo que te interesa.</p>
                </div>
                <ol class="feature-grid process-list" role="list">
                    <li class="feature-card"><h3>Explora los cursos</h3><p>Revisa los objetivos, requisitos y fechas publicados en el catálogo.</p></li>
                    <li class="feature-card"><h3>Accede a tu cuenta</h3><p>Inicia sesión o crea una cuenta para inscribirte.</p></li>
                    <li class="feature-card"><h3>Confirma tu inscripción</h3><p>Elige un grupo gratuito habilitado y confirma tu inscripción si cumples sus requisitos.</p></li>
                    <li class="feature-card"><h3>Comienza a aprender</h3><p>Con tu inscripción confirmada y el acceso vigente, abre el aula desde Mis cursos para consultar los materiales y actividades disponibles.</p></li>
                </ol>
            </div>
        </section>

        <section class="container section-space" id="cursos" aria-labelledby="cursos-titulo">
            <div class="inicio-cursos-cabecera">
                <div class="section-heading">
                    <h2 id="cursos-titulo">Cursos destacados</h2>
                    <p>Consulta la modalidad, los requisitos y las condiciones de inscripción de cada curso publicado.</p>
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
            <div class="section-heading">
                <h2 id="contacto-titulo">Información y contacto</h2>
                <p>Los canales oficiales de contacto se publicarán cuando la institución los confirme.</p>
            </div>
            <div class="feature-grid">
                <article class="feature-card">
                    <h3>Antes de elegir un curso</h3>
                    <p>Consulta en el catálogo los requisitos, la modalidad y las fechas de cada opción.</p>
                    <a class="btn btn-outline" href="{{ route('cursos.index') }}">Consultar el catálogo <x-icon name="arrow-right" :size="18" /></a>
                </article>
                <article class="feature-card">
                    <h3>Antes de inscribirte</h3>
                    <p>Por ahora, la inscripción está disponible para grupos gratuitos habilitados. Revisa los pasos y las condiciones de tu grupo.</p>
                    <a class="btn btn-outline" href="#como-funciona">Consultar el proceso <x-icon name="arrow-right" :size="18" /></a>
                </article>
            </div>
        </section>
    </div>
@endsection
