# Inventario funcional para Stitch · Issue #42

Diseñar un panel institucional de Aula Verde en español, para capacitación
virtual. La navegación y los patrones de pantalla deben compartirse entre los
roles. El servidor determina la institución seleccionada y las operaciones
permitidas. Para los ejemplos del diseño, usa datos ficticios identificables como
tales y omite indicadores que el sistema todavía no calcula.

## Pantallas y acciones

| Pantalla | Administrador institucional | Coordinador |
| --- | --- | --- |
| Mi cuenta y selección de institución | Elegir una institución activa en la que tenga el contexto autorizado. Identificar el ámbito actual en la cabecera y ofrecer «Cambiar institución». | Elegir una institución con acceso académico vigente. Conservar el mismo selector y cabecera. |
| Inicio del panel | Mostrar «Usuarios y accesos» e «Historial administrativo» con `usuarios.gestionar` en el rol Administrador. Vincular Oferta y Contenido si también tiene `cursos.gestionar`. | Mostrar accesos a cursos, ediciones, grupos y contenido con `cursos.gestionar`. Enlazar la gestión académica de instructores y sesiones cuando la #24 esté disponible. |
| Usuarios y accesos | Buscar, filtrar, paginar y consultar cuentas vinculadas a la institución, incluidas las suspendidas e históricas. Mostrar «Alta de personal» solo cuando el servidor indique que está disponible. | El panel académico no ofrece un directorio de cuentas administrativas. Los selectores académicos consumen el conjunto de instructores elegibles de la #24. |
| Detalle de cuenta | Consultar nombre, correo, estado global y rol(es) en la institución. Ver estado y fechas del acceso, rol vigente o revocado, y registro de cambios. Asignar, revocar, suspender o reactivar según corresponda. | No tiene acceso al detalle administrativo. Puede consultar los datos docentes requeridos por sus operaciones académicas autorizadas. |
| Alta de personal | Registrar Coordinador o Instructor en desarrollo. Mostrar la explicación de recuperación de primera contraseña. En producción, omitir la acción mientras falte la invitación aprobada. | No disponible. |
| Historial administrativo | Consultar operaciones de la institución con fecha, actor, acción, cuenta o asignación y transición cuando esté registrada. Mostrar el motivo según autorización. | No disponible. |
| Validación de perfil de instructor | Confirmar el alta o la asignación expresa del rol Instructor valida el perfil en la institución y registra la aprobación en el historial. | Consultar la elegibilidad para la asignación académica cuando se integre la #24. |

El detalle de cuenta muestra nombre, correo y estado global en solo lectura.
La contraseña y la verificación global quedan fuera de los formularios
administrativos. La matriz de permisos puede consultarse como referencia de
responsabilidades, con las operaciones de edición del catálogo global reservadas
fuera de este flujo. El directorio identifica a Recepción como rol retirado y el
historial conserva sus referencias. Se omite de los formularios, filtros por
rol y navegación. El vínculo histórico no impide administrar los demás roles
que ya estén dentro del alcance institucional.

## Formularios

Los nombres de los campos de alta, rol y motivo se corresponden con el servicio.
Los filtros y el campo de confirmación especifican el contrato propuesto para
las futuras interfaces. La institución, la cuenta objetivo y el actor se
resuelven en el servidor a partir de la ruta y de la sesión.

