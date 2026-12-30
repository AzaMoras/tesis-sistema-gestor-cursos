# Evidencia técnica de la Issue #26

Revisión del 29 de diciembre de 2026 en `test/esme-validacion-entregas`, desde `a8cf7df`. Solo se evaluaron evidencias de aprendizaje. Este informe no establece reglas de negocio.

## Validación adicional en Docker previa a la corrección

Se repitió la validación secuencial con PHP 8.4.29 y PHPUnit 12.5.39 mediante `docker run --rm --pull=never --network none --memory 512m --memory-swap 512m --cpus 1 --read-only` sobre la imagen local `av-esme-app`. Se usó un tmpfs independiente para la copia de trabajo y el almacenamiento, con clave efímera, correo en memoria y SQLite en memoria. No se utilizaron el servicio principal ni sus volúmenes. Los SHA-256 de la vista de participante y de EntregasAcademicasTest coincidieron con los del worktree montado en solo lectura.

La primera copia omitió archivos que leen las pruebas de configuración. Al repetir se incluyeron también `compose.prod.yaml`, `nginx/production.conf`, `scripts` y la plantilla `.env.docker.example`. No se montó el archivo de entorno local.

| Ejecución final en orden | Salida de PHPUnit |
|---|---|
| TestingEnvironmentTest | `OK (1 test, 5 assertions)` |
| Issue #26 | `Tests: 13, Assertions: 193, Failures: 1.` |
| Regresión académica | `OK (46 tests, 617 assertions)` |
| Suite completa sin filtros | `Tests: 674, Assertions: 6753, Failures: 1.` |
| E26-01 a E26-19 y P2 | `OK (12 tests, 181 assertions)` |

La suite completa tardó 01:27.864 y PHPUnit informó 103.00 MB. El único fallo fue E26-20. El contenedor terminó con código 1.

## Entorno y reproducción local previa a la corrección

PHP 8.4.26 local y PHPUnit 12.5.39 en Windows. Se ejecutó el código del worktree directamente, sin usar una imagen de aplicación. Cada proceso usó una ruta temporal de almacenamiento independiente mediante `LARAVEL_STORAGE_PATH`, entorno `testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` y una clave efímera. No se usó MariaDB. Antes de las pruebas con datos, `TestingEnvironmentTest` confirmó el controlador PDO, la base y la ausencia de otras conexiones. La clase de soporte rechaza configuración cacheada.

En esta instalación de Windows, `pdo_sqlite` está activo y `sqlite3` se carga solo en cada proceso con `-d extension=sqlite3`. Ambas extensiones informaron SQLite 3.53.4. Comprobarlas con `php -d extension=sqlite3 --ri pdo_sqlite` y `php -d extension=sqlite3 --ri sqlite3`. No se modificó `php.ini`.

Con las condiciones anteriores, `DB_URL` vacío y `MAIL_MAILER=array`, ejecutar en secuencia desde la raíz del proyecto. Detenerse si falla TestingEnvironmentTest. El último comando separa E26-20 del resto sin desactivar la prueba en la suite.

```powershell
php -d extension=sqlite3 -d opcache.enable_cli=1 vendor/bin/phpunit --do-not-cache-result --colors=never tests/Feature/TestingEnvironmentTest.php
php -d extension=sqlite3 -d opcache.enable_cli=1 vendor/bin/phpunit --do-not-cache-result --colors=never tests/Feature/EntregasAcademicasTest.php
php -d extension=sqlite3 -d opcache.enable_cli=1 vendor/bin/phpunit --do-not-cache-result --colors=never --filter 'RecorridoAcademicoTest|EvaluacionServiceTest|VigenciaAccesoServiceTest|NormalizacionActividadesTest|AcreditacionInternaInscripcionTest|CancelacionInscripcionHttpTest'
php -d extension=sqlite3 -d opcache.enable_cli=1 vendor/bin/phpunit --do-not-cache-result --colors=never
php -d extension=sqlite3 -d opcache.enable_cli=1 vendor/bin/phpunit --do-not-cache-result --colors=never --exclude-filter test_puntaje_historico_de_cuarenta_en_la_evaluacion tests/Feature/EntregasAcademicasTest.php
```

La última suite local sin filtros tardó 02:32.841, con 104.00 MB y `Tests: 674, Assertions: 6753, Failures: 1.` En la revisión posterior se repitieron únicamente el aislamiento, con `OK (1 test, 5 assertions)`, y el conjunto sin E26-20, con `OK (12 tests, 181 assertions)` en 00:06.551 y 66.00 MB.

## Comprobación HTTP de la instancia visual

