# Validación del progreso académico del participante

[Issue #33](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/33) · 30 de diciembre de 2026 en México · Flujo académico verificado con observaciones de interfaz

- Rama `feature/judith-progreso-academico-ui`
- Regresión final de la rama y del entorno aislado en `00631941c0566e494c0024a9859a2f5e202fb043`.
- Evidencia visual en Chrome y cotejo con MariaDB en `b272c5d550c33b8c30672dd30a0330bb4f0fe4b2`.
- Único archivo añadido en esta revisión, `docs/VALIDACION_PROGRESO_ACADEMICO_UI.md`.

## Regresión automatizada final en `0063194`

Judith comunicó los siguientes resultados del entorno aislado actualizado, con PHP 8.4.29 y PHPUnit 12.5.39.

| Comprobación | Resultado literal |
| --- | --- |
| Aislamiento del entorno de pruebas | `OK (1 test, 5 assertions)` |
| Regresión académica | `OK (75 tests, 1207 assertions)` |

Estos resultados cubren las pruebas automatizadas. No se repitió la revisión visual completa en `0063194`.

## Pruebas automatizadas anteriores en `b272c5d`

Se reutilizó Docker Compose `aula-issue33-20261230184020` con los contenedores app, nginx y db activos. Se reservó el puerto 8081 para la demo existente. No se accedió al puerto 8080 ni a Hostinger. No se volvió a ejecutar el seeder ni se migró MariaDB.

En el contenedor app, PHP 8.4.29 y PHPUnit 12.5.39. Primero se comprobó el aislamiento de testing con SQLite en memoria. Después se ejecutaron las cinco suites en `b272c5d`.

```text
php vendor/bin/phpunit --do-not-cache-result --colors=never tests/Feature/TestingEnvironmentTest.php
OK (1 test, 5 assertions)

php vendor/bin/phpunit --do-not-cache-result --colors=never --filter 'AulaVirtualTest|EntregasAcademicasTest|IntentosReforzamientoVigenciaTest|AvisosAuditoriaAcademicaTest|IntegracionAcademicaTest'
OK (64 tests, 1095 assertions)
```

La suite incluye privacidad de la retroalimentación, rechazo por permiso o institución y lectura de avisos por su titular. Estas pruebas no miden el diseño en Chrome.

## Demo MariaDB antes de la práctica

Se confirmó `DATABASE() = aula_demo_seeder` y se contaron 51 migraciones. Se usaron transacciones de solo lectura con ROLLBACK. La consulta enlazó grupos, ediciones, inscripciones, participantes y users por sus claves y filtró por grupo 8 y correo de Participante Demo 4.

| Registro | Resultado |
| --- | --- |
| Edición SEG-UI33-01 y grupo SEG-UI33-G01 | Ambos con estado almacenado `abierta` |
| Duración y prórroga configuradas | 30 y 14 días |
| Usuario 9, inscripción 5 | `confirmada` |
| Inicio y vencimiento sin conversión horaria | 2026-12-31 02:33:53 a 2027-01-30 02:33:53 |
| Actividades del grupo 8 | 0 |
| Entregas de la inscripción 5 | 0 |
| Notificaciones con notifiable_id 9 | Sin filas |

## Revisión visual

Judith informó una revisión manual previa de Mis cursos, Aula virtual, módulos, materiales, inscripción confirmada y avisos vacíos en ambos temas. Revisó escritorio sin ancho confirmado, 768 × 1024, 390 × 844 y 320 × 546 sin desbordamientos evidentes. No consta una matriz completa por pantalla y tema.

## Continuación en Chrome con dos sesiones en `b272c5d`

Se operó la interfaz mediante automatización de Windows y se inspeccionaron visualmente las pantallas en Chrome. El administrador institucional y Participante Demo 4 usaron sesiones separadas en `127.0.0.1:8081`. Se conservaron los resultados previos de PHPUnit sin repetir las suites. Todas las escrituras de la demo se realizaron desde formularios de Aula Verde.

### Evidencia del expediente y cotejo con MariaDB

En `/mis-cursos`, la inscripción confirmada del grupo SEG-UI33-G01 mostró «Acceso vigente hasta 30/01/2027 02:33 UTC». Coincide al minuto con el vencimiento almacenado. La hora de los eventos siguientes corresponde al 31/12/2026 UTC.

| Operación | Evidencia en pantalla | Datos de la inscripción 5 |
| --- | --- | --- |
| Publicar «UI33 · Protección de cuentas» | «Borrador guardado», «Publicada», instrucciones, criterios e «Iniciar intento». Los tres módulos figuraban pendientes. | Actividad 2, versión 2, práctica de texto del módulo 4 |
| Entregar la práctica | «Intento 1 · En curso», «Entrega recibida» y «Pendiente de revisión» junto al texto enviado | Entrega 1, `enviada`, 02:51:07 |
| Calificar la práctica | «Resultado guardado» y «100.00 de 100» en ambas sesiones. Higiene digital seguía pendiente. | Evaluación manual de la entrega 1, 100.00 a las 02:51:51 |
| Publicar y entregar «UI33 · Evaluación de higiene digital» | Borrador, publicación, 30 minutos desde el inicio, hora límite 03:22 UTC, intento 1 pendiente de revisión | Actividad 3, versión 3, final de texto del módulo 4. Entrega 2, `enviada`, 02:52:58 |
| Calificar la final | «Higiene digital · Acreditado · 100 de 100». Autenticación multifactor e Identificación y reporte de fraude siguieron pendientes. | Evaluación manual de la entrega 2, 100.00 a las 02:53:13. Mínimo de la edición 70.00 |

Cada respuesta cumplió los dos criterios de 50 puntos. Se verificó el texto íntegro de la retroalimentación en administración, en `/aula/5/actividades` y en `evaluaciones`.

- Práctica. «Identificaste dos medidas y explicaste correctamente la función de cada una.»
- Final. «Evitaste el enlace y elegiste un canal oficial independiente para confirmar el aviso.»

Las dos entregas conservaron `enviada` después de calificarse. La vista usa la evaluación relacionada para presentar la nota. La acreditación se calcula a partir de los resultados y las reglas del módulo. Se cotejaron sus entradas con la base. No se acreditó el curso completo ni se emitió constancia.

En `/mis-cursos/avisos` aparecieron cuatro avisos en orden descendente. Las publicaciones de las 02:50 y 02:52 y las calificaciones de las 02:51 y 02:53 coincidieron en texto y minuto con `notifications` del usuario 9. «Consultar el expediente» abrió la inscripción correcta desde un aviso de publicación y otro de calificación. Se conservaron los avisos sin marcar como leídos.

Consultas reproducibles en la base aislada para cotejar el resultado final.

```sql
START TRANSACTION READ ONLY;
SELECT a.id, a.tipo, a.estado, a.modulo_id, t.id AS entrega, t.actividad_version_id,
       t.numero_intento, t.estado, t.fecha_entrega, e.calificacion, e.retroalimentacion,
       e.fecha_evaluacion, ed.calificacion_minima
FROM actividades a
JOIN grupos g ON g.id = a.grupo_id
JOIN ediciones ed ON ed.id = g.edicion_id
JOIN entregas t ON t.actividad_id = a.id
LEFT JOIN evaluaciones e ON e.entrega_id = t.id
WHERE g.id = 8 AND t.inscripcion_id = 5 AND a.id IN (2, 3);
SELECT created_at, JSON_VALUE(data, '$.mensaje') AS mensaje
FROM notifications WHERE notifiable_id = 9 ORDER BY created_at DESC;
ROLLBACK;
```

### Presentación con resultados y avisos reales

| Ancho y entorno | Actividades y resultados | Avisos académicos |
| --- | --- | --- |
| 1366 px, ventana de escritorio | Claro y oscuro. Nota, respuesta y comentario legibles. | Cuatro avisos y acciones en ambos temas |
| 768 × 1024, emulación de Chrome | Claro y oscuro. Ambas tarjetas y el avance caben en el ancho. | Cuatro avisos en ambos temas |
| 390 × 844, emulación de Chrome | Claro y oscuro. El título de la final se ajusta a dos líneas. | Mensajes y botones en ambos temas |
| 320 × 546, emulación de Chrome | Claro y oscuro. La nota del módulo ocupa dos líneas. La respuesta y el comentario se leen con desplazamiento vertical. | Mensajes y acciones en ambos temas, con desplazamiento vertical |

No se observaron desbordamientos horizontales ni superposiciones que impidieran leer los resultados o usar los controles revisados. A 320 px la cabecera fija ocupa aproximadamente un tercio de la altura. El control de tema se mantuvo fuera del menú. En escritorio, Tab hizo visible «Saltar al contenido», Enter llevó al contenido y tres pulsaciones de Tab enfocaron «Iniciar intento» con contorno verde. Se inició y envió la práctica mediante teclado.

Contraste calculado por luminancia relativa sRGB con los colores de texto principal y superficie observados en los estilos de Chrome. En claro, `#1E352F` sobre `#FFFFFF` da 13.08:1. En oscuro, `#F0F4EF` sobre `#26312D` da 12.11:1. Son muestras de paleta. No se midieron todos los elementos, estados de foco ni fondos compuestos.

### Hallazgos para revisión del equipo

1. La retroalimentación sigue al texto enviado sin un rótulo propio. En móvil es difícil distinguir dónde comienza el comentario del revisor. Se propone identificarlo como «Retroalimentación».
2. **Inconsistencia visual no bloqueante.** La final mantiene «Iniciar intento» después de acreditar el módulo, aunque el servidor bloquea correctamente la acción. Se propone ocultar o deshabilitar el botón cuando ya no se admitan intentos.
3. Los avisos de cada tipo tienen mensajes idénticos y muestran la hora sin indicar UTC. Con dos actividades cercanas, el participante debe abrir el expediente para distinguirlas. Revisar la indicación horaria y el contexto que pueda mostrarse sin divulgar datos restringidos.

### Comprobación del bloqueo tras acreditar Higiene digital

En la sesión de Demo 4, con «Higiene digital · Acreditado · 100 de 100» visible, se pulsó una sola vez «Iniciar intento» en «UI33 · Evaluación de higiene digital» (actividad 3). La interfaz mostró la alerta «La evaluación no admite otro intento.» y mantuvo visible el botón. Se conservó la acreditación y no apareció un intento en curso.

Se compararon todas las entregas de la inscripción 5 en MariaDB antes y después de la acción, sin filtrar por estado.

| Registro | Antes | Después |
| --- | --- | --- |
| Total de entregas de la inscripción | 2 | 2 |
| Entregas de la evaluación final | 1 | 1 |
| Final, entrega 2 | Intento 1, enviada, 100.00 | Intento 1, enviada, 100.00 |
| Práctica, entrega 1 | Intento 1, enviada, 100.00 | Intento 1, enviada, 100.00 |

El servidor rechazó la solicitud sin crear otra entrega ni consumir un intento adicional. El hallazgo se limita a la presentación de una acción no disponible.

## Conclusión y límites

Se verificaron la correspondencia de los datos, la separación entre práctica y acreditación y la adaptación de Actividades y Avisos en los cuatro anchos y ambos temas. Los estados se pudieron identificar, con las reservas de claridad anteriores. Las suites previas no detectaron regresiones en los casos cubiertos. Se conservaron las reglas, los cálculos, las vistas y los estilos.

Los hallazgos visuales corresponden a los estilos institucionales de `b272c5d`. La regresión final en `0063194` no permite confirmar si esos hallazgos persisten o se corrigieron. La [issue #35](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/35) figura cerrada. Si cambia la base visual antes de la entrega, corresponde revisar las pantallas afectadas. La revisión manual previa de Mis cursos y Aula virtual conserva su alcance original. No se certifica una matriz completa de esas dos vistas ni una auditoría integral de accesibilidad. Las imágenes se inspeccionaron en sesión sin exportar archivos. La evidencia conservada es textual y reproducible en la demo.

Queda pendiente la decisión del equipo sobre los hallazgos antes de corregir la interfaz. No se realizaron cambios de código ni publicaciones externas.
