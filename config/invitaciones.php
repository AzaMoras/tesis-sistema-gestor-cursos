<?php

return [
    'enabled' => env('ACCOUNT_INVITATIONS_ENABLED', false),
    'emisiones_cuenta' => (int) env('ACCOUNT_INVITATIONS_PER_ACCOUNT_HOUR', 3),
    'emisiones_operador' => (int) env('ACCOUNT_INVITATIONS_PER_OPERATOR_HOUR', 20),
    'aceptaciones_ip' => (int) env('ACCOUNT_INVITATION_ACCEPTS_PER_IP_MINUTE', 10),
    'entregas_cinco_minutos' => (int) env('ACCOUNT_INVITATION_DELIVERIES_PER_FIVE_MINUTES', 5),
    'entregas_hora' => (int) env('ACCOUNT_INVITATION_DELIVERIES_PER_HOUR', 25),
    'entregas_seis_horas' => (int) env('ACCOUNT_INVITATION_DELIVERIES_PER_SIX_HOURS', 25),
    'entregas_dia' => (int) env('ACCOUNT_INVITATION_DELIVERIES_PER_DAY', 100),
];
