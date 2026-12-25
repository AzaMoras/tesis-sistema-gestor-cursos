# Versionado académico de actividades y cuestionarios

Implementación de la Issue #68 sobre el esquema normalizado de la Issue #65.

## Publicación e historial

- `actividades` mantiene la identidad, el tipo y la pertenencia al módulo y al grupo. `actividad_versiones` guarda el contenido y los criterios de cada revisión. El borrador se puede editar. Al publicar se sella en la misma transacción que la bitácora `actividades.publicar`, con la revisión publicada y la anterior cuando existe. Las publicaciones exigen el permiso vigente sobre el grupo.
- Las preguntas pertenecen a una revisión y las opciones se numeran dentro de cada pregunta. Cada entrega admite una opción por pregunta, con una clave foránea a la opción y un disparador que verifica la revisión. Las revisiones publicadas, sus preguntas y sus opciones quedan protegidas contra cambios. MariaDB verifica la revisión publicada y la pertenencia de la respuesta con lecturas bloqueantes, incluso cuando la transacción ya abrió una instantánea.
- El tipo, el módulo y la obligatoriedad se conservan al publicar revisiones de una misma actividad. `obligatoria` se copia intencionalmente a cada revisión como parte de los criterios que se aplicaron. La publicación valida que la copia coincida con el valor de la revisión vigente o, para una actividad anterior, con `configuracion_json`. El JSON anterior se conserva como respaldo de los criterios históricos. Al publicar una actividad obligatoria por primera vez se comprueba el módulo y el grupo afectados. Si agregarla retiraría una acreditación ya obtenida, se rechaza la publicación y se conserva el borrador.
- Las entregas anteriores conservan sus respuestas JSON y sus evaluaciones. Una entrega cuya revisión original no se pueda identificar conserva `actividad_version_id = NULL`. La aplicación puede capturar una revisión a partir de la configuración antigua vigente para intentos nuevos si dispone de los datos requeridos. Esa captura no se atribuye retroactivamente a las entregas anteriores. Un final antiguo en curso puede concluir con su configuración y plazo originales si todavía se pueden comprobar.

## Inicio, plazo y cancelación

«Iniciar intento» comprueba titularidad, inscripción y vigencia. Si ya hay un intento válido, abre el mismo. Si corresponde iniciar uno nuevo, registra la revisión publicada, el inicio y el plazo aplicable. La entrega y la evaluación usan esa revisión y ese vencimiento aunque después se publique otra. La inscripción no fija la revisión. El acceso vigente sigue siendo necesario para entregar.

Consultar la actividad no crea un intento. Confirmar «Iniciar intento» guarda una entrega `en_curso`, también para prácticas y evidencias sin temporizador. El flujo vigente de cancelación, implementado en `InscripcionService::inscripcionParaCancelar`, impide cancelar una inscripción con historial académico. Esto incluye intentos en curso, enviados y vencidos. La regresión comprueba que, si hay un intento en curso, la solicitud de cancelación se rechaza y la inscripción sigue confirmada.

La revisión cubre la actividad y los criterios propios de su evaluación. Módulos, títulos de módulos, materiales y políticas de edición siguen en sus tablas actuales. El alcance no permite reconstruir qué revisión de un material consultó un participante. La protección de acreditaciones documentada arriba se aplica al publicar actividades.

## Reversión y recuperación

1. Antes de aplicar la migración, conservar y verificar un respaldo consistente de la base, los archivos privados relacionados y el código que lo acompaña. Identificar la migración `2026_12_24_000001_versionar_actividades_academicas` en el historial de migraciones.
2. Si `actividad_versiones` está vacía, ejecutar la reversión de esa migración en un ensayo aislado y verificar la ausencia de las cuatro tablas nuevas y de `entregas.actividad_version_id`. Comparar el historial de migraciones y comprobar entregas, evaluaciones y constancias contra el respaldo.
3. Si hay borradores o revisiones, la reversión directa se bloquea antes de cambiar el esquema. Conservar además un respaldo del estado posterior y sus archivos privados. Restaurar el respaldo previo en una base aislada con el código correspondiente y verificar las relaciones, los historiales y los documentos.
4. Cotejar ambas copias y contabilizar los cambios posteriores. El esquema anterior carece de representación para las nuevas revisiones y sus respuestas. Mantener el estado versionado disponible para recuperar esos registros. Cualquier sustitución de la base exige reconciliar primero los cambios posteriores y aprobar por separado la recuperación.

## Evidencia del ensayo aislado

El ensayo del 24 de diciembre usó MariaDB `11.8.9-MariaDB-ubu2404` y datos ficticios. Antes de migrar se verificó el esquema vacío y la identidad del servidor frente al contenedor desechable. Se aplicaron las 50 migraciones y se revirtió y reaplicó la de la Issue #68 con una entrega histórica y su evaluación. Se conservaron el JSON, la calificación y el vínculo histórico sin versión asignada. Con revisiones guardadas, la reversión se bloqueó.

En `REPEATABLE READ`, las carreras de inserción de un intento durante la publicación y de inserción de una respuesta durante el registro de su intento esperaron la primera transacción. Con `innodb_snapshot_isolation` activo, MariaDB puede abortar la instantánea anterior con `ER_CHECKREAD` (1020). En ambas carreras SQL se comprobó el reintento completo de la transacción y la confirmación con la revisión correcta. En una tercera carrera, `ActividadesAcademicas::iniciar` confirmó la revisión publicada en paralelo y conservó la de un intento anterior. `SHOW CREATE TRIGGER` confirmó los bloqueos compartidos en los cuatro disparadores. El ensayo también comprobó que se detectaba el riesgo de retirar la acreditación al publicar una obligatoria. [Aislamiento de instantánea en MariaDB](https://mariadb.com/docs/server/reference/sql-statements/administrative-sql-statements/set-commands/set-transaction)
