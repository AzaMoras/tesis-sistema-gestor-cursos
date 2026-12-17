# Períodos de asignación de instructores · Issue #24

`grupo_instructor` tenía una clave primaria compuesta y claves foráneas salientes a grupos e instructores. Las migraciones del repositorio carecen de referencias entrantes al pivote. La migración conserva sus columnas, fechas y funciones. La clave primaria pasa a ser `id` autoincremental. `fecha_asignacion` sigue representando el inicio. Se agregan `finalizada_at`, `finalizada_por` con FK restrictiva a `users` y `motivo_finalizacion` de hasta 500 caracteres. Los períodos anteriores conservan esos campos en NULL.

`vigente_unico` se deriva de `finalizada_at`. Vale 1 para períodos abiertos y NULL para los cerrados. El índice único sobre grupo, instructor y este valor admite varios períodos cerrados y un solo período abierto. Los índices separados por grupo y por instructor apoyan las consultas y las claves foráneas. Las relaciones Eloquent conservan el pivote para las asignaciones abiertas y `periodosInstructor()` permite consultar el historial con sus identificadores.

SQLite reconstruye el pivote en una transacción y copia todas sus filas antes de renombrar la tabla. MariaDB usa un solo ALTER para el cambio de clave y las restricciones. La migración independiente de `sesiones` agrega `instructor_id` nullable, una FK restrictiva y un índice por instructor e inicio. SQLite agrega directamente la columna con REFERENCES para preservar las referencias desde `asistencias`. Los responsables desconocidos quedan en NULL. Las dos migraciones detienen expresamente la reversión, porque el esquema anterior no preserva los períodos, sus IDs de auditoría o los responsables registrados.

Las escrituras bloquean primero la edición y el grupo, luego las filas estables de los instructores por ID ascendente. Consultan períodos y sesiones dentro de la transacción con lecturas de bloqueo. Antes de abrir un período, el servicio rechaza los períodos abiertos o los cierres posteriores a su inicio. Una reasignación puede comenzar en el mismo instante en que termina el período anterior. El índice único protege incluso si se intenta insertar directamente otro período abierto.

La finalización o sustitución se detiene mientras exista una sesión programada sin concluir a cargo del instructor saliente o con responsable desconocido. Un administrador o coordinador con `cursos.gestionar` puede resolver una sesión futura con una transferencia explícita o cancelar con motivo. La transferencia respeta el mismo orden de bloqueo e identifica al receptor y al responsable anterior. Las sesiones realizadas y las asistencias conservan su información.

## Validación posterior en MariaDB aislada

Desde una consola PowerShell en la raíz, con Docker disponible en una sesión separada, ejecutar el verificador. Por el límite de memoria, cerrar VS Code y Codex si es posible. La suite habitual de PHPUnit fuerza SQLite en memoria.

```powershell
powershell -NoProfile -File .\scripts\mariadb-migration-test.ps1 -Issue24
```

El script crea un proyecto Compose con nombre aleatorio, red interna, volumen nuevo y base `aula_test_compatibilidad`. Usa el override de pruebas y no levanta Nginx ni publica puertos. El verificador exige entorno `testing`, host interno `db`, cuenta limitada a esa base, esquema vacío y claves foráneas activas. Detiene el contenedor al terminar y conserva el volumen para inspección. No ejecutar el comando sin sus archivos Compose y la configuración local de Docker prevista por el repositorio.

El verificador aplica primero el esquema anterior, crea una asignación, una sesión y una asistencia y verifica esos datos tras aplicar el resto de migraciones. Prueba también el índice único con una inserción directa y comprueba claves foráneas e índices.

### Primera ejecución real

El equipo confirmó MariaDB **11.8.9**, **39 migraciones registradas** y ejecución exitosa de `migrate`, `migrate:status` y `db:seed`. Verificó la migración con datos anteriores, claves e índices de la Issue #24 y el índice único de período vigente. El proceso global terminó con código **0**.

| Escenario | Resultado confirmado |
| --- | --- |
| Asignación duplicada | aceptada, rechazada |
| Período superpuesto | rechazada, rechazada |
| Cruce del mismo grupo | aceptada, rechazada |
| Cruce del mismo instructor entre ediciones | aceptada, rechazada |
| Transferencia concurrente | aceptada, rechazada |
| Sustitución concurrente | aceptada, rechazada |
| Asistencia duplicada | aceptada, rechazada |

