# Issue #69 · Recordatorios internos de vencimiento

## Alcance

La tarea `vigencia:recordar` aplica [RN-VIG-03](REGLAS_NEGOCIO_V2.md) al vencimiento efectivo de cada inscripción. Se programa cada 15 minutos en [routes/console.php](../routes/console.php) con el bloqueo de caché de base de datos del programador y `withoutOverlapping()`. Requiere que el programador de Laravel esté en ejecución. El comando escribe avisos, por lo que la validación automatizada lo invoca únicamente sobre datos de prueba.

Se usa [AvisoAcademico](../app/Notifications/AvisoAcademico.php) con su único canal `database`. El titular ve el curso, el plazo máximo restante y la fecha y hora UTC en la bandeja existente. Puede abrir su expediente y marcar el aviso como leído. No se encolan correos, no se necesita SMTP y no se modifican la inscripción, el progreso ni los pagos.

## Límites temporales

El tiempo restante es `acceso_vence_at` menos el instante actual del servidor en UTC. Cada día equivale a 24 horas. Se incluye el instante de apertura de la ventana y se excluye el de cierre.

| Aviso | Tiempo restante | Si vence el 20 de enero a las 12:00 UTC |
|---|---|---|
| 7 días | Más de 144 y hasta 168 horas | Desde el 13 a las 12:00 hasta antes del 14 a las 12:00 |
| 3 días | Más de 48 y hasta 72 horas | Desde el 17 a las 12:00 hasta antes del 18 a las 12:00 |
| 1 día | Más de 0 y hasta 24 horas | Desde el 19 a las 12:00 hasta antes del 20 a las 12:00 |

Se envía en la primera ejecución elegible de cada ventana. Una interrupción de toda la ventana omite ese aviso. No se acumulan avisos atrasados. El vencimiento se sigue aplicando aunque el programador esté detenido.

## Elegibilidad e idempotencia

[RecordatoriosVigenciaService](../app/Services/RecordatoriosVigenciaService.php) selecciona por ID en lotes de 100. Excluye accesos sin vencimiento, futuros, sin activar o vencidos, inscripciones sin confirmar o canceladas y cuentas inactivas. Descarta en bloque los avisos ya existentes para evitar bloqueos reiterados.

Para cada envío se abre una transacción. Se reutiliza el control de vigencia que bloquea y relee la inscripción. Se comprueban la institución, el perfil titular, la cuenta y el rol vigente de participante. Se recalcula la ventana con la fecha efectiva actual y se vuelve a consultar la existencia del aviso antes de guardarlo.

El UUID v5 se deriva de la inscripción, el vencimiento UTC en segundos Unix y el intervalo. La clave primaria existente de `notifications` impide dos filas con la misma identidad. La lectura conserva esa clave. La deduplicación depende de conservar el registro de la notificación.

Una prórroga o modificación cambia el calendario al cambiar `acceso_vence_at`. Se conserva el historial de avisos emitidos. Si se restaura exactamente un vencimiento anterior, los intervalos ya avisados para esa fecha no se repiten. Cambiar la política de la edición sin modificar la inscripción no recalcula su fecha.

## Validación automatizada

Ejecución local sobre la base `3dfeb33` con los cambios de #69, PHP 8.4.26 y PHPUnit 12.5.39. Se comprobó el aislamiento antes de ejecutar las pruebas con datos. No se inició Docker ni se utilizó correo externo.

| Prueba | Resultado | Tiempo |
|---|---|---|
| TestingEnvironmentTest | `OK (1 test, 5 assertions)` | 00:00.529 |
| RecordatoriosVigenciaTest | `OK (9 tests, 69 assertions)` | 00:03.423 |
| Suite completa, incluye las anteriores | `OK (713 tests, 7510 assertions)` | 02:00.435 |

Respecto a la base de 704 pruebas y 7441 aserciones se añadieron nueve pruebas y 69 aserciones.

[RecordatoriosVigenciaTest](../tests/Feature/RecordatoriosVigenciaTest.php) cubre los extremos de las ventanas, el último segundo elegible, repetición tras lectura, visibilidad y rechazo de terceros, exclusiones, prórrogas anticipada y tardía, cambios después de seleccionar el lote, 101 inscripciones del mismo titular y dos ejecuciones intercaladas.

La prueba de intercalación inserta la segunda ejecución entre el filtrado inicial y la relectura. SQLite en memoria no demuestra la contención de dos procesos independientes en MariaDB. Queda pendiente esa comprobación en una instancia aislada con el mismo vencimiento y dos procesos, verificando una única fila para el intervalo.

## Reproducción en PowerShell

Desde la raíz del proyecto, con PHP 8.4 y las dependencias instaladas. PHPUnit fuerza SQLite en memoria, correo en memoria y cola síncrona. La prueba específica ejecuta el comando mediante Artisan. No ejecutar el comando directamente contra una base de desarrollo.

```powershell
if (Test-Path bootstrap/cache/config.php) { throw 'Revisar configuración cacheada' }
$anterior = $env:APP_KEY
try {
    $env:APP_KEY = 'base64:' + (php -r "echo base64_encode(random_bytes(32));")
    php vendor/bin/phpunit --do-not-cache-result --colors=never tests/Feature/TestingEnvironmentTest.php
    if ($LASTEXITCODE) { throw 'No se confirmó el aislamiento' }
    php vendor/bin/phpunit --do-not-cache-result --colors=never tests/Feature/RecordatoriosVigenciaTest.php
    if ($LASTEXITCODE) { throw 'Falló la selección de vigencia' }
    php vendor/bin/phpunit --do-not-cache-result --colors=never
    if ($LASTEXITCODE) { throw 'Falló la suite completa' }
} finally {
    $env:APP_KEY = $anterior
}
```

## Comprobación visual local

Se prepararon tres vistas estáticas a partir de respuestas HTTP de Laravel, con cursos ficticios y fecha de prueba del 27/10/2026 a las 12:00 UTC. El ensayo temporal externo dio `OK (1 test, 30 assertions)` tras repetir el aislamiento con `OK (1 test, 5 assertions)`. No se suma a la suite. Para abrir la galería en el equipo de revisión mientras se conserve la carpeta temporal:

```powershell
Start-Process "$env:TEMP\AulaVerde-69-visual-b6093\index.html"
```

1. **Titular.** Comprobar Huerto urbano, Agua y comunidad y Energía solar con vencimientos a 7, 3 y 1 día, respectivamente. Deben aparecer tres controles de lectura.
2. **Después de leer.** Comprobar que Energía solar sigue en la bandeja sin el botón de lectura. Tras repetir el comando quedan tres avisos y dos controles.
3. **Otra cuenta.** Comprobar el estado vacío. El ensayo HTTP también confirmó 404 al intentar marcar el aviso ajeno.

Las vistas usan recursos locales y tienen formularios desactivados. La inspección visual manual en navegador queda pendiente. La carpeta temporal no se versiona.

## Pendientes fuera del alcance interno

- Definir y autorizar el correo opcional y sus preferencias antes de habilitarlo.
- Validar ese canal con Mailpit y destinatarios ficticios cuando esté implementado. No se hizo ninguna prueba SMTP.
- Comprobar bloqueos y unicidad con procesos concurrentes en MariaDB aislada.
