<?php

return [
    'entregas_cinco_minutos' => (int) env('ACCOUNT_MAIL_DELIVERIES_PER_FIVE_MINUTES', 10),
    'entregas_hora' => (int) env('ACCOUNT_MAIL_DELIVERIES_PER_HOUR', 100),
    'entregas_seis_horas' => (int) env('ACCOUNT_MAIL_DELIVERIES_PER_SIX_HOURS', 50),
    'entregas_dia' => (int) env('ACCOUNT_MAIL_DELIVERIES_PER_DAY', 200),
];
