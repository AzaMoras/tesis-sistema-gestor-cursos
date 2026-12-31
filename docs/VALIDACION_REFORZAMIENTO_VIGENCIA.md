# Validación de intentos, reforzamiento y vigencia

[Issue #28](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/28) · 30/12/2026 · Rama `test/esme-reforzamiento-vigencia`.

Tras ejecutar `git fetch origin main`, HEAD y origin/main coincidieron en `a8cf7df`. La revisión cubre esa base y el archivo local `tests/Feature/IntentosReforzamientoVigenciaTest.php`. Las referencias normativas son [Reglas V2](REGLAS_NEGOCIO_V2.md) y [Decisiones V2](DECISIONES_PRODUCTO_V2.md). La auditoría de fase 00 describe una etapa anterior.

## Matriz de validación

Los siete casos iniciales conservan sus aserciones. Se amplió el caso de prórroga y se agregaron un límite configurable y tres casos de escala.

| Regla | Escenario | Resultado observado |
| --- | --- | --- |
| RN-EVA-01 | Práctica publicada | La versión guarda 65 535 como máximo. Hay un límite técnico. |
| RN-EVA-01 | Cuatro prácticas consecutivas | Se conservan cuatro entregas numeradas y enviadas. |
| RN-EVA-02, 06 | Tres finales fallidos | El cuarto inicio responde 422. Permanecen tres ceros en el ciclo 1. |
| RN-EVA-05, 07 | Agotar otro módulo | El módulo aprobado conserva su resultado y rechaza otro intento. El curso sigue pendiente. |
| RN-EVA-06, 07 | Dos prácticas obligatorias | Las anteriores al cierre, una reprobada y una sola aprobada resultan insuficientes. Al aprobar ambas después del cierre se abre el intento 4 en el ciclo 2 con historial intacto. |
| RN-VIG-04, 05 y RN-EVA-10 | Instante de vencimiento | Se bloquean inicio y envío aun con tiempo de examen restante. Se puede leer la nota y se conservan historial y número de pagos. |
| RN-VIG-02, 06 y RN-EVA-10 | Prórroga tardía | Se registra una extensión, cero pagos y el tercer intento del mismo ciclo. Otro final con plazo agotado permanece cerrado. |
| RN-EVA-02 | Límite publicado de dos | Tras dos fallos, el tercer inicio exige reforzamiento y no crea entrega. |
| RN-EVA-04, 05, 09 | Máximos de 40 y 200 | Se reproducen las tres discrepancias detalladas abajo. |

La suite ya cubre elegibilidad, solicitud única, auditoría, acceso permanente, titularidad, institución y permisos en `VigenciaAccesoServiceTest`. `RecorridoAcademicoTest` cubre la conservación de versión y plazo al publicar otra revisión.

## Hallazgos

### Escalas y acreditación

Con mínimo 70, el desglose exacto y las decisiones observadas por HTTP y en `ConstanciaService::avance` difieren si se interpreta el mínimo como porcentaje.

| Puntos | Desglose | Módulo acreditado | Segundo inicio |
| --- | ---: | --- | --- |
| 40 de 40 | 100 % | No | Permitido |
| 100 de 200 | 50 % | Sí | Bloqueado |
| 200 de 200 | 100 % | No | Bloqueado |

La última combinación impide tanto acreditar como reintentar. Los casos usan actividades preexistentes sin versión inicial. El primer inicio captura su configuración y el envío genera una calificación automática real. La creación habitual usa 100 por defecto. No se comprobó la presencia de estas escalas en datos reales.

- `EvaluacionService` valida los puntos contra el máximo de la versión y calcula `porcentaje_exacto`. No resuelve la nota final del curso.
- `CriteriosAcreditacion::mejorEntrega` descarta valores superiores a 100 y ordena por puntos. `resultadoModulo` compara directamente con el mínimo.
- `ActividadesAcademicas::cicloFinal` usa puntos para bloquear reintentos y para validar prácticas posteriores al cierre. En los casos de escala se ejercitó directamente el bloqueo del final.
- `AcreditacionesInternas` verifica el máximo de la versión, usa la misma selección de mejor entrega y compara puntos con el mínimo de origen. Este riesgo y el de prácticas con escalas distintas se identificaron por revisión de código, sin reproducir esos dos recorridos con otras escalas.

RN-EVA-04 ilustra un mínimo sobre 100. Queda pendiente acordar la unidad común, la comparación de versiones y el redondeo. Las pruebas de caracterización registran la discrepancia actual. Cuando se autorice la corrección habrá que actualizar sus expectativas de acreditación y reintento.

**Decisión posterior, 30 de diciembre de 2026.** Se aprobó la escala única de 0 a 100 como restricción funcional (RN-EVA-11) y no se cambiaron los cálculos. `ActividadesAcademicas::publicar` rechaza cualquier versión con otro máximo; lo comprueba `EscalaCalificacionesTest`. Las pruebas de caracterización se conservan: describen actividades antiguas publicadas sin versión, que la protección no modifica.

### Prórroga y plazos

`VigenciaAccesoService` suma los días al mayor entre el vencimiento y el momento de aceptación. `ActividadesAcademicas::plazoActividad` suma `plazo_dias` al inicio original. Con acceso de 30 días y solicitud el día 31, el acceso se extiende 14 días desde la solicitud. Un final sin plazo admite el intento restante. El final con plazo de 30 días responde 422 con «El plazo de esta actividad terminó.» y conserva cero entregas.

Una prórroga puede dejar al participante sin actividades disponibles si todas vencieron. Las reglas consultadas no ordenan desplazar automáticamente los plazos individuales. Confirmar el tratamiento con producto antes de modificarlo.

### Límite formativo

El servicio rechaza ordinales superiores a 65 535 incluso para prácticas. La prueba verifica el valor publicado y el cuarto envío. El rechazo del ordinal 65 536 se identificó por lectura del código. Queda pendiente conciliar este límite con RN-EVA-01 y DP-08.

## Reproducción en PowerShell

Desde la raíz, con dependencias existentes y sin configuración cacheada, ejecutar en una sesión temporal. La clave se genera en memoria para esa sesión. No se imprime ni se guarda en archivos. La primera ejecución HTTP sin clave produjo `MissingAppKeyException`.

```powershell
if (Test-Path bootstrap/cache/config.php) { throw 'Revisar la configuración cacheada antes de probar' }
$env:APP_KEY = 'base64:' + (php -r "echo base64_encode(random_bytes(32));")
php vendor/bin/phpunit --colors=never tests/Feature/TestingEnvironmentTest.php
if ($LASTEXITCODE -ne 0) { throw 'No se confirmó el aislamiento' }
php vendor/bin/phpunit --colors=never tests/Feature/IntentosReforzamientoVigenciaTest.php
php vendor/bin/phpunit --colors=never
```

## Resultados locales

PHP 8.4.26, PHPUnit 12.5.39 y SQLite en memoria. El control previo confirmó entorno testing, conexión predeterminada, base `:memory:`, controlador PDO y ausencia de otras conexiones registradas. No se evaluaron concurrencia ni diferencias de MariaDB.

| Ejecución | Salida de PHPUnit | Tiempo |
| --- | --- | --- |
| Aislamiento | `OK (1 test, 5 assertions)` | 00:00.555 |
| Específicas | `OK (11 tests, 237 assertions)` | 00:06.015 |
| Suite completa | `OK (672 tests, 6797 assertions)` | 03:48.750 |

Respecto a la ejecución previa informada por el equipo (668 pruebas y 6734 aserciones), se añadieron cuatro casos y 63 aserciones. El resultado satisfactorio incluye la reproducción de las discrepancias. La decisión sobre escalas queda abierta para coordinar con #65, #68 y #69 antes de cerrar #28.
