// Sections and lists in edit mode: the label on each section (move, hide, layout variant)
// and "Agregar…" / "Quitar" on lists. Removing waits a few seconds so "Deshacer" works
// without asking "¿Estás segura?".
import type { MediaTools } from './media';
import { request } from './saver';
import type { Saver } from './saver';
import type { DraftState, EditorConfig } from './types';
import { ICONS, el, icon, toast } from './ui';

type Hooks = {
    bind: (root: ParentNode) => void;
    state: (state: DraftState) => void;
};

const UNDO_MS = 6000;

export function initSections(
    config: EditorConfig,
    saver: Saver,
    media: MediaTools,
    hooks: Hooks,
): void {
    const url = (template: string, id: string): string =>
        template.replace('__ID__', id);
    const wrappers = (): HTMLElement[] =>
        Array.from(document.querySelectorAll<HTMLElement>('.vx-section'));
    const movable = (): HTMLElement[] =>
        wrappers().filter((wrapper) => wrapper.dataset.sectionFixed !== '1');

    let pendingRemoval: { commit: () => Promise<void>; timer: number } | null =
        null;

    wrappers().forEach(decorate);

    // ---- Section label ----------------------------------------------------------
    function decorate(wrapper: HTMLElement): void {
        const section = wrapper.firstElementChild as HTMLElement | null;
        const id = wrapper.dataset.section ?? '';
        const label = wrapper.dataset.sectionLabel ?? 'Sección';

        if (!section) {
            return;
        }

        section.classList.add('vx-sec-host');
        const bar = el(
            'div',
            {
                class: 'vx-ui vx-sec',
                role: 'group',
                'aria-label': `Sección ${label}`,
            },
            el('span', { class: 'vx-sec-name' }, label),
        );

        const variants = parseVariants(wrapper.dataset.sectionVariants);

        if (variants) {
            const group = el('div', {
                class: 'vx-seg',
                role: 'group',
                'aria-label': variants.label,
            });

            Object.entries(variants.options).forEach(([value, text]) => {
                const option = el(
                    'button',
                    {
                        class: 'vx-seg-btn',
                        type: 'button',
                        'aria-pressed': String(
                            value === wrapper.dataset.sectionVariant,
                        ),
                    },
                    text,
                );
                option.addEventListener(
                    'click',
                    () => void chooseVariant(wrapper, value),
                );
                group.append(option);
            });
            bar.append(group);
        }

        if (wrapper.dataset.sectionFixed !== '1') {
            const up = button(ICONS.up, `Subir «${label}»`);
            const down = button(ICONS.down, `Bajar «${label}»`);
            const hidden = wrapper.dataset.sectionHidden === '1';
            const toggle = el(
                'button',
                { class: 'vx-sec-btn vx-sec-toggle', type: 'button' },
                hidden ? 'Mostrar' : 'Ocultar',
            );
            up.addEventListener('click', () => void move(wrapper, -1, up));
            down.addEventListener('click', () => void move(wrapper, 1, down));
            toggle.addEventListener(
                'click',
                () =>
                    void setVisible(
                        wrapper,
                        wrapper.dataset.sectionHidden === '1',
                    ),
            );
            bar.append(up, down, toggle);

            const strip = el(
                'div',
                { class: 'vx-ui vx-hidden-strip' },
                el('span', {}, 'Oculta para clientes'),
            );
            const show = el(
                'button',
                { class: 'vx-sec-btn', type: 'button' },
                'Mostrar',
            );
            show.addEventListener(
                'click',
                () => void setVisible(wrapper, true),
            );
            strip.append(show);
            section.prepend(strip);
        }

        section.prepend(bar);
        wrapper.classList.toggle(
            'vx-hidden',
            wrapper.dataset.sectionHidden === '1',
        );
        decorateLists(wrapper, id);
        updateArrows();
    }

    function button(path: string, label: string): HTMLButtonElement {
        const node = el(
            'button',
            { class: 'vx-sec-btn', type: 'button', 'aria-label': label },
            icon(path),
        );

        return node;
    }

    function updateArrows(): void {
        const list = movable();
        list.forEach((wrapper, index) => {
            const [up, down] = Array.from(
                wrapper.querySelectorAll<HTMLButtonElement>(
                    '.vx-sec .vx-sec-btn[aria-label]',
                ),
            );
            if (up) up.disabled = index === 0;
            if (down) down.disabled = index === list.length - 1;
        });
    }

    async function move(
        wrapper: HTMLElement,
        step: -1 | 1,
        origin: HTMLButtonElement,
    ): Promise<void> {
        const list = movable();
        const index = list.indexOf(wrapper);
        const other = list[index + step];

        if (!other) {
            return;
        }

        const swap = (): void => {
            if (step === -1) {
                other.before(wrapper);
            } else {
                other.after(wrapper);
            }
            updateArrows();
        };

        swap();
        origin.focus();
        const label = wrapper.dataset.sectionLabel ?? 'la sección';

        try {
            const response = await request(config, 'PATCH', config.urls.order, {
                ids: movable().map((item) => Number(item.dataset.section)),
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            hooks.state(
                ((await response.json()) as { state: DraftState }).state,
            );
            toast(`Moviste «${label}» ${step === -1 ? 'arriba' : 'abajo'}.`);
        } catch {
            // Put it back where it was.
            if (step === -1) {
                other.after(wrapper);
            } else {
                other.before(wrapper);
            }
            updateArrows();
            toast(
                'No se pudo mover la sección. Revisá la conexión y probá otra vez.',
            );
        }
    }

    async function setVisible(
        wrapper: HTMLElement,
        visible: boolean,
        undo = true,
    ): Promise<void> {
        const id = wrapper.dataset.section ?? '';
        const label = wrapper.dataset.sectionLabel ?? 'la sección';

        try {
            const response = await request(
                config,
                'PATCH',
                url(config.urls.visibility, id),
                { visible },
            );

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            hooks.state(
                ((await response.json()) as { state: DraftState }).state,
            );
        } catch {
            toast(
                'No se pudo cambiar la sección. Revisá la conexión y probá otra vez.',
            );

            return;
        }

        wrapper.dataset.sectionHidden = visible ? '0' : '1';
        wrapper.classList.toggle('vx-hidden', !visible);
        const toggle =
            wrapper.querySelector<HTMLButtonElement>('.vx-sec-toggle');

        if (toggle) {
            toggle.textContent = visible ? 'Ocultar' : 'Mostrar';
        }

        if (!visible && undo) {
            toast(`Ocultaste «${label}».`, {
                label: 'Deshacer',
                onClick: () => void setVisible(wrapper, true, false),
            });
        } else if (visible) {
            toast(`«${label}» se ve otra vez.`);
        }
    }

    async function chooseVariant(
        wrapper: HTMLElement,
        value: string,
    ): Promise<void> {
        const id = wrapper.dataset.section ?? '';
        const previous = wrapper.dataset.sectionVariant ?? '';

        if (value === previous) {
            return;
        }

        await saver.drain();

        try {
            const response = await request(
                config,
                'PATCH',
                url(config.urls.field, id),
                { field: 'variant', value, previous },
            );

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            hooks.state(
                ((await response.json()) as { state: DraftState }).state,
            );
            await refresh(id);
        } catch {
            toast(
                'No se pudo cambiar el diseño. Revisá la conexión y probá otra vez.',
            );
        }
    }

    // ---- Lists ------------------------------------------------------------------
    function decorateLists(wrapper: HTMLElement, id: string): void {
        wrapper
            .querySelectorAll<HTMLElement>('[data-edit-list]')
            .forEach((list) => {
                const [, name] = (list.dataset.editList ?? '').split(':');
                const min = Number(list.dataset.editMin ?? '0');
                const max = Number(list.dataset.editMax ?? '0');
                const noun = list.dataset.editNoun ?? 'elemento';
                const items = Array.from(
                    list.querySelectorAll<HTMLElement>(
                        ':scope > [data-edit-item]',
                    ),
                );

                items.forEach((item, index) => {
                    item.classList.add('vx-item');
                    const remove = el(
                        'button',
                        {
                            class: 'vx-ui vx-remove',
                            type: 'button',
                            'aria-label': `Quitar ${noun} ${index + 1}`,
                        },
                        icon(ICONS.close),
                    );

                    if (items.length <= min) {
                        remove.disabled = true;
                        remove.title = `Tiene que haber al menos ${min}.`;
                    }

                    remove.addEventListener('click', () =>
                        removeItem(id, name, index, items.length, item, noun),
                    );
                    item.append(remove);
                });

                const add = el(
                    'button',
                    { class: 'vx-btn vx-add', type: 'button' },
                    icon(ICONS.plus),
                    el('span', {}, list.dataset.editAdd ?? 'Agregar'),
                );
                const help = el('p', { class: 'vx-help' });
                const tools = el(
                    'div',
                    { class: 'vx-ui vx-list-tools' },
                    add,
                    help,
                );

                if (items.length >= max) {
                    add.disabled = true;
                    help.textContent = `Ya tenés el máximo: ${max}.`;
                } else if (min > 0) {
                    help.textContent = `Entre ${min} y ${max}.`;
                }

                add.addEventListener(
                    'click',
                    () =>
                        void addItem(
                            id,
                            name,
                            list.dataset.editMediaList === '1',
                            noun,
                        ),
                );
                list.after(tools);
            });
    }

    async function addItem(
        id: string,
        list: string,
        withPhoto: boolean,
        noun: string,
    ): Promise<void> {
        await flushRemoval();
        await saver.drain();
        let body: Record<string, unknown> = { list };

        if (withPhoto) {
            const photo = await media.pickPhoto('Nueva foto de la galería');

            if (!photo) {
                return;
            }

            body = { ...body, media_id: photo.id };
        }

        try {
            const response = await request(
                config,
                'POST',
                url(config.urls.items, id),
                body,
            );
            const data = (await response.json().catch(() => ({}))) as {
                state?: DraftState;
                message?: string;
            };

            if (!response.ok || !data.state) {
                toast(data.message ?? 'No se pudo agregar. Probá otra vez.');

                return;
            }

            hooks.state(data.state);
            const wrapper = await refresh(id);
            const added = wrapper
                ?.querySelector(`[data-edit-list$=":${list}"]`)
                ?.querySelector<HTMLElement>(
                    ':scope > [data-edit-item]:last-of-type',
                );
            added?.scrollIntoView({ block: 'center' });
            added?.querySelector<HTMLElement>('[data-edit]')?.focus();
            toast(`Agregaste un ${noun}. Tocá el texto para cambiarlo.`);
        } catch {
            toast('No se pudo agregar. Revisá la conexión y probá otra vez.');
        }
    }

    function removeItem(
        id: string,
        list: string,
        index: number,
        count: number,
        item: HTMLElement,
        noun: string,
    ): void {
        void flushRemoval().then(() => {
            item.hidden = true;

            const commit = async (): Promise<void> => {
                pendingRemoval = null;
                await saver.drain();

                try {
                    const response = await request(
                        config,
                        'DELETE',
                        url(config.urls.items, id),
                        { list, index, count },
                    );
                    const data = (await response.json().catch(() => ({}))) as {
                        state?: DraftState;
                        message?: string;
                    };

                    if (!response.ok || !data.state) {
                        item.hidden = false;
                        toast(
                            data.message ??
                                'No se pudo quitar. Probá otra vez.',
                        );

                        return;
                    }

                    hooks.state(data.state);
                    await refresh(id);
                } catch {
                    item.hidden = false;
                    toast(
                        'No se pudo quitar. Revisá la conexión y probá otra vez.',
                    );
                }
            };

            pendingRemoval = {
                commit,
                timer: window.setTimeout(() => void commit(), UNDO_MS),
            };

            toast(`Quitaste un ${noun}.`, {
                label: 'Deshacer',
                onClick: () => {
                    if (pendingRemoval?.commit === commit) {
                        window.clearTimeout(pendingRemoval.timer);
                        pendingRemoval = null;
                        item.hidden = false;
                    }
                },
            });
        });
    }

    async function flushRemoval(): Promise<void> {
        if (pendingRemoval) {
            window.clearTimeout(pendingRemoval.timer);
            await pendingRemoval.commit();
        }
    }

    // A removal still waiting for "Deshacer" is sent before the page goes away.
    window.addEventListener('pagehide', () => void flushRemoval());

    // ---- Re-render one section from the server -----------------------------------
    async function refresh(id: string): Promise<HTMLElement | null> {
        const response = await fetch(window.location.href, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'text/html' },
        });
        const page = new DOMParser().parseFromString(
            await response.text(),
            'text/html',
        );
        const fresh = page.querySelector<HTMLElement>(
            `.vx-section[data-section="${CSS.escape(id)}"]`,
        );
        const current = document.querySelector<HTMLElement>(
            `.vx-section[data-section="${CSS.escape(id)}"]`,
        );

        if (!fresh || !current) {
            window.location.reload();

            return null;
        }

        const node = document.importNode(fresh, true);
        node.querySelectorAll('.reveal').forEach((item) =>
            item.classList.add('in'),
        );
        saver.forgetSection(id);
        current.replaceWith(node);
        hooks.bind(node);
        decorate(node);

        return node;
    }
}

function parseVariants(
    raw: string | undefined,
): { label: string; options: Record<string, string> } | null {
    try {
        const data: unknown = JSON.parse(raw ?? 'null');

        return data && typeof data === 'object' && 'options' in data
            ? (data as { label: string; options: Record<string, string> })
            : null;
    } catch {
        return null;
    }
}