La primera versión comparaba los marcadores de resultado y verificaba persistencia. Usaba una espera fija antes de liberar el bloqueo, agrupaba cualquier `ValidationException` como rechazo y descartaba los códigos de salida individuales. La corrida acredita los resultados observados dentro de esos límites.

### Segunda ejecución real con el verificador corregido

El padre comprobó tres conexiones distintas y mantuvo bloqueada la fila de edición o instructor hasta observar por `SHOW FULL PROCESSLIST` ambas consultas de bloqueo sobre la tabla esperada. La cuenta aislada pudo observar sus propias conexiones y el verificador contrastó esas consultas con la fila retenida por el padre.

El equipo confirmó estos resultados definitivos de la segunda ejecución.

| Escenario | Resultado | Códigos individuales | Contención observada |
| --- | --- | --- | --- |
| Asignación duplicada | aceptada, rechazada | 0, 0 | Sí |
| Período superpuesto | rechazada, rechazada | 0, 0 | Sí |
| Cruce del mismo grupo | aceptada, rechazada | 0, 0 | Sí |
| Cruce del mismo instructor entre ediciones | aceptada, rechazada | 0, 0 | Sí |
| Transferencia concurrente | aceptada, rechazada | 0, 0 | Sí |
| Sustitución concurrente | aceptada, rechazada | 0, 0 | Sí |
| Asistencia duplicada | aceptada, rechazada | 0, 0 | Sí |

Se verificaron el índice único de período vigente y la migración con datos, claves e índices. Se registraron **39 migraciones** y el código de salida global fue **0**. La suite anterior de SQLite reportó **474 pruebas y 3691 aserciones**.

## Recuperación mediante respaldo

1. Antes de migrar una base persistente, programar una ventana sin escrituras y tomar un respaldo consistente del esquema y los datos con el procedimiento institucional. Registrar la revisión de código y las migraciones instaladas junto con el respaldo.
2. Restaurar el respaldo en una instancia separada y comprobar integridad referencial, conteos y registros representativos de inscripciones, asignaciones, sesiones, asistencias y bitácora. Verificar que la versión anterior de la aplicación arranque contra esa restauración.
3. Si falla el despliegue, mantener suspendidas las escrituras y conservar una copia de la base fallida para diagnóstico. Restaurar el respaldo verificado en la base de recuperación y volver a la versión del código correspondiente. Las migraciones de esta entrega detienen el rollback porque el esquema anterior perdería información.
4. Confirmar las consultas y permisos antes de reabrir. Si ya hubo escrituras posteriores al respaldo, inventariarlas y resolver su conciliación antes de sustituir la base activa.

## Permisos para administración de usuarios

La migración incorpora `sesiones.gestionar` y `asistencias.registrar` al catálogo. Aza autorizó ambos permisos y las reglas de transferencia, finalización, cancelación, asistencia histórica y privacidad. La constancia en GitHub está pendiente. La concesión explícita depende de las Issues de administración de usuarios y roles de Aza. El administrador valida perfiles de su institución desde ese módulo. La validación por Superadministrador corresponde a una etapa posterior. La Issue #24 comprueba el estado `validado` y mantiene separadas la concesión de permisos y la validación de perfiles. Para gestión institucional de sesiones se conserva `cursos.gestionar` junto con rol administrativo o de coordinación. La asistencia administrativa requiere expresamente `asistencias.registrar`.

Los motivos de cancelación se conservan en los eventos `sesiones.cancelar` de bitácora y están disponibles en el detalle autorizado. El registro inicial de asistencia mantiene su responsable y fecha. Las correcciones agregan eventos independientes con el motivo y los valores anterior y nuevo.

La elegibilidad de asistencia usa el estado de la inscripción al comenzar la sesión y su vigencia adquirida. La consulta de sesiones del aula usa esa evidencia en el momento de acceso. La activación sin vencimiento requiere un evento `vigencia.activar` coherente. Para una inscripción legada con fechas completas y sin cambios posteriores, el inicio y el vencimiento explícitos acreditan un período limitado. La prórroga requiere que su fecha y los vencimientos anterior y nuevo sean coherentes con la inscripción y, si existe, con la activación auditada. Las fechas incompletas o contradictorias restringen la operación afectada. El aula conserva sus reglas de acceso a materiales.

Al finalizar una asignación, cancelar una sesión o vencer una inscripción, Aula Verde deja de entregar el enlace conforme a sus reglas de acceso. La admisión mediante una URL previamente copiada depende de los controles del proveedor de la reunión.

## Política de grabaciones y propuesta de esquema

