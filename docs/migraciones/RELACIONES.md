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
- `cursos (1) → modulos_curso (N) → materiales_curso (N)`; `actividades` referencia cursos y opcionalmente módulo y grupo.
- `inscripciones (1) → entregas (N)` y `actividades (1) → entregas (N)`; `entregas (1) → evaluaciones (0..1)`.
- `inscripciones (1) → asistencias (N)`; `sesiones (1) → asistencias (N)`.
- `inscripciones (1) → constancias (0..1)`.
- `inscripciones (1) → pagos (N)`.
- `bitacora` e `inactivos` usan par entidad/registro_id como referencia lógica, no FK polimórfica.

## Normalización de cursos · Issue #65, Bloque 1

`cursos.categoria_id` es obligatorio y referencia `categorias_curso.id` con borrado restringido. La institución se obtiene de `categorias_curso.institucion_id`. La migración valida todos los cursos, incluidas las bajas lógicas, antes de retirar la columna redundante, su FK y el índice asociado. Si hay alguna discrepancia, se debe detener el procedimiento e investigar la pertenencia con el equipo.

### Reversión

1. Confirma el servidor y el esquema objetivo. Pon la aplicación en mantenimiento y detén los procesos en segundo plano durante todo el cambio de esquema y código. Conserva un respaldo verificado y ensaya sobre una restauración aislada.
2. Comprueba en `migrate:status` que `2026_12_23_000001_normalizar_institucion_cursos` sea la última migración aplicada. Si existen migraciones posteriores, revisa sus dependencias antes de continuar.
3. Desde la versión que contiene la migración, ejecuta:

   ```sh
   php artisan migrate:rollback --step=1 --path=database/migrations/2026_12_23_000001_normalizar_institucion_cursos.php
   ```

   La reversión reconstruye `cursos.institucion_id` a partir de la categoría de cada curso, incluidos los creados después de normalizar. Restaura la obligatoriedad de la columna, su FK y el índice `(institucion_id, estado)`.
4. Verifica que cada valor reconstruido coincide con su categoría, que se conservan los identificadores y que el esquema tiene las restricciones anteriores. Si una interrupción en MariaDB dejó la columna nullable, mantén las escrituras detenidas y vuelve a ejecutar la reversión después de comprobar que la migración sigue aplicada.
5. Restaura el código compatible con el esquema anterior antes de reanudar las escrituras.
