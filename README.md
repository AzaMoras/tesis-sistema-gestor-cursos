# Aula Verde

Aula Verde es un sistema web para que distintas instituciones gestionen cursos e inscripciones de capacitación **100 % virtual**, tanto autogestionada como acompañada por un instructor. Las sedes del esquema representan infraestructura o datos administrativos.

## Funcionalidades

| Estado | Alcance en esta versión |
| --- | --- |
| Operativo | Inicio y catálogo públicos con búsqueda, filtros y detalle de cursos publicados. La ficha informa la disponibilidad y las condiciones de acceso. |
| Operativo | Autorregistro con nombre, correo único normalizado y contraseña segura. Crea una cuenta activa y un perfil Participante sin asignaciones de rol ni institución. La sesión se inicia de inmediato y el correo queda sin verificar. La verificación nativa está deshabilitada por defecto mediante `EMAIL_VERIFICATION_ENABLED`. Al habilitarla con un servicio de correo configurado, vuelve a exigirse en las rutas de participante que la aplican. |
| Operativo | Gestión institucional de categorías, cursos, ediciones y grupos, incluida publicación de la oferta y restricciones de edición cuando hay inscripciones históricas. Gestión de módulos y materiales por enlace, con borradores, publicación y ocultamiento. |
| Operativo | Inscripción gratuita en oferta elegible para el flujo público, con comprobación de cupo, duplicados y autorización. `/mis-cursos` muestra las inscripciones propias y el aula permite consultar módulos y enlaces publicados cuando se cumplen las condiciones de acceso. |
| Parcial | El aula comprueba vigencia y propiedad. Existe lógica de activación y prórroga en servicios, con cobertura automatizada. Sigue pendiente el flujo web de prórroga. |
| Parcial | Hay servicios y pruebas para solicitudes especiales, requisitos, reservas e inscripciones de pago, evaluación manual y diagnóstico de constancias. Las rutas actuales cubren solo parte del ciclo de inscripción y aprendizaje. |
| Pendiente | Flujos web completos para revisión de solicitudes y evidencias, lista de espera con ofertas, cobro mediante pasarela, acompañamiento del instructor, actividades y entregas, exámenes por módulo y emisión de constancias. La recuperación por correo requiere un servicio de envío configurado. |

Las páginas de error y las respuestas JSON de error tienen cobertura en las pruebas de la fase 07B. Las rutas `/_demo-tesis` contienen prototipos Blade y se revisan aparte al evaluar el alcance funcional.

## Roles y acceso

| Rol | Acceso y permisos |
| --- | --- |
| Administrador | `usuarios.gestionar` habilita cuentas, roles, accesos e historial institucional. Se concede mediante el procedimiento controlado del Bloque 01. `cursos.gestionar` habilita oferta y contenido. Para gestionar inscripciones por grupo en la interfaz también requiere `inscripciones.gestionar`. |
| Coordinador | `cursos.gestionar` habilita oferta y contenido. Para gestionar inscripciones por grupo en la interfaz también requiere `inscripciones.gestionar`. La administración de cuentas exige el rol Administrador. |
| Instructor | Acompaña a grupos asignados. La evaluación manual exige permisos y comprobación del grupo en el servicio. La interfaz de trabajo del instructor está pendiente. |
| Participante | Consulta catálogo, se inscribe en oferta gratuita elegible y abre sus propios cursos. El perfil nace en el registro público. La inscripción gratuita lo vincula a la institución si el rol global `participante` ya está preparado. |
| Recepción (retirado) | Sin acceso operativo ni permisos efectivos. Conservado para consulta de asignaciones, bitácoras y registros relacionados. |

La autorización se comprueba en el servidor según la acción, con controles de autenticación, cuenta activa, rol, permiso, institución y propiedad. El Bloque 03 de la Issue #42 excluye `recepcion` de las consultas de acceso efectivo, incluso en sesiones existentes y si se conservan antiguos vínculos con permisos. Las cuentas con otros roles mantienen sus accesos autorizados. Las cuentas con solo el vínculo histórico conservan el acceso a Mi cuenta mientras estén activas y se muestran en el directorio institucional como cuentas sin roles vigentes o suspendidas, según corresponda. El retiro no requiere migrar ni modificar datos y no reasigna roles.

## Arquitectura y requisitos

Laravel organiza el sistema en rutas, controladores, modelos Eloquent y vistas Blade. Los controladores coordinan la solicitud y los Form Requests validan entradas como registro e inicio de sesión. El middleware y los servicios comprueban el acceso institucional y la propiedad. `app/Services` concentra reglas de oferta, contenido, inscripción y aula, entre otras. Las mutaciones de negocio emplean transacciones y auditoría donde corresponde. Las migraciones versionan el esquema.