Aza autorizó expresamente aplazar las grabaciones a una Issue posterior. La propuesta queda documentada y la Issue #24 conserva el esquema actual. Aza confirmó que el administrador o coordinador autorizado define la política por edición, que grabar es opcional y que los enlaces de grabaciones tienen acceso restringido. El esquema actual puede guardar un enlace de reunión en `sesiones.enlace_virtual` y materiales externos en `materiales_curso.url_externa`, ligados a un módulo del curso. `ediciones` carece de un campo de política y una sesión carece de un enlace de grabación independiente. Un material del curso tampoco delimita por sí mismo el acceso a una edición o un grupo.

Para una entrega posterior se propone una política explícita en `ediciones`, con estados «no configurada», «no permitida» y «opcional». Si se aprueba un solo enlace externo por sesión, se propone un campo nullable independiente en `sesiones`. Antes de implementar, Aza debe aprobar esa cardinalidad, los estados, quién publica o retira enlaces y qué vigencia y pertenencia se exigen para verlos. La propuesta conserva las ediciones existentes sin política inferida y deja la autenticación del enlace externo bajo control del proveedor. Estas dos modificaciones de esquema quedan pendientes de autorización.

## Revisión visual local con datos aislados

### Preparar e iniciar desde PowerShell

Mantener Docker cerrado. Abrir una consola dedicada y ejecutar estos comandos con PHP 8.4 y las dependencias que ya están en la copia.

```powershell
Set-Location -LiteralPath 'C:\Users\M\Downloads\proyecto\tesis-sistema-gestor-cursos'
php -v
php --ri pdo_sqlite
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\issue24-visual.ps1
```

La política de ejecución se aplica solo al proceso hijo. El lanzador crea un directorio nuevo en la carpeta temporal de Windows. Laravel busca archivos de entorno únicamente allí y recibe una clave efímera, cachés propias y una única conexión configurada, SQLite sin URL. Antes de migrar se comprueban el entorno efectivo `testing`, el driver PDO, la ruta exacta de `main` mediante `PRAGMA database_list`, la ausencia de otras bases adjuntas y de conexiones configuradas a otros motores, las claves foráneas activas y el esquema vacío. Las peticiones vuelven a comprobar la conexión. Si la preparación falla, el servidor queda detenido.

Esperar a ver `Aislamiento verificado: testing, PDO sqlite, solo main, FK activas, esquema vacío.`, `Migraciones registradas: 39` y el anuncio del servidor en `http://127.0.0.1:8024`. Anotar la fecha impresa como horario del cruce. Usar solo esta dirección durante la revisión. Al terminar, presionar **Ctrl+C**. Cada nuevo arranque crea otra base y restaura el escenario inicial.

### Cuentas y rutas

Iniciar sesión en `http://127.0.0.1:8024/login`. Todas las cuentas son ficticias y usan la contraseña de prueba `Visual24!SoloLocal`. Usar perfiles de navegador separados para mantener sesiones simultáneas, o cerrar sesión antes de cambiar de cuenta.

| Correo | Perfil | Ruta inicial |
| --- | --- | --- |
| `coordinador@example.test` | Coordinación con gestión y asistencia | `/gestion/1/grupos/1?instructores=asignados#instructores-grupo` |
| `titular@example.test` | Instructora activa y validada, asignada a A | `/agenda-instructor/1` |
| `relevo@example.test` | Instructor activo y validado, asignado a A y B | `/agenda-instructor/1` |
| `sustituto@example.test` | Instructora validada, elegible para sustituir | `/agenda-instructor/1` |
| `vigente@example.test` | Participante de A con acceso vigente | `/mis-cursos/1/aula` |
| `vencida@example.test` | Participante de A con acceso vencido | `/mis-cursos/2/aula` |
| `otro-grupo@example.test` | Participante vigente de B | `/mis-cursos/3/aula` |
| `legada@example.test` | Participante de A sin evidencia completa de vigencia | Fila `Inscripción 4` en la asistencia |

### Recorrido manual para Esmeralda

