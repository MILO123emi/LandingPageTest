// Products and categories in edit mode: tap a product card to change it, "+ Agregar producto"
// on the landing's featured list and the catalog, and "+ Categoría" / "Editar categoría" on the
// catalog. Every change goes to the draft; customers see it after "Publicar".
import type { MediaTools } from './media';
import { request } from './saver';
import type { Saver } from './saver';
import type { DraftState, EditorConfig } from './types';
import { ICONS, confirmDialog, el, icon, openSheet, toast } from './ui';

const UNDO_MS = 6000;

type ProductData = {
    id: number;
    name: string;
    category_id: number;
    description: string | null;
    price: string | null;
    unit: string | null;
    media_id: number | null;
    photo: string | null;
    is_visible: boolean;
    is_available: boolean;
    is_featured: boolean;
};

type CategoryData = {
    id: number;
    name: string;
    description: string | null;
    is_visible: boolean;
    count: number;
    first: boolean;
    last: boolean;
};

type Reply = {
    state?: DraftState;
    message?: string;
    errors?: Record<string, string[]>;
    url?: string;
};

type Field = {
    wrap: HTMLElement;
    input: HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement;
    error: HTMLElement;
};

let fieldSeq = 0;

export function initCatalog(
    config: EditorConfig,
    saver: Saver,
    media: MediaTools,
    setState: (state: DraftState) => void,
): void {
    let pendingRemoval: { commit: () => Promise<void>; timer: number } | null =
        null;
    const previewing = (): boolean =>
        document.body.classList.contains('vx-preview');

    document.addEventListener('click', (event) => {
        if (previewing()) {
            return;
        }

        const target = event.target as Element;
        const add = target.closest<HTMLElement>('[data-vx-add-product]');

        if (add) {
            openProduct(null, {
                featured: add.dataset.featured === '1',
                categoryId: pageCategory(),
            });

            return;
        }

        if (target.closest('[data-vx-add-category]')) {
            openCategory(null);

            return;
        }

        const editCategory = target.closest<HTMLElement>(
            '[data-vx-edit-category]',
        );

        if (editCategory) {
            const data = parse<CategoryData>(
                editCategory.dataset.vxEditCategory,
            );

            if (data) {
                openCategory(data);
            }

            return;
        }

        const card = target.closest<HTMLElement>('[data-vx-product]');
        const data = card ? parse<ProductData>(card.dataset.vxProduct) : null;

        if (card && data) {
            event.preventDefault();
            openProduct(data, { card });
        }
    });

    // A removal still waiting for "Deshacer" is sent before the page goes away.
    window.addEventListener('pagehide', () => void flushRemoval());

    // ---- Product sheet ----------------------------------------------------------
    function openProduct(
        data: ProductData | null,
        options: {
            card?: HTMLElement;
            featured?: boolean;
            categoryId?: number | null;
        },
    ): void {
        const categories = config.catalog.categories;

        if (categories.length === 0) {
            toast('Primero creá una categoría en el catálogo.', {
                label: 'Ir al catálogo',
                onClick: () =>
                    window.location.assign(config.catalog.catalogUrl),
            });

            return;
        }

        let mediaId = data?.media_id ?? null;
        const photo = el('img', {
            class: 'vx-prod-img',
            alt: '',
            src: data?.photo ?? undefined,
            hidden: !data?.photo,
        });
        const noPhoto = el(
            'div',
            { class: 'vx-prod-noimg', hidden: Boolean(data?.photo) },
            'Sin foto',
        );
        const photoLabel = el(
            'span',
            {},
            data?.photo ? 'Cambiar foto' : 'Agregar foto',
        );
        const changePhoto = el(
            'button',
            { class: 'vx-btn', type: 'button' },
            icon(ICONS.camera),
            photoLabel,
        );
        const removePhoto = el(
            'button',
            { class: 'vx-btn', type: 'button', hidden: !data?.photo },
            'Quitar foto',
        );
        const showPhoto = (url: string | null): void => {
            photo.hidden = url === null;
            noPhoto.hidden = url !== null;
            removePhoto.hidden = url === null;
            photoLabel.textContent = url ? 'Cambiar foto' : 'Agregar foto';

            if (url) {
                photo.src = url;
            }
        };

        changePhoto.addEventListener('click', async () => {
            const chosen = await media.pickPhoto('Foto del producto');

            if (chosen) {
                mediaId = chosen.id;
                showPhoto(chosen.url);
            }
        });
        removePhoto.addEventListener('click', () => {
            mediaId = null;
            showPhoto(null);
            changePhoto.focus();
        });

        const name = textField('Nombre', 'name', data?.name ?? '', 120);
        const price = textField('Precio (L)', 'price', data?.price ?? '', 12, {
            inputmode: 'decimal',
            placeholder: 'Ej.: 45.50',
            help: 'Dejalo vacío si no querés mostrar precio.',
        });
        const unit = textField(
            'Unidad',
            'unit',
            data?.unit ?? (data ? '' : (config.catalog.defaultUnit ?? '')),
            20,
            {
                placeholder: 'Ej.: libra, unidad, paquete',
            },
        );
        const description = areaField(
            'Descripción (opcional)',
            'description',
            data?.description ?? '',
            2000,
        );
        const category = selectField(
            'Categoría',
            'category_id',
            categories,
            data?.category_id ?? options.categoryId ?? categories[0]?.id ?? 0,
        );
        const visible = check(
            'Se muestra en el sitio',
            data?.is_visible ?? true,
        );
        const available = check(
            'Hay en existencia (si no, dice «Agotado»)',
            data?.is_available ?? true,
        );
        const featured = check(
            'Destacado en la portada',
            data?.is_featured ?? options.featured ?? false,
        );
        const fields: Record<string, Field> = {
            name,
            price,
            unit,
            description,
            category_id: category,
        };

        const error = el('p', { class: 'vx-error', role: 'alert' });
        const save = el(
            'button',
            { class: 'vx-btn vx-btn-primary vx-btn-block', type: 'submit' },
            data ? 'Guardar' : 'Agregar producto',
        );
        const form = el(
            'form',
            { class: 'vx-form', novalidate: true },
            el(
                'div',
                { class: 'vx-prod-photo' },
                photo,
                noPhoto,
                el(
                    'div',
                    { class: 'vx-row vx-row-start' },
                    changePhoto,
                    removePhoto,
                ),
            ),
            name.wrap,
            el('div', { class: 'vx-pair' }, price.wrap, unit.wrap),
            category.wrap,
            description.wrap,
            el(
                'div',
                { class: 'vx-checks' },
                visible.wrap,
                available.wrap,
                featured.wrap,
            ),
            error,
            save,
        );
        const extra: Node[] = [];

        if (data) {
            extra.push(
                ...productTools(data, options.card, () => sheet.close()),
            );
        }

        const sheet = openSheet({
            title: data ? 'Producto' : 'Nuevo producto',
            subtitle: data
                ? 'Tus clientes ven los cambios cuando publiques.'
                : 'Tus clientes lo ven cuando publiques.',
            content: [form, ...extra],
            wide: true,
        });
        (name.input as HTMLInputElement).focus();

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            Object.values(fields).forEach(clearFieldError);
            error.textContent = '';

            if (name.input.value.trim() === '') {
                fieldError(name, 'Escribí el nombre del producto.');
                name.input.focus();

                return;
            }

            save.disabled = true;
            save.textContent = 'Guardando…';
            await flushRemoval();
            await saver.drain();

            const body = {
                name: name.input.value.trim(),
                category_id: Number(category.input.value),
                description: description.input.value.trim() || null,
                price: price.input.value.trim().replace(',', '.') || null,
                unit: unit.input.value.trim() || null,
                media_id: mediaId,
                is_visible: visible.input.checked,
                is_available: available.input.checked,
                is_featured: featured.input.checked,
            };

            try {
                const response = await request(
                    config,
                    data ? 'PUT' : 'POST',
                    data
                        ? withId(config.urls.product, data.id)
                        : config.urls.products,
                    body,
                );
                const reply = (await response
                    .json()
                    .catch(() => ({}))) as Reply;

                if (!response.ok || !reply.state) {
                    showErrors(reply, fields, error);

                    return;
                }

                setState(reply.state);
                sheet.close();
                await refreshRegions();
                toast(
                    data
                        ? 'Producto guardado. Tus clientes lo verán cuando publiques.'
                        : 'Producto agregado. Tus clientes lo verán cuando publiques.',
                );
            } catch {
                error.textContent =
                    'No se pudo guardar. Revisá la conexión y probá otra vez.';
            } finally {
                save.disabled = false;
                save.textContent = data ? 'Guardar' : 'Agregar producto';
            }
        });
    }

    /** "Mover antes / después" (catalog category page only) and "Quitar producto". */
    function productTools(
        data: ProductData,
        card: HTMLElement | undefined,
        close: () => void,
    ): Node[] {
        const tools: Node[] = [];

        if (card && pageCategory() !== null) {
            const before = el(
                'button',
                {
                    class: 'vx-btn',
                    type: 'button',
                    disabled: !siblingCard(card, 'previous'),
                },
                icon(ICONS.up),
                el('span', {}, 'Mover antes'),
            );
            const after = el(
                'button',
                {
                    class: 'vx-btn',
                    type: 'button',
                    disabled: !siblingCard(card, 'next'),
                },
                icon(ICONS.down),
                el('span', {}, 'Mover después'),
            );
            const move = async (direction: 'up' | 'down'): Promise<void> => {
                close();
                await call(
                    'POST',
                    `${withId(config.urls.product, data.id)}/mover`,
                    { direction },
                    'No se pudo mover. Probá otra vez.',
                );
                await refreshRegions();
            };
            before.addEventListener('click', () => void move('up'));
            after.addEventListener('click', () => void move('down'));
            tools.push(
                el('p', { class: 'vx-subtitle' }, 'Orden en la categoría'),
                el('div', { class: 'vx-row vx-row-start' }, before, after),
            );
        }

        const remove = el(
            'button',
            { class: 'vx-btn vx-btn-danger', type: 'button' },
            'Quitar producto',
        );
        remove.addEventListener('click', () => {
            close();
            removeProduct(data, card);
        });
        tools.push(
            el('div', { class: 'vx-row vx-row-start vx-danger-zone' }, remove),
        );

        return tools;
    }

    function removeProduct(
        data: ProductData,
        card: HTMLElement | undefined,
    ): void {
        void flushRemoval().then(() => {
            if (card) {
                card.hidden = true;
            }

            const restore = (): void => {
                if (card) {
                    card.hidden = false;
                }
            };

            const commit = async (): Promise<void> => {
                pendingRemoval = null;
                const ok = await call(
                    'DELETE',
                    withId(config.urls.product, data.id),
                    undefined,
                    'No se pudo quitar. Probá otra vez.',
                );

                if (!ok) {
                    restore();

                    return;
                }

                await refreshRegions();
            };

            pendingRemoval = {
                commit,
                timer: window.setTimeout(() => void commit(), UNDO_MS),
            };

            toast(`Quitaste «${data.name}».`, {
                label: 'Deshacer',
                onClick: () => {
                    if (pendingRemoval?.commit === commit) {
                        window.clearTimeout(pendingRemoval.timer);
                        pendingRemoval = null;
                        restore();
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

    // ---- Category sheet ---------------------------------------------------------
    function openCategory(data: CategoryData | null): void {
        const name = textField('Nombre', 'name', data?.name ?? '', 80);
        const description = areaField(
            'Descripción (opcional)',
            'description',
            data?.description ?? '',
            300,
        );
        const visible = check(
            'Se muestra en el sitio',
            data?.is_visible ?? true,
        );
        const fields: Record<string, Field> = { name, description };
        const error = el('p', { class: 'vx-error', role: 'alert' });
        const save = el(
            'button',
            { class: 'vx-btn vx-btn-primary vx-btn-block', type: 'submit' },
            data ? 'Guardar' : 'Crear categoría',
        );
        const form = el(
            'form',
            { class: 'vx-form', novalidate: true },
            name.wrap,
            description.wrap,
            el('div', { class: 'vx-checks' }, visible.wrap),
            error,
            save,
        );
        const extra: Node[] = data
            ? categoryTools(data, () => sheet.close())
            : [];
        const sheet = openSheet({
            title: data ? 'Categoría' : 'Nueva categoría',
            subtitle: 'Tus clientes ven los cambios cuando publiques.',
            content: [form, ...extra],
        });
        (name.input as HTMLInputElement).focus();

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            Object.values(fields).forEach(clearFieldError);
            error.textContent = '';

            if (name.input.value.trim() === '') {
                fieldError(name, 'Escribí el nombre de la categoría.');
                name.input.focus();

                return;
            }

            save.disabled = true;
            await saver.drain();

            try {
                const response = await request(
                    config,
                    data ? 'PUT' : 'POST',
                    data
                        ? withId(config.urls.category, data.id)
                        : config.urls.categories,
                    {
                        name: name.input.value.trim(),
                        description: description.input.value.trim() || null,
                        is_visible: visible.input.checked,
                    },
                );
                const reply = (await response
                    .json()
                    .catch(() => ({}))) as Reply;

                if (!response.ok || !reply.state) {
                    showErrors(reply, fields, error);
                    save.disabled = false;

                    return;
                }

                // Names show in the chips, the heading and the product sheet: load the page again.
                if (reply.url) {
                    window.location.assign(reply.url);
                } else {
                    window.location.reload();
                }
            } catch {
                error.textContent =
                    'No se pudo guardar. Revisá la conexión y probá otra vez.';
                save.disabled = false;
            }
        });
    }

    function categoryTools(data: CategoryData, close: () => void): Node[] {
        const before = el(
            'button',
            { class: 'vx-btn', type: 'button', disabled: data.first },
            icon(ICONS.up),
            el('span', {}, 'Mover antes'),
        );
        const after = el(
            'button',
            { class: 'vx-btn', type: 'button', disabled: data.last },
            icon(ICONS.down),
            el('span', {}, 'Mover después'),
        );
        const move = async (direction: 'up' | 'down'): Promise<void> => {
            close();

            if (
                await call(
                    'POST',
                    withId(config.urls.categoryMove, data.id),
                    { direction },
                    'No se pudo mover. Probá otra vez.',
                )
            ) {
                window.location.reload();
            }
        };
        before.addEventListener('click', () => void move('up'));
        after.addEventListener('click', () => void move('down'));

        const remove = el(
            'button',
            {
                class: 'vx-btn vx-btn-danger',
                type: 'button',
                disabled: data.count > 0,
                'aria-describedby':
                    data.count > 0 ? 'vx-cat-remove-help' : undefined,
            },
            'Quitar categoría',
        );
        remove.addEventListener('click', async () => {
            close();
            const sure = await confirmDialog({
                title: `¿Quitar «${data.name}»?`,
                body: [
                    el(
                        'p',
                        {},
                        'La categoría desaparece del sitio cuando publiques.',
                    ),
                ],
                confirm: 'Quitar',
                cancel: 'No, dejarla',
                danger: true,
            });

            if (!sure) {
                return;
            }

            const response = await call(
                'DELETE',
                withId(config.urls.category, data.id),
                undefined,
                'No se pudo quitar. Probá otra vez.',
            );

            if (response) {
                window.location.assign(
                    response.url ?? config.catalog.catalogUrl,
                );
            }
        });

        const nodes: (Node | null)[] = [
            el('p', { class: 'vx-subtitle' }, 'Orden en el catálogo'),
            el('div', { class: 'vx-row vx-row-start' }, before, after),
            el('div', { class: 'vx-row vx-row-start vx-danger-zone' }, remove),
            data.count > 0
                ? el(
                      'p',
                      { class: 'vx-help', id: 'vx-cat-remove-help' },
                      `Tiene ${data.count === 1 ? '1 producto' : `${data.count} productos`}. Para quitarla, pasalos a otra categoría o quitalos primero.`,
                  )
                : null,
        ];

        return nodes.filter((node): node is Node => node !== null);
    }

    // ---- Server calls -----------------------------------------------------------
    /** Sends one change; on success updates the bottom bar and resolves with the reply. */
    async function call(
        method: string,
        url: string,
        body: unknown,
        failMessage: string,
    ): Promise<Reply | null> {
        await saver.drain();

        try {
            const response = await request(config, method, url, body);
            const reply = (await response.json().catch(() => ({}))) as Reply;

            if (!response.ok || !reply.state) {
                toast(reply.message ?? failMessage);

                return null;
            }

            setState(reply.state);

            return reply;
        } catch {
            toast('No hay conexión. Revisá el internet y probá otra vez.');

            return null;
        }
    }

    /** Re-renders the product lists of this page from the server (draft view). */
    async function refreshRegions(): Promise<void> {
        const regions =
            document.querySelectorAll<HTMLElement>('[data-vx-region]');

        if (regions.length === 0) {
            return;
        }

        try {
            const response = await fetch(window.location.href, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'text/html' },
            });
            const page = new DOMParser().parseFromString(
                await response.text(),
                'text/html',
            );

            regions.forEach((region) => {
                const fresh = page.querySelector<HTMLElement>(
                    `[data-vx-region="${CSS.escape(region.dataset.vxRegion ?? '')}"]`,
                );

                if (!fresh) {
                    window.location.reload();

                    return;
                }

                const node = document.importNode(fresh, true);
                node.querySelectorAll('.reveal').forEach((item) =>
                    item.classList.add('in'),
                );
                region.replaceWith(node);
            });
        } catch {
            window.location.reload();
        }
    }
}

// ---- Form pieces -----------------------------------------------------------------
function fieldIds(): { id: string; errorId: string; helpId: string } {
    fieldSeq += 1;

    return {
        id: `vx-f${fieldSeq}`,
        errorId: `vx-f${fieldSeq}-error`,
        helpId: `vx-f${fieldSeq}-help`,
    };
}

function wrapField(
    label: string,
    input: Field['input'],
    ids: { id: string; errorId: string; helpId: string },
    help?: string,
): Field {
    const error = el('p', { class: 'vx-field-msg', id: ids.errorId });
    const wrap = el(
        'div',
        { class: 'vx-field' },
        el('label', { class: 'vx-label', for: ids.id }, label),
        input,
        help ? el('p', { class: 'vx-help', id: ids.helpId }, help) : null,
        error,
    );

    return { wrap, input, error };
}

function textField(
    label: string,
    name: string,
    value: string,
    max: number,
    options: { inputmode?: string; placeholder?: string; help?: string } = {},
): Field {
    const ids = fieldIds();
    const input = el('input', {
        id: ids.id,
        name,
        type: 'text',
        maxlength: String(max),
        autocomplete: 'off',
        inputmode: options.inputmode,
        placeholder: options.placeholder,
        'aria-describedby': options.help ? ids.helpId : undefined,
    });
    input.value = value;

    return wrapField(label, input, ids, options.help);
}

function areaField(
    label: string,
    name: string,
    value: string,
    max: number,
): Field {
    const ids = fieldIds();
    const input = el('textarea', {
        id: ids.id,
        name,
        rows: '3',
        maxlength: String(max),
    });
    input.value = value;

    return wrapField(label, input, ids);
}

function selectField(
    label: string,
    name: string,
    options: { id: number; name: string }[],
    selected: number,
): Field {
    const ids = fieldIds();
    const input = el(
        'select',
        { id: ids.id, name },
        ...options.map((option) =>
            el(
                'option',
                { value: String(option.id), selected: option.id === selected },
                option.name,
            ),
        ),
    );

    return wrapField(label, input, ids);
}

function check(
    label: string,
    checked: boolean,
): { wrap: HTMLElement; input: HTMLInputElement } {
    const input = el('input', { type: 'checkbox' });
    input.checked = checked;

    return {
        wrap: el('label', { class: 'vx-check' }, input, el('span', {}, label)),
        input,
    };
}

function fieldError(field: Field, message: string): void {
    field.error.textContent = message;
    field.input.setAttribute('aria-invalid', 'true');
    const describedBy = new Set(
        (field.input.getAttribute('aria-describedby') ?? '')
            .split(' ')
            .filter(Boolean),
    );
    describedBy.add(field.error.id);
    field.input.setAttribute('aria-describedby', [...describedBy].join(' '));
}

function clearFieldError(field: Field): void {
    field.error.textContent = '';
    field.input.removeAttribute('aria-invalid');
    const rest = (field.input.getAttribute('aria-describedby') ?? '')
        .split(' ')
        .filter((id) => id && id !== field.error.id);

    if (rest.length > 0) {
        field.input.setAttribute('aria-describedby', rest.join(' '));
    } else {
        field.input.removeAttribute('aria-describedby');
    }
}

/** Shows validation errors next to their fields; anything else goes in the sheet's alert. */
function showErrors(
    reply: Reply,
    fields: Record<string, Field>,
    alert: HTMLElement,
): void {
    let first: Field | null = null;

    for (const [key, messages] of Object.entries(reply.errors ?? {})) {
        const field = fields[key];

        if (field && messages[0]) {
            fieldError(field, messages[0]);
            first ??= field;
        } else if (messages[0]) {
            alert.textContent = messages[0];
        }
    }

    if (first) {
        first.input.focus();
    } else if (!alert.textContent) {
        alert.textContent =
            reply.message ?? 'No se pudo guardar. Probá otra vez.';
    }
}

function siblingCard(card: HTMLElement, side: 'previous' | 'next'): boolean {
    let node =
        side === 'previous'
            ? card.previousElementSibling
            : card.nextElementSibling;

    while (node && !(node as HTMLElement).dataset?.vxProduct) {
        node =
            side === 'previous'
                ? node.previousElementSibling
                : node.nextElementSibling;
    }

    return node !== null;
}

/** The category of the catalog page being edited, or null (all products, or the landing). */
function pageCategory(): number | null {
    const raw =
        document.querySelector<HTMLElement>('[data-vx-category]')?.dataset
            .vxCategory;

    return raw ? Number(raw) : null;
}

function withId(template: string, id: number): string {
    return template.replace('__ID__', String(id));
}

function parse<T>(raw: string | undefined): T | null {
    try {
        return raw ? (JSON.parse(raw) as T) : null;
    } catch {
        return null;
    }
}