Blade comparte layouts y componentes. La interfaz usa español, Manrope, SVG y modo claro y oscuro. La paleta del proyecto usa `#BEEF9E`, `#A6C36F`, `#828C51`, `#335145` y `#1E352F`. Vite compila los recursos CSS y JavaScript con Tailwind CSS 4.

- **PHP 8.4 y Composer 2** para desarrollo. `composer.lock` fija Laravel 13.36.0 y PHPUnit 12.5.39.
- **MariaDB 11.8 LTS** en Docker, con imagen `mariadb:11.8.9-noble`, servida internamente a PHP mediante `pdo_mysql`. PHPUnit utiliza `pdo_sqlite` con SQLite en memoria.
- **Node.js 22 (22.13 o posterior dentro de la serie) y npm** para compilar recursos fuera de Docker. La imagen compila los recursos con Node 22 en una etapa separada.
- **Docker Compose** con soporte de `up --wait` y `config --no-env-resolution` si usas contenedores. Nginx y PHP 8.4-FPM vienen en las imágenes del proyecto.

## Desarrollo local

### Con Docker

La guía cubre inicialización privada, validación de Compose, prueba aislada de MariaDB, migraciones y arranque en `http://127.0.0.1:8080`. Para producción sigue el procedimiento específico de HTTPS, respaldo y operación. [Guía de Docker](docs/DOCKER.md) · [Despliegue en producción](docs/DESPLIEGUE_PRODUCCION.md)

### Con PHP en el equipo

Desde la raíz, instala las dependencias y compila los recursos:

```sh
composer install
npm ci
npm run build
```

En una instalación nueva, prepara un `.env` privado a partir de [la plantilla](.env.example) y configura la conexión a una base local dedicada. La plantilla usa SQLite. Si eliges esa opción, crea `database/database.sqlite` si el archivo todavía no existe y comprueba que PHP tenga `pdo_sqlite`. Para trabajar con el mismo motor que Docker, prepara una base MariaDB vacía, selecciona `DB_CONNECTION=mariadb` y comprueba el destino y la disponibilidad de `pdo_mysql`. Genera la clave solo para la instalación nueva. Conserva la clave de cualquier instalación existente.

```sh
php artisan key:generate
php artisan migrate
php artisan serve
```

Abre `http://127.0.0.1:8000`. Las migraciones preparan el esquema. Si trabajas con MariaDB local, la guía siguiente documenta cómo preparar el acceso de gestión y el rol global requerido para probar la inscripción gratuita. También incluye la preparación de una oferta demostrativa en SQLite. Consulta la [inicialización institucional local](docs/INICIALIZACION_INSTITUCIONAL_LOCAL.md).

Guarda respaldos privados antes de migrar bases existentes y verifica su restauración. Mantén las claves, archivos privados de Docker y `.env` fuera de Git. Evita `migrate:fresh`, `migrate:reset`, `db:wipe` y `docker compose down -v` sobre datos que deban conservarse.

## Pruebas y verificaciones

- **Cobertura versionada.** PHPUnit incluye pruebas de registro y sesión, catálogo, inscripción gratuita, gestión de oferta y contenido, aula, vigencia, autorización y respuestas de error. También incluye pruebas de servicios y de los comprobadores de Docker y producción.
- **Ejecuciones históricas.** La bitácora de servicios y la guía de inicialización institucional registran resultados de sus respectivas etapas. [Pruebas de servicios](tests/README.md) · [Inicialización institucional](docs/INICIALIZACION_INSTITUCIONAL_LOCAL.md)
- **Issue #16.** La validación estática de Compose local, producción y local con el archivo de pruebas devolvió código 0 en cada caso. PHPUnit quedó sin ejecutar por falta de dependencias instaladas. Docker Desktop permaneció cerrado.
- **Validación operativa pendiente en esta revisión.** Construcción, arranque, migraciones y restauración en MariaDB, concurrencia real y verificación de HTTPS en el servidor. [Comandos y aislamiento](docs/DOCKER.md)

## Referencias del proyecto

[Decisiones de producto v2](docs/DECISIONES_PRODUCTO_V2.md) · [Reglas de negocio v2](docs/REGLAS_NEGOCIO_V2.md) · [Flujo de desarrollo](docs/FLUJO_DESARROLLO.md) · [Auditoría histórica de la fase 00](docs/AUDITORIA_FASE_00.md)
