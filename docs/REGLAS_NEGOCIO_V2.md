# Aula Verde — Reglas de negocio v2 (normativas de producto)

**Fecha:** 2026-11-10. Aplicar solo tras revisar esquema actual; este documento es la fuente funcional para tests de aceptación.

## Cuentas, identidad y autorización

**Ajuste temporal aprobado el 17/11/2026:** la primera versión no exige verificación de correo ni depende de SMTP. `auth.verification.enabled`, deshabilitada por defecto, permite restablecer el flujo futuro. Este ajuste sustituye la obligatoriedad previa mientras esté apagada.

- **RN-REG-01:** registro público de participantes mediante nombre, correo y contraseña; otros datos solo si son necesarios y justificados.
- **RN-REG-02:** exigir formato válido y unicidad del correo normalizado. Para la primera versión, crear la cuenta `activa`, con perfil Participante y `email_verified_at = null`, y permitir sesión inmediata. Con `auth.verification.enabled = false` no exigir verificación para el acceso de participante, enviar notificaciones de verificación ni mostrar avisos/botones que la exijan; sus rutas permanecen inhabilitadas. Mantener controles de autenticación, estado de cuenta, rol, permiso, institución y propiedad. Con la opción habilitada, exigir correo verificado y ofrecer el flujo nativo de verificación. El estado de cuenta y la verificación son independientes; nunca completar artificialmente `email_verified_at`. Prevenir enumeración de correos cuando corresponda.
- **RN-REG-03:** nunca aceptar `role`, `institution_id`, `permissions`, `account_status` o `email_verified_at` directamente de datos confiados al navegador como privilegios. Asignarlos únicamente desde reglas del servidor y en contexto institucional autorizado.
- **RN-REG-04:** usar `user_id` como identidad técnica; nombres repetidos son permitidos. No prometer prueba de identidad física ni detección perfecta de multicuentas.
- **RN-REG-05:** no pedir INE, CURP ni documentos para el registro general. Evidencias de prerrequisitos se solicitan por curso específico, se minimizan y se almacenan privadamente.
- **RN-REG-06:** conservar la gestión administrativa del personal y asignación de instructores; el público nunca elige rol privilegiado.
- **RN-REG-07:** el alta pública no asigna institución ni filas en `usuario_rol`, que exige ámbito institucional. El perfil Participante no concede permisos institucionales. Conservar límites de registro y login en ambos modos. No implementar recuperación de contraseña mediante correo sin servicio de envío configurado.

## Cursos, prerrequisitos e inscripción

- **RN-CUR-01:** la modalidad es `autogestionado` o `acompanado`, siempre 100 % virtual. Sesiones síncronas solo si corresponde.
- **RN-CUR-02:** los cursos abiertos no requieren grados académicos. Los cursos especializados pueden configurar prerrequisitos académicos específicos, proporcionales y visibles antes de inscribirse.
- **RN-CUR-03:** un curso o módulo acreditado **dentro de Aula Verde** puede satisfacer automáticamente un prerrequisito; evidencia externa requiere revisión humana autorizada, sin prometer conexión a API.
- **RN-CUR-04:** verificar institución, estado del grupo, cupo, requisitos y pago cuando proceda, dentro de la operación de negocio.
- **RN-CUR-05:** un participante no puede tener dos inscripciones activas al mismo grupo. Si se permite reinscripción tras cancelación, definir transición de estado y mantener historial sin violar restricciones existentes.
- **RN-CUR-06:** manejar concurrencia real de cupos con transacciones y bloqueo/condición atómica, probados sobre MariaDB, no solo SQLite.
- **RN-CUR-07:** administradores y coordinadores con permiso de gestión pueden desactivar la oferta de su institución de abajo hacia arriba: grupo, edición, curso y categoría. Todo descendiente directo debe estar inactivo, incluidos los borradores. Se exige motivo y confirmación y se registra la transición en la bitácora. La desactivación conserva el registro y no tiene reactivación desde la interfaz. El identificador de la categoría, la clave de la edición y el código del grupo quedan reservados en su ámbito y no pueden reutilizarse.
- **RN-CUR-08:** el grupo no puede desactivarse mientras tenga una reserva de pago vigente, solicitudes en espera u ofrecidas, sesiones programadas aunque su horario haya pasado, o inscripciones confirmadas en una edición acompañada que aún no termine en la zona horaria de México. Las inscripciones confirmadas conservan su acceso según su vigencia y su historial académico.
- **RN-CUR-09:** un registro inactivo impide altas, publicación y edición de la oferta dependiente. No admite requisitos nuevos. El contenido de un curso inactivo queda protegido si carece de inscripciones. Si las tiene, conserva las protecciones de contenido existentes. Las actividades y asignaciones de instructores siguen disponibles en grupos inactivos. Añadir módulos o actividades obligatorios puede aumentar los requisitos de quienes aún no concluyen. No retira las acreditaciones ya obtenidas.

## Acceso y vigencia

