# Relaciones clave del modelo

- `sedes (1) → instituciones (N opcional)` mediante `instituciones.sede_id`.
- `users (N) ↔ roles (N)` mediante `usuario_rol` + `institucion_id`.
- `roles (N) ↔ permisos (N)` mediante `rol_permiso`.
- `users (1) → participantes (0..1)`; `users (1) → instructores (0..1)`.
- `instituciones (1) → solicitudes_registro (N)` y `solicitudes_registro (1) → documentos_solicitud (N)`.
- `instituciones (1) → categorias_curso (N) → cursos (N)` mediante `categorias_curso.institucion_id` y `cursos.categoria_id`; `cursos (1) → ediciones (N)`; `ediciones (1) → grupos (N)`.
- `grupos (N) ↔ instructores (N)` con `grupo_instructor`; `grupos (1) → sesiones (N)`.
- `cursos (N) ↔ requisitos (N)` mediante `curso_requisito`; `participantes (N) ↔ requisitos (N)` mediante `participante_requisito`.
- `participantes (N) ↔ grupos (N)` mediante `inscripciones`; se garantiza una inscripción por par participante-grupo.
- `lista_espera` conecta participante y grupo; registra posición/oferta simplificada.
- `cursos (1) → modulos_curso (N) → materiales_curso (N)`; `actividades` obtiene el curso desde su módulo o desde la edición de su grupo. La referencia directa se usa para actividades sin módulo ni grupo.
- `inscripciones (1) → entregas (N)` y `actividades (1) → entregas (N)`; `entregas (1) → evaluaciones (0..1)`.
- `inscripciones (1) → asistencias (N)`; `sesiones (1) → asistencias (N)`.
- `inscripciones (1) → constancias (0..1)`.
- `inscripciones (1) → pagos (N)`.
- `bitacora` e `inactivos` usan par entidad/registro_id como referencia lógica, no FK polimórfica.

## Normalización de cursos · Issue #65, Bloque 1

`cursos.categoria_id` es obligatorio y referencia `categorias_curso.id` con borrado restringido. La institución se obtiene de `categorias_curso.institucion_id`. La migración valida todos los cursos, incluidas las bajas lógicas, antes de retirar la columna redundante, su FK y el índice asociado. Si hay alguna discrepancia, se debe detener el procedimiento e investigar la pertenencia con el equipo.

Está prohibido trasladar una categoría de curso a otra institución, también mediante SQL de mantenimiento o cargas de datos. Cambiar su institución trasladaría la pertenencia de todos sus cursos, incluidos los históricos. La gestión de categorías conserva la institución asignada al crearlas.

### Reversión

1. Confirma el servidor y el esquema objetivo. Pon la aplicación en mantenimiento y detén los procesos en segundo plano durante todo el cambio de esquema y código. Conserva un respaldo verificado y ensaya sobre una restauración aislada.
2. Consulta `php artisan migrate:status` y anota el número de lote de `2026_12_23_000001_normalizar_institucion_cursos`. Si hay migraciones posteriores, comprueba que sean compatibles con la reversión antes de continuar.
3. Desde la versión que contiene la migración, sustituye `NUMERO_DE_LOTE` por el número de lote verificado y ejecuta:

   ```sh
   php artisan migrate:rollback --batch=NUMERO_DE_LOTE --path=database/migrations/2026_12_23_000001_normalizar_institucion_cursos.php
   ```

   La reversión reconstruye `cursos.institucion_id` a partir de la categoría de cada curso, incluidos los creados después de normalizar. Restaura la obligatoriedad de la columna, su FK y el índice `(institucion_id, estado)`. Si el lote incluye otras migraciones, Laravel puede mostrar `Migration not found` para las excluidas por `--path`. Confirma el resultado con el paso 4.
4. Confirma en `migrate:status` que la migración de cursos figure como pendiente y que las demás conserven su estado. Comprueba con `SHOW CREATE TABLE cursos` que `institucion_id` existe como `NOT NULL`, con su FK hacia `instituciones` y el índice `(institucion_id, estado)`. Coteja los identificadores y la pertenencia de cada curso con su categoría. Si falta alguna comprobación, mantén la aplicación en mantenimiento. Si una interrupción en MariaDB dejó la columna nullable y la migración sigue aplicada, revisa el estado y vuelve a ejecutar la reversión del mismo lote.
5. Restaura el código compatible con el esquema anterior antes de reanudar las escrituras.

