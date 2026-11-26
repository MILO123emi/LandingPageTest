// Store switcher of the owner's floating bar. Loaded only with a session.
const bar = document.querySelector<HTMLElement>('.vxb');
const toggle = bar?.querySelector<HTMLButtonElement>('.vxb-store');
const menu = bar?.querySelector<HTMLElement>('.vxb-menu');

if (bar && toggle && menu) {
    const open = (on: boolean): void => {
        menu.hidden = !on;
        toggle.setAttribute('aria-expanded', String(on));

        if (on) {
            (
                menu.querySelector<HTMLElement>('[aria-current]') ??
                menu.querySelector<HTMLElement>('a')
            )?.focus();
        }
    };

    toggle.addEventListener('click', () => open(menu.hidden));

    document.addEventListener('pointerdown', (event) => {
        if (!menu.hidden && !bar.contains(event.target as Node)) {
            open(false);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !menu.hidden) {
            open(false);
            toggle.focus();
        }
    });
}
