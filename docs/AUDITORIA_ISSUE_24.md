# Auditoría de la Issue #24 · 16/12/2026

Rama feature/esme-instructores-sesiones. Pendiente de autorización de Aza. Se consultaron la [Issue y las autorizaciones de Aza](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/24).

## Criterios de aceptación

- Gestión autorizada e institución correspondiente. La gestión de grupos exige personal habilitado con cursos.gestionar. El instructor requiere perfil validado, asignación vigente, propiedad y sesiones.gestionar para gestionar sus sesiones. La asistencia exige asistencias.registrar. Las pruebas cubren otra institución y la denegación directa al anterior responsable tras transferir y terminar la asignación (403, sin enlace).
- Participantes del grupo. AulaVirtualTest comprueba que el vencimiento da 403 sin enlace, que se omiten otros grupos y que un registro antiguo sin evidencia suficiente no revela la reunión. El material provisional conserva sus reglas. El acceso por inscripción ajena dio 404 en la revisión manual aportada.
- Modalidades. Solo los grupos acompañados presentan sesiones. Se comprueban enlaces HTTPS, exclusión de canceladas, privacidad de caché y ausencia del enlace en la auditoría de gestión.
- Historial. AsistenciaVirtualTest verifica motivo, estado anterior y nuevo en bitácora. Se revisaron activación, prórroga y cambios posteriores de vigencia. Las escrituras mantienen transacciones y bloqueos.
- Pruebas en SQLite en memoria con phpunit.xml, PHP 8.4.26 y PHPUnit 12.5.39, en secuencia. Primera dirigida con 1 fallo en 62 por la expectativa de la zona técnica. Tras actualizarla y ampliar regresiones, filtro Instructor|AsistenciaVirtual|GestionSesionesVirtuales|AulaVirtual|VigenciaAcceso con OK (62 tests, 596 assertions). Suite completa con OK (475 tests, 3709 assertions), código 0.
- MariaDB, evidencia previa comunicada por el equipo de la segunda ejecución con 39 migraciones, siete escenarios concurrentes y código global 0. No se modificaron migraciones ni la lógica de concurrencia en esta revisión. No se requiere repetir esos escenarios por estos ajustes.

## Ajustes y límites

La finalización normal confirma el cambio y retira los controles. Un segundo envío producía el rechazo genérico de cambios sobre sesiones no programadas. Ahora devuelve 422 con un mensaje específico. No se pudo atribuir con certeza el aviso manual a ese segundo envío.

Se ajustaron espaciado, estados, enlace, fechas, casilla de retirada y hora local visible, conservando UTC. El máximo HTML limita el año y el servidor rechaza cinco dígitos en ambos campos. El navegador puede permitir teclearlos y mostrar su propio aviso antes del envío.

El equipo comprobó previamente el aula a 320 × 640, ambos temas, zoom al 200 %, foco y perfiles de acceso. Queda pendiente la revisión visual de los formularios y del aula tras los cambios en ambos temas, incluyendo mensajes nativos y teclado.

En esta pasada se editaron SesionVirtualRequest, SesionVirtualService, AulaVirtualService, las vistas de formulario y sesiones académicas, agenda, aula, instructores del grupo y el componente de sesión, más AgendaInstructorTest, AulaVirtualTest y GestionSesionesVirtualesTest. Se añadieron academico.css y este informe. El inventario incluye el trabajo previo.

## git status --short -uall

```
 M app/Http/Controllers/AulaVirtualController.php
 M app/Http/Controllers/CuentaController.php
 M app/Http/Controllers/GestionOfertaController.php
 M app/Models/Grupo.php
 M app/Models/GrupoInstructor.php
 M app/Models/Instructor.php
 M app/Models/Sesion.php
 M app/Services/AulaVirtualService.php
 M app/Services/Soporte/AutorizacionInstitucional.php
 M app/Services/VigenciaAccesoService.php
 M bootstrap/app.php
 M docs/REGLAS_NEGOCIO_V2.md
 M resources/views/auth/cuenta.blade.php
 M resources/views/gestion/formulario.blade.php
 M resources/views/participante/aula.blade.php
 M routes/gestion.php
 M routes/web.php
 M scripts/check-mariadb.php
 M scripts/mariadb-migration-test.ps1
 M tests/Feature/AulaVirtualTest.php
 M tests/Feature/InicializarInstitucionLocalTest.php
 M tests/Feature/InscripcionGratuitaTest.php
 M tests/Feature/PrepararRolParticipanteLocalTest.php
 M tests/Feature/Services/EvaluacionServiceTest.php
 M tests/Feature/Services/VigenciaAccesoServiceTest.php
?? app/Http/Controllers/AgendaInstructorController.php
?? app/Http/Controllers/SesionVirtualController.php
?? app/Http/Requests/AsignarInstructorRequest.php
?? app/Http/Requests/FinalizarAsignacionInstructorRequest.php
?? app/Http/Requests/SesionVirtualRequest.php
?? app/Services/AgendaInstructorService.php
?? app/Services/AsignacionInstructorService.php
?? app/Services/AsistenciaVirtualService.php
?? app/Services/ConsultaInstructoresGrupoService.php
?? app/Services/SesionVirtualService.php
?? database/migrations/2026_12_06_000001_add_periodos_to_grupo_instructor.php
?? database/migrations/2026_12_06_000002_add_instructor_to_sesiones.php
?? database/migrations/2026_12_07_000001_register_academic_session_permissions.php
?? docs/AUDITORIA_ISSUE_24.md
?? docs/migraciones/PERIODOS_INSTRUCTOR.md
?? public/css/academico.css
?? resources/views/academico/asistencia-institucional.blade.php
?? resources/views/academico/formulario-sesion.blade.php
?? resources/views/academico/sesiones.blade.php
?? resources/views/components/sesion-virtual.blade.php
?? resources/views/gestion/acciones-periodo-instructor.blade.php
?? resources/views/gestion/instructores-grupo.blade.php
?? resources/views/instructor/agenda.blade.php
?? scripts/check-issue24-mariadb.php
?? scripts/issue24-visual.php
?? scripts/issue24-visual.ps1
?? tests/Feature/AgendaInstructorTest.php
?? tests/Feature/AsistenciaVirtualTest.php
?? tests/Feature/ConsultaInstructoresGrupoTest.php
?? tests/Feature/GestionSesionesVirtualesTest.php
?? tests/Feature/PeriodosInstructorMigrationTest.php
```
