@props(['curso'])
@php($resumen = app(\App\Services\CatalogoCursosService::class)->resumen($curso))
<article class="curso-publico curso-tarjeta">
    <x-portada-curso :categoria="$curso->categoria_id" :acompanada="$resumen['modalidades']->contains(\App\Services\CatalogoCursosService::MODALIDADES['acompanada'])" />
    <div class="curso-etiquetas"><span class="tag">{{ $curso->categoria->nombre }}</span></div>
    <h3>{{ $curso->titulo }}</h3>
    <p class="curso-institucion">{{ $curso->institucion->nombre }}</p>
    <p class="curso-resumen">{{ \Illuminate\Support\Str::limit($curso->descripcion, 180) }}</p>
    <div class="curso-modalidad">
        <x-icon name="book" :size="18" />
        <div>
            <p>100 % virtual</p>
            @if ($resumen['modalidades']->isEmpty())
                <p class="text-muted">Modalidad por definir en una próxima edición</p>
            @else
                <ul class="curso-lista-etiquetas" role="list" aria-label="Modalidades">
                    @foreach ($resumen['modalidades'] as $modalidad)
                        <li @class(['curso-modalidad-etiqueta', 'curso-modalidad-autogestionada' => $modalidad === \App\Services\CatalogoCursosService::MODALIDADES['autogestionado']])>{{ $modalidad }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
    <div class="curso-oferta">
        <p>{{ $resumen['hayOferta'] ? 'Edición abierta · plazas por confirmar' : 'Sin oferta de inscripción vigente' }}</p>
        @if ($resumen['precios']->isNotEmpty())
            <ul class="curso-lista-etiquetas" role="list" aria-label="Precios de las ediciones en oferta">
                @foreach ($resumen['precios'] as $edicion)
                    <li @class(['curso-precio', 'curso-precio-gratuito' => (float) $edicion->precio === 0.0])><x-precio-publico :edicion="$edicion" /></li>
                @endforeach
            </ul>
        @endif
    </div>
    <a class="btn btn-outline curso-tarjeta-detalle" href="{{ route('cursos.show', $curso->id) }}" aria-label="Ver detalles de {{ $curso->titulo }}">Ver detalles <x-icon name="arrow-right" :size="18" /></a>
</article>
