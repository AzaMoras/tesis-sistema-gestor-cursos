# Contexto y alcance del proyecto

## Propósito
Desarrollar un sistema web para gestionar cursos e inscripciones de instituciones de capacitación virtual, centralizando operaciones académicas y administrativas.

## Identidad y políticas vigentes (10/11/2026)
La misión es facilitar la administración de formación virtual con acceso claro, protección de datos y reglas configurables. La visión es consolidar una alternativa confiable y adaptable para organizaciones de capacitación de menor escala, sustentada en resultados verificables.

El público inicial son centros de capacitación, empresas y pequeñas organizaciones con formación en línea. La propuesta de valor integra oferta, inscripciones y seguimiento académico en una aplicación propia; la viabilidad económica y un piloto ilustrativo de 200–300 participantes son hipótesis, no ventajas ni capacidad demostradas. Texto completo: [visión, misión y alcance v2](VISION_MISION_Y_ALCANCE_V2.md).

Las [decisiones v2](DECISIONES_PRODUCTO_V2.md) y [reglas v2](REGLAS_NEGOCIO_V2.md) sustituyen restricciones anteriores de autorregistro. La [auditoría de Fase 00](AUDITORIA_FASE_00.md) distingue implementación de propuestas.

## Ajuste temporal de acceso (17/11/2026)

Ajuste temporal aprobado el 17/11/2026: la primera versión permite autorregistro
y sesión inmediata sin verificar correo ni depender de SMTP. Las cuentas son
`activa`, con `email_verified_at = null`, sin roles ni institución asignados.
`auth.verification.enabled = false` deshabilita envío, pantallas y exigencia de
verificación; el flujo nativo se conserva para reactivarlo. Permanecen los
controles de autenticación y autorización. No se incorpora recuperación de
contraseña por correo sin servicio de envío configurado.

Las altas de personal gestionadas desde el panel institucional o global siguen
el flujo de invitación de la Issue #57. El titular verifica su correo y elige
su contraseña mediante un enlace de un solo uso. El autorregistro de
participantes y el alta inicial del Superadministrador por consola mantienen
sus propios procedimientos.

## Modalidad definitiva

**Todos los cursos, grupos, sesiones y actividades docentes serán 100 % virtuales.**
- Curso autogestionado: contenidos y actividades accesibles según las fechas y condiciones configuradas.
- Curso acompañado: actividades y sesiones virtuales con instructor.
- No existen clases presenciales ni mixtas.
- Las sedes en el modelo, cuando correspondan, son metadatos de infraestructura o administración, no planteles ni aulas.
- No agregar entidades de salones, espacios físicos, préstamo o inventario de equipos por una especificación anterior que contradice esta decisión.

## Roles
- Superadministrador: administra el catálogo de instituciones, designa administradores institucionales y gestiona cuentas, accesos globales y bitácora.
- Administrador institucional: administra cuentas, roles permitidos y accesos en las instituciones donde tiene autorización. Gestiona la oferta según sus permisos.
- Coordinador: cursos, ediciones, grupos, instructores, horarios y recursos virtuales.
- Instructor: mentor virtual de grupos asignados, sesiones por enlaces externos, asistencia cuando aplique, evaluación y seguimiento.
- Participante: consultar cursos, inscribirse cuando se permita, entregar evidencias, presentar exámenes, revisar progreso y constancias.

Recepción quedó retirado en la Issue #42. Sus asignaciones y actuaciones se conservan como historial. Las operaciones pendientes de solicitudes, requisitos e inscripciones conservan las reglas y permisos definidos para cada flujo.

## Módulos previstos
1. Portal público: inicio, institución, catálogo, horarios, requisitos, instructores, contacto, aviso de privacidad y captación de prospectos.
2. Autenticación: acceso, cierre de sesión, recuperación, autorregistro de participantes, verificación de correo y activación por invitación del personal administrado internamente.
3. Administración y seguridad: roles, permisos, usuarios y alcance por institución.
4. Cursos: categorías, cursos, ediciones, grupos, módulos y materiales.
5. Sesiones virtuales: horarios, instructor asignado, enlace de reunión y prevención de traslapes de instructores.
6. Inscripción: requisitos, cupos, lista de espera, ofertas temporales, cancelaciones y vencimiento configurable.
7. Pagos: registro, comprobantes, verificación y estados.
8. Aprendizaje: formativos ilimitados, finales por módulo con intentos por ciclo, reforzamiento, evidencias, versiones y calificaciones históricas.
9. Asistencia solo cuando corresponda y constancias internas sin reconocimiento oficial automático.
10. Reportes, KPI y exportación/importación validada.
11. Docker local, despliegue externo seguro y Memoria en LaTeX.

## Restricciones de implementación
- Validar que cualquier tabla o funcionalidad nueva sea compatible con las migraciones existentes.
- La lista anterior define alcance deseado, **no prueba** que esté implementado.
- Los contenidos y documentos públicos deben respetar privacidad y consentimiento.
