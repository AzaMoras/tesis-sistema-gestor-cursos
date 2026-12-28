const actualizar = document.querySelector('[data-actualizar-ocupacion]');

if (actualizar) {
    const estadoOcupacion = document.querySelector('[data-estado-ocupacion]');
    const totalOcupados = document.querySelector('[data-total-ocupados]');
    actualizar.hidden = false;
    actualizar.addEventListener('click', async () => {
        actualizar.disabled = true;
        estadoOcupacion.textContent = 'Consultando ocupación…';
        try {
            const respuesta = await fetch(actualizar.dataset.actualizarOcupacion, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!respuesta.ok || !respuesta.headers.get('content-type')?.includes('application/json')) {
                throw new Error('Respuesta no disponible.');
            }
            const datos = await respuesta.json();
            totalOcupados.textContent = datos.ocupados;
            estadoOcupacion.textContent = datos.total
                ? String(datos.disponibles_con_capacidad) + ' lugares disponibles en grupos abiertos con capacidad definida.'
                : 'No hay grupos para los filtros seleccionados.';
        } catch {
            estadoOcupacion.textContent = 'No se pudo actualizar la ocupación. Conservas la consulta anterior.';
        } finally {
            actualizar.disabled = false;
        }
    });
}
