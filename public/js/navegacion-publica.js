(() => {
    const menu = document.querySelector('[data-public-mobile-menu]');
    if (!menu) return;

    const summary = menu.querySelector('summary');

    menu.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0
            || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
            || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;

        const destination = new URL(link.href);
        if (!destination.hash || destination.origin !== location.origin
            || destination.pathname !== location.pathname || destination.search !== location.search) return;

        const section = document.getElementById(destination.hash.slice(1));
        if (!section) return;

        if (!section.hasAttribute('tabindex')) section.tabIndex = -1;
        section.focus({ preventScroll: true });
        menu.open = false;
    });

    menu.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || !menu.open) return;

        event.preventDefault();
        summary.focus();
        menu.open = false;
    });

    menu.addEventListener('focusout', (event) => {
        if (event.relatedTarget && !menu.contains(event.relatedTarget)) menu.open = false;
    });
})();
