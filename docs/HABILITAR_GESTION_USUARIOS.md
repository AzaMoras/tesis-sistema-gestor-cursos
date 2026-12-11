# Habilitar la administración institucional de usuarios

`aula-verde:habilitar-gestion-usuarios` crea o reutiliza
`permisos.clave = usuarios.gestionar` y concede el permiso exclusivamente al rol
existente `administrador`. La ejecución es manual e interactiva. La asociación
`rol_permiso` es global y aplica a quienes ya tienen el rol Administrador.
El servicio comprueba que el rol que contiene el permiso esté vigente en la
institución de cada operación.

## Procedimiento

1. Identifica el host TCP, el puerto y el nombre de la base MariaDB autorizada.
   Identifica también una institución activa y una cuenta activa con rol
   Administrador vigente allí. Sus identificadores permiten comprobar el contexto
   del despliegue. Quien ejecuta el comando necesita acceso autorizado a la consola.
2. Usa un respaldo privado de esa base, comprueba su restauración en un destino
   separado y calcula su SHA-256. En PowerShell, `Get-FileHash -Algorithm SHA256 -LiteralPath <respaldo>`.
3. Desde el entorno que usa la conexión de destino, ejecuta el comando con tus
   valores. El host y el puerto deben coincidir con la configuración efectiva.

```text
php artisan aula-verde:habilitar-gestion-usuarios --base=<base> --host=<host> --puerto=<puerto> --institucion=<id> --usuario=<id> --respaldo="<ruta>" --sha256=<sha256>
```

4. Revisa la base, el servidor y los identificadores mostrados en la consola.
   Confirma explícitamente el respaldo y la concesión. Un destino distinto,
   acceso suspendido o revocado, ejecución no interactiva o permiso ya asociado a
   un rol distinto detienen el procedimiento. En caso de conflicto, revisa el
   catálogo con el responsable autorizado antes de repetir.
5. Comprueba el resultado. La primera concesión escribe una sola
   `permisos.habilitar_gestion_usuarios` en la bitácora de la institución de
   referencia, con el identificador de la cuenta comprobada y el SHA-256. El actor
   queda nulo porque se trata de una operación de consola. Si el permiso ya estaba
   concedido exclusivamente al rol Administrador, el comando informa el resultado
   y conserva los registros existentes.

La operación verifica MariaDB e InnoDB antes de escribir y usa una transacción
para permiso, asociación y bitácora. Conserva las cuentas, los roles asignados y
los accesos a las demás instituciones. Las pruebas de consola usan exclusivamente
`--autorizar-pruebas --base=:memory:` en el entorno `testing`.

El permiso permite gestionar roles y accesos en la institución autorizada.
El alta de personal utiliza recuperación para establecer la primera contraseña
en `local` y `testing`. En producción, el alta sigue bloqueada hasta que exista
el flujo de invitación con verificación obligatoria del correo.
