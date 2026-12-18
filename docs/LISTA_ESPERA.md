# Lista de espera y ofertas de cupo

La bandera `LISTA_ESPERA_ENABLED` habilita solicitudes nuevas. Un participante elegible puede solicitar un lugar en un grupo lleno y consultar sus solicitudes en Mis cursos. La posición se asigna al registrar la solicitud y se conserva para auditoría. Cada par de participante y grupo tiene un único registro.

La cancelación ofrece el lugar al primer participante elegible. Cada oferta reserva un cupo durante 24 horas. Aceptar convierte la oferta en inscripción gratuita o en reserva de pago simulado, según la edición. Rechazarla o dejarla vencer libera el lugar. La aceptación repite la comprobación de oferta, elegibilidad y apertura. Las ofertas y las inscripciones comparten el bloqueo del grupo.

El procesamiento programado ejecuta `php artisan lista-espera:procesar` cada minuto cuando el programador de Laravel está activo. El comando también puede ejecutarse manualmente en un entorno autorizado. Las ofertas vencidas dejan de ocupar lugar en el momento del vencimiento.
