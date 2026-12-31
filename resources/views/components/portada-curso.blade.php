@props(['categoria', 'acompanada' => false])
@php
    // La categoría fija el trazo y el color; el segundo eje indica acompañamiento.
    $variante = (int) $categoria % 3;
    [$separacion, $curvatura] = [[34, 16], [46, 44], [28, 70]][$variante];
    $nervios = '';
    for ($x = -420; $x < 460; $x += $separacion) {
        foreach ([1, -1] as $lado) {
            $nervios .= sprintf('M%d 0Q%d %d %d %d', $x, $x + $separacion, $lado * $curvatura, $x + 90, $lado * 150);
        }
    }
@endphp
<svg class="curso-portada curso-portada-{{ $variante }}" viewBox="0 0 400 130" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
    <g transform="translate({{ $acompanada ? '130 92' : '200 78' }}) rotate(-24)">
        <path class="portada-campo" d="M-500 0H600V400H-500Z"/>
        <path class="portada-nervio" d="{{ $nervios }}"/>
        <path class="portada-eje" d="M-500 0H600"/>
    </g>
    @if ($acompanada)
        <path class="portada-eje" d="M170 140Q250 60 420 40"/>
    @endif
</svg>