- **RN-VIG-01:** cada edición tiene `sin_vencimiento` o `con_vencimiento`, y una duración o fecha de expiración definida y visible antes de contratar o inscribirse.
- **RN-VIG-02:** modalidad predeterminada propuesta para **curso gratuito limitado**: 30 días desde activación, configurables por institución; prórroga gratuita opcional de 14 días una vez por inscripción. No forzar esos valores a cursos gratuitos permanentes o de pago.
- **RN-VIG-03:** advertir preferentemente a 7, 3 y 1 día de vencer; implementar notificaciones idempotentes y respetar preferencias/canales.
- **RN-VIG-04:** el vencimiento deshabilita nuevos intentos y nuevas entregas sujetas al plazo, no borra progreso histórico, evaluaciones, constancias ni evidencias existentes.
- **RN-VIG-05:** si existe prórroga o ampliación pagada, requerir aceptación y pago explícitos; ningún cargo ni deuda automática por vencer/reprobar.
- **RN-VIG-06:** estados y cambios de vigencia deben poder auditarse y calcularse desde fechas del servidor; no depender exclusivamente de cron para denegar acceso vencido.
- **RN-VIG-07:** casos de caída técnica, accesibilidad y cambios de política podrán recibir una extensión administrativa justificada con bitácora.

## Actividades, intentos y acreditación

- **RN-EVA-01:** cuestionarios de control/formativos tienen intentos ilimitados; mostrar retroalimentación pedagógica y evitar confundirlos con acreditación final.
- **RN-EVA-02:** finales por módulo o bloque tienen por defecto 3 intentos por **ciclo**. El límite y la duración del intento son configurables por el creador autorizado dentro de límites institucionales. Valor ilustrativo de duración: 30 minutos.
- **RN-EVA-03:** tiempo y consumos se verifican en servidor. Cada intento tiene inicio, fecha límite, envío, estado y resultado. La pérdida de conexión no debe crear un intento adicional inadvertidamente: operaciones idempotentes.
- **RN-EVA-04:** la calificación mínima se configura por curso; un valor ilustrativo es 80/100, no una regla global obligatoria.
- **RN-EVA-05:** un módulo se acredita según evaluaciones finales y actividades obligatorias aprobadas. La constancia requiere acreditar todos los módulos obligatorios y criterios complementarios establecidos; asistencia solo si aplica al formato acompañado.
- **RN-EVA-06:** agotados los intentos sin aprobar, el módulo entra en `reforzamiento_pendiente`. El participante debe **recompletar las actividades obligatorias definidas para el ciclo de recuperación** antes de abrir otro ciclo de finales.
- **RN-EVA-07:** mantener históricos inmutables de intentos, calificaciones, recuperaciones y versión del contenido. No borrar ni poner en cero módulos ya acreditados por reprobar otro.
- **RN-EVA-08:** actividades de respuesta objetiva pueden calificarse automáticamente con banco y respuestas; evidencias abiertas requieren revisión humana. Proteger respuestas correctas hasta el momento autorizado por la política académica.
- **RN-EVA-09:** la regla de selección de nota (por ejemplo, mejor intento) debe definirse y publicarse por curso; valor inicial propuesto: mejor intento válido. No cambiar retroactivamente después de recibir intentos, salvo proceso auditado.
- **RN-EVA-10:** ningún estudiante puede abrir finales con acceso vencido, salvo prórroga válida; permitir revisar sus resultados e historial cuando la cuenta esté activa.
- **RN-EVA-11:** todas las actividades se califican de 0 a 100 puntos y la calificación mínima se compara en esa escala. El servidor rechaza publicar una actividad o una revisión con otro puntaje máximo. Las versiones, los intentos y las calificaciones anteriores se conservan sin recalcular.

## Instructores y materiales

- **RN-INS-01:** conservar el rol `instructor` como mentor. Puede gestionar recursos del curso/grupo al que fue asignado y según permisos de institución; no adquiere control global.
- **RN-INS-02:** ofrecer materiales y videos de conceptos y ejercicios, con metadatos, orden, disponibilidad y control de acceso.
- **RN-INS-03:** programar clases en vivo por enlace a proveedor externo, no implementar motor de videollamadas propio. Definir fecha, zona horaria, anfitrión, enlace y política de grabación.
- **RN-INS-04:** instructor revisa entregas humanas, da retroalimentación y atiende dudas. La institución define si asistencia es requisito de aprobación.
- **RN-INS-05:** cambios que alteren una evaluación o un curso publicado deben quedar auditados y seguir límites de edición/versión.
- **RN-INS-06:** un Administrador con `usuarios.gestionar` valida el perfil docente en su institución al confirmar el alta o la asignación expresa del rol Instructor. El Superadministrador aplica las mismas comprobaciones al asignar Instructor desde la administración global. La primera validación cambia el perfil de `pendiente` a `validado` y registra `validado_por`. La bitácora registra institución, responsable y fecha UTC en la misma transacción. Una aprobación posterior en otra institución deja intacta la validación histórica del perfil. La validación docente no verifica el correo ni concede roles, permisos o grupos en otros contextos.

