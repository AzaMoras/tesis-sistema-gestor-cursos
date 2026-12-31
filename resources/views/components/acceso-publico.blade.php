@props(['curso' => null, 'enMenu' => false])
<div class="{{ $enMenu ? 'menu-acceso' : 'public-access' }}">
    @auth('web')
        <a class="btn btn-outline btn-sm" href="{{ route('cuenta') }}">Mi cuenta</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="btn btn-outline btn-sm logout-button" type="submit">Cerrar sesión</button>
        </form>
    @else
        @if (\Illuminate\Support\Facades\Route::has('login'))
            <a class="btn btn-outline btn-sm" href="{{ $curso ? route('cursos.acceso', ['curso' => $curso]) : route('login') }}"><x-icon name="user" :size="18" /> Iniciar sesión</a>
        @else
            <button class="btn btn-outline btn-sm login-pending" type="button" disabled aria-describedby="acceso-publico-estado"><x-icon name="user" :size="18" /> Iniciar sesión</button>
            <span class="access-status" id="acceso-publico-estado">Próximamente</span>
        @endif
        <a class="btn btn-outline btn-sm" href="{{ $curso ? route('cursos.acceso', ['curso' => $curso, 'destino' => 'register']) : route('register') }}">Crear cuenta</a>
    @endauth
</div>