## Normalización de actividades · Issue #65, Bloque 2

`actividades.curso_id` conserva su FK y solo se registra cuando `modulo_id` y `grupo_id` están vacíos. Con ambas referencias presentes, el módulo y la edición del grupo deben pertenecer al mismo curso. La migración comprueba las correspondencias, incluidas las bajas lógicas, antes de vaciar los valores redundantes. Los disparadores rechazan actividades sin pertenencia, referencias redundantes y cambios en módulos, grupos o ediciones que trasladarían actividades ya vinculadas. Los identificadores se conservan para entregas, evaluaciones y constancias.

`Curso::actividades()` se usa para consultas, incluidas `whereHas` y `withCount`. La relación obtiene `curso_resuelto_id` de una subconsulta que reúne las actividades directas, por módulo y por grupo. Para crear o modificar actividades, usa el servicio `ActividadesAcademicas`, que valida y guarda la pertenencia en el contexto correspondiente.

Para revertir, pon la aplicación en mantenimiento, detén los escritores y comprueba el respaldo. Consulta `php artisan migrate:status` para identificar el lote de la migración de actividades y verifica la compatibilidad de cualquier migración posterior. Desde la versión que contiene la migración, sustituye `NUMERO_DE_LOTE` por el valor verificado y ejecuta:

```sh
php artisan migrate:rollback --batch=NUMERO_DE_LOTE --path=database/migrations/2026_12_23_000002_normalizar_curso_actividades.php
```

La reversión reconstruye `curso_id`, incluidas las actividades creadas tras normalizar, y lo vuelve obligatorio. Confirma en `migrate:status` que la migración de actividades figura como pendiente y la de cursos sigue aplicada. Comprueba que `actividades.curso_id` vuelve a ser `NOT NULL` con su FK, que los disparadores del Bloque 2 se retiraron y que la pertenencia y el historial se conservan. Luego vuelve al código del Bloque 1. En MariaDB hay pasos DDL con confirmación implícita. Tras una interrupción, conserva el mantenimiento y verifica el registro de migraciones, la nulabilidad de la columna y los disparadores antes de reintentar.

## Normalización de invitaciones · Issue #65, Bloque 4

Cada invitación tiene un solo destinatario. Las globales guardan `user_id` directamente. Las institucionales guardan `asignacion_id` y obtienen el usuario mediante `usuario_rol.user_id`. La migración coteja ambas referencias, incluidas las invitaciones históricas, antes de retirar el titular duplicado. Protege el origen de la invitación y conserva la invalidación por cambios de cuenta en ambos ámbitos.

**Excepción histórica explícita.** Se conserva `expira_en` como el vencimiento registrado al emitir la invitación, aunque la regla actual lo calcule como 12 horas desde `emitida_en`. El estado de envío, las aceptaciones y las revocaciones describen hechos de cada invitación. Las suspensiones y revocaciones de rol en `inactivos` conservan el ámbito y las fechas de la medida administrativa.

Para aplicar o revertir, confirma el servidor y el esquema, comprueba el respaldo, pon la aplicación en mantenimiento y detén los procesos que escriben o envían invitaciones. Consulta `php artisan migrate:status` para identificar el lote y revisa las dependencias posteriores. Para revertir, sustituye `NUMERO_DE_LOTE` por el lote verificado:

```sh
php artisan migrate:rollback --batch=NUMERO_DE_LOTE --path=database/migrations/2026_12_23_000003_normalizar_destinatario_invitaciones.php
```

Confirma que esta migración figura como pendiente y que cursos y actividades siguen aplicadas. Comprueba que `user_id` vuelve a ser obligatorio y coincide con la asignación cuando existe. Coteja los identificadores, vencimientos, aceptaciones y revocaciones, y verifica que el disparador de cambios de cuenta vuelve a usar la referencia directa. Mantén el mantenimiento hasta completar esas verificaciones y restaurar el código compatible. MariaDB confirma DDL de forma implícita. Si se interrumpe el procedimiento, verifica primero el registro de migraciones, la nulabilidad y los disparadores.
