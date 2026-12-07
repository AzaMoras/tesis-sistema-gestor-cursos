const fragmentoRecuperacion = window.location.hash.slice(1);

if (fragmentoRecuperacion) {
    window.history.replaceState(null, '', window.location.pathname);

    try {
        const codigo = decodeURIComponent(fragmentoRecuperacion);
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
