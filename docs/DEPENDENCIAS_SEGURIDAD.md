# Actualización de dependencias de seguridad

Revisión del 27 de diciembre de 2026 sobre `main` en `4213512`. Se instaló la versión corregida mínima de cada paquete afectado.

## Avisos corregidos

| Paquete | Antes | Ahora | Avisos | Gravedad |
|---|---|---|---|---|
| league/commonmark | 2.10.15 | 2.11.1 | GHSA-3jp3-hwvj-8g9p | Media |
| nesbot/carbon | 3.16.0 | 3.17.0 | GHSA-5cvh-686p-h46c y GHSA-3hfg-7jjg-93f8 | Media y baja |
| axios | 1.21.1 | 1.22.0 | GHSA-26pv-57r2-4g6r (CVE-2026-144616) | Media |

Las notas de Carbon 3.17.0 incluyen además la corrección de GHSA-wmq3-qcp5-6wrg, que `composer audit` no mostraba.

No se encontró una vía de explotación en el uso actual de la aplicación. Es una revisión del código, no una prueba de penetración.

## Cambios

- `composer.lock`: solo CommonMark y Carbon. Ambos son dependencias de Laravel, por lo que `composer.json` no cambia.
- `package.json`: el mínimo de axios pasa a `^1.22.0`.
- `package-lock.json`: axios 1.22.0. Se retira `proxy-from-env`, que esa versión ya no utiliza.

CommonMark 2.11.5 y axios 1.23.0 también estaban disponibles. No se instalaron porque los avisos ya quedan corregidos en las versiones elegidas.

## Resultados

| Comprobación | Resultado |
|---|---|
| `composer audit` | De tres avisos a ninguno |
| `npm audit` | De un aviso a ninguno |
| Suite completa en Windows, PHP 8.4.25 | 639 pruebas y 6365 aserciones, sin fallos |
| Suite completa en la imagen `runtime`, PHP 8.4.29 | 639 pruebas y 6365 aserciones, sin fallos |
| Imágenes `runtime`, `production` y `nginx` | Compilan |
| MariaDB 11.8.9 aislada | 50 migraciones y seeder completados |
| Imágenes `production` y `nginx` en red aislada | Inicio, acceso, registro y catálogo responden 200 |
| Navegador | axios 1.22.0 carga y envía `X-Requested-With` |

La suite usa SQLite en memoria. El correo de verificación con enlace produjo el mismo HTML y texto antes y después con cinco nombres, incluidos algunos con Markdown y tablas. Las operaciones de fecha que usa la aplicación tampoco cambiaron. La hoja de estilos compilada es idéntica.

## Posibles incompatibilidades

- **CommonMark:** cambian el reconocimiento de algunos enlaces automáticos y el tratamiento de tablas con celdas faltantes. Aquí solo procesa la plantilla de correo de Laravel.
- **Carbon:** `set()` conserva los microsegundos al cambiar la fecha o la hora, y algunos idiomas cambian el inicio de semana. La aplicación no usa el inicio de semana y solo fija horas en el seeder de demostración, con el mismo resultado.
- **axios:** rechaza las peticiones con una URL nula y los tiempos de espera negativos. El código solo configura la cabecera y no hace peticiones propias.

## Límites

- No se comprobó en Hostinger. Los avisos siguen presentes allí hasta el próximo despliegue autorizado.
- En MariaDB se comprobaron las migraciones y el seeder, no la suite completa.
- Los avisos corresponden a la fecha de revisión. Las auditorías deben repetirse antes del despliegue definitivo.

Para revertir, restaura los tres archivos de dependencias y ejecuta `composer install` y `npm ci`. No hay cambios de base de datos.

# Revisión del 30 de diciembre de 2026

`composer audit --locked` mostraba cuatro avisos nuevos sobre `main` en `7d9467c`. Se aplicó el mismo criterio que en la revisión anterior: instalar la versión corregida mínima de cada paquete afectado. La corrección se comprobó sobre `main` en `3dfeb33`, que ya incluye los PR 86, 87 y 88.

