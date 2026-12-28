# TA-06 · Acreditaciones internas como requisitos de inscripción

Cada requisito interno se cumple con una sola de sus alternativas autorizadas. El servicio comprueba todos los criterios de esa alternativa en una sola inscripción de origen confirmada del titular. Las inscripciones canceladas quedan excluidas y las entregas de diferentes inscripciones se evalúan por separado. El origen y el destino pertenecen a la misma institución. Para un curso completo se exigen los módulos obligatorios y la asistencia cuando la edición acompañada la requiere. Para un módulo específico se exigen su final y sus actividades obligatorias. Un acceso de origen vencido conserva las acreditaciones comprobables. [Issue #41](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/41) · [TA-06](CRITERIOS_ACEPTACION_Y_PRUEBAS.md) · [DP-03](DECISIONES_PRODUCTO_V2.md) · [RN-CUR-03](REGLAS_NEGOCIO_V2.md)

En Gestión, el administrador o coordinador con `cursos.gestionar` elige el grupo de origen y, si corresponde, el módulo. Al añadir un grupo se fijan las revisiones publicadas del final y de las actividades obligatorias. Se pueden autorizar revisiones publicadas adicionales de esas mismas actividades, anteriores o posteriores, indicando el motivo de su compatibilidad. Cada actividad puede acreditarse con cualquiera de sus revisiones autorizadas. La publicación de una revisión por sí sola conserva la configuración existente. Un expediente sin revisión comprobable conserva su historial. La evidencia externa sigue el flujo documental con revisión humana.

Después de la primera inscripción, un requisito interno existente y exclusivo del curso se puede ampliar agregando un grupo alternativo o revisiones compatibles. La operación conserva las alternativas, actividades y revisiones históricas y registra el motivo y las incorporaciones en bitácora. Los requisitos compartidos conservan su configuración. El alta de requisitos nuevos se limita a cursos sin historial. Continúan la validación institucional y el rechazo de dependencias circulares.

Las alternativas de un requisito pueden proceder de cursos distintos de la misma institución. Autorizar esa equivalencia es una decisión administrativa explícita de la persona con rol de administración o coordinación y el permiso `cursos.gestionar`. Al añadir una alternativa a un requisito existente, el sistema exige el motivo y lo registra en bitácora con el grupo, el módulo y las revisiones autorizadas. No evalúa la afinidad entre los contenidos, por lo que el motivo debe justificar la equivalencia académica. Cada alternativa conserva sus propios criterios, que son la calificación mínima de su edición, sus actividades exigidas con las revisiones autorizadas y la asistencia cuando corresponde. La ficha pública muestra el curso, la edición y el grupo de cada una.

La confirmación registra el requisito, la alternativa, la inscripción de origen y las revisiones utilizadas. La ficha pública distingue el curso, edición, grupo y módulo de cada alternativa e identifica las revisiones aceptadas por actividad. El titular autenticado consulta su cumplimiento sin exponer notas ni archivos.

## Inventario del esquema

La migración `2026_12_27_000001_create_requisitos_internos.php` crea dos tablas. Todas las columnas nuevas son identificadores de tipo `BIGINT UNSIGNED` en MariaDB. Hay **cinco claves foráneas**, todas con `ON DELETE RESTRICT`.

| Tabla | Clave primaria | Columnas con claves foráneas |
| --- | --- | --- |
| `requisitos_internos` | `id` | `requisito_id → requisitos.id` (`ri_requisito_fk`), `grupo_origen_id → grupos.id` (`ri_grupo_fk`), `modulo_origen_id → modulos_curso.id` (`ri_modulo_fk`). Solo `modulo_origen_id` admite nulos. |
| `requisito_interno_versiones` | `(requisito_interno_id, actividad_version_id)` | `requisito_interno_id → requisitos_internos.id` (`riv_interno_fk`), `actividad_version_id → actividad_versiones.id` (`riv_actividad_version_fk`). |

El índice único `ri_requisito_grupo_uq` permite una alternativa por par requisito–grupo. Del grupo se derivan la edición, el curso y la institución a través de la categoría. La obligatoriedad permanece en `curso_requisito`. Las relaciones nuevas reutilizan las versiones publicadas de cada actividad. El esquema y los datos de las tablas previas se conservan. La reversión directa exige que ambas tablas nuevas estén vacías y elimina primero la tabla de versiones aceptadas.

## Actualización de entornos aislados

1. Después de integrar TA-06, identificar el commit compartido y conservar cualquier cambio propio antes de actualizar una copia de trabajo. Usar una base aislada. Para comprobar la actualización con historial, restaurar en esa instancia una copia de pruebas autorizada.
2. Confirmar la instancia y el nombre de la base. En la copia aislada, ejecutar `php artisan migrate:status`, luego `php artisan migrate` y nuevamente `php artisan migrate:status`. En el esquema base de esta rama se pasa de 50 a 51 migraciones. Verificar las dos tablas y las cinco referencias del inventario.
3. **Esmeralda, #31.** Registrar el commit del ensayo. Repetir la inscripción con un requisito interno, el cálculo de avance y la emisión y descarga de constancia. El cálculo de evaluación y asistencia se comparte con constancias y sus resultados esperados se mantienen. Las cargas de la #26 siguen perteneciendo al recorrido de aprendizaje. [Issue #31](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/31) · [Issue #26](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/26)
4. **Judith, #36 y #37.** Revisar la ficha pública y la pantalla de requisitos de Gestión en la versión integrada. Para las capturas del manual, usar un curso de prueba con requisito interno y verificar la ficha como visitante y como titular con y sin acreditación. [Issue #36](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/36) · [Issue #37](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/37)

## Verificación reproducible

- SQLite en memoria mediante `php vendor/bin/phpunit --do-not-cache-result`. Los casos de TA-06 están en `tests/Feature/AcreditacionInternaInscripcionTest.php`.
- MariaDB 11.8.9 en una red interna con la base desechable `aula_test_ta06` y una cuenta limitada a ese esquema. Desde el contenedor PHP de pruebas, ejecutar `php tests/Integration/acreditaciones-internas-mariadb.php --migrate-isolated aula_test_ta06`. El ensayo prepara el esquema anterior y datos ficticios, compara esquema y filas existentes, verifica la reversión y reaplicación, y prueba una confirmación concurrente con una evaluación.

La suite completa del candidato sobre 16b7e89 devolvió OK (648 tests, 6501 assertions) en SQLite. El ensayo en MariaDB 11.8.9 verificó 51 migraciones, las cinco referencias restrictivas, la unicidad por requisito y grupo y la conservación del esquema y contenido de las 48 tablas previas cotejadas. También comprobó la ampliación posterior a la primera inscripción, la concurrencia y los reportes de ocupación y avance. Las salidas se conservan en backups/issue41-ta06-alternativas/, ignorado por Git.