| Formulario | Campos exactos y reglas |
| --- | --- |
| Selección de contexto | `institucion`, un identificador de la lista autorizada. El contexto seleccionado debe estar visible en todas las pantallas. |
| Buscar usuarios | `q`, texto opcional por nombre o correo, máximo 255 caracteres. `rol`, filtro opcional `coordinador`, `instructor` o `participante`. `acceso`, opcional `vigente`, `suspendido` o `sin_roles_vigentes`. `page`, entero positivo para paginación. |
| Alta de personal | `nombre`, requerido, máximo 255 caracteres. `correo`, requerido, válido, normalizado y único, máximo 255. `rol`, requerido, `coordinador` o `instructor`. `especialidad`, requerida para Instructor, máximo 180 caracteres. `confirmacion`, casilla requerida. |
| Asignar o volver a asignar un rol | `rol`, requerido, Coordinador, Instructor o Participante, según los roles predefinidos y el perfil existente. `confirmacion`, casilla requerida. |
| Revocar rol | `rol`, requerido, de las asignaciones de la cuenta en la institución. `motivo`, texto requerido, máximo 4000 caracteres. `confirmacion`, casilla requerida. |
| Suspender acceso institucional | `motivo`, texto requerido, máximo 4000 caracteres. `confirmacion`, casilla requerida. |
| Reactivar acceso institucional | `confirmacion`, casilla requerida. Mostrar el estado de los roles revocados antes de confirmar. |
| Filtrar historial | `accion`, opcional, de las operaciones administrativas registradas. `desde` y `hasta`, fechas opcionales con intervalo válido. `page`, entero positivo. |
| Validar perfil docente | Usa `confirmacion` del alta o la asignación. La cuenta, el perfil, la institución y el responsable proceden del servidor. |

## Estados y restricciones

- **Acceso institucional vigente.** La institución, la cuenta y al menos una
  asignación están vigentes. Una cuenta global inactiva requiere un indicador
  propio para distinguirla de una suspensión institucional.
- **Acceso suspendido.** La cuenta sigue vinculada para consulta e historial.
  Las operaciones privadas quedan bloqueadas en esa institución. La reactivación
  conserva las revocaciones de roles independientes.
- **Sin roles vigentes.** La cuenta conserva su vínculo histórico. Recuperar un
  rol requiere asignarlo explícitamente.
- **Rol revocado.** Identificar el rol, la fecha y el motivo en el contexto
  autorizado. Cada reasignación es explícita.
- **Cuenta protegida.** El Administrador no puede modificar su propio acceso ni
  gestionar cuentas con roles fuera de su alcance institucional. Un perfil
  existente en otra institución no es una opción para vincular por correo.
- **Instructor pendiente o validado.** El perfil conserva esos estados. El
  historial identifica la institución que aprobó el perfil. La validación,
  el rol vigente, el permiso y la asignación al grupo son controles distintos.

Incluye estados vacío, sin resultados, error de validación y confirmación de
éxito. Si la autorización cambia mientras la pantalla está abierta, conserva un
mensaje claro de rechazo y ofrece volver al contexto autorizado.

## Mensajes y confirmaciones

| Situación | Texto para el diseño |
| --- | --- |
| Nombre ausente o demasiado largo | «Escribe el nombre de la persona» / «El nombre admite hasta 255 caracteres». |
| Correo inválido, demasiado largo o existente | «Escribe un correo electrónico válido» / «El correo admite hasta 255 caracteres» / «El correo no está disponible para crear una cuenta nueva». |
| Rol fuera del alcance o sin perfil previo | «El rol solicitado está fuera de la administración institucional» / «El rol requiere un perfil del usuario previamente registrado». |
| Rol predefinido aún ausente del catálogo | «El rol solicitado todavía no está configurado». |
| Especialidad o motivo inválidos | «Escribe la especialidad del instructor, hasta 180 caracteres» / «Escribe un motivo de hasta 4000 caracteres». |
| Confirmación ausente | «Confirma la operación para continuar». |
| Cuenta propia, protegida o ajena | «No puedes modificar tus propios accesos ni roles» / «Esta cuenta tiene roles fuera del alcance de la administración institucional» / «La cuenta no está disponible en este contexto». |
| Filtro o fecha inválidos | «Selecciona un filtro válido» / «La fecha final debe ser igual o posterior a la inicial». |
| Alta cerrada en producción | «El alta de personal requiere el flujo de invitación y verificación de correo». |

Las confirmaciones deben identificar a la persona, el rol cuando corresponda y
la institución. Usar un botón principal con la acción concreta y una opción
«Volver». En revocación, explicar que se retiran los permisos derivados del rol
en esa institución. En suspensión, explicar que se bloquea el acceso
institucional y se conserva el historial. En reactivación, explicar que siguen
revocados los roles retirados. En alta local, indicar que la persona establece
su propia contraseña por recuperación. Las notificaciones de éxito deben
nombrar la operación realizada.

