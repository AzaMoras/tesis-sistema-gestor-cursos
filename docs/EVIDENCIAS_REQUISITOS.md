# Requisitos de inscripción y evidencias privadas

Gestión permite agregar requisitos académicos a un curso sin historial de inscripciones. Los requisitos documentales aparecen en la ficha y se entregan desde la cuenta del participante. Se aceptan PDF, JPG y PNG de hasta 5 MB, con validación del tipo MIME en el servidor.

Los archivos se guardan en el disco privado. El personal con `requisitos.revisar` descarga y revisa las evidencias dentro de su institución. Cada decisión conserva su motivo. Un rechazo permite presentar otro archivo y conserva el envío anterior. El estado de la evidencia vigente se refleja en la comprobación de requisitos antes de inscribir.

La migración agrega `evidencias_requisito` para conservar intentos sin modificar las filas históricas de `participante_requisito`. Una fila histórica sin un envío del flujo nuevo se deja para revisión institucional.

## Verificación de la Issue #41

El flujo documental de inscripción pasó la verificación del 27 de diciembre de 2026 sobre `main` en `7ca44b3`. Las evidencias de aprendizaje de la Issue #26 se gestionan mediante las entregas académicas. [Issue #41](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/41) · [Issue #26](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/26)

| Criterio de aceptación | Resultado observado |
| --- | --- |
| Cumplimiento de los requisitos obligatorios | Cumple. La ficha pública distingue requisitos obligatorios y opcionales. La prueba HTTP en SQLite comprobó el bloqueo sin evidencia y con el reenvío pendiente tras un rechazo. Tras la aprobación se confirmó la inscripción. La lectura de `InscripcionService::exigirRequisitos` confirma que el cumplimiento de un requisito en estado `rechazado` también bloquea la inscripción, porque el servicio exige el estado `validado`. La configuración por curso protege los requisitos cuando ya hay historial de inscripciones. |
| Acceso autorizado a las evidencias | Cumple. Se admiten PDF, JPG y PNG de hasta 5 MB. Las pruebas rechazaron un archivo de texto y un PDF mayor al límite, denegaron el acceso por la ruta pública y permitieron la descarga al personal autorizado. |
| Registro de aprobación y rechazo | Cumple. La revisión guarda estado, motivo, revisor y fecha, y registra la acción en bitácora. El reenvío conservó el archivo y la decisión anteriores. |
| Ausencia de documentos personales generales innecesarios | Cumple. El autorregistro solicita nombre, correo y contraseña. Los documentos de ingreso corresponden al requisito configurado por curso. |
| Aislamiento institucional | Cumple. La configuración requiere rol de administración o coordinación y `cursos.gestionar` en la institución. La revisión y la descarga exigen `requisitos.revisar` en el ámbito institucional. La descarga fue denegada a personal de otra institución. |
| Pruebas pertinentes | Cumple. Las dos ejecuciones dirigidas en SQLite en memoria terminaron con código 0. PHPUnit registró `OK (102 tests, 1153 assertions)` y `OK (8 tests, 148 assertions)`. |

En MariaDB 11.8.9 aislada se aplicaron las 50 migraciones existentes. `migrate`, `migrate:status` y `db:seed` completaron correctamente. El ensayo de servicios con datos ficticios comprobó el bloqueo por requisito, incluso inmediatamente después del rechazo y antes del reenvío. También comprobó la carga al disco privado, la descarga autorizada, la denegación institucional y la confirmación tras aprobar. El curso obtuvo su institución mediante la categoría del esquema normalizado. La comprobación corresponde a un esquema nuevo con datos de prueba.

Las salidas de las ejecuciones y sus huellas SHA-256 se conservaron localmente en `backups/issue-41-evidencias-7ca44b3/`, ignorado por Git. El Bloque 3 de la Issue #65 ya está integrado en `7ca44b3`, la revisión auditada. Sus dependencias funcionales y la justificación del esquema vigente se documentan más abajo. [Issue #65](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/65)

**TA-06 queda pendiente de desarrollo.** Corresponde al reconocimiento automático de una acreditación interna del mismo participante, con la versión y los criterios aplicables al prerrequisito. El flujo documental verificado resuelve el caso de evidencia externa mediante revisión humana autorizada. [TA-06 y TA-07](CRITERIOS_ACEPTACION_Y_PRUEBAS.md) · [RN-CUR-03](REGLAS_NEGOCIO_V2.md) · [DP-03](DECISIONES_PRODUCTO_V2.md)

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
