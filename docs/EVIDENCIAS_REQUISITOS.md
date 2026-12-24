# Requisitos de inscripción y evidencias privadas

Gestión permite agregar requisitos académicos a un curso sin historial de inscripciones. Los requisitos documentales aparecen en la ficha y se entregan desde la cuenta del participante. Se aceptan PDF, JPG y PNG de hasta 5 MB, con validación del tipo MIME en el servidor.

Los archivos se guardan en el disco privado. El personal con `requisitos.revisar` descarga y revisa las evidencias dentro de su institución. Cada decisión conserva su motivo. Un rechazo permite presentar otro archivo y conserva el envío anterior. El estado de la evidencia vigente se refleja en la comprobación de requisitos antes de inscribir.

La migración agrega `evidencias_requisito` para conservar intentos sin modificar las filas históricas de `participante_requisito`. Una fila histórica sin un envío del flujo nuevo se deja para revisión institucional. La validación automática por acreditaciones previas queda pendiente.

## Dependencias funcionales · Issue #65, Bloque 3

| Relación | Determinante | Hecho registrado |
| --- | --- | --- |
| `requisitos` | `id` | Definición del requisito, institución, estado y necesidad de documento. |
| `curso_requisito` | `(curso_id, requisito_id)` | Obligatoriedad del requisito en ese curso. Un requisito puede asociarse con más de un curso en el esquema. |
| `evidencias_requisito` | `id` o `ruta` única | Un envío con su participante, requisito, curso donde se entregó, archivo y resultado de revisión. Un nuevo envío conserva el anterior. |
| `participante_requisito` | `(participante_id, requisito_id)` | Cumplimiento vigente consultado al inscribir. También admite registros históricos sin un envío asociado. |

El curso de un envío es su contexto histórico. `requisito_id` por sí solo no determina ese curso ni la obligatoriedad, que se fija para cada par curso–requisito. Un par participante–requisito puede tener varios envíos y un solo registro de cumplimiento vigente. La evidencia conserva el momento y motivo de cada revisión. El cumplimiento registra una fecha de validación únicamente si el resultado fue aprobado.

### Redundancia controlada y actualización

El flujo documental copia en `participante_requisito` la ruta, el estado y el revisor de la evidencia vigente. La entrega bloquea al participante y consulta el cumplimiento por su clave compuesta. Dentro de la misma transacción inserta el nuevo envío y actualiza el cumplimiento como pendiente. Al revisar, se bloquean el participante, el envío y el cumplimiento. La revisión solo admite una evidencia pendiente cuya ruta coincida con la vigente y guarda ambos estados y la bitácora en la misma transacción.

### Límites de la garantía

- La correspondencia se comprueba mediante el par participante–requisito y la ruta. `ruta_evidencia` es un campo opcional sin clave foránea hacia `evidencias_requisito`. Una escritura directa fuera del servicio puede desincronizar la copia que consulta inscripción y el resultado del envío.
- Una ruta histórica puede carecer de un envío asociado. Si hay una discrepancia, la institución debe cotejar el registro y su evidencia antes de corregirla. El envío más reciente por sí solo no acredita un requisito.
- El archivo vive fuera de la transacción de base de datos. Si la entrega falla, el servicio intenta retirar el archivo que quedó sin registro. Una interrupción del proceso puede requerir revisar el almacenamiento privado.

Esta copia operativa queda registrada como excepción de diseño. Las dependencias examinadas no demuestran una dependencia transitiva dentro de `participante_requisito` aplicable a todas sus filas. Se conserva el esquema y el historial sin migración en este bloque.
