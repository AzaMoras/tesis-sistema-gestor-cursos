# Validación del diseño Nervadura

[Issue #94](https://github.com/AzaMoras/tesis-sistema-gestor-cursos/issues/94) · 30 de diciembre de 2026 · Rama `feature/aza-nervadura` · Base `4880a7e` · Versión moderada, aprobada como diseño definitivo

## Alcance

Cambia la presentación del sistema en computadora, tableta y teléfono, en modo claro y oscuro. No cambia controladores, servicios, modelos, permisos, rutas, migraciones, pruebas ni dependencias. El logotipo institucional es el mismo archivo.

## Archivos

| Archivo | Cambio |
|---|---|
| `public/css/nervadura.css` | Nuevo. Contiene todo el diseño y se carga después de las demás hojas |
| `public/css/manrope.css`, `public/fonts/` | Nuevos. Manrope alojada en el sistema, con su licencia OFL |
| `resources/views/components/portada-curso.blade.php` | Nuevo. Portada de cada curso; el trazo depende de su categoría |
| `layouts/app-base`, `errors/layout` | Carga de la fuente local y de la hoja; se retira Google Fonts |
| `components/curso-publico` | Agrega la portada |
| `components/acceso-publico`, `partials/navegacion-publica` | Los accesos entran en el menú de teléfono |
| `gestion/navegacion-panel`, `components/icon` | Iconos y página actual en Reportes, Pagos simulados y Evidencias |
| `publico/inicio` | Los cursos aparecen justo después de la apertura |
| `publico/cursos/show` | Las ediciones aparecen antes de la descripción |

Para revertirlo basta con revertir el commit. No hay datos que restaurar.

## Resultados

| Comprobación | Resultado |
|---|---|
| Suite completa, SQLite en memoria, 4 procesos con almacenamiento separado | 715 pruebas, 7557 aserciones, 0 fallos, 0 errores, 0 omitidas |
| Recorrido de 75 direcciones: visitante, participante, instructor, administración y superadministración | 73 con código 200; 403 y 404 en las dos donde se esperaban |
| Coordinación: panel, categorías, cursos, alta de curso, ediciones, grupos, contenido y reportes, en cuatro tamaños | 8 con código 200, sin desborde. Las demás pantallas de este perfil usan las mismas vistas que administración |
| Seis tamaños (320, 390, 844 horizontal, 820, 1024 y 1366 px), claro y oscuro | Sin desborde horizontal ni botones con el texto partido |
| Recursos externos, con internet bloqueado | Ninguna solicitud externa; Manrope cargó en las 75 direcciones |
| Contraste del texto | Sin fallos reales; los cuatro avisos de la herramienta corresponden a texto claro sobre la franja verde, que no detecta |
| Menús en 320, 390, 820 y 844 px | Todas las opciones visibles, dentro de la pantalla y de 44 px o más |
| Teclado en inicio, aula, panel y administración global | Todo elemento enfocado queda visible y con contorno |

Una ejecución previa de la suite dio 3 fallos y 1 error porque los cuatro procesos compartían la carpeta de archivos de prueba. Con una carpeta por proceso no volvieron a aparecer. No se modificó ninguna prueba.

Durante el recorrido se corrigieron cuatro defectos: botones de los listados partidos letra por letra en teléfono (ya existía en `main`), una columna demasiado angosta en Mis instituciones, datos descuadrados en Pago simulado y enlaces de texto que no se distinguían.

## Limitaciones

- Revisado en Chrome con tamaños emulados y datos ficticios. No se probó en un teléfono físico, en otros navegadores ni con lector de pantalla.
- El recorrido usó SQLite; el diseño no depende del motor de base de datos.
- `welcome.blade.php` aún enlaza una fuente externa, pero ninguna ruta la usa.

## Coordinación con la Issue 37

Quedan a cargo de Judith y no se tocaron:

- El texto del pie de página sobre inscripciones gratuitas.
- Los saltos de encabezado de `h1` a `h3` en acceso, registro, recuperación, activación, avisos, cancelación, cuenta, sesiones y asistencia. Son anteriores a este diseño.

Cuando su trabajo esté en `main`, se comprobará la compatibilidad y se revisarán solo las pantallas que ambos cambios compartan.

## Por actualizar después de integrar

- **Presentación:** diapositivas 16 a 22 y 30.
- **Memoria:** capturas que muestren la interfaz vigente, en especial portal, catálogo, ficha, usuarios, administración global, aula e historial. Las fechadas como evidencia histórica pueden conservarse.
- **Manuales:** participante, instructor, coordinación, administración institucional y superadministración.
- **Demostración local:** contiene una copia propia del sistema con el diseño anterior.
- **Guía de estudio:** textos y videos que muestren pantallas.
