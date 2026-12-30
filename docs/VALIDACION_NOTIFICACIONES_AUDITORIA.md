# Notificaciones internas y auditoría académica

[Issue #30](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/30) · 30/12/2026 · `test/esme-notificaciones-auditoria` · Base `a8cf7df`

Se corrigieron H-01, H-02 y H-03 en los servicios existentes. Se conservaron las nueve pruebas del diagnóstico y se añadieron tres regresiones. Las referencias son las [reglas V2](REGLAS_NEGOCIO_V2.md) RN-INS-01, 03, 04 y 05, RN-AUD-01, RN-PRIV-01 y RN-VER-01, y las [decisiones V2](DECISIONES_PRODUCTO_V2.md).

## Correcciones verificadas

| Hallazgo | Antes | Después |
| --- | --- | --- |
| H-01 · Reenvío de edición | Dos registros por un cambio real seguido de un reenvío. | Una entrada por cambio efectivo. Una edición equivalente conserva la fila completa y omite la escritura de auditoría. |
| H-02 · Horarios | El estado, el grupo y el instructor eran insuficientes para reconstruir una reprogramación. | La misma entrada de edición incorpora inicio y fin anteriores y nuevos en ISO 8601 UTC, junto con indicadores de cambio de título y enlace. Se conservan actor, institución, fecha, grupo, instructor y estado. |
| H-03 · Privacidad | Los atributos anteriores y nuevos incluían enlaces y texto libre. | En materiales se guardan identificadores, nombres de campos modificados e indicador de cambio del enlace. En módulos se conservan los valores de orden y obligatoriedad y se omiten los textos. |

`SesionVirtualService` normaliza las fechas de edición a segundos UTC y recorta espacios exteriores del título. La comprobación de cambios se realiza sobre la sesión bloqueada después de las validaciones de autorización, estado, asignación y horario. Se conserva la transacción existente. Omitir el enlace mantiene su valor y quitarlo explícitamente se registra una sola vez.

`ContenidoCursoService` limita los detalles de las nuevas entradas. Los enlaces del material permanecen disponibles en su registro original. No se ejecutaron operaciones sobre la bitácora histórica. Cualquier consumidor de reportes debe admitir tanto las instantáneas antiguas como los nuevos detalles reducidos.

## Avisos pendientes de decisión

RN-INS-03 regula la programación de sesiones virtuales. Las reglas consultadas no exigen avisos de cancelación o reprogramación. Se conserva el aviso de programación. Se propone reutilizar `AvisoAcademico::avisarGrupo` para cancelaciones y cambios efectivos de horario, dentro de la misma transacción, solo para cuentas activas con inscripción confirmada y sin cancelación. Omitir motivos y enlaces privados y excluir reenvíos sin cambio. La propuesta queda pendiente de aprobación. Tampoco se añadieron avisos separados por acreditación, retroalimentación o calificaciones históricas.

## Diagnóstico inicial y propuestas por prioridad

| Prioridad | Evidencia inicial | Propuesta inicial |
| --- | --- | --- |
| Alta | Riesgo de privacidad. `ContenidoCursoService::guardarMaterial` copia atributos completos en anterior y nuevo. La URL puede incluir parámetros y fragmentos privados. `UrlMaterial` rechaza usuario y contraseña en la autoridad, pero permite parámetros. | En la misma entrada registrar identificadores y campos modificados. Excluir la URL de ambas instantáneas. Revisar también descripciones y campos libres. |
| Alta | Defecto de trazabilidad. Al mover una sesión al día siguiente, `sesiones.editar` conserva grupo, instructor y estado. No permite reconstruir las fechas ni saber si cambió el enlace. | Ampliar la entrada actual con horarios anterior y nuevo en UTC y una indicación de cambio de enlace. Omitir el enlace. |
| Alta | Duplicación reproducida. Un segundo envío idéntico un minuto después deja intacta la fila y añade otra entrada `sesiones.editar` con los mismos detalles. | Comparar atributos efectivos bajo el bloqueo actual. Evitar el evento de modificación cuando no hay cambios. Conservar ediciones sucesivas reales. |
| Media | Cobertura parcial. `EvaluacionService::registrar` persiste y audita una nota sin versión ni formato, pero omite el aviso. | Confirmar si las entregas heredadas deben notificar y si su expediente es consultable. Si procede, avisar solo al registrar por primera vez. |
| Media | Mejora de producto. Cancelar o reprogramar deja al participante con el aviso de programación original. Transferir y marcar realizada tampoco avisan. | Priorizar cancelación y cambio de horario o acceso. Definir destinatarios y cambios relevantes antes de habilitar eventos. Reutilizar el aviso grupal sin incluir enlaces ni motivos. |
| Media | Riesgo por revisión de código. El servicio de auditoría guarda los detalles recibidos. Motivos libres de cancelación, transferencia, asignación y corrección de asistencia pueden contener datos privados. | Limitar campos por operación, advertir sobre datos sensibles y revisar el acceso al motivo cuando sea necesario conservarlo. |
| Baja | Mejora de navegación. Todos los avisos llevan a `aula.actividades`. Las sesiones se muestran en `aula.show`, sección `sesiones-virtuales`. | Resolver el destino según el evento, conservar compatibilidad con avisos existentes y verificar la propiedad en destino. |
| Baja | Mejora opcional. El resultado ya anuncia la calificación. No hay avisos independientes por retroalimentación ni acreditación de módulo. | Evitar dos mensajes por la misma nota. Si se aprueba el aviso de acreditación, definir una transición única verificable. Consultar el avance repetidamente debe seguir sin efectos. |

## Mecanismos y cobertura previa

- `AvisoAcademico` usa el canal de base de datos de Laravel. Persiste mensaje e identificador de inscripción. El envío grupal selecciona inscripciones confirmadas sin cancelación y recorre por ID. El envío individual comprueba cuenta activa y depende del servicio llamante para validar la inscripción. No se filtra por vencimiento en el envío grupal. La Issue no define esa exclusión.
- `AvisosAcademicosController` usa la relación del usuario autenticado y filtra por clase. Las rutas tienen middleware de sesión, cuenta activa y verificación según configuración. Se muestran 15 registros por página. La bandeja personal puede reunir cursos propios de varias instituciones. El expediente vuelve a verificar titularidad e institución en `ActividadesAcademicas::inscripcionPropia`.
- `Soporte/AuditoriaService` exige transacción y registro persistido. Guarda actor, institución, operación, tabla, ID, fecha y detalles. Permite actor nulo para operaciones públicas. No elimina datos sensibles ni deduplica centralmente. Las garantías dependen de cada operación.
- `AuditoriaServiceTest` ya cubre transacción, reversión, actor y persistencia. `EvaluacionServiceTest`, `RecorridoAcademicoTest`, `GestionSesionesVirtualesTest` y `AsistenciaVirtualTest` cubren permisos, intentos, versiones, emisiones y operaciones de sesiones y asistencia. En la base revisada no se encontraron pruebas directas de `AvisoAcademico` ni de las dos rutas de avisos.
- También se identificaron registros de módulos, materiales, oferta, asignación de instructor, asistencia, requisitos e inscripciones. `InscripcionService` incluye acreditaciones internas utilizadas como prerrequisito. El cálculo de avance no emite un evento independiente de acreditación. La lectura de avisos actualiza `read_at` sin añadir una entrada académica.

## Matriz de pruebas independientes

Archivo `tests/Feature/AvisosAuditoriaAcademicaTest.php`. Se usa la tabla real de notificaciones en SQLite y almacenamiento temporal para el PDF. En los eventos comprobados se verifica la identidad del actor, institución, entidad, registro y fecha.

| Caso | Operación | Evidencia |
| --- | --- | --- |
| 1 | Destinatarios del grupo | Dos confirmados reciben su propio ID. Se excluyen cancelada, pendiente, cuenta inactiva, otro grupo y otra institución. |
| 2 | Bandeja y lectura HTTP | Invitado recibe 401 JSON. Avisos ajenos y de otra clase quedan ocultos y devuelven 404 al marcarlos. Repetir conserva la primera fecha. |
| 3 | Nota manual y comentario | Un aviso genérico al titular y una auditoría con la nota. No incluye comentario ni respuesta. Reintento idéntico y corrección rechazada sin duplicar. |
| 4 | Falta de permiso y entrega de otra institución | Rechazo sin evaluaciones, notificaciones ni entradas de calificación. |
| 5 | Entrega heredada sin formato ni versión | Una nota auditada y cero avisos. Caracterización. |
| 6 | Reversión de transacción | Desaparecen nota, aviso y auditoría en conjunto. |
| 7 | Material con URL ficticia | El enlace se almacena íntegro en el material. Solo se admiten las claves de auditoría previstas. |
| 8 | Programación, conflicto, edición, reenvío y cancelación | Un aviso de programación y una edición con ambos horarios. El reenvío no duplica y la cancelación conserva el motivo sin copiar el enlace. |
| 9 | Publicación, inicio, envío, resultado, módulo acreditado y constancia | Tres avisos en total. Un registro por publicación, inicio, entrega, evaluación automática y emisión. Se repiten las solicitudes y se comprueba que ninguna duplica el evento. |
| 10 | Cambios de material y módulo | Se excluyen marcadores anteriores y nuevos, parámetros, fragmentos y texto privado. La primera entrada queda intacta tras editar. |
| 11 | Edición equivalente | Se rechazan falta de permiso y grupo de otra institución. Horas equivalentes en otra zona, fracciones de segundo y espacios exteriores no generan una edición. |
| 12 | Cambio y eliminación del enlace, reenvío y cambio de título | Tres cambios reales producen tres entradas. Los indicadores distinguen título y enlace sin revelar su contenido. |

Se actualizaron las expectativas de los casos 7 y 8. El caso 5 conserva la caracterización de entregas heredadas.

## Ejecución reproducible

PowerShell en una sesión temporal desde la raíz. Dependencias ya instaladas. La clave aleatoria solo existe en el proceso. El control previo comprueba entorno testing, SQLite como única conexión, base en memoria y controlador PDO.

```powershell
if (Test-Path bootstrap/cache/config.php) { throw 'Revisar configuración cacheada' }
$env:APP_KEY = 'base64:' + (php -r "echo base64_encode(random_bytes(32));")
php vendor/bin/phpunit --colors=never tests/Feature/TestingEnvironmentTest.php
if ($LASTEXITCODE -ne 0) { throw 'No se confirmó el aislamiento' }
php vendor/bin/phpunit --colors=never tests/Feature/AvisosAuditoriaAcademicaTest.php
php vendor/bin/phpunit --colors=never tests/Feature/GestionSesionesVirtualesTest.php tests/Feature/ContenidoCursoTest.php tests/Feature/Services/AuditoriaServiceTest.php
php vendor/bin/phpunit --colors=never
```

PHP 8.4.26, PHPUnit 12.5.39, SQLite `:memory:`.

### Antes de corregir

| Ejecución | Resultado | Duración |
| --- | --- | --- |
| Aislamiento | `OK (1 test, 5 assertions)` | 00:00.788 |
| Específicas | `OK (9 tests, 156 assertions)` | 00:02.375 |
| Suite completa | `OK (670 tests, 6716 assertions)` | 01:52.431 |

### Después de corregir

| Ejecución | Resultado | Duración |
| --- | --- | --- |
| Aislamiento | `OK (1 test, 5 assertions)` | 00:00.554 |
| Específicas | `OK (12 tests, 184 assertions)` | 00:04.112 |
| Sesiones, contenido y auditoría | `OK (30 tests, 320 assertions)` | 00:24.582 |
| Suite completa | `OK (673 tests, 6744 assertions)` | 02:25.958 |

La suite incorporó tres pruebas y 28 aserciones respecto al diagnóstico. Las ejecuciones específicas están incluidas en la suite completa. Los tres archivos PHP superaron `php -l` y `git diff --check` no informó errores en los archivos con seguimiento.

## Límites y seguimiento

La suite completa utilizó 104 MB según PHPUnit. Los reintentos fueron secuenciales. Quedan sin verificar la concurrencia en MariaDB y la existencia de enlaces privados en registros reales. Se verificaron las claves y valores de los avisos y detalles seleccionados con datos ficticios. No se certifica la ausencia de secretos en todos los campos libres ni en registros históricos.

La transferencia y realización de sesiones se revisaron en código y mediante la suite existente. Las pruebas nuevas de avisos de sesión cubren programación, conflicto, edición y cancelación. Conviene repetirlas tras integrar normalización y versionado. Quedan fuera el correo, los recordatorios de vencimiento y el despliegue.