1. **Asignaciones.** Como coordinación, abrir el grupo A desde la tabla. En **Mostrar**, alternar entre **Asignados al grupo** e **Historial de asignaciones** y pulsar **Filtrar**. Comprobar las asignaciones vigentes de Titular y Relevo y el período cerrado de Titular con fechas UTC, responsable y motivo. Intentar **Finalizar asignación** de Titular con el motivo «Revisión visual» y comprobar que se bloquea por la sesión futura a su cargo.
2. **Agenda, aulas y privacidad inicial.** Como Titular, abrir su agenda y el detalle `/academico/1/grupos/1/sesiones/2`. Comprobar **Abrir reunión** en la sesión futura. Como participante vigente, abrir su aula y comprobar el enlace de A y la ausencia de sesiones de B. Como participante de B, comprobar la sesión de B y abrir directamente `/mis-cursos/1/aula` para verificar el 404. Como participante vencida, abrir su aula y verificar el 403 sin enlace. Las URLs de reunión usan `example.com` como destino de muestra. Basta comprobar el enlace en pantalla o en el inspector.
3. **Asistencia y sesión realizada.** Como Titular, abrir `/academico/1/grupos/1/sesiones/1`. En **Inscripción 1**, elegir **Presente** y pulsar **Registrar asistencia**. Cambiar a **Justificada**, escribir «Corrección visual» y pulsar **Corregir asistencia**. En **Inscripción 4**, intentar registrar **Presente** y comprobar que el aviso identifica esa fila por falta de evidencia histórica. Pulsar **Marcar como realizada** y verificar **Realizada** y la conservación de la asistencia. Como coordinación, abrir también `/academico/asistencia` y localizar `VISUAL-A`.
4. **Programación y cruce del grupo.** Como coordinación, abrir `/academico/1/grupos/1/sesiones`. Usar la fecha impresa por el script. Con Titular como responsable, intentar programar «Cruce del grupo» de **10:30 a 11:30** y comprobar el error. Programar «Sesión adicional» de **12:00 a 13:00** con `https://example.com/issue24-adicional`. Abrir su detalle desde el listado, cancelarla con el motivo «Prueba de programación» y comprobar el estado y el motivo.
5. **Transferencia y cruce del instructor.** En `/academico/1/grupos/1/sesiones/2`, elegir **Instructor Relevo**, escribir «Cambio de responsable» y pulsar **Transferir sesión**. Comprobar el rechazo porque Relevo tiene otra sesión en B a la misma hora. Abrir `/academico/1/grupos/2/sesiones/3` y cancelarla con el motivo «Liberar horario». Repetir la transferencia en A y verificar el nuevo responsable. Luego intentar programar en B, desde `/academico/1/grupos/2/sesiones`, una sesión con Relevo de **10:30 a 11:30** de esa fecha. Comprobar que el cruce entre ediciones impide guardar aun con el horario liberado en B.
6. **Sustitución y finalización.** Volver al filtro de asignados de A. En la fila de Titular, seleccionar **Elegir sustituto**, escribir «Relevo de prueba» en la fila de Sustituta y pulsar **Sustituir**. Revisar que el historial registra el cierre de Titular y el nuevo período. En el grupo B, abrir `/gestion/1/grupos/2?instructores=asignados#instructores-grupo`, finalizar la asignación de Relevo con el motivo «Cierre de prueba» y confirmar que aparece en el historial de B. Relevo sigue asignado a A.
7. **Revocación.** Recargar la agenda de Titular y abrir la URL directa de la sesión de A transferida. Comprobar que desaparece de su agenda y que el detalle devuelve 403. Como Relevo, abrir ese detalle y verificar el enlace. Como participante vigente, confirmar que su aula todavía ofrece el enlace de A tras la transferencia. Como coordinación, cancelar la sesión 2 con el motivo «Revocación de prueba». Recargar el aula de la cuenta vigente y la agenda de Relevo para verificar que la sesión cancelada deja de mostrar **Abrir reunión**. Desde la coordinación, comprobar que el detalle conserva el motivo.
8. **Alcance de modalidad.** Como coordinación, visitar `/academico/1/grupos/3/sesiones` y confirmar el 404 del grupo autogestionado.

### Lista visual

- **Escritorio:** comprobar que se distinguen los estados, responsables, horarios, acciones y mensajes. Usar los filtros y confirmar el estado vacío con una búsqueda sin coincidencias.
- **320 px:** comprobar que formularios, filas y controles se ajustan sin scroll horizontal de página ni texto cortado.
- **Zoom al 200 %:** comprobar que se puede leer y completar un formulario, corregir una fila y seguir los enlaces de navegación.
- **Teclado:** recorrer con **Tab** y **Shift+Tab**, activar con **Enter** o **Espacio** y confirmar el orden, el foco visible y el retorno a la fila con error.
- **Claro y oscuro:** alternar con el control visible de tema y comprobar contraste de texto, foco, estados y errores en agenda, aula y asistencia.

Registrar cuenta, ruta, tamaño, tema y resultado de cada comprobación. La revisión visual queda pendiente hasta completar el recorrido manual en el navegador.
