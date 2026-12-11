document.addEventListener('keydown', (evento) => {
    if (evento.key !== 'Escape') return;

    const menu = document.querySelector('[data-panel-menu][open]');
    if (!menu) return;

    menu.open = false;
    menu.querySelector('summary').focus();
});

const formularioPersonal = document.querySelector('[data-alta-personal]');
if (formularioPersonal) {
    const especialidad = formularioPersonal.querySelector('[data-especialidad]');
    const campo = especialidad.querySelector('input');
    const actualizar = () => {
        const instructor = formularioPersonal.querySelector('[name="rol"]:checked')?.value === 'instructor';
        especialidad.hidden = !instructor;
        campo.disabled = !instructor;
        campo.required = instructor;
    };
    formularioPersonal.addEventListener('change', (evento) => {
        if (evento.target.name === 'rol') actualizar();
    });
    actualizar();
}
