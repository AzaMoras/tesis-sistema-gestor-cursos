# Exportación e indicadores de Aula Verde

La exportación usa el mismo servicio y los mismos filtros que el tablero. El acceso institucional requiere una sesión activa, acceso a la institución y el permiso `reportes.consultar`. El alcance global usa la Policy del Superadministrador.

| Método y ruta | Resultado |
| --- | --- |
| `GET /gestion/{institucion}/reportes/inscripciones.csv` | CSV con curso, grupo, estado y número de inscripciones. |
| `GET /gestion/{institucion}/reportes/ocupacion.json` | Ocupación actual y capacidad de los grupos autorizados. |
| `GET /administracion-global/reportes/inscripciones.csv` | CSV de alcance global. |
| `GET /administracion-global/reportes/ocupacion.json` | Ocupación global. |

El CSV acepta `curso`, `modalidad`, `estado`, `desde` y `hasta`. Las fechas tienen formato `YYYY-MM-DD` y se aplican a la fecha de registro, en la zona horaria de la aplicación (UTC). Por ejemplo, una inscripción de las 20:00 en el centro de México corresponde al día siguiente. El JSON acepta `curso`, `modalidad` y `pagina`. La ocupación refleja el instante de consulta y descuenta las reservas vencidas. Ambos admiten `institucion_filtro` en las rutas globales. Las rutas institucionales toman el ámbito de la ruta.

La respuesta JSON incluye `datos` con un máximo de 25 grupos, `pagina`, `total`, `ultima_pagina`, `ocupados` y `disponibles_con_capacidad`. Cada grupo incluye su `estado` y conserva `cupo_maximo` y `disponibles` como valores nulos si carece de capacidad definida. El tablero llama al JSON con `fetch` y comunica carga, error o ausencia de resultados. Los campos textuales del CSV neutralizan prefijos de fórmula y se omiten identidades, correos y referencias de pago.

## Significado de los valores

- **Disponibles:** cupo libre de un grupo abierto. Un grupo en borrador o inactivo muestra 0 y conserva sus lugares ocupados. El valor no indica si el plazo de inscripción sigue vigente.
- **Entregas:** intentos enviados. No incluye los intentos en curso ni los vencidos.
