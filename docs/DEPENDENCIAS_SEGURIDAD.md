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
