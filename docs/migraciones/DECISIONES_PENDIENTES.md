# Decisiones y validaciones pendientes

Lista inicial del diseño, revisada el 29 de diciembre de 2026 sobre el esquema de 51 migraciones. Los puntos 1, 3, 8 y 11 describen lo ya resuelto por las Issues #65, #66 y #68. Los demás conservan las advertencias originales, y las reglas vigentes están en [Reglas de negocio v2](../REGLAS_NEGOCIO_V2.md).

1. **Exámenes:** las preguntas, opciones y respuestas de los cuestionarios tienen tablas propias, ligadas a la versión de cada actividad, y la aplicación las corrige automáticamente. `actividades.configuracion_json` conserva la configuración anterior al versionado. `entregas.respuestas_json` guarda los metadatos del intento, las respuestas de texto o enlace y las opciones de los cuestionarios sin versión. No existe un banco de preguntas reutilizable. [Versionado académico](../VERSIONADO_ACADEMICO.md)
2. **Roles multiinstitución:** las asignaciones de `usuario_rol` conservan su institución obligatoria. La Issue #43 agrega `usuario_rol_global` para Superadministración, con integridad referencial y unicidad. Las Policies y servicios conservan el alcance académico por institución y recurso. [Matriz de roles](../SUPERADMINISTRACION_GLOBAL.md#matriz-de-roles-y-permisos)
3. **Referencias interinstitucionales:** la institución de un curso se obtiene de su categoría, por lo que no puede discrepar de ella. Las claves foráneas NO garantizan que los instructores y los grupos compartan institución. Validar en servicios/policies o reforzar con FKs compuestas.
4. **Cupos y pagos:** transacciones con bloqueo de filas para evitar sobrecupo y doble confirmación. Concurrencia e idempotencia de notificaciones del proveedor de pagos.
5. **Inscripción gratuita:** precio 0 no requiere pago; el estado no debe quedar `pendiente_pago` por defecto sin lógica de negocio.
6. **Lista de espera:** `posicion` única por grupo; evitar colisiones al reordenar. Sin historial separado de múltiples ofertas vencidas.
7. **Sesiones y asistencia:** verificar que `sesiones.grupo_id` coincida con `inscripciones.grupo_id` antes de guardar una asistencia.
8. **Actividades:** `curso_id` solo se registra cuando faltan `modulo_id` y `grupo_id`. Los disparadores comprueban que el módulo y el grupo correspondan al mismo curso. No enviar al navegador las respuestas correctas. Las actividades se versionan: una versión publicada es inmutable y cada intento conserva la suya. Queda por decidir si también se versionan los módulos y los materiales.
9. **Evaluaciones:** comprobación `0 <= calificacion <= puntaje_maximo` en aplicación; evaluar restricción SQL adicional. `ponderacion` por curso/grupo debe ser coherente.
10. **Documentos:** almacenamiento privado, tamaños y MIME validados, control de acceso, retención de datos y auditoría.
11. **Soft deletes:** `deleted_at` conserva el registro. `inactivos` almacena historial manual de bajas/restauraciones y no actúa como cascada ni como FK polimórfica real. La desactivación de la oferta (Issue #66) cambia `estado` a `inactiva` y se registra en `bitacora`; no usa `deleted_at` ni `inactivos`.
12. **Pagos y reembolsos:** monto reembolsado agregado sin detalle de cada devolución. Si se requiere trazabilidad financiera rigurosa, recuperar tabla `reembolsos` y órdenes de pago.
13. **Sedes:** datos de infraestructura informativos, NO espacios físicos donde impartir clases.
14. **Usuarios nuevos:** `users.password` viene NOT NULL desde el proyecto base; generar hash aleatorio no utilizable y enviar enlace con token de activación/establecimiento de contraseña. No enviar contraseñas en correo.
15. **Nombres de tablas ya existentes:** NO copiar sobre una BD que ya tenga tablas equivalentes. Adaptar migraciones a cambios incrementales.