## Avisos corregidos el 30 de diciembre

| Paquete | Antes | Ahora | Avisos | Gravedad |
|---|---|---|---|---|
| egulias/email-validator | 4.0.5 | 4.0.7 | GHSA-gqww-hx7q-rvqm y GHSA-8fc8-4g95-gg3h | Alta |
| league/commonmark | 2.11.1 | 2.12.0 | GHSA-5gh6-chcf-gvwv | Media |
| nette/utils | 4.1.6 | 4.1.7 | GHSA-hccp-p4jh-xqp3 | Baja |

Los tres son dependencias de producción que llegan a través de Laravel; ninguno es exclusivo de desarrollo. Solo cambia `composer.lock`. CommonMark 2.13.1 también estaba disponible, pero no es necesaria para corregir el aviso e incluye cambios ajenos a él.

## Aplicabilidad en Aula Verde

| Aviso | Qué permite | Uso en la aplicación |
|---|---|---|
| GHSA-gqww-hx7q-rvqm | Inyectar órdenes SMTP con un salto de línea dentro del correo | La regla `email` de Laravel rechaza cualquier CR o LF antes de llamar al paquete y Symfony Mime rechaza los caracteres de control |
| GHSA-8fc8-4g95-gg3h | Consumir CPU con un dominio Unicode muy largo | La regla `email` de Laravel rechaza las direcciones de más de 254 bytes antes de llamar al paquete |
| GHSA-5gh6-chcf-gvwv | Agotar recursos con muchas URL incrustadas | La aplicación no activa `EmbedExtension` |
| GHSA-hccp-p4jh-xqp3 | Consumir CPU en `Strings::toAscii()` y `webalize()` | La aplicación no usa estas funciones; el paquete solo da soporte a la configuración de CommonMark |

No se encontró una vía de explotación en el uso actual. Es una revisión del código, no una prueba de penetración.

## Resultados del 30 de diciembre

| Comprobación | Resultado |
|---|---|
| `composer audit --locked` | De cuatro avisos a ninguno |
| `npm audit` | Sin avisos |
| Suite completa en Windows, PHP 8.4.25 | 704 pruebas y 7441 aserciones, sin fallos |
| Suite completa en la imagen `runtime`, PHP 8.4.29 | 704 pruebas y 7441 aserciones, sin fallos |
| Imágenes `runtime` y `production` | Compilan |

La suite usa SQLite en memoria y se ejecutó repartida en procesos independientes que suman todas las pruebas. El correo de verificación con enlace produjo el mismo HTML y texto antes y después con cinco nombres, incluidos algunos con Markdown y tablas.

De 21 direcciones comparadas, la regla de Laravel solo cambia en una: ahora acepta dominios con varias etiquetas de 63 caracteres, que son válidos y antes se rechazaban por error.

## Límites del 30 de diciembre

- No se comprobó en Hostinger. Los avisos siguen presentes allí hasta el próximo despliegue autorizado.
- No se repitieron las migraciones en MariaDB ni el recorrido en el navegador, porque no cambian el esquema ni los recursos.
- Las auditorías deben repetirse antes del despliegue definitivo.

Para revertir, restaura `composer.lock` y ejecuta `composer install`. No hay cambios de base de datos.

# Auditoría de la versión definitiva, 31 de diciembre de 2026

Se auditaron los archivos `composer.lock` y `package-lock.json` de `41ede30`, la versión validada en la Issue #47. No hubo avisos y no se cambió ninguna dependencia.

| Comprobación | Resultado |
|---|---|
| `composer audit --locked` | Sin avisos |
| `composer audit --locked --no-dev` | Sin avisos |
| `npm audit` | Sin avisos |
| `npm audit --omit=dev` | Sin avisos |

Se usaron Composer 2.10.3 y npm 11.19.0. El resultado corresponde a la fecha de la consulta.

La versión publicada, `4e4ad6c`, tiene los mismos archivos de dependencias. Las auditorías se repitieron ese mismo día y no hubo avisos. Hostinger usa estas dependencias desde el 31 de diciembre de 2026.
