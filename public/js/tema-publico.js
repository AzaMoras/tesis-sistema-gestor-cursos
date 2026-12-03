(() => {
    const root = document.documentElement;
    const preference = window.matchMedia('(prefers-color-scheme: dark)');
    let savedTheme;
    let buttons = [];
    try { savedTheme = localStorage.getItem('aula-verde-tema'); } catch (_) {}
    const apply = (dark) => {
        root.dataset.theme = dark ? 'dark' : 'light';
        buttons.forEach((button) => {
            button.setAttribute('aria-pressed', String(dark));
            button.hidden = false;
        });
    };
    const hasSavedTheme = () => savedTheme === 'dark' || savedTheme === 'light';
    apply(hasSavedTheme() ? savedTheme === 'dark' : preference.matches);
    document.addEventListener('DOMContentLoaded', () => {
        buttons = document.querySelectorAll('[data-theme-toggle]');
        buttons.forEach((button) => {
            button.querySelector('[data-theme-label]').textContent = 'Modo oscuro';
            button.addEventListener('click', () => {
                savedTheme = root.dataset.theme === 'dark' ? 'light' : 'dark';
                apply(savedTheme === 'dark');
                try { localStorage.setItem('aula-verde-tema', savedTheme); } catch (_) {}
            });
        });
        apply(root.dataset.theme === 'dark');
    });
    preference.addEventListener('change', (event) => {
        if (!hasSavedTheme()) apply(event.matches);
    });
})();
