# Validación de las interfaces de autenticación de Aula Verde

[Issue #34](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/34) · 30 de diciembre de 2026, hora de México

- Rama local `test/judith-validacion-autenticacion-ui`
- Commit `00631941c0566e494c0024a9859a2f5e202fb043`
- Único archivo añadido al repositorio, `docs/VALIDACION_INTERFACES_AUTENTICACION.md`.

## Resultado

Se completaron el registro, la verificación del correo, el inicio de sesión y la recuperación de contraseña con una cuenta ficticia en la demo. Los códigos procedían de correos reales capturados en Mailpit. El principal hallazgo fue la página 403 genérica ante un código de verificación incorrecto. La cobertura visual del formulario de verificación se completó mediante una revisión manual en ambos temas y cuatro tamaños de pantalla.

## Entorno y aislamiento

Se reutilizó el proyecto Docker `aula-issue33-20261230184020` en `http://127.0.0.1:8081`. El hash de `composer.lock` coincidió entre el contenedor y la copia local. No se ejecutaron migraciones ni el seeder sobre la demo. No se accedió a la aplicación principal ni a Hostinger.

- La red de base de datos contenía únicamente la aplicación y MariaDB de la demo. Laravel indicó el host `db` y la base `aula_demo_seeder`. Una consulta de solo lectura confirmó el nombre de la base y la cola inicialmente vacía.
- Se usó la imagen local `axllent/mailpit:v1.34.1` en la red web de la demo. La bandeja se publicó solo en `127.0.0.1:8026` y SMTP quedó interno en `mailpit:1025`.
- Un archivo temporal de configuración de PHP-FPM dentro del contenedor de la demo activó la verificación privada por código, la recuperación y SMTP. Se recargó PHP-FPM sin editar archivos de entorno ni código.
- La conexión de cola `mail` usa la base predeterminada. El proceso temporal se ejecutó dentro del mismo contenedor, tras comprobar el host y la base, con los mismos ajustes de correo. Procesó como máximo dos trabajos y terminó. Se observaron `PrepararRecuperacion` y `EnviarRecuperacion` en estado `DONE`. La orden envolvente de PowerShell devolvió 1 al filtrar la salida. Se comprobó el resultado por separado con la recepción del correo y con cero filas en `jobs` y `failed_jobs`.

## Pruebas automatizadas

PHP 8.4.29 y PHPUnit 12.5.39 en el contenedor de aplicación. Se confirmó primero el entorno de testing con SQLite en memoria. Ambas ejecuciones de PHPUnit devolvieron 0.

```text
php vendor/bin/phpunit --do-not-cache-result --colors=never tests/Feature/TestingEnvironmentTest.php
OK (1 test, 5 assertions)

php vendor/bin/phpunit --do-not-cache-result --colors=never --filter 'AutenticacionTest|InfraestructuraCorreoTest|VerificacionCorreoPrivadoTest|RegistroSinVerificacionTest|RegistroPublicoTest|RecuperacionContrasenaTest|MantenimientoRecuperacionTest'
OK (88 tests, 1007 assertions)
```

Durante la segunda ejecución aparecieron registros de fallo SMTP en testing. La suite incluye casos de fallo y reintento de envío. Se conservó el resultado final de PHPUnit separado de la comprobación SMTP de la demo.

## Evidencia funcional en Chrome

Se usó automatización de la interfaz de Chrome en incógnito, con lectura de controles accesibles e inspección visual. Se cerró la sesión de participante anterior. El alta, la verificación y el cambio de contraseña se hicieron mediante los formularios de Aula Verde. No se escribieron datos por SQL.

| Pantalla y acción | Resultado observado |
| --- | --- |
| Registro en `/register` | Nombre, correo electrónico, contraseña y confirmación con etiquetas. Se indicaron longitud de 12 a 72 caracteres, composición y efecto de los caracteres acentuados. |
| Confirmación distinta | «No pudimos crear tu cuenta. Revisa los errores del formulario.» El resumen y el campo mostraron «La confirmación de contraseña no coincide.» Se conservó el correo. |
| Alta válida | La cuenta pasó a «Verifica tu correo». Aparecieron el campo «Código de verificación» y las acciones «Confirmar mi correo» y «Reenviar correo de verificación». Mailpit recibió el mensaje para la cuenta de prueba. |
| Código de verificación incorrecto | «Error 403» y «No tienes acceso a esta página o acción.» Se ofreció «Volver al inicio». Se volvió al formulario con Atrás del navegador. |
| Código recibido en Mailpit | «Tu correo electrónico ha sido verificado.» Mi cuenta mostró el estado verificado y el enlace a Mis cursos. Una consulta agregada en MariaDB confirmó una cuenta de prueba con fecha de verificación. |
| Inicio de sesión en `/login` | Con contraseña incorrecta se presentó «No fue posible iniciar sesión con esos datos.» Con la válida se abrió Mi cuenta y se conservó la verificación. |
| Solicitud en `/olvide-mi-contrasena` | Desde «¿Olvidaste tu contraseña?» se envió la solicitud. La respuesta fue «Si podemos procesar la solicitud, recibirás un correo con instrucciones.» Se recibió el segundo mensaje en Mailpit. |
| Restablecimiento en `/restablecer-contrasena` | «Ya tengo un código» abrió los campos de correo, código, nueva contraseña y confirmación. La ayuda indicó cómo copiar el código. |
| Código de recuperación incorrecto | «No pudimos restablecer la contraseña con esos datos. Revisa el código o solicita uno nuevo.» El formulario permitió corregirlo. |
| Código de recuperación válido | «Tu contraseña se actualizó. Inicia sesión con la nueva contraseña.» Se rechazó la contraseña anterior y se aceptó la nueva. Mi cuenta siguió mostrando el correo verificado. Se cerró la sesión. |

## Presentación y accesibilidad

Se inspeccionaron muestras de las pantallas en una ventana de escritorio de 1366 px y en la emulación adaptable de Chrome. Cada celda indica los temas observados. En formularios largos se revisaron secciones mediante desplazamiento vertical.

| Formulario | 1366 px | 768 × 1024 | 390 × 844 | 320 × 546 |
| --- | --- | --- | --- | --- |
| Registro | Claro y oscuro | Claro y oscuro | Claro y oscuro | Claro y oscuro |
| Inicio de sesión | Claro y oscuro | Claro y oscuro | Claro y oscuro | Claro y oscuro |
| Solicitud de recuperación | Claro y oscuro | Claro y oscuro | Claro y oscuro | Claro y oscuro |
| Restablecimiento | Claro y oscuro | Claro y oscuro | Claro y oscuro | Claro y oscuro |
| Verificación de correo | Claro y oscuro | Claro y oscuro | Claro y oscuro | Claro y oscuro |

En las secciones inspeccionadas no se observaron desbordamientos horizontales ni superposiciones que impidieran utilizar los controles. A 320 × 546 la cabecera fija ocupa aproximadamente un tercio de la altura. Los títulos largos se distribuyen en varias líneas. El control de tema permaneció visible fuera del menú.

Se comprobaron nombres accesibles de campos y botones. En escritorio, Tab desde el selector de tema llevó al correo del inicio de sesión con un contorno visible. Se usaron Tab y Enter para alcanzar y activar acciones de registro, verificación, acceso y recuperación. Parte de la entrada de datos se automatizó directamente sobre los controles.

Se calculó el contraste por luminancia relativa sRGB de los colores de texto y fondo de los campos, a partir de los estilos de Chrome y las reglas de `public/css/auth.css`. En claro, `#1E352F` sobre `#F7F8F5` dio 12.27:1. En oscuro, `#F0F4EF` sobre `#151C1A` dio 15.58:1. Estas muestras no cubren todos los mensajes, bordes, estados de foco ni combinaciones de color.

## Hallazgos y pendientes

1. **El error de verificación no explica cómo continuar.** El controlador contempla un código vencido, utilizado o ajeno a la cuenta. La página 403 presenta un mensaje general de acceso denegado. El rechazo funcionó y se pudo completar la verificación al regresar. Se recomienda revisar con el equipo un mensaje orientado a reintentar o solicitar otro código, sin revelar datos de la cuenta.
2. **Cobertura visual de la verificación completada.** Judith realizó una comprobación manual en Chrome con una cuenta ficticia aún sin verificar, en los cuatro tamaños indicados y ambos temas. No se reportaron problemas de diseño. La evidencia de esta revisión es textual.
3. **Alcance de accesibilidad.** No se verificaron todas las combinaciones de error, ancho y tema, el recorrido completo sin ratón, lectores de pantalla ni dispositivos físicos. No se certifica conformidad integral de accesibilidad. Las evidencias conservadas son textuales y no incluyen direcciones, credenciales ni códigos.

## Restauración y cierre

Se retiró el archivo temporal de PHP-FPM, se validó la configuración y se recargó el proceso. Se detuvo el Mailpit temporal. En 8081 se comprobó HTTP 200 en `/up`, `/login` y `/register`. Desaparecieron el enlace de recuperación y el aviso de verificación del registro. La ruta `/olvide-mi-contrasena` volvió a devolver HTTP 404. La cuenta ficticia verificada permanece en la demo. Tras la revisión manual complementaria se retiró nuevamente zzz-ui34.conf, se reinició la aplicación aislada y se detuvo aula-issue34-mailpit. Los tres servicios quedaron saludables y /up devolvió HTTP 200.

Los flujos funcionales y la selección de pruebas automatizadas se completaron. La revisión visual de la verificación se completó manualmente. Se mantiene el hallazgo del mensaje 403 para valoración del equipo. No se modificaron vistas, estilos, servicios, controladores ni reglas de seguridad.
