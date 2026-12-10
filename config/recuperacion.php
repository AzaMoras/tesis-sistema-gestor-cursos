<?php

return [
    'enabled' => env('PASSWORD_RECOVERY_ENABLED', false),
    'solicitudes_ip' => (int) env('PASSWORD_RECOVERY_REQUESTS_PER_MINUTE', 5),
    'solicitudes_correo' => (int) env('PASSWORD_RECOVERY_REQUESTS_PER_EMAIL_HOUR', 3),
    'restablecimientos_ip' => (int) env('PASSWORD_RECOVERY_RESETS_PER_MINUTE', 5),
    'fallos_correo' => (int) env('PASSWORD_RECOVERY_FAILURES_PER_EMAIL', 10),
    'entregas_cinco_minutos' => (int) env('PASSWORD_RECOVERY_DELIVERIES_PER_FIVE_MINUTES', 10),
    'entregas_hora' => (int) env('PASSWORD_RECOVERY_DELIVERIES_PER_HOUR', 100),
    'entregas_seis_horas' => (int) env('PASSWORD_RECOVERY_DELIVERIES_PER_SIX_HOURS', 50),
    'entregas_dia' => (int) env('PASSWORD_RECOVERY_DELIVERIES_PER_DAY', 200),
    'capacidad_cola' => (int) env('PASSWORD_RECOVERY_QUEUE_CAPACITY', 100),
    'edad_cola' => (int) env('PASSWORD_RECOVERY_QUEUE_MAX_AGE', 300),
    'retencion_fallidos_dias' => (int) env('PASSWORD_RECOVERY_FAILED_RETENTION_DAYS', 7),
];