## Componentes y referencias visuales

| Fuente revisada | Elementos reutilizables |
| --- | --- |
| [Layout base](../resources/views/layouts/app-base.blade.php) y [sitio público](../resources/views/layouts/sitio-publico.blade.php) | Manrope, marca y SVG, enlace para saltar al contenido, aviso de estado y control de tema existente. |
| [Portal privado](../resources/views/layouts/portal-privado.blade.php) y [panel de demostración](../resources/views/tesis/privado/inicio.blade.php) | Estructura de barra lateral, título de contexto, perfil y menú móvil. El prototipo usa enlaces de muestra. La versión definitiva debe conservar el control de tema visible de la interfaz vigente. |
| [Base de Gestión](../resources/views/gestion/base.blade.php), [selector institucional](../resources/views/gestion/instituciones.blade.php) y [listado de inscripciones](../resources/views/gestion/inscripciones-grupo.blade.php) | Navegación institucional, barra de filtros, tarjetas, estado, lista vacía, fichas de detalle y paginación. |
| [Confirmación de cancelación](../resources/views/inscripciones/cancelar.blade.php) | Patrón de confirmación explícita, campo de motivo, aviso de efecto y enlace de regreso. |
| [tesis-ui.css](../public/css/tesis-ui.css), [gestion.css](../public/css/gestion.css), [auth.css](../public/css/auth.css) | Paleta `#BEEF9E`, `#A6C36F`, `#828C51`, `#335145`, `#1E352F`. Botones y etiquetas, superficies con tema, `.gestion-filtros`, `.gestion-registro`, `.gestion-estado`, `.gestion-detalles`, `.auth-form` y `.auth-errors`. Usar texto junto al color para estados, foco visible, etiquetas asociadas, avisos accesibles y controles que se reordenen en móvil. |
| [Stitch P1](prototipos/stitch/vistas_P1.zip), [P2](prototipos/stitch/vistas_P2.zip) y [P3](prototipos/stitch/vistas_P3.zip) | P1 contiene el panel administrativo, el directorio, la matriz y la activación. Reutilizar jerarquía, filtros, filas y confirmaciones. P2 y P3 aportan referencias de recursos académicos y reportes. Los indicadores fijos, exportaciones, datos universitarios y edición global de permisos de los prototipos quedan fuera del flujo institucional. |

## Compatibilidad con la Issue #24

La decisión publicada por Aza fija `pendiente` y `validado`, la revisión del
Administrador institucional y la asignación de instructores a grupos con
historial. La rama anunciada y un PR correspondiente no estaban disponibles en
las referencias consultadas. El código disponible guarda el perfil y su estado
actual de forma global en `instructores`, y la asignación en `grupo_instructor`.
[Decisión de Aza en la Issue #24](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/24#issuecomment-7488979663)

La Issue #42 reutiliza `instructores.estado_validacion` y
`instructores.validado_por` para el perfil global. La aprobación institucional
queda en `bitacora` como `usuarios.instructor_validar`, con
`entidad = instructores`, `registro_id` del perfil, `institucion_id`,
`usuario_id` del Administrador y `fecha_accion` en UTC. El evento incluye el
ID de la asignación del rol, identifica a la cuenta docente y conserva la
transición del perfil. La asignación, el perfil y la bitácora se escriben en
una transacción. Las confirmaciones repetidas conservan las aprobaciones previas.

Para integrar la #24, el selector y la escritura de asignaciones deben cruzar
la aprobación de la institución del grupo con el rol Instructor vigente y el
permiso de la operación. Un perfil global validado sin evento en esa institución
conserva su historia y no acredita una aprobación local. Los flujos de sesiones
y asistencias también deben comprobar la asignación vigente al grupo cuando
corresponda. La #42 conserva las comprobaciones académicas actuales y el
esquema de grupos y sesiones.
