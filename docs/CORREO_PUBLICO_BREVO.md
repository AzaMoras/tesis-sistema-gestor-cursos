# Autorregistro y correo de Aula Verde

El alta pública crea una cuenta y un perfil Participante. La asociación institucional de participante se establece conforme al grupo en el que se inscriba. La verificación del correo habilita el acceso académico cuando se activa la política. En producción, los dos correos envían un código cifrado de uso manual, en texto plano y sin URL. Los formularios reciben el código en el cuerpo de una petición POST con protección CSRF. La recuperación conserva su cola y token de un solo uso. Verificación y recuperación comparten el presupuesto de correo. En Hostinger, el registro público está abierto y la verificación, habilitada. El 20 de diciembre de 2026 (UTC) se recibió allí un mensaje real de verificación y su código confirmó la cuenta de prueba. La recuperación con un correo real queda por comprobar en la versión definitiva.

## Autenticar aulaverde.tech

En Brevo, abre **Settings → Senders, Domains, IPs → Domains**, agrega `aulaverde.tech` y abre la autenticación manual. En Hostinger, entra a **Dominios → DNS** y copia cada nombre y valor que muestre Brevo. Usa `@` si el nombre TXT corresponde a la raíz de la zona en Hostinger. [Autenticación en Brevo](https://help.brevo.com/hc/en-us/articles/12163873383186-Authenticate-your-domain-with-Brevo-Brevo-code-DKIM-DMARC) · [Editor DNS de Hostinger](https://www.hostinger.com/support/1583249-how-to-manage-dns-records-at-hostinger/)

| Registro | Tipo y valor |
| --- | --- |
| Código Brevo | TXT. Copia el nombre y el valor mostrados en el panel de Brevo. |
| DKIM | Uno o dos registros, según indique Brevo. Copia los selectores, tipos y destinos del panel. |
| DMARC | TXT en `_dmarc`. Si existe uno, conserva su política y aplica el procedimiento de Brevo para combinar los reportes. Publica un solo registro DMARC. |

Conserva los registros web, MX y SPF existentes. Espera a que Brevo marque el dominio como **Authenticated** y crea el remitente `no-reply@aulaverde.tech`. Configura el canal transaccional para evitar reescritura de enlaces, píxeles y vistas previas persistentes. Si el panel solo ofrece seguimiento anónimo, verifica con soporte cómo desactivar el seguimiento en esos envíos antes de habilitarlos. La prueba decisiva es el mensaje entregado. [Remitentes](https://help.brevo.com/hc/en-us/articles/208836149-Create-a-new-sender-From-name-and-From-email) · [Seguimiento anónimo](https://help.brevo.com/hc/en-us/articles/11643306229906-Can-I-anonymize-the-tracking-of-opens-and-clicks-for-my-emails) · [Registros transaccionales](https://help.brevo.com/hc/en-us/articles/360021533839-Manage-your-transactional-logs-and-email-previews)

## Ensayo con el buzón autorizado

Ejecuta desde la copia candidata. Revoca en Brevo cualquier clave expuesta antes de comenzar. Usa un proyecto nuevo y un puerto local libre. Teclea el login SMTP y una clave nueva en la terminal interactiva, con eco desactivado por el helper existente. Cada ejecución de Brevo permite un solo mensaje y comprueba el destinatario autorizado. Guarda los mensajes del ensayo fuera del repositorio.

```powershell
$env:AULA38_TEST_KEY = 'base64:' + (node -e "process.stdout.write(require('node:crypto').randomBytes(32).toString('base64'))")
$env:AULA38_TEST_RELEASE = 'rc2-codigo'
$env:AULA38_PRUEBA_VERIFICACION = 'true'
$env:AULA38_TEST_HTTP_PORT = '8396'
$proyecto = 'aula-correo-brevo-rc2-' + [guid]::NewGuid().ToString('N').Substring(0, 8)
$dc = @('compose', '-p', $proyecto, '-f', 'compose.recuperacion-prueba.yaml')
docker @dc up -d --no-build app nginx
docker @dc exec app php scripts/probar-recuperacion-smtp.php cuenta-publica
docker @dc run --rm --no-deps worker-brevo php scripts/probar-recuperacion-smtp.php brevo-verificacion
```

Si las imágenes de ensayo `rc2-codigo` no están en el equipo, ejecuta `docker @dc build app nginx` antes de arrancar.

Revisa el mensaje original con contenido remoto deshabilitado. Comprueba el remitente esperado, la autenticación DKIM y DMARC alineada, y que el código esté en el cuerpo sin enlaces ni píxeles. La aceptación SMTP por sí sola no acredita la entrega. Guarda los archivos EML únicamente en una carpeta privada y reporta solo resultados agregados.

Inicia sesión en `http://127.0.0.1:8396/login` con la contraseña desechable y pega el código en `http://127.0.0.1:8396/email/verify`. Después, en otra ventana sin sesión, solicita recuperación en `http://127.0.0.1:8396/olvide-mi-contrasena`. Ejecuta el worker desde la misma terminal.

```powershell
docker @dc run --rm --no-deps worker-brevo
```

Comprueba el segundo EML con los mismos criterios. Selecciona «Ya tengo un código», pega el código recibido y establece la contraseña nueva. Comprueba el inicio de sesión, el rechazo del código usado y la revocación de la sesión anterior. Al terminar, ejecuta `docker @dc stop app nginx`. Las pruebas con reloj controlado verifican caducidad y cuotas sin consumir el saldo del proveedor. En una instalación nueva, mantén ambos flujos desactivados hasta obtener estas evidencias. Abrir el registro público requiere una aprobación separada.