Se usó PHP local en 127.0.0.1:8081 con un archivo SQLite temporal distinto de la base en memoria de PHPUnit. Se verificaron ambos inicios de sesión, el historial de dos intentos por actividad, texto escapado, enlaces, retroalimentación y descargas PDF. La vista de participante mostró «30.00 de 40» y la de instructor «30.00 de 100» para la misma evaluación. Estas comprobaciones HTTP no cubren la revisión visual en navegador.

## Revisión manual en Chrome

Esmeralda revisó la instancia temporal de `127.0.0.1:8081` y conservó capturas para el futuro PR. Las capturas no se adjuntaron al repositorio en esta revisión.

| Comprobación | Resultado observado |
|---|---|
| Historial del participante | Se visualizaron los intentos anteriores, los textos enviados y las retroalimentaciones. |
| Escape HTML y enlaces | Las etiquetas HTML aparecieron como texto literal y los enlaces HTTPS fueron visibles. |
| Evidencia de archivo | Se descargó y abrió un PDF. |
| Presentación | Se confirmó el modo oscuro y la adaptación visual a 320 × 568 píxeles. |

### E26-20: discrepancia original confirmada en ambas cuentas

En la actividad «Diario del consumo de agua», el máximo histórico es de 40 puntos. Al comparar los mismos intentos, la vista del instructor mostró 100 como máximo en ambos casos.

| Intento | Participante | Instructor |
|---|---|---|
| 1 | 24.00 de 40 | 24.00 de 100 |
| 2 | 30.00 de 40 | 30.00 de 100 |

La discrepancia quedó confirmada visualmente. Aza autorizó posteriormente la corrección limitada a la presentación del puntaje máximo de la versión correspondiente.

## Casos HTTP en EntregasAcademicasTest

Varios casos comparten preparación y comprobaciones. El proveedor de formatos ejecuta cuatro variantes. Los archivos temporales se procesan con `UploadedFile` y detección MIME sobre bytes reales. Se usan discos de prueba privados y públicos separados.

| Caso | Evidencia observada | Resultado |
|---|---|---|
| E26-01 y 02 | PDF generado por PdfConstancia, JPEG con ambas extensiones y PNG conservan los bytes al descargar. | Conforme |
| E26-03 y 04 | Se rechazan PDF vacío, texto renombrado a PDF, TXT y PDF mayor de 5 MB. No se guarda ningún archivo. | Conforme |
| E26-05 y 06 | Ruta privada generada, ausencia en el disco público, acceso sin firma por /storage rechazado con 403 y descarga propia idéntica. | Conforme |
| E26-07 | Otro participante recibe 404 al usar la inscripción ajena o sustituirla por la propia. | Conforme |
| E26-08 y 09 | Instructor validado y asignado con permiso consulta y descarga. Sin permiso o sin asignación recibe 403. | Conforme |
| E26-10 y 11 | Administrador externo, institución y grupo incompatibles, actividad distinta e intento cruzado se rechazan. | Conforme |
| E26-12 | Reenvío rechazado. Se conserva la ruta original y solo existe un archivo. | Conforme |
| E26-13 y 14 | Dos textos de intentos sucesivos y un enlace HTTPS con parámetros se recuperan en el historial propio. | Conforme |
| E26-15 y 16 | HTTP, esquema JavaScript, IP local, archivo ausente o enviado en actividad de texto se rechazan. | Conforme |
| E26-17 a 19 | Se bloquean envíos al alcanzar el plazo y tras el vencimiento del acceso. Se conserva la descarga del intento anterior. | Conforme |
| E26-20 | Se reprodujo el denominador incorrecto y se corrigió la presentación. Las pruebas posteriores verificaron las escalas de 40 y 100 puntos y las entregas sin versión. | Conforme tras corrección |
| P2 | Archivo ausente y ruta fuera del directorio permitido devuelven 404. Un error de auditoría después de guardar el archivo revierte la entrega y elimina el archivo. | Conforme |
| P2 | Texto HTML escapado, enlace histórico inseguro y opciones internas ocultos. Descargas con private, no-store y nosniff. | Conforme |

## Hallazgo original y alcance de la corrección

En `test_puntaje_historico_de_cuarenta_en_la_evaluacion` se crea una práctica de texto de 40 puntos, se entrega como participante y se registran 30 puntos por la ruta de calificación. El listado de `resources/views/academico/entregas.blade.php` presentaba 100 como denominador fijo antes de la corrección. La comprobación compara el denominador visible con el de la versión. Se mantiene activa como prueba de regresión para evitar que reaparezca la discrepancia. Aza autorizó ajustar exclusivamente la presentación del puntaje máximo, sin modificar las reglas de evaluación, las calificaciones ni el historial. No se modificaron el controlador ni las reglas de evaluación.

## Comprobaciones pendientes y límites