## Administración global

- **RN-ADM-01:** el Superadministrador tiene una asignación global independiente de las instituciones. Puede gestionar instituciones, designar administradores, consultar la bitácora y administrar cuentas y roles de terceros. Las operaciones académicas conservan sus controles de institución, permiso y propiedad.
- **RN-ADM-02:** el alta inicial exige un operador autorizado en una consola interactiva. La marca de inicialización permanece aunque se pierda el acceso. El autorregistro y los procesos institucionales quedan limitados a su ámbito.
- **RN-ADM-03:** las operaciones sensibles requieren confirmación y reautenticación reciente. Se protege la propia cuenta contra cambios de privilegios y baja. La última asignación activa queda protegida con comprobaciones transaccionales compartidas por las operaciones relevantes.
- **RN-ADM-04:** la baja global conserva cuentas, vínculos, bitácora y registros académicos. Revoca sesiones de autenticación, rota el token de recordatorio e invalida credenciales de recuperación. Una sesión anterior conserva su versión y pierde validez aunque la cuenta se reactive.
- **RN-ADM-05:** las altas, ediciones, asignaciones, revocaciones y cambios de estado se auditan en la misma transacción. El panel exige autorización en servidor para consultar el directorio, las instituciones y la bitácora. [Matriz y procedimiento](SUPERADMINISTRACION_GLOBAL.md)

## Invitaciones de cuenta (Issue #57)

- **RN-INV-01**. Las altas administrativas quedan pendientes y emiten una invitación cuando `ACCOUNT_INVITATIONS_ENABLED=true`. Su titular verifica el correo y establece la contraseña en un POST con CSRF. La operación consume el token y activa la cuenta de forma atómica. El enlace abierto por GET conserva el estado.
- **RN-INV-02**. El token es de un solo uso, independiente de recuperación, almacenado como hash y válido durante 12 horas exactas desde su emisión. Las cuentas pendientes permanecen bloqueadas para inicio de sesión y recuperación. Con la bandera apagada se bloquean las altas, la aceptación y el reenvío de invitaciones. La verificación del autorregistro y el alta inicial por consola conservan sus propias reglas.
- **RN-INV-03**. El reenvío institucional requiere un Administrador con `usuarios.gestionar` y acceso vigente a la institución de origen de la invitación. El reenvío global exige Superadministrador vigente y reautenticación reciente. Ambos requieren confirmación y están sujetos a límites por cuenta y por operador. Un reenvío válido genera otro enlace e invalida el anterior.
- **RN-INV-04**. El cambio de correo, la suspensión y la revocación del acceso vinculado invalidan la invitación. Levantar la suspensión conserva la activación pendiente y los roles revocados. La aceptación conserva las asignaciones vigentes y la validación docente existentes.
- **RN-INV-05**. El worker comprueba vigencia y elegibilidad. Las invitaciones tienen cuotas de correo propias y comparten el presupuesto SMTP con recuperación. Los eventos de invitación dejan referencias en bitácora. Los trabajos en cola se cifran y el enlace lleva el token en su fragmento.

## Versiones, constancias y privacidad

- **RN-VER-01:** conservar versión del contenido/criterios bajo la cual se evaluó un intento. Actualizaciones menores no anulan el progreso ni obligan a volver a pagar el mismo acceso adquirido; cambios sustantivos pueden definir una actualización complementaria, sin alterar condiciones comerciales aceptadas retroactivamente.
- **RN-CON-01:** emitir **constancias internas** con folio único y verificación solo tras comprobar criterios definitivos. No se anuncian como reconocimiento oficial.
- **RN-PRIV-01:** almacenar la mínima información necesaria, separar evidencias privadas de contenido público, restringir su acceso y definir retención/borrado conforme a políticas.
- **RN-AUD-01:** registrar cambios de roles, criterios de acreditación, prórrogas, resultados manuales y políticas relevantes.
- **RN-AUD-02:** conservar las asignaciones, permisos vinculados y registros históricos de Recepción. El rol retirado no otorga pertenencia, permisos ni acceso operativo, y no admite nuevas asignaciones. La reactivación institucional conserva este retiro y los demás roles legítimos se rigen por sus propias asignaciones.

## Casos pendientes de política institucional (no bloquean definición de esquema)

- Precisión de umbrales, máximos y mínimos configurables; tiempos de recuperación por unidad, pausas de exámenes y acomodos de accesibilidad.
- Número máximo de ciclos de recuperación: **inicialmente sin límite global**, sujeto a acceso vigente y reglas institucionales; cada ciclo exige reforzamiento auténtico y mantiene historial.
- Tratamiento de evidencias académicas externas y revisión/retención.
- Diferencias operativas de cursos gratuitos, pagados y promociones.
- Responsables de publicar nuevas versiones de un curso y decidir equivalencias.
