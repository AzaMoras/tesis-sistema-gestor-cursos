# Auditoría visual, de responsividad, accesibilidad y consistencia final (Issue #37)

## 1. Objetivo y alcance

Validar la presentación visual, responsividad, accesibilidad y consistencia de las interfaces de **Aula Verde** sobre la versión integrada, verificar los ocho hallazgos obligatorios trasladados a la Issue #37, aplicar únicamente las correcciones autorizadas dentro del alcance visual/accesibilidad y documentar las evidencias obtenidas.

- **Rama de trabajo**: `fix/judith-auditoria-visual-final`
- **Commit base comprobado**: `0063194` (`Merge pull request #90 from AzaMoras/feature/esme-recordatorios-vigencia`)
- **Responsable**: Judith
- **Revisión e integración**: Aza

## 2. Entorno utilizado

- **Entorno Docker aislado**: proyecto Compose `aula-issue33-20261230184020`, URL `http://127.0.0.1:8081`, base de datos `aula_demo_seeder` (MariaDB 11.8.9). Los tres servicios (`app-1`, `nginx-1` y `db-1`) permanecen en estado `healthy`. No se intervino en la aplicación principal (puerto `8080`) ni en producción.
- **Pruebas automatizadas**: PHPUnit `12.5.39` con aislamiento verificado mediante SQLite en memoria (`phpunit.xml` y `tests/TestCase.php`).
- **Inspección de navegador**: Google Chrome en modo headless vía Chrome DevTools Protocol (CDP) sobre `http://127.0.0.1:8081` en cuatro resoluciones (`320×546`, `390×844`, `768×1024` y `1366×768`) y ambos temas (`claro` y `oscuro`), además de validación manual de Judith sobre la cabecera institucional a `320 × 546 px`.

## 3. Resultado individual de los ocho hallazgos obligatorios

| # | Hallazgo | Clasificación | Evidencia y resolución |
| --- | --- | --- | --- |
| 1 | Salto de encabezado de `h1` a `h3` en `resources/views/components/sesion-virtual.blade.php` | **Corregido** | Se confirmó `<h3>` fijo en `sesion-virtual.blade.php` (sin `nivelEncabezado`). Se agregó `@props([..., 'nivelEncabezado' => 3])` y render condicional `<h2>`/`<h3>`. Se añadió `:nivel-encabezado="2"` en las dos llamadas de `resources/views/academico/sesiones.blade.php` (detalle y listado, ambas bajo `<h1>`). Se conservó `<h3>` por defecto en `instructor/agenda.blade.php` y `participante/aula.blade.php` (ambas bajo `<h2>`). |
| 2 | Enlaces «Mis cursos» y «Explorar el catálogo» con altura inferior a 24 px en `resources/views/participante/aula.blade.php` | **Corregido** | Se confirmó en `public/css/aula.css` que `.aula-migas a` y `.aula-pie a` eran enlaces en línea sin `min-height: 24px`. Se añadió `.aula-migas a,.aula-pie a,.aula>nav a{display:inline-flex;align-items:center;min-height:24px}` en `public/css/aula.css`. |
| 3 | Casillas del alta de personal de 18 px frente a las de 20 px de otros formularios en `public/css/panel-admin.css` | **Corregido** | Se confirmó `flex: 0 0 18px; width: 18px; height: 18px; min-height: 18px;` en `public/css/panel-admin.css` (línea 119), frente a `20px` en `tesis-ui.css` y `auth.css`. Se actualizó a `20px` en `public/css/panel-admin.css`. |
| 4 | Posible repetición de encabezados para lectores de pantalla en las tablas móviles de usuarios y del panel global | **Corregido** | Se confirmó que `<thead>` permanece oculto visualmente pero accesible (`position: absolute; width: 1px; height: 1px;`) junto con `<th scope="col">` y `role="table"/"row"/"cell"`, mientras que `<span class="panel-columna">` dentro de `<td>` carecía de `aria-hidden="true"`, duplicando el encabezado en el árbol de accesibilidad móvil (`<= 800px`). Se añadió `aria-hidden="true"` a `.panel-columna` en las 6 vistas afectadas (`gestion/usuarios/index.blade.php`, `gestion/usuarios/tabla-historial.blade.php`, `superadministracion/cuentas.blade.php`, `superadministracion/institucion.blade.php`, `superadministracion/instituciones.blade.php` y `superadministracion/tabla-bitacora.blade.php`). |
| 5 | Texto incorrecto del pie de página que indica que únicamente se admiten inscripciones gratuitas | **Corregido** | Verificado en `resources/views/partials/pie-publico.blade.php` (línea 22) y en el navegador (`http://127.0.0.1:8081`). Se actualizó a: «Consulta las condiciones de inscripción gratuita o con pago simulado de cada grupo en el catálogo.» |
| 6 | Espaciado insuficiente en párrafos y listas de Actividades y Pago simulado | **Corregido** | Se confirmó que `tesis-ui.css` reinicia márgenes (`p{margin-bottom:0}`) y el reset deja listas sin espaciado, afectando a `participante/actividades.blade.php` y `participante/pago-simulado.blade.php`. Se agregaron márgenes y separación en `public/css/aula.css` (`.aula>nav,.aula>section,.aula>.aula-modulo`, `.aula>p,.aula-modulo p`, `.aula :where(ul:not([class]),ol:not([class]))`) y en `public/css/catalogo.css` (`.catalogo-contenido > :is(p, h2, ul, form)`, `.catalogo-contenido :where(ul:not([class]))`). |
| 7 | Desplazamiento horizontal (~13 px) en controles de cabecera y superposición a 320 px al cambiar de tema | **Corregido** | Se confirmó que `.panel-tema` en `layouts/gestion-institucional.blade.php` no tenía `min-width` fijo (variando entre «Modo claro» y «Modo oscuro»). Se fijó `min-width: 144px; justify-content: center;` en escritorio/tablet. En `@media (max-width: 520px)` se ajustó la cabecera móvil (`.panel-cabecera` con `padding-inline: 10px; gap: 6px;`, `.brand` con `.94rem`, `.brand-logo` de `28px`, `.panel-menu-movil summary` con `padding-inline: 8px; gap: 5px;` y `.panel-tema` con `min-width: 96px; padding-inline: 8px; gap: 5px; font-size: .82rem;`) para eliminar la superposición sobre «Aula Verde» a `320 × 546 px` en ambos temas (`35.4 px` de separación y `0 px` de desplazamiento). |
| 8 | Falta del efecto rojo al pasar el cursor sobre «Cerrar sesión» en los paneles | **Corregido** | Se confirmó que ambos botones «Cerrar sesión» (escritorio y menú móvil) en `resources/views/layouts/gestion-institucional.blade.php` carecían de la clase `logout-button` definida en `tesis-ui.css`. Se añadió `logout-button` a ambos botones. |

