# Issue #31 · Validación de integración académica

30/12/2026 · `fix/esme-integracion-academica` · `a8cf7df825dad3e7784e44f7b3674d54e2d4e1d3`. La rama y la referencia local `origin/main` coincidían al inicio. El directorio estaba limpio al iniciar el diagnóstico. Sin consulta de actualización del remoto. [Alcance de la Issue](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/31) y [criterio de repetición](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/31#issuecomment-8010077987).

## Resultados para la memoria · 30/12/2026

Se completaron las comprobaciones manuales prioritarias comunicadas por el equipo. La revisión manual se detiene aquí por el plazo de entrega. La tabla recoge únicamente lo observado por el equipo. La cobertura HTTP automatizada y los controles de la galería se documentan por separado.

| Escenario | Resultado manual comunicado | Alcance pendiente |
|---|---|---|
| V01 | Inscripción gratuita confirmada. | — |
| V02 | Activación y acceso al aula correctos. | Confirmación con permisos mínimos en navegador. |
| V03 | Asignación del instructor correcta. | Comparación con un instructor sin asignación. |
| V04 y V04b | Programación, realización de la sesión virtual y registro de asistencia correctos. | — |
| V05 | Sin resultado manual comunicado. | Publicación y entrega de actividades. |
| V06 | Sin resultado manual comunicado. | Calificación, devolución y rechazo de autocalificación. |
| V07 | Sin resultado manual comunicado para la secuencia completa. | Tres reprobaciones, bloqueo, refuerzo y aprobación del nuevo ciclo. |
| V08 | Se comprobaron el vencimiento, la prórroga gratuita, la recuperación del acceso y la conservación del historial. | Completar el nuevo ciclo de evaluación en navegador. |
| V09 | Emisión, descarga y apertura del PDF correctas. | Emisión prematura y confirmación con emisor limitado en V09b. |
| V10 | Avisos visibles. | Marcar un aviso como leído y comprobar el cambio. |
| V11 | La descarga de una constancia ajena devolvió 404. | Otros accesos ajenos y comprobación manual de integridad de los registros. |

El recorrido automatizado verifica el segundo ciclo aprobado, la lectura de avisos y los rechazos de acceso. Estos resultados no se cuentan como observaciones manuales. Quedan fuera de la validación manual completa las combinaciones de resoluciones y temas, teclado, foco, contraste y zoom al 200 %.

**Mejora visual no bloqueante.** El equipo considera demasiado sencillo el diseño de la constancia PDF. Se propone revisar la jerarquía tipográfica y la distribución del contenido en una tarea posterior. Se conserva el diseño actual. La observación no afecta a la emisión, descarga ni apertura comprobadas.

### Evidencias externas verificadas

En la raíz de `Downloads/Evidencias-Aula-Verde/Issue-31` se localizaron 18 archivos PNG legibles y 17 imágenes distintas según SHA-256. Las capturas están en la raíz de la carpeta de evidencias. Se conserva una galería complementaria de 11 estados HTML y los registros de ejecución. Los archivos locales permanecen fuera del repositorio.

| Escenario | Evidencia disponible y límites |
|---|---|
| V01–V02 | `inscripcion confirmada.png`, `activacion del acceso.png` y `vigencia academica.png`. |
| V03–V04b | `instructor asignado.png`, `agenda instructor.png`, `sesion programada.png`, `participante sesion visible.png`, `sesion realizada.png` y `asistencia registrada.png`. |
| V08 | `acceso vencido.png` e `historial reforzamiento.png`. El historial por sí solo no acredita la finalización del nuevo ciclo. |
| V09 | `constancia emitida.png`, `constancia captura.png` y `constancia.pdf`. El PDF de 1274 bytes tiene cabecera y cierre PDF y coincide con la copia de la instancia. `descarga.png` es idéntica a `instructor asignado.png` y se excluye como evidencia de descarga. |
| V10 | `avisos academicos.png` documenta la lista de avisos. |
| V11 | El equipo comunicó el 404 y el registro HTTP lo corrobora. No se identificó una captura específica de ese rechazo. |

Antes de publicar imágenes en la memoria, ocultar identificadores de verificación y enlaces privados.


## Pruebas automatizadas de la fase final · 30/12/2026

**IA-01, IA-02 e IA-03 verificadas por HTTP.** En [ActividadesAcademicasController](../app/Http/Controllers/ActividadesAcademicasController.php) el destino posterior a la emisión depende de `cursos.gestionar` en la institución de la operación. Con ese permiso se conserva el grupo. Sin él, la cuenta muestra «Constancia interna emitida.». El servicio y los middleware conservan la autorización, unicidad y auditoría.

La cuarta prueba de [IntegracionAcademicaTest](../tests/Feature/IntegracionAcademicaTest.php) cubre el recorrido autogestionado desde la inscripción gratuita, con final aprobado sin sesiones ni asignación docente. Comprueba el rechazo de emisión sin permiso, dos solicitudes del emisor limitado, confirmación visible, grupo restringido antes y después, una constancia y un evento del emisor, descarga propia y 404 ajeno. El caso acompañado conserva la redirección habitual. El primer ensayo dio `Tests: 4, Assertions: 199, Failures: 1.` al recibir 403 en publicación. Se corrigió la preparación del gestor ficticio del curso. El emisor solo recibe `constancias.emitir`.

**Repetición para la entrega de la memoria.** PHP 8.4.26, PHPUnit 12.5.39 y SQLite en memoria. El control de aislamiento dio `OK (1 test, 5 assertions)` en 00:00.813. La integración académica dio `OK (4 tests, 229 assertions)` en 00:04.205. La suite completa terminó con `OK (665 tests, 6791 assertions)` en 01:54.137 y 104 MB. La selección de 158 pruebas de la tabla corresponde a la ejecución previa. Los resultados se solapan y no se suman.

| Ejecución previa en SQLite en memoria | Salida literal | Tiempo |
|---|---|---|
| Aislamiento | `OK (1 test, 5 assertions)` | 00:00.820 |
| IntegracionAcademicaTest | `OK (4 tests, 229 assertions)` | 00:03.889 |
| Selección relacionada, incluye AulaVirtualTest y excluye IntegracionAcademicaTest | `OK (158 tests, 1379 assertions)` | 00:22.576 |
| Suite completa, incluye ambas selecciones | `OK (665 tests, 6791 assertions)` | 02:02.522 |
| Preparación temporal del recorrido y comprobación de claves foráneas | `OK (1 test, 179 assertions)` | 00:03.090 |

### Revisión interactiva local

En la carpeta externa `Downloads/Evidencias-Aula-Verde/Issue-31` se entregaron `Guia.md`, `Iniciar.cmd`, `Instancia`, `constancia.pdf`, `Resultados.txt`, `control.txt`, `Galeria` y `Capturas`. Solo para esta copia local, sin publicar. El selector de perfiles pertenece al servidor temporal, fuera del proyecto. Usa exclusivamente 127.0.0.1, usuarios ficticios, SQLite de testing, clave efímera y almacenamiento temporal. Cada arranque prepara 13 bases nuevas a partir de 12 estados del ensayo con una variante adicional de emisión. Cada etapa conserva cambios entre solicitudes hasta reiniciar. La hora de Laravel está fijada por etapa, sin cambiar el reloj del equipo.

1. Abrir http://127.0.0.1:8031/revision en una ventana privada. Si no responde, ejecutar `Iniciar.cmd` y mantener abierta su consola. Para detener esa ejecución pulsar Ctrl+C.
2. Usar una pestaña y volver al selector mediante el marcador /revision. Arriba se elige una etapa independiente. Abajo se cambia de usuario dentro de la etapa. Seguir `Guia.md` y la matriz. V04b adelanta el reloj para registrar asistencia y V05b incluye las actividades publicadas. V08 permite solicitar la extensión y completar el refuerzo. V09b ofrece el formulario local que envía a la ruta real de emisión con permiso mínimo. V10 incluye el PDF y sirve para las pruebas de terceros de V11.
3. Guardar evidencias manuales en Capturas siguiendo el punto 4 del plan. El PDF contiene identificadores de ensayo. Ocultarlos al compartir capturas.

**Comprobado en la instancia.** Las doce entradas principales respondieron 200 al seguir sus redirecciones. En V09b se comprobó la emisión con destino Mi cuenta, mensaje visible y descarga del titular. En V10 se obtuvo 200 para el PDF, 404 en expediente y PDF ajenos y 403 para personal externo al grupo. Al iniciar de nuevo con el archivo entregado, V09b y V10 respondieron 200 y los 1274 bytes descargados coincidieron con el PDF entregado. Durante la preparación se corrigieron errores 419 de sesión entre escenarios y 500 del enlace local al selector. No se cambiaron rutas ni middleware del proyecto.

**Galería complementaria.** El código 1 de la primera canalización sigue sin causa determinada. La repetición en Chrome 158.0.8127.108 con salida directa a archivo terminó con código 0 y `DONE 66 errors  overflow`. El script recorrió once estados estáticos, tres tamaños y dos temas forzados. No reportó ausencia de h1, hojas enlazadas sin cargar ni desbordamiento horizontal del documento. No verifica visualmente temas, fuentes, contraste, componentes internos, foco ni interacciones.

**Límites técnicos.** SQLite no demuestra bloqueos concurrentes de MariaDB. Se mantiene la repetición prevista tras integrar las ramas dependientes.


## Antecedentes de la reanudación local del 30/12/2026

La copia recuperada ya contenía ambos cambios y [tres pruebas HTTP](../tests/Feature/IntegracionAcademicaTest.php). La evidencia inicial de abajo corresponde al código anterior. El recorrido automatizado quedó comprobado. En ese momento aún no se había realizado la revisión manual prioritaria.

| Ejecución nueva | Salida literal | Tiempo |
|---|---|---|
| Aislamiento previo a la suite | `OK (1 test, 5 assertions)` | 00:00.437 |
| IntegracionAcademicaTest | `OK (3 tests, 192 assertions)` | 00:05.407 |
| Suite completa, incluye las tres pruebas | `OK (664 tests, 6754 assertions)` | 01:52.218 |
| Exportación temporal de once estados HTTP | `OK (1 test, 176 assertions)` | 00:03.262 |
| Caracterización temporal de emisor limitado | `OK (1 test, 144 assertions)` | 00:02.805 |
| Variante temporal autogestionada | `OK (1 test, 124 assertions)` | 00:02.553 |

- IA-01. Mis cursos carga los tres campos si existen. Se comprobó la navegación antes de activar, en vigencia, al vencer y tras la extensión, incluido el rechazo de un tercero y de la repetición.
- IA-02. La activación redirige a cuenta con confirmación para quien solo gestiona inscripciones. Quien también gestiona cursos vuelve al grupo. Se verificaron autorización e idempotencia. El perfil limitado se ensayó mediante POST directo.
- Recorrido acompañado. Una sola inscripción desde la confirmación hasta la descarga, con asignación, sesión, asistencia, práctica y revisión, tres finales reprobados, bloqueo, vencimiento, prórroga, refuerzo, segundo ciclo aprobado, avisos, lectura, actores y cantidades de bitácora. Se verificaron cabecera y bytes del PDF.
- Hallazgo separado. Un coordinador con solo `constancias.emitir` emite por POST y la descarga del titular funciona. El GET del grupo tras la redirección devuelve 403. El ensayo temporal esperaba ese defecto. Corregido posteriormente como IA-03.
- Autogestionado. Los dos primeros ensayos dieron `Tests: 1, Assertions: 14, Failures: 1.` y `Tests: 1, Assertions: 88, Failures: 1.` Se corrigieron supuestos del ensayo. Sin asignación docente ni sesiones, gestión autorizada publica y califica. La asistencia es nula en avance y se persiste como 0.00 en la constancia.
- V01–V11. Se exportó fuera del repositorio un estado HTML por fila con recursos locales y navegación desactivada. La galería temporal permite elegir tamaño y tema. No sustituye las acciones, capturas y verificaciones indicadas en la matriz.

Control preliminar local del 30/12/2026, registrado a las 22:08 UTC. Chrome 158.0.8127.108 sin interfaz, 11 estados × 3 tamaños de la matriz × 2 temas forzados. El documento devolvió «DONE 66 errors  overflow » sin índices de error de encabezado, hojas de estilo o desbordamiento horizontal del documento. La canalización de consola terminó con código 1. Resultado parcial, sin certificación visual ni capturas.

## Evidencia de ejecución inicial
PHP 8.4.26 CLI, PHPUnit 12.5.39, Windows, SQLite `:memory:`, clave efímera. `TestingEnvironmentTest` comprobó entorno testing, conexión única SQLite, controlador PDO y base en memoria. Sin Docker ni cambios de configuración.

| Ejecución | Salida literal | Tiempo | Memoria |
|---|---|---|---|
| Aislamiento previo | `OK (1 test, 5 assertions)` | 00:00.946 | 40 MB |
| Selección académica | `OK (136 tests, 1162 assertions)` | 00:20.758 | 82 MB |
| Suite completa, incluye la selección | `OK (661 tests, 6560 assertions)` | 01:49.380 | 104 MB |
| Primer ensayo temporal, esperaba formulario de prórroga | `Tests: 1, Assertions: 13, Failures: 1.` | 00:01.669 | 60 MB |
| Aislamiento antes de la caracterización final | `OK (1 test, 5 assertions)` | 00:00.416 | 40 MB |
| Caracterización temporal fuera de la suite | `OK (1 test, 28 assertions)` | 00:01.730 | 60 MB |

El primer ensayo falló al buscar el formulario en el HTML. La caracterización posterior comprueba explícitamente su ausencia y prueba las rutas directas para localizar el problema. Su éxito confirma los defectos. En ese momento aún no se aplicaban correcciones.

## Diagnóstico inicial anterior a las correcciones

**IA-01 · Alta · Participante.** [MisCursosController](../app/Http/Controllers/MisCursosController.php) limita las columnas de inscripción. Omite `acceso_inicia_at`, `prorroga_gratuita_dias` y `prorroga_gratuita_aplicada_at`, que [la vista](../resources/views/participante/mis-cursos.blade.php) necesita. Con acceso vigente hay enlace al aula pero falta el acceso directo al expediente. Tras vencer, faltan tanto el enlace a resultados como el único formulario de prórroga localizado en las vistas del participante. El titular obtiene 200 en el expediente, puede extender 14 días al solicitar directamente el día 31 y vuelve al aula. Otra cuenta recibe 404 y repetir la prórroga devuelve 422. Una entrada de extensión y cero pagos. Impacto en RN-VIG-02, RN-VIG-04 y RN-EVA-10.

Propuesta inicial. Cargar los campos de la inscripción y probar la vista antes de activar, durante la vigencia, al vencer y después de usar la prórroga. Conservar los controles del servicio y la compatibilidad de esquemas que cubre AulaVirtualTest. No desplazar plazos individuales.

**IA-02 · Media · Gestión.** Con administrador institucional y solo `inscripciones.gestionar`, el POST de activación persiste el acceso y redirige a `gestion.grupos.show`. El GET devuelve 403 porque [las rutas](../routes/gestion.php) exigen `cursos.gestionar` para esa página. Con ambos permisos el GET devuelve 200. Repetir el POST conserva una única entrada `vigencia.activar`. Se reprodujo con POST directo. La visibilidad del botón para el perfil limitado no está acreditada.

Propuesta inicial. Elegir un destino de confirmación accesible según permisos, sin ampliar privilegios. Revisar también la navegación del emisor de constancias con permisos mínimos. No se ha reproducido un fallo de emisión con ese perfil.

## Matriz de cobertura automatizada y plan visual por roles

La tercera columna describe el plan de revisión original. Los resultados manuales y sus límites figuran al inicio de este documento. Las clases están en `tests/Feature`, `tests/Feature/Services` y `tests/Unit/Services`. Las expectativas se basan en [reglas V2](REGLAS_NEGOCIO_V2.md), [decisiones V2](DECISIONES_PRODUCTO_V2.md) y [versionado](VERSIONADO_ACADEMICO.md).

| ID y rol | Cobertura ejecutada | Comprobación visual y evidencia esperada |
|---|---|---|
| V01 · Participante | InscripcionGratuitaTest e InscripcionServiceTest cubren confirmación explícita, cupo, duplicado y bitácora. | Catálogo → confirmar inscripción → Mis cursos. Capturar una inscripción confirmada y el estado anterior a la activación. |
| V02 · Administrador o coordinador | VigenciaAccesoServiceTest, AulaVirtualTest y ensayo IA-02. La inscripción confirmada y el acceso activo son estados distintos. | Gestión → grupo → inscripciones → activar. Capturar éxito, vencimiento y destino con permisos completos. Verificar confirmación en cuenta y 403 solo al consultar el grupo restringido. |
| V03 · Gestión e instructor | ConsultaInstructoresGrupoTest y AgendaInstructorTest cubren asignación, vigencia, revocación, sustitución y ámbito. | Asignar perfil validado al grupo. Capturar periodo activo y agenda del instructor. Comparar con otro instructor sin asignación. |
| V04 · Instructor y participante | GestionSesionesVirtualesTest, AsistenciaVirtualTest y AulaVirtualTest cubren horario, traslapes, acceso privado, asistencia y corrección auditada. | Programar sesión virtual futura dentro de edición y vigencia, consultar desde el aula, marcar realizada al terminar y registrar presente. Capturar hora local y asistencia sin mostrar el enlace. |
| V05 · Instructor y participante | RecorridoAcademicoTest comprueba publicación, revisión histórica, rechazo sin intento y respuesta objetiva. IntegracionAcademicaTest encadena entrega y revisión. | Publicar tarea obligatoria y final. Capturar entrega de texto, intento, revisión y recepción en el grupo correcto. |
| V06 · Instructor y participante | EvaluacionServiceTest cubre permiso, nota manual, comentario, reenvío y otra institución. RecorridoAcademicoTest comprueba 0 y 100 automáticos. | Calificar la tarea con 85/100 y comentario ficticio. Capturar el resultado propio y un rechazo de autocalificación. |
| V07 · Participante | PoliticasAcademicasTest cubre límite y recuperación. RecorridoAcademicoTest abre el segundo ciclo tras caducar un intento configurado. IntegracionAcademicaTest verifica las tres reprobaciones calificadas. | Reprobar tres veces, capturar el bloqueo, repetir y aprobar las actividades obligatorias después del cierre, aprobar el nuevo final y conservar historial. |
| V08 · Participante | VigenciaAccesoServiceTest, AsistenciaVirtualTest e IA-01 cubren vencimiento, intervalo sin acceso, titularidad y extensión única. | En escenario separado capturar Mis cursos al vencer, historial y prórroga. Comprobar los controles recuperados y capturar fechas y conservación de intentos. |
| V09 · Gestión y titular | ConstanciaServiceTest y RecorridoAcademicoTest cubren requisitos, emisión repetida, archivo con cabecera PDF, descarga del titular y 404 ajeno. | Intentar emitir antes de cumplir asistencia. Después acreditar, emitir y descargar. Abrir el PDF y comprobar curso, titular ficticio, nota y asistencia. Ocultar identificadores de verificación. |
| V10 · Participante y auditor autorizado | AuditoriaServiceTest cubre transacción y reversión. Hay verificaciones parciales por operación. IntegracionAcademicaTest verifica los avisos y la lectura. | Capturar avisos de sesión, publicación, calificación, cuestionario y constancia. Marcar uno leído y verificar separación de cuentas. Correlacionar acciones, fechas e institución en bitácora. |
| V11 · Tercero e institución B | AulaVirtualTest, AgendaInstructorTest, EvaluacionServiceTest, RecorridoAcademicoTest e IA-01 cubren accesos ajenos en tramos separados. | Con otra cuenta intentar expediente, entrega, sesión, prórroga y PDF ajenos. Capturar rechazo sin información del titular y verificar que los datos no cambiaron. |

## Plan inicial y seguimiento (1–3 comprobados, 4 parcial, 5 pendiente)

1. Crear una prueba independiente del recorrido acompañado con una sola inscripción. Reutilizar los auxiliares de pruebas y las rutas reales. Reservar los datos preparados para usuarios, permisos y oferta. El caso actual `RecorridoAcademicoTest::test_publica_presenta_califica_y_emite_pdf_del_titular` prepara directamente la inscripción activada, la sesión realizada y la asistencia. Cambia la asistencia con `forceFill`. Por sí solo no valida el tránsito entre esos servicios.
2. Usar datos ficticios y una edición gratuita acompañada con 30 días, prórroga única de 14, mínimo académico 70/100 y asistencia mínima 50 %. Son parámetros de ensayo. Mantener una sesión elegible durante la vigencia. Gestión con `cursos.gestionar`, `inscripciones.gestionar` y `constancias.emitir`. Instructor validado y asignado con `sesiones.gestionar`, `asistencias.registrar`, `actividades.gestionar` y `evaluaciones.calificar`. Separar al titular, otro participante y personal de otra institución. Comprobar por separado un autogestionado sin requisito de asistencia.
3. Corregir IA-01 e IA-02 solo tras autorización. Convertir la caracterización en regresiones que exijan enlaces visibles para el titular elegible y una redirección accesible. Evitar duplicar casos unitarios ya cubiertos.
4. Ejecutar V01–V11 en un entorno visual desechable y aislado. SQLite en memoria de PHPUnit no persiste entre procesos web. No usar bases existentes ni cambiar el reloj del equipo. Registrar commit, fecha UTC, navegador, resolución, rol, acción, resultado esperado y observado. Nombrar capturas `31-V04-instructor-sesion-claro-1366x768.png` siguiendo el mismo patrón. Revisar claro/oscuro, 390×844, 768×1024 y 1366×768, foco, teclado, contraste y zoom 200 %. Excluir secretos, enlaces privados, datos reales y códigos de verificación. Guardar evidencias fuera del repositorio.
5. Repetir tras integrar las ramas dependientes. El historial de esta base ya incluye normalización de cursos y actividades (#72 y #73) y versionado (#75). Ante cambios posteriores de #65 o #68 repetir pertenencia institucional, revisiones, intentos abiertos, evaluación, requisitos internos, emisión y descarga. Los ensayos SQLite no demuestran concurrencia ni bloqueos reales de MariaDB.

## Dependencias y límites

- [#26](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/26). Se consultó en lectura el informe de `test/esme-validacion-entregas` en `e084f83`. En esta base la vista docente todavía imprime «de 100» y el formulario limita a 100. La corrección visual E26-20 y sus pruebas separadas no se atribuyen a esta ejecución. Repetir evidencia privada, formatos, límites, titularidad, accesibilidad y revisión histórica tras integrar. La validación MIME no garantiza la integridad de los documentos ni la protección del servidor externo.
- [#28](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/28). Las escalas distintas de 100 siguen sujetas a decisión histórica. No recalcular acreditaciones. El máximo técnico formativo es 65 535. La prórroga no desplaza plazos individuales. Los resultados de su archivo complementario no forman parte de esta suite.
- [#30](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/30). No están presentes las pruebas específicas ni las correcciones H-01 a H-03 en esta base. Revisar duplicación y detalle de ediciones de sesión y privacidad de materiales tras integrar. No usar datos privados en las demostraciones. No se añaden avisos de cancelación, reprogramación, acreditación ni recordatorios de #69.

## Reproducción local de las pruebas

Desde la raíz en una sesión de PowerShell temporal con dependencias instaladas. El control previo debe terminar correctamente. No guardar la clave. La selección y la suite se ejecutan secuencialmente.

```powershell
if (Test-Path bootstrap/cache/config.php) { throw 'Revisar configuración cacheada' }
$env:APP_KEY = 'base64:' + (php -r "echo base64_encode(random_bytes(32));")
php vendor/bin/phpunit --colors=never tests/Feature/TestingEnvironmentTest.php
if ($LASTEXITCODE -ne 0) { throw 'No se confirmó el aislamiento' }
php vendor/bin/phpunit --colors=never tests/Feature/IntegracionAcademicaTest.php
php vendor/bin/phpunit --colors=never --filter 'AulaVirtualTest|RecorridoAcademicoTest|AsistenciaVirtualTest|GestionSesionesVirtualesTest|AgendaInstructorTest|ConsultaInstructoresGrupoTest|InscripcionGratuitaTest|InscripcionServiceTest|VigenciaAccesoServiceTest|EvaluacionServiceTest|ConstanciaServiceTest|AuditoriaServiceTest|PoliticasAcademicasTest|AcreditacionInternaInscripcionTest'
php vendor/bin/phpunit --colors=never
```

### Ensayo HTTP histórico, solo para la base sin correcciones

La reproducción es independiente de la suite y usa `ServiceTestCase` con una inscripción confirmada preparada. En la misma sesión, guardar el bloque PHP siguiente como `Diagnostico31Test.php` en una carpeta temporal fuera del proyecto. Ejecutar desde la raíz sustituyendo la ruta por la del archivo temporal.

```powershell
php vendor/bin/phpunit --colors=never tests/Feature/TestingEnvironmentTest.php
if ($LASTEXITCODE -ne 0) { throw 'No se confirmó el aislamiento' }
php vendor/bin/phpunit --colors=never "$env:TEMP\Diagnostico31Test.php"
```

```php
<?php

use App\Models\Bitacora;
use Tests\Support\ServiceTestCase;

final class Diagnostico31Test extends ServiceTestCase
{
    public function test_activacion_y_prorroga_http(): void
    {
        $this->grupo->edicion->forceFill([
            'tipo_vigencia' => 'con_vencimiento', 'duracion_acceso_dias' => 30,
            'prorroga_gratuita_dias' => 14,
        ])->save();
        $this->grant($this->admin, 'inscripciones.gestionar');
        $i = $this->enrollment();
        $grupo = [$this->institucion->id, $this->grupo->id];
        $destino = route('gestion.grupos.show', $grupo);
        $activar = route('gestion.inscripciones.activar-acceso', [...$grupo, $i->id]);
        $this->actingAs($this->admin)->post($activar)->assertRedirect($destino)->assertSessionHasNoErrors();
        self::assertNotNull($i->fresh()->acceso_inicia_at);
        $this->get($destino)->assertForbidden();
        $this->grant($this->admin, 'cursos.gestionar');
        $this->get($destino)->assertOk();
        $this->post($activar)->assertRedirect($destino)->assertSessionHasNoErrors();
        self::assertSame(1, Bitacora::where('accion', 'vigencia.activar')->count());
        $historial = route('aula.actividades', $i->id);
        $panel = $this->actingAs($this->participante->usuario)->get(route('mis-cursos'))->assertOk();
        self::assertTrue(str_contains($panel->getContent(), route('aula.show', $i->id)));
        self::assertFalse(str_contains($panel->getContent(), $historial));
        $this->travelTo($i->fresh()->acceso_vence_at->addDay());
        $prorrogar = route('aula.prorrogar', $i->id);
        $this->actingAs($this->participant()->usuario)->postJson($prorrogar)->assertNotFound();
        $panel = $this->actingAs($this->participante->usuario)->get(route('mis-cursos'))->assertOk();
        self::assertSame(14, (int) $i->fresh()->prorroga_gratuita_dias);
        self::assertNull($i->fresh()->prorroga_gratuita_aplicada_at);
        self::assertFalse(str_contains($panel->getContent(), $prorrogar));
        self::assertFalse(str_contains($panel->getContent(), $historial));
        $this->get($historial)->assertOk();
        $this->post($prorrogar)->assertRedirect(route('aula.show', $i->id))->assertSessionHasNoErrors();
        self::assertTrue($i->fresh()->acceso_vence_at->eq(now()->addDays(14)));
        $this->get(route('aula.show', $i->id))->assertOk();
        $this->postJson($prorrogar)->assertUnprocessable();
        self::assertSame(1, Bitacora::where('accion', 'vigencia.prorroga_gratuita')->count());
        $this->assertDatabaseCount('pagos', 0);
    }
}
```
