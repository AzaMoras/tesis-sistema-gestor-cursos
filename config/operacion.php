<?php

return [
    'lista_espera' => env('LISTA_ESPERA_ENABLED', false),
    'horas_oferta_espera' => 24,
    'pagos_simulados' => env('PAGOS_SIMULADOS_ENABLED', false),
    'minutos_reserva_pago' => 24 * 60,
    'requisitos_documentales' => env('REQUISITOS_DOCUMENTALES_ENABLED', false),
    // Prototipos Blade de /_demo-tesis: disponibles fuera de producción salvo indicación expresa.
    'vistas_demo_tesis' => env('TESIS_VISTAS_DEMO_ENABLED', env('APP_ENV', 'production') !== 'production') === true,
    'estados_requisitos_documentales' => ['requisito.validado' => 'validado'],
    // Decisiones de Fase 02A.1; no se obtienen de formularios ni de fixtures.
    'estados' => [
        'inscripcion.confirmada' => 'confirmada',
        'inscripcion.cancelada' => 'cancelada',
    ],
    'estados_pago_simulado' => [
        'pago.verificado' => 'verificado',
        'pago.rechazado' => 'rechazado',
    ],
    'apertura' => [
        'curso' => ['publicado'],
        'edicion' => ['abierta'],
        'grupo' => ['abierta'],
    ],
    // Los nulos históricos no adquieren significado de capacidad ilimitada.
    'cupo_nulo_ilimitado' => false,
    'publicacion' => ['cursos' => 'publicado', 'ediciones' => 'abierta', 'grupos' => 'abierta'],
];
