# Requisitos de inscripción y evidencias privadas

Gestión permite agregar requisitos académicos a un curso sin historial de inscripciones. Los requisitos documentales aparecen en la ficha y se entregan desde la cuenta del participante. Se aceptan PDF, JPG y PNG de hasta 5 MB, con validación del tipo MIME en el servidor.

Los archivos se guardan en el disco privado. El personal con `requisitos.revisar` descarga y revisa las evidencias dentro de su institución. Cada decisión conserva su motivo. Un rechazo permite presentar otro archivo y conserva el envío anterior. El estado de la evidencia vigente se refleja en la comprobación de requisitos antes de inscribir.

La migración agrega `evidencias_requisito` para conservar intentos sin modificar las filas históricas de `participante_requisito`. Una fila histórica sin un envío del flujo nuevo se deja para revisión institucional. La validación automática por acreditaciones previas queda pendiente.
