<footer class="public-footer" aria-label="Pie de página">
    <div class="container footer-grid">
        <div class="footer-brand-col">
            <a class="brand" href="{{ route('inicio') }}"><x-marca-aula-verde /></a>
            <p>Sistema de gestión de cursos e inscripciones para formación 100 % virtual.</p>
        </div>
        <div class="footer-nav-col">
            <h3>Explorar</h3>
            <ul class="footer-links">
                <li><a href="{{ route('cursos.index') }}" class="{{ request()->routeIs('cursos.index', 'cursos.show') ? 'is-active' : '' }}" @if(request()->routeIs('cursos.index')) aria-current="page" @endif>Catálogo de cursos</a></li>
                <li><a href="{{ route('inicio') }}#como-funciona">Cómo funciona</a></li>
            </ul>
        </div>
        <div class="footer-info-col">
            <h3>Información</h3>
            <ul class="footer-links">
                <li><a href="{{ route('inicio') }}#contacto">Contacto</a></li>
                @if (config('institucional.privacidad.habilitado') === true)
                    <li><a href="{{ route('privacidad') }}" class="{{ request()->routeIs('privacidad') ? 'is-active' : '' }}" @if(request()->routeIs('privacidad')) aria-current="page" @endif>Aviso de privacidad</a></li>
                @endif
            </ul>
            <p>Consulta las condiciones de inscripción de cada grupo. Por ahora, solo se admiten inscripciones gratuitas habilitadas.</p>
        </div>
    </div>
    <div class="container footer-bottom">© {{ date('Y') }} Aula Verde · Proyecto académico.</div>
</footer>
