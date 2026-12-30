# Pruebas de servicios

La suite utiliza PHPUnit 12, Laravel y las migraciones reales del proyecto.
No instala Pest ni otro framework. Ejecutar desde la raíz:

```powershell
php artisan test
```

Para una revisión puntual:

```powershell
php artisan test --filter=InscripcionServiceTest
```

## Aislamiento

`phpunit.xml` fuerza `APP_ENV=testing`, `DB_CONNECTION=sqlite`,
`DB_DATABASE=:memory:` y `DB_URL` vacío. `Tests\TestCase` comprueba estos valores
antes de que el trait `RefreshDatabase` pueda migrar y rechaza configuración
cacheada. Después elimina de la configuración en memoria las conexiones externas.

Por tanto, esta suite no permite conexiones MariaDB/MySQL ni archivos SQLite
persistentes. No modifica `.env` ni la configuración de BD del sistema.
`RefreshDatabase` puede ejecutar internamente `migrate:fresh`, exclusivamente
sobre la SQLite en memoria ya verificada. Los datos desaparecen al terminar.

Las pruebas de concurrencia de MariaDB se ejecutan con un arnés separado. Las
guardas de PHPUnit permanecen activas para SQLite.

## Fixtures y reglas pendientes

`Support/ServiceTestCase.php` construye instituciones, cursos, ediciones, grupos,
usuarios, roles y permisos mediante Eloquent y la factory de User. Los datos
controlados de los fixtures usan asignación explícita; no alteran fillable de los
modelos productivos. No se ejecutan seeders de desarrollo o producción.

El reloj se fija para probar reservas, vencimientos y fechas sin depender del
momento de ejecución. Los valores de estados finales, apertura y reserva son una
política exclusiva del fixture inyectada en `ReglasOperacion`; no establecen
decisiones de negocio de producción. También se comprueba el comportamiento
cuando falta esa política.

## Archivos y cobertura funcional

| Archivo | Casos principales |
| --- | --- |
| `Feature/Services/SolicitudRegistroServiceTest.php` | Solicitud pública sin privilegios, validación, duplicados, aprobación autorizada e idempotente, cuenta pendiente, documentos, rechazo, correo existente, institución y rollback ante fallo de auditoría |
| `Feature/Services/InscripcionServiceTest.php` | Inscripción gratuita y de pago, precio real de edición, duplicados incluso cancelados, último lugar, reservas vigentes/vencidas, cupo cero/nulo, propietarios, personal autorizado, requisitos documentales y confirmación con fondos verificados |
| `Feature/Services/CancelacionInscripcionTest.php` | Liberación de cupo, estados, duplicados, roles, institución, historial, motivo, bitácora y rollback |
| `Feature/CancelacionInscripcionHttpTest.php` | Mis cursos y Gestión, autenticación, CSRF, filtros, solicitudes manipuladas, confirmación explícita, motivo, instituciones ajenas, reservas, historial y disponibilidad pública |
| `Feature/Services/PagoServiceTest.php` | Registro pendiente, referencias de reintento y externas únicas, precisión, permisos, evidencia y fecha de revisión, moneda, abonos/sobrepago, rechazo y pagos tardíos sin recuperar lugares |
| `Feature/Services/EvaluacionServiceTest.php` | Evaluación manual, límites de puntaje, idempotencia, correcciones bloqueadas, instructor asignado, institución, módulo/curso, intento y fechas, inscripción confirmada, privacidad y desglose exacto sin nota final inventada |
| `Feature/Services/ConstanciaServiceTest.php` | Diagnóstico sin emisión ficticia, reglas faltantes, inscripción pendiente, actividades sin evaluar, asistencias de otro grupo, permisos, propiedad y consulta de registros existentes |
| `Feature/Services/AutorizacionInstitucionalTest.php` | Cuenta recargada, cuenta/institución inactiva o eliminada, roles y permisos por institución, ausencia de bypass de Administrador, categoría ajena y bloqueos que requieren transacción |
| `Feature/Services/AuditoriaServiceTest.php` | Actor e institución reales, auditoría anónima admitida por esquema, rechazo de registros no persistidos, transacción requerida y rollback conjunto |
| `Unit/Services/ImportesTest.php` | Conversión decimal exacta, límites, cero y rechazo de float, negativos, precisión extra, notación científica y tipos inválidos |
| `Unit/Services/ReglasOperacionTest.php` | Valores del esquema, opciones explícitas, decisiones ausentes, estados inválidos/duplicados, borradores y duración inválida |
| `Feature/TestingEnvironmentTest.php` | Driver real SQLite, BD en memoria, entorno testing y ausencia de conexiones externas |

