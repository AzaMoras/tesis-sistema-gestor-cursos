# Aula Verde

Aula Verde es un sistema web para que distintas instituciones publiquen cursos y gestionen inscripciones de capacitación **100 % virtual**. Los cursos pueden ser autogestionados o acompañados por un instructor. El portal público está en [aulaverde.tech](https://aulaverde.tech).

## Funcionalidades

| Área | Alcance |
| --- | --- |
| Catálogo público | Búsqueda, filtros y fichas de cursos publicados con fechas, modalidad, costo, requisitos y disponibilidad por grupo. |
| Cuentas y correo | Autorregistro con nombre, correo único normalizado y contraseña. El alta crea una cuenta activa y un perfil Participante, con sesión inmediata. La vinculación institucional se valida al inscribirse. Las rutas académicas protegidas exigen confirmar el correo cuando la opción está habilitada. |
| Oferta y contenido | Gestión de categorías, cursos, ediciones, grupos, asignaciones docentes, módulos y materiales por enlace. La oferta se desactiva de grupo a categoría, con motivo y registro en bitácora, y no puede reactivarse desde la interfaz. La edición aplica restricciones cuando existe historial de inscripciones. Cada material se guarda como borrador y se publica u oculta con una acción propia. Los módulos no tienen estado de publicación. El contenido queda protegido cuando el curso ya tiene entregas o constancias. |
| Inscripción y cupos | Inscripción gratuita y cancelación cuando las reglas lo permiten. La lista de espera ofrece los lugares liberados al siguiente participante elegible por orden de llegada y reserva cada oferta durante 24 horas. |
| Pago simulado | Reserva de cupo por 24 horas en una edición con precio. El participante registra un pago ficticio propio y el personal con permiso institucional lo aprueba o rechaza. La aprobación confirma la inscripción. |
| Requisitos documentales | Prerrequisitos configurables por curso. El participante carga evidencias en PDF, JPG o PNG de hasta 5 MB. El personal autorizado revisa los archivos privados y deja constancia de su decisión. Un requisito obligatorio debe quedar validado antes de la inscripción. |
| Acreditaciones internas | Un requisito puede cumplirse con un curso o módulo ya acreditado en la misma institución. El personal con `cursos.gestionar` autoriza los grupos de origen y las revisiones aceptadas. [TA-06](docs/TA_06_ACREDITACIONES_INTERNAS.md) |
| Versionado de actividades | Publicar una actividad fija su revisión. Cada intento conserva las preguntas, los criterios y el plazo con los que empezó. [Versionado académico](docs/VERSIONADO_ACADEMICO.md) |
| Aula virtual | «Mis cursos», vigencia por edición y prórroga según la política aplicable. Con la inscripción confirmada y, si la edición define una vigencia, dentro de ese plazo, el aula muestra todos los módulos del curso en su orden y solo los materiales publicados de cada uno. Actividades, entregas, evaluación, retroalimentación, reforzamiento, progreso y emisión y descarga de constancias internas. |
| Acompañamiento docente | Agenda del instructor, sesiones virtuales por enlace externo y registro de asistencia virtual cuando corresponde al grupo. |
| Gestión y reportes | Paneles institucional y global, cuentas, roles, validación docente, invitaciones administrativas según configuración y bitácora. Los reportes ofrecen indicadores, exportación de inscripciones en CSV y consulta de ocupación en JSON. |

La verificación y la recuperación de contraseña entregan por correo de texto plano una cadena temporal cifrada con `Crypt::encryptString`. La persona pega el código en el formulario de Aula Verde, lo que evita depender de enlaces que el proveedor de correo pueda reescribir. El código de verificación dura 60 minutos. El de recuperación dura 30 minutos por defecto y su caducidad se configura con `PASSWORD_RECOVERY_EXPIRE_MINUTES`. Guardar la nueva contraseña consume el token de recuperación y revoca las sesiones anteriores. Las invitaciones administrativas tienen su propio flujo de activación por enlace de un solo uso.

### Versión y configuración de cada entorno

| | Código de la versión `v1.0.0` | Hostinger, comprobado el 31 de diciembre de 2026 |
| --- | --- | --- |
| Versión | `4e4ad6c`. Después solo cambió documentación | `4e4ad6c` |
| Migraciones | 51 | 51 |
| Cómo se verificó | Pruebas automatizadas y ensayos locales aislados | Recorridos con cuentas de prueba y revisión del servidor |

Las comprobaciones en Hostinger se hicieron con cuentas y cursos de prueba creados para ese fin, sobre `41ede30`. La corrección posterior se comprobó aparte. Demuestran que las funciones operan en el servidor publicado. No miden uso, aprendizaje ni satisfacción de participantes reales. [Estado de la instalación](docs/RELEASE_HOSTINGER.md#estado-de-la-instalación)

| Función | Opción | Docker local | Hostinger |
| --- | --- | --- | --- |
| Verificación de correo | `EMAIL_VERIFICATION_ENABLED` | Habilitada | Habilitada |
| Pagos simulados | `PAGOS_SIMULADOS_ENABLED` | Habilitados | Habilitados |
| Lista de espera | `LISTA_ESPERA_ENABLED` | Habilitada | Habilitada |
| Requisitos documentales | `REQUISITOS_DOCUMENTALES_ENABLED` | Habilitados | Habilitados |

La tabla describe las dos instalaciones operativas. En Hostinger se comprobaron el 31 de diciembre de 2026 los recorridos de las cuatro funciones, la entrega de correo real y la ejecución de las tareas programadas. Una instalación nueva parte con estas cuatro opciones desactivadas por defecto y las habilita en su configuración privada. Docker local entrega el correo a Mailpit. Hostinger usa Brevo para el correo transaccional. La recuperación y las invitaciones usan el trabajador de la cola `mail`.

## Roles y acceso

| Rol | Alcance |
| --- | --- |
| Superadministrador | Administra instituciones, cuentas y asignaciones institucionales de terceros. Consulta reportes y bitácora globales. Las escrituras sensibles requieren reautenticación. |
| Administrador institucional | Gestiona cuentas, roles permitidos, validación docente e historial de su institución con `usuarios.gestionar`. La oferta y el contenido requieren `cursos.gestionar`. |
| Coordinador | Gestiona oferta, contenido y grupos en su institución con los permisos correspondientes. Las operaciones sobre inscripciones requieren `inscripciones.gestionar` cuando aplica. |
| Instructor | Consulta su agenda y acompaña a los grupos asignados. Gestiona sesiones, asistencia virtual y evaluación según sus permisos. |
| Participante | Consulta la oferta y realiza los trámites de inscripción, pago simulado, lista de espera y evidencias cuando cumple las condiciones. Accede a sus propios cursos y actividades. |
| Recepción | Rol retirado. Se conserva su historial administrativo. |

La autorización se comprueba en el servidor según la operación, el estado de cuenta, el rol, el permiso, la institución y la titularidad del registro. La revisión de pagos y evidencias requiere `pagos.verificar` y `requisitos.revisar`, respectivamente, en la institución correspondiente.

## Arquitectura y requisitos

- **MVC con capa de servicios.** Las [rutas](routes) llevan la solicitud a los [controladores](app/Http/Controllers). Los [Form Requests](app/Http/Requests) y las validaciones del servidor comprueban entradas. Los [servicios](app/Services) aplican las reglas de negocio y coordinan transacciones, bloqueos de cupo y auditoría donde corresponde.
- **Persistencia y acceso.** Los [modelos Eloquent](app/Models) representan los datos y las [migraciones](database/migrations) versionan el esquema. El [middleware](app/Http/Middleware), las [Policies](app/Policies) y los servicios aplican la autorización.
- **Interfaz.** [Blade](resources/views) comparte layouts y componentes para los distintos roles. La interfaz en español usa Manrope, iconos SVG y modo claro y oscuro. Vite compila CSS y JavaScript con Tailwind CSS 4.
- **Entorno.** PHP 8.4, Composer 2 y Laravel 13.48.0. Docker utiliza PHP-FPM, Nginx, MariaDB 11.8.9 (LTS) y Node.js 22 para los recursos. Para compilar fuera de Docker, usa Node.js 22 y npm. PHPUnit 12.5.39 utiliza SQLite en memoria con `pdo_sqlite`.

## Instalación local

### Con Docker y MariaDB

Requiere Docker Compose con `up --wait` y `config --no-env-resolution`, PHP 8.4 CLI y tres puertos libres en `127.0.0.1`: 8080 (aplicación), 8025 (bandeja de Mailpit) y 1025 (SMTP de Mailpit). MariaDB y PHP-FPM solo usan puertos internos de Docker. Desde la raíz, en una instalación nueva:

```powershell
php scripts/docker-init.php
docker compose --env-file .env.docker.example config --quiet
docker compose up -d --build --wait
```

En una instalación existente, conserva los archivos privados y empieza por la validación de Compose. Sigue la prueba aislada de compatibilidad de MariaDB de la guía antes de migrar. Si la base tiene datos, verifica el respaldo y su restauración. Aplica las migraciones al destino local previsto y comprueba su estado:

```powershell
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan migrate:status
```

Abre [Aula Verde local](http://127.0.0.1:8080) y [Mailpit](http://127.0.0.1:8025). Con las tablas de cola ya migradas, inicia el trabajador para probar recuperación e invitaciones:

```powershell
docker compose --profile mail up -d --build --wait mail-worker
```

Las invitaciones administrativas están desactivadas por defecto. Para habilitarlas en local, define `ACCOUNT_INVITATIONS_ENABLED=true` en `.docker/local/app-mariadb.env`, el archivo privado que comparten la aplicación y el trabajador, y recrea los servicios:

```powershell
docker compose --profile mail up -d --no-deps --force-recreate app mail-worker nginx
```

Mientras están desactivadas, el alta de personal no está disponible y `/activar-cuenta` responde `404`. Cada enlace dura 12 horas. En producción se requiere además que `APP_URL` use HTTPS y validar antes la entrega de correo. [Habilitar invitaciones en producción](docs/DESPLIEGUE_PRODUCCION.md#habilitar-invitaciones-administrativas)

Guarda las claves y archivos privados fuera de Git. La guía también cubre respaldos, comprobación HTTP y aprovisionamiento de roles. [Guía de Docker](docs/DOCKER.md) · [Inicialización institucional](docs/INICIALIZACION_INSTITUCIONAL_LOCAL.md)

### Con PHP en el equipo

Instala las dependencias con `composer install` y compila los recursos con `npm ci` y `npm run build`. Para una instalación nueva, crea un `.env` privado a partir de [la plantilla](.env.example). Configura una base dedicada. Con SQLite crea `database/database.sqlite` si todavía no existe y habilita `pdo_sqlite`. Con MariaDB usa `DB_CONNECTION=mariadb` y `pdo_mysql`.

Genera la clave con `php artisan key:generate` solo en una instalación nueva. Aplica `php artisan migrate`, inicia `php artisan serve` y abre [el servidor local de Laravel](http://127.0.0.1:8000). Para probar el correo, configura un transporte de pruebas y el trabajador de la cola correspondiente. [Inicialización institucional](docs/INICIALIZACION_INSTITUCIONAL_LOCAL.md) · [Correo local y cola](docs/DOCKER.md#smtp-local-y-cola-de-correo)

## Cuentas de demostración

`Database\Seeders\DemostracionSeeder` prepara instituciones, cursos y cuentas ficticias de administración, coordinación, instrucción y participación en una base aislada. Se ejecuta explícitamente y deja intactas las asignaciones globales. El acceso global sigue su procedimiento de aprovisionamiento propio. Las credenciales de la demostración se administran de forma privada. [Preparar y recorrer la demostración](docs/DEMO_SEEDER.md) · [Administración global](docs/SUPERADMINISTRACION_GLOBAL.md)

Las cuentas ficticias recorren los flujos de la aplicación en la instalación de demostración. Los prototipos Blade viven en `/_demo-tesis`. Laravel los habilita por defecto fuera de producción y los deshabilita en producción; `TESIS_VISTAS_DEMO_ENABLED` permite cambiarlo. Además, la configuración de Nginx para producción responde `404` para ese prefijo. La de Docker local no lo bloquea.

## Tareas programadas (scheduler)

El programador de Laravel ejecuta `recuperacion:limpiar` cada 15 minutos y revisa ofertas vencidas y cupos de la lista de espera cada minuto si está habilitada la lista de espera o el pago simulado. El procesamiento de la lista usa un bloqueo en la base de datos para evitar solapamientos.

En Docker local el programador se inicia manualmente en una terminal, con la aplicación y MariaDB en marcha:

```powershell
docker compose exec -T app php artisan schedule:list
docker compose exec -T app php artisan schedule:work
```

`schedule:list` muestra el horario. `schedule:work` ejecuta las tareas que correspondan hasta detenerlo con Ctrl+C. Con PHP en el equipo, usa los mismos comandos Artisan desde la raíz.

La instalación de Hostinger registra `compose.rc.2.yaml` y `compose.prod.yaml`. Ejecuta el servicio `scheduler` en un contenedor dedicado y usa `mail-worker` para la cola de correo. El repositorio mantiene `compose.prod.yaml` como plantilla versionada de producción. [Plantilla de producción](compose.prod.yaml) · [Programación de Laravel](routes/console.php) · [Operación en Hostinger](docs/RELEASE_HOSTINGER.md)

## Pruebas

PHPUnit cubre autenticación y correo, autorización institucional y por titularidad, oferta, inscripciones y cancelaciones, lista de espera, pagos simulados, evidencias, recorrido académico, constancias y reportes. La suite fuerza `testing`, SQLite en memoria, URL de base vacía y correo en memoria.

Desde la raíz del repositorio, construye la etapa `runtime` con las dependencias de desarrollo y los recursos compilados. La construcción descarga dependencias. Los dos comandos `docker run` usan contenedores temporales sin red, sin publicar puertos y sin montar los volúmenes principales de MariaDB ni de almacenamiento. La clave se genera solo para el ensayo y la base y los archivos de prueba se descartan al finalizar.

```powershell
docker build --target runtime --tag aula-verde-pruebas:local .
if ($LASTEXITCODE -ne 0) { throw 'No se pudo construir la imagen de pruebas.' }

$aulaTestKey = docker run --rm --network none --entrypoint php aula-verde-pruebas:local artisan key:generate --show --no-ansi
if ($LASTEXITCODE -ne 0 -or $aulaTestKey -notmatch '^base64:[A-Za-z0-9+/]{43}=$') {
    throw 'No se pudo generar la clave temporal de pruebas.'
}

docker run --rm --network none -e "APP_KEY=$aulaTestKey" -e APP_ENV=testing -e DB_CONNECTION=sqlite `
    -e 'DB_DATABASE=:memory:' -e 'DB_URL=' -e MAIL_MAILER=array aula-verde-pruebas:local `
    php vendor/bin/phpunit --display-warnings --do-not-cache-result
```

La suite registró `OK (728 tests, 7650 assertions)` el 31 de diciembre de 2026 sobre el código de `4e4ad6c`, con PHP 8.4.29 y SQLite en memoria.

Ese mismo día se instaló `41ede30`, la versión anterior a la última corrección, desde un clon nuevo con Docker y MariaDB 11.8.9. Se aplicaron las 51 migraciones y los dos seeders, los datos se conservaron al recrear todos los contenedores, un respaldo se restauró sin diferencias en otra instancia y once escenarios de solicitudes simultáneas respetaron los cupos y no duplicaron registros. Son comprobaciones locales, no de producción. `4e4ad6c` solo añade la corrección de las ediciones con mínimos vacíos, comprobada aparte con MariaDB. [Resultados](docs/DOCKER.md#validación-de-la-versión-41ede30)

`composer audit` y `npm audit` no mostraron avisos de seguridad en las dependencias de `4e4ad6c` el 31 de diciembre de 2026. [Auditorías y correcciones](docs/DEPENDENCIAS_SEGURIDAD.md)

La compatibilidad con MariaDB, la concurrencia y la entrega real de correo se comprueban con sus procedimientos específicos. [Pruebas y aislamiento](tests/README.md) · [Compatibilidad MariaDB](docs/DOCKER.md#prueba-de-compatibilidad-de-mariadb)

## Limitaciones actuales

- Los pagos son simulados. La integración con una pasarela de pagos reales y la conciliación financiera quedan fuera del alcance académico actual.
- Las evidencias externas se revisan manualmente. Las acreditaciones internas se reconocen solo entre cursos de la misma institución. El diagnóstico configurable que acredita prerrequisitos queda pendiente.
- Los límites de intentos son compartidos por quienes usan la misma red. El registro admite cinco intentos por minuto desde una misma dirección IPv4 o red IPv6, incluidos los que contienen datos no válidos. Hostinger atiende solo por IPv4: la configuración con IPv6 está preparada y pendiente de activar. [IP de origen y límites](docs/DESPLIEGUE_PRODUCCION.md#ip-de-origen-y-límites)
- Las sesiones en vivo usan enlaces externos. Las constancias tienen alcance interno.
- La entrega de correo depende del transporte y, para los envíos encolados, de que esté activo el trabajador. La revisión del formato y del seguimiento en un mensaje recibido se realiza sobre el mensaje entregado.

## Documentación

- [Contexto del proyecto](docs/CONTEXTO_PROYECTO.md) · [Decisiones de producto v2](docs/DECISIONES_PRODUCTO_V2.md) · [Reglas de negocio v2](docs/REGLAS_NEGOCIO_V2.md)
- [Lista de espera](docs/LISTA_ESPERA.md) · [Pagos simulados](docs/PAGOS_SIMULADOS.md) · [Evidencias documentales](docs/EVIDENCIAS_REQUISITOS.md) · [Acreditaciones internas](docs/TA_06_ACREDITACIONES_INTERNAS.md) · [Versionado académico](docs/VERSIONADO_ACADEMICO.md) · [Reportes y exportación](docs/REPORTES_EXPORTACION.md)
- [Relaciones del modelo](docs/migraciones/RELACIONES.md) · [Decisiones sobre el esquema](docs/migraciones/DECISIONES_PENDIENTES.md)
- [Flujo de desarrollo](docs/FLUJO_DESARROLLO.md) · [Despliegue en producción](docs/DESPLIEGUE_PRODUCCION.md) · [Guía de Hostinger](docs/RELEASE_HOSTINGER.md) · [Correo transaccional](docs/CORREO_PUBLICO_BREVO.md)

La referencia académica vigente es **Aula Verde – Memoria v5**, incluida en la entrega de tesis.

La actualización de este README corresponde al criterio de documentar las funcionalidades, los requisitos y las limitaciones reales. [Issue #49](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/49)