- **Revisión visual complementaria.** Se observaron los modos claro y oscuro y el ajuste de enlaces largos en las vistas revisadas. Queda pendiente comprobar sistemáticamente el desbordamiento y las resoluciones de 390 × 844, 768 × 1024 y 1366 × 768 píxeles.
- **Accesibilidad pendiente.** Falta comprobar la navegación por teclado, la visibilidad del foco, el contraste y el zoom al 200 %.
- **Límites técnicos.** El rechazo sin firma se comprobó en Laravel en testing. La configuración de un servidor web externo, los alias y los permisos reales del sistema de archivos requieren comprobación independiente. La detección MIME no certifica la integridad estructural de todo PDF o imagen. No se ensayaron bloqueos concurrentes de MariaDB.

## Resultados de PHPUnit previos a la corrección

- Aislamiento inicial `OK (1 test, 5 assertions)`
- Clase completa de la Issue #26 `Tests: 13, Assertions: 193, Failures: 1.`
- Regresión académica `OK (46 tests, 617 assertions)`
- Suite completa sin filtros `Tests: 674, Assertions: 6753, Failures: 1.`
- Comprobación adicional de E26-01 a E26-19 y P2 con `--exclude-filter test_puntaje_historico_de_cuarenta_en_la_evaluacion tests/Feature/EntregasAcademicasTest.php` tras la suite completa `OK (12 tests, 181 assertions)`

El único fallo en la clase y en la suite completa fue `Failed asserting that 100 is identical to 40.` La referencia comunicada de 661 pruebas y 6560 aserciones aumenta en 13 pruebas y 193 aserciones. No se observaron fallos en las pruebas anteriores.


## Corrección autorizada de E26-20

Aza autorizó la corrección dentro de la Issue #26 el 29 de diciembre de 2026.

Se modificó exclusivamente la presentación del puntaje máximo en `resources/views/academico/entregas.blade.php`.

- Se utiliza el puntaje máximo de la versión asociada a cada entrega.
- Para entregas sin versión se utiliza el máximo de la actividad.
- Se actualizó el denominador visible de las calificaciones.
- Se ajustaron la etiqueta y el atributo max del formulario.
- No se modificaron el controlador, el servicio de evaluación, las reglas de negocio, las migraciones ni las calificaciones históricas.

Se conservó la prueba original E26-20 y se agregaron dos pruebas para comprobar distintas versiones, escalas de 40 y 100 puntos, entregas históricas sin versión y máximos decimales.

## Validación definitiva posterior a la corrección

Las pruebas se ejecutaron manualmente con PHP 8.4.26 y PHPUnit 12.5.39, utilizando SQLite en memoria, almacenamiento temporal independiente, clave efímera y correo en memoria.

No se utilizaron filtros de exclusión en la validación definitiva.

| Ejecución | Pruebas | Aserciones | Fallos |
|---|---:|---:|---:|
| TestingEnvironmentTest | 1 | 5 | 0 |
| EntregasAcademicasTest | 15 | 228 | 0 |
| Suite completa | 676 | 6788 | 0 |

La clase específica tardó 8.356 segundos y utilizó 66 MB.

La suite completa tardó 2 minutos y 27.983 segundos y utilizó 104 MB.

Respecto a la línea base de 661 pruebas y 6560 aserciones, se incorporaron 15 pruebas y 228 aserciones. No se detectaron regresiones en la suite automatizada.

## Validación visual posterior a la corrección

Esmeralda comprobó manualmente la interfaz del instructor en Chrome, utilizando la instancia temporal de 127.0.0.1:8081.

| Actividad e intento | Antes | Después |
|---|---|---|
| Diario del consumo de agua, intento 1 | 24.00 de 100 | 24.00 de 40 |
| Diario del consumo de agua, intento 2 | 30.00 de 100 | 30.00 de 40 |
| Fuentes para el proyecto, intento 1 | 85.00 de 100 | 85.00 de 100 |

Se confirmó visualmente la conservación del historial, las versiones, las evidencias y la retroalimentación.

Las capturas se conservaron fuera del repositorio para incorporarlas al PR.

## Conclusión técnica

La corrección E26-20 quedó validada mediante pruebas automatizadas y comprobación visual de las calificaciones de 40 y 100 puntos.

La validación definitiva se realizó con PHP local y SQLite en memoria. Los resultados anteriores de Docker corresponden al estado previo a la corrección.

Las comprobaciones complementarias de accesibilidad, concurrencia en MariaDB y configuración de servidores externos mantienen los límites indicados en este informe.

No se intervino en producción ni se modificaron las reglas de evaluación.

El trabajo queda sujeto a revisión del PR por Judith y autorización de Aza antes del merge.
