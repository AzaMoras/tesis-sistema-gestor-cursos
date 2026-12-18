# Pagos simulados y revisión administrativa

El flujo requiere habilitar `PAGOS_SIMULADOS_ENABLED` en un entorno autorizado. La opción está deshabilitada de forma predeterminada. La configuración usa **24 horas** de reserva, conforme a la decisión del 17 de diciembre de 2026.

El precio y la moneda proceden de la edición. El participante confirma una reserva desde la ficha de un grupo con precio y registra un pago simulado de importe completo desde Mis cursos. El historial conserva los rechazos y las reservas vencidas. Si la revisión rechaza un intento, el participante puede registrar otro mientras su reserva esté vigente.

El personal con `pagos.verificar` en la institución consulta y revisa pagos simulados desde Gestión. La aprobación y la confirmación de la inscripción comparten una transacción. Una revisión tardía conserva el pago pendiente y el historial. Repetir la aprobación de una inscripción ya confirmada no duplica la confirmación. El flujo registra un importe ficticio y no requiere información bancaria.

```powershell
php vendor/phpunit/phpunit/phpunit --do-not-cache-result --colors=never --filter PagosSimuladosHttpTest
```
