# Lista de espera y ofertas de cupo

La bandera `LISTA_ESPERA_ENABLED` habilita solicitudes nuevas. Un participante elegible puede solicitar un lugar en un grupo lleno y consultar sus solicitudes en Mis cursos. La posición se asigna al registrar la solicitud y se conserva para auditoría. Cada par de participante y grupo tiene un único registro.

La cancelación ofrece el lugar al primer participante elegible. Cada oferta reserva un cupo durante 24 horas. Aceptar convierte la oferta en inscripción gratuita o en reserva de pago simulado, según la edición. Rechazarla o dejarla vencer libera el lugar. La aceptación repite la comprobación de oferta, elegibilidad y apertura. Las ofertas y las inscripciones comparten el bloqueo del grupo.

El plazo de inscripción acaba cuando llega `cierre_inscripciones_at` o cuando `fecha_fin` es anterior al día actual, según la zona horaria de la aplicación (UTC). En ese momento el procesamiento pasa de `esperando` a `vencida` cada solicitud y conserva su posición, fecha e historial. La bitácora registra `lista_espera.vencida` sin actor y con el motivo `plazo_inscripcion_concluido`. Una segunda ejecución no genera otro registro.

Las ofertas vigentes conservan su propio vencimiento. Al cierre del plazo de inscripción, el participante aún puede rechazar su oferta, pero ya no puede aceptarla. Una oferta vencida deja de ocupar lugar.

El programador de Laravel ejecuta `php artisan lista-espera:procesar` cada minuto si está activa la lista de espera o los pagos simulados. Si ambos están desactivados, el cierre se procesa al ejecutar el comando manualmente o al desactivar el grupo. Si la desactivación se rechaza, se revierten los cambios que hizo el procesamiento dentro de esa operación.