Las pruebas de integración ejecutan los servicios y consultas reales; no sustituyen
la autorización por mocks que conceden acceso. El fallo de auditoría se provoca
con un listener de eventos de Eloquent para verificar la reversión real de cuenta,
perfil y asignación del rol. Las rutas y documentos de los fixtures no representan
integraciones reales de almacenamiento o generación de PDF.

## Origen de las solicitudes en Nginx (Issue #70)

PHPUnit no ejecuta Nginx. Para comprobar cómo agrupa las direcciones, con Docker
activo, ejecutar desde la raíz en Linux o Git Bash:

```sh
sh scripts/probar-origen-nginx.sh
```

El script inicia un contenedor temporal sin red externa, puertos publicados ni
volúmenes, con `nginx/production.conf` sin cambios. Se conecta desde cada dirección
de `Integration/nginx/direcciones.txt` y exige que dos direcciones compartan clave
si, y solo si, pertenecen a la misma red. Después comprueba que dos direcciones de
una red comparten el límite real y que ninguna solicitud se rechaza en observación.
`Feature/LimitesPorOrigenTest.php` usa la misma lista para Laravel.

## Concurrencia de inscripciones (Issues #39 y #47)

SQLite comprueba la lógica de cupo en solicitudes sucesivas. Para reproducir los
bloqueos reales, con Docker activo y PHP con `pdo_mysql`, ejecutar desde la raíz:

```powershell
php scripts/probar-concurrencia-cancelacion.php
```

El arnés inicia un contenedor efímero con la imagen `mariadb:11.8.9-noble` de
Compose, puerto aleatorio en loopback, una base vacía y credenciales exclusivas.
Antes de migrar comprueba nombre de servidor, versión, base y aislamiento
`READ COMMITTED`, el mismo que usa la aplicación. El contenedor se elimina al
detenerse. La prueba espera que los procesos independientes alcancen el bloqueo de edición antes de confirmar la
transacción principal.

- Una cancelación y tres solicitudes en espera. La cancelación duplicada se
  rechaza y solo una de las dos altas obtiene el último lugar.
- Una entrega concurrente protegida por el bloqueo de la inscripción. La
  cancelación posterior detecta la entrega y conserva el historial y el cupo.
- Ocho solicitudes simultáneas con lugares suficientes, con lugares insuficientes y
  repartidas en dos ediciones. Cada lugar se ocupa una vez y el resto recibe el
  aviso de cupo, sin errores.
- Cuatro solicitudes simultáneas de la misma persona, que dejan una inscripción, y
  ocho solicitudes simultáneas a la lista de espera, con lugares consecutivos.

Ejecutar la suite general con `php vendor/phpunit/phpunit/phpunit --do-not-cache-result --colors=never`.

Resultado al cerrar los bloques 02 y 03 de la Issue #39, el 10/12/2026:

- Suite general en SQLite en memoria: `OK (495 tests, 4183 assertions)`.
- MariaDB 11.8.9: pasaron ambos escenarios de concurrencia.
- Chrome en modo headless: Mis cursos, confirmación y detalle de grupo a 390 y
  1440 px, en modos claro y oscuro. Los controles de cancelación quedaron visibles
  y las pantallas no tuvieron desbordamiento horizontal.