## 4. Evidencias anteriores reutilizadas

- **Issue #33** (rama `feature/judith-progreso-academico-ui`, commit `9365fcd`, `docs/VALIDACION_PROGRESO_ACADEMICO_UI.md`): regresión histórica de 75 pruebas y 1207 aserciones, más `TestingEnvironmentTest` (1 prueba, 5 aserciones) y validación visual de progreso académico, actividades, entregas, evaluaciones, avisos y vigencia.
- **Issue #34** (rama `test/judith-validacion-autenticacion-ui`, commit `bbbcb35`, `docs/VALIDACION_INTERFACES_AUTENTICACION.md`): regresión histórica de 88 pruebas y 1007 aserciones, más `TestingEnvironmentTest` (1 prueba, 5 aserciones) y validación visual de registro, inicio de sesión, recuperación y verificación de correo.

Estas evidencias se citan únicamente como antecedentes de entregas previas y se distinguen de las pruebas nuevas ejecutadas en la Issue #37.

## 5. Evidencias nuevas y auditoría general

### 5.1 Inspección en navegador y validación manual

- **Sitio público en vivo (`http://127.0.0.1:8081`)**: auditoría automatizada con Chrome headless (CDP) sobre `/`, `/cursos`, `/login` y `/register` en las 4 resoluciones (`320×546`, `390×844`, `768×1024`, `1366×768`) y 2 temas (`light` y `dark`), con `0` desbordamientos horizontales y `0` campos sin etiqueta accesible. Tras las correcciones, se confirmó en `/` el texto actualizado del pie público (Hallazgo 5) y `0` desbordamientos en las 8 combinaciones.
- **Verificación CDP de hallazgos autenticados sobre hojas de estilo reales de `:8081`**:
  - **Hallazgo 2**: `.aula-migas a` (`70.9 × 24 px`), `.aula-pie a` (`126.8 × 24 px`), enlace de navegación de Actividades (`78.8 × 25.6 px`) y retorno de Pago simulado (`138.9 × 25.6 px`) en las 4 resoluciones.
  - **Hallazgo 3**: radio `.panel-opcion input` y casilla `.panel-confirmacion input` de `20 × 20 px` en las 4 resoluciones.
  - **Hallazgo 4**: inspección del árbol de accesibilidad (`Accessibility.getFullAXTree`) a `390 × 844 px` en tabla móvil; las celdas exponen únicamente su valor (`"ana@example.com"`, `"Activo"`) y los encabezados `<th scope="col">` (`"Nombre"`, `"Correo"`, `"Acceso"`) sin duplicar `<span class="panel-columna" aria-hidden="true">`.
  - **Hallazgo 6**: márgenes verticales de `10 px` en párrafos de `.aula-modulo`, `14 px` en `.catalogo-contenido` y `8 px` de `row-gap` en listas sin clase.
  - **Hallazgo 8**: emulación de `:hover` (`CSS.forcePseudoState`) en `.logout-button` de escritorio (`1366 × 768 px`) y menú móvil abierto (`390 × 844 px`), confirmando fondo rojo (`rgb(163, 33, 33)` en claro y `rgb(153, 40, 40)` en oscuro).
