function leerCodigoDeCorreo() {
    const fragmento = window.location.hash.slice(1);
    if (!fragmento) return;

    window.history.replaceState(null, '', window.location.pathname);

    try {
        const codigo = decodeURIComponent(fragmento);
        const campo = document.getElementById('codigo');

        if (codigo.length <= campo.maxLength && /^[A-Za-z0-9+/]+={0,2}$/.test(codigo)) {
            campo.value = codigo;
            campo.type = 'hidden';
            document.getElementById('recuperacion-codigo').hidden = true;
        }
    } catch (error) {
        if (!(error instanceof URIError)) {
            throw error;
        }
    }
}

leerCodigoDeCorreo();
window.addEventListener('hashchange', leerCodigoDeCorreo);