- **Validación manual de Judith (Hallazgo 7)**: comprobación mediante capturas reales a `320 × 546 px` en ambos temas, con el menú móvil abierto y cerrado, confirmando ausencia de superposición y recorte de la marca «Aula Verde».

### 5.2 Archivos modificados y creados

- `resources/views/components/sesion-virtual.blade.php`
- `resources/views/academico/sesiones.blade.php`
- `resources/views/partials/pie-publico.blade.php`
- `resources/views/layouts/gestion-institucional.blade.php`
- `resources/views/gestion/usuarios/index.blade.php`
- `resources/views/gestion/usuarios/tabla-historial.blade.php`
- `resources/views/superadministracion/cuentas.blade.php`
- `resources/views/superadministracion/institucion.blade.php`
- `resources/views/superadministracion/instituciones.blade.php`
- `resources/views/superadministracion/tabla-bitacora.blade.php`
- `public/css/aula.css`
- `public/css/catalogo.css`
- `public/css/panel-admin.css`
- `tests/Feature/AuditoriaVisualFinalTest.php` (nuevo)
- `docs/AUDITORIA_VISUAL_ACCESIBILIDAD_FINAL.md` (nuevo)

### 5.3 Resultados de pruebas automatizadas (ejecutadas tras la última edición)

- **Suite definitiva con PHPUnit**: **`OK (720 tests, 7573 assertions)`**, sin fallos ni advertencias reportadas, ejecutada en `50.868` segundos.
- **Nota sobre ejecuciones previas**: en ejecuciones intermedias realizadas en un contenedor efímero aislado (`docker run --rm --entrypoint=""`) se registraron mensajes `WARN` (`10 warnings, 68 assertions` en `TestingEnvironmentTest`, `AuditoriaVisualFinalTest` y `EstilosBaseTest`; `644 warnings, 76 passed, 7572 assertions` en la corrida previa de la suite), los cuales no se reprodujeron en la ejecución definitiva directa con PHPUnit.
- **Verificación Git**: `git diff --check` sin errores de formato ni espacios finales.

## 6. Limitaciones y hallazgos pendientes

1. **Lector de pantalla físico y vistas autenticadas**: la ausencia de duplicación en tablas móviles (Hallazgo 4) se verificó mediante inspección del árbol de accesibilidad en Chrome (`Accessibility.getFullAXTree`) y no con un lector de pantalla físico (NVDA/JAWS). Las vistas autenticadas se validaron mediante PHPUnit (renderizado HTTP/Blade) y verificación en Chrome de las hojas de estilo servidas por `:8081`, sin extraer contraseñas ni iniciar sesión manual en paneles durante la automatización (salvo la validación manual de Judith en la cabecera).
2. **Hallazgos menores no bloqueantes fuera de los 8 obligatorios**:
   - Enlaces del pie público («Catálogo de cursos», «Cómo funciona», «Contacto») con alto de `18 px` y enlace «Inicia sesión» en `/register` con `22 px` (< `24 px`).
   - Salto `h1 -> h3` en `/login` y `/register` por el encabezado `<h3>Explorar</h3>` del pie público.

## 7. Conclusión

Los ocho hallazgos obligatorios de la Issue #37 fueron verificados individualmente, reproducidos en el código base del commit `0063194`, corregidos con cambios acotados a vistas y hojas de estilo, y respaldados por pruebas de regresión y por la suite completa sin fallos. La rama queda lista para revisión visual final en el entorno `@demo33` y posterior revisión de PR.
