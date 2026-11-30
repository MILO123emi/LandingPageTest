// Photos and icons in edit mode: "Cambiar foto" (upload from the phone or pick from the
// store's library) and "Elegí un ícono" (fixed set rendered by the server).
import { readPalette } from './photo-colors';
import type { Saver } from './saver';
import type { EditorConfig } from './types';
import { ICONS, el, icon, openSheet, toast } from './ui';

const MAX_SIDE = 2400;

export type Photo = {
    id: number;
    url: string;
    thumb?: string;
    /** CSS object-position from the focal point. */
    position?: string;
    alt: string;
    /** True when the page, a draft or a saved version uses it: it cannot be deleted. */
    used?: boolean;
};

/** Point of the photo that must stay visible in every frame, 0–1 from the top left. */
type Focal = { x: number; y: number };

/** The frames the page shows photos in, to preview the focal point. */
const FRAMES: Array<{ label: string; ratio: string }> = [
    { label: 'Portada', ratio: '16 / 7' },
    { label: 'Cuadro', ratio: '1 / 1' },
    { label: 'Tarjeta', ratio: '4 / 3' },
];

export type MediaTools = {
    /** Wires photos and icons inside `root` (the page, or a section just re-rendered). */
    bind: (root: ParentNode) => void;
    /** Opens "Cambiar foto" and resolves with the chosen photo, or null if closed. */
    pickPhoto: (label: string) => Promise<Photo | null>;
};

export function initMedia(config: EditorConfig, saver: Saver): MediaTools {
    let library: Photo[] | null = null;
    const previewing = (): boolean =>
        document.body.classList.contains('vx-preview');
    const targetFor = (key: string): HTMLElement | null =>
        document.querySelector<HTMLElement>(
            `[data-edit-media="${CSS.escape(key)}"]`,
        );

    // ---- Photos -----------------------------------------------------------------
    const bindPhotos = (root: ParentNode): void =>
        root
            .querySelectorAll<HTMLElement>('[data-edit-media]')
            .forEach((target) => {
                const key = target.dataset.editMedia ?? '';
                const label = target.dataset.editLabel ?? 'Foto';
                saver.know(key, target.dataset.editValue ?? '');

                // The cover photo sits behind the title, so its button goes on the section.
                const host =
                    target.closest<HTMLElement>('.hero') ??
                    target.parentElement;

                if (!host) {
                    return;
                }

                host.classList.add('vx-photo-host');
                const button = el(
                    'button',
                    { class: 'vx-ui vx-photo-btn', type: 'button' },
                    icon(ICONS.camera),
                    el('span', {}, 'Cambiar foto'),
                );
                button.setAttribute(
                    'aria-label',
                    `Cambiar ${label.toLowerCase()}`,
                );
                button.addEventListener('click', () => changePhoto(key, label));
                host.append(button);

                if (!target.closest('.hero')) {
                    target.addEventListener('click', () => {
                        if (!previewing()) {
                            changePhoto(key, label);
                        }
                    });
                }
            });

    function changePhoto(key: string, label: string): void {
        openPhotos(label, saver.current(key), (photo) => apply(key, photo));
    }

    function openPhotos(
        label: string,
        current: string,
        onChoose: (photo: Photo) => void,
        onClose?: () => void,
    ): void {
        const error = el('p', { class: 'vx-error', role: 'alert' });
        const file = el('input', {
            type: 'file',
            accept: 'image/jpeg,image/png,image/webp',
            class: 'vx-file',
            tabindex: '-1',
            'aria-hidden': 'true',
        });
        const upload = el(
            'button',
            { class: 'vx-btn vx-btn-primary vx-btn-block', type: 'button' },
            icon(ICONS.camera),
            el('span', {}, 'Subir foto del celular'),
        );
        const preview = el('img', { class: 'vx-pick-img', alt: '' });
        const dot = el('span', { class: 'vx-focal-dot', 'aria-hidden': 'true' });
        const stage = el(
            'div',
            {
                class: 'vx-focal',
                role: 'slider',
                tabindex: '0',
                'aria-label': 'Parte más importante de la foto',
                'aria-describedby': 'vx-focal-help',
            },
            preview,
            dot,
        );
        const frames = FRAMES.map(({ label: name, ratio }) => {
            const image = el('img', { alt: '' });
            const frame = el(
                'figure',
                { class: 'vx-frame' },
                el('div', { class: 'vx-frame-box', style: `aspect-ratio: ${ratio}` }, image),
                el('figcaption', {}, name),
            );

            return { frame, image };
        });
        const alt = el('input', {
            id: 'vx-alt',
            type: 'text',
            maxlength: '200',
            autocomplete: 'off',
            'aria-describedby': 'vx-alt-help',
        });
        const use = el(
            'button',
            { class: 'vx-btn vx-btn-primary', type: 'button' },
            'Usar esta foto',
        );
        const other = el(
            'button',
            { class: 'vx-btn', type: 'button' },
            'Elegir otra',
        );
        const pick = el(
            'div',
            { class: 'vx-pick', hidden: true },
            el(
                'p',
                { class: 'vx-label', id: 'vx-focal-help' },
                'Tocá la parte más importante',
            ),
            stage,
            el(
                'p',
                { class: 'vx-help' },
                'Esa parte siempre se ve, aunque la foto se recorte. Así se verá:',
            ),
            el('div', { class: 'vx-frames' }, ...frames.map(({ frame }) => frame)),
            el(
                'label',
                { class: 'vx-label', for: 'vx-alt' },
                'Describí la foto (opcional)',
            ),
            alt,
            el(
                'p',
                { class: 'vx-help', id: 'vx-alt-help' },
                'Ayuda a quien no puede ver la foto. Por ejemplo: «Pasillo de frutas frescas».',
            ),
            el('div', { class: 'vx-row' }, other, use),
        );
        const grid = el('div', { class: 'vx-lib' });
        const libStatus = el('p', { class: 'vx-help', role: 'status' });

        const sheet = openSheet({
            title: 'Cambiar foto',
            subtitle: label,
            wide: true,
            content: [
                el('div', { class: 'vx-upload' }, upload, file, pick, error),
                el('h3', { class: 'vx-subtitle' }, 'Fotos de la tienda'),
                libStatus,
                grid,
            ],
        });

        let chosen: Blob | null = null;
        let previewUrl = '';
        let focal: Focal = { x: 0.5, y: 0.5 };

        const showFocal = (): void => {
            const x = Math.round(focal.x * 100);
            const y = Math.round(focal.y * 100);
            dot.style.left = `${x}%`;
            dot.style.top = `${y}%`;
            stage.setAttribute('aria-valuetext', `${x}% desde la izquierda, ${y}% desde arriba`);
            frames.forEach(({ image }) => {
                image.style.objectPosition = `${x}% ${y}%`;
            });
        };

        const clamp = (value: number): number => Math.min(1, Math.max(0, value));

        // The dot sits on the visible picture, which is letterboxed inside the stage.
        stage.addEventListener('click', (event) => {
            const box = preview.getBoundingClientRect();
            const scale = Math.min(
                box.width / (preview.naturalWidth || 1),
                box.height / (preview.naturalHeight || 1),
            );
            const width = preview.naturalWidth * scale;
            const height = preview.naturalHeight * scale;
            const left = box.left + (box.width - width) / 2;
            const top = box.top + (box.height - height) / 2;
            focal = {
                x: clamp((event.clientX - left) / (width || 1)),
                y: clamp((event.clientY - top) / (height || 1)),
            };
            showFocal();
        });
        stage.addEventListener('keydown', (event) => {
            const step = event.shiftKey ? 0.1 : 0.05;
            const moves: Record<string, [number, number]> = {
                ArrowLeft: [-step, 0],
                ArrowRight: [step, 0],
                ArrowUp: [0, -step],
                ArrowDown: [0, step],
            };
            const move = moves[event.key];

            if (move) {
                event.preventDefault();
                focal = { x: clamp(focal.x + move[0]), y: clamp(focal.y + move[1]) };
                showFocal();
            }
        });

        const reset = (): void => {
            chosen = null;
            focal = { x: 0.5, y: 0.5 };
            URL.revokeObjectURL(previewUrl);
            pick.hidden = true;
            upload.hidden = false;
            file.value = '';
        };

        sheet.dialog.addEventListener('close', () => {
            URL.revokeObjectURL(previewUrl);
            onClose?.();
        });
        upload.addEventListener('click', () => file.click());
        other.addEventListener('click', () => {
            reset();
            file.click();
        });

        file.addEventListener('change', async () => {
            const picked = file.files?.[0];
            error.textContent = '';

            if (!picked) {
                return;
            }

            upload.disabled = true;
            chosen = await shrink(picked);
            upload.disabled = false;
            previewUrl = URL.createObjectURL(chosen);
            preview.src = previewUrl;
            frames.forEach(({ image }) => {
                image.src = previewUrl;
            });
            focal = { x: 0.5, y: 0.5 };
            showFocal();
            pick.hidden = false;
            upload.hidden = true;
            alt.focus();
        });

        use.addEventListener('click', async () => {
            if (!chosen) {
                return;
            }

            use.disabled = true;
            other.disabled = true;
            use.textContent = 'Subiendo foto…';
            error.textContent = '';

            try {
                const photo = await uploadPhoto(
                    config,
                    chosen,
                    alt.value.trim(),
                    focal,
                );
                photo.used = true;
                library = [photo, ...(library ?? []).filter((item) => item.id !== photo.id)];
                onChoose(photo);
                sheet.close();
                toast('Foto cambiada. Tus clientes la ven cuando publiques.');
            } catch (failure) {
                error.textContent =
                    failure instanceof Error
                        ? failure.message
                        : 'No se pudo subir la foto.';
                use.disabled = false;
                other.disabled = false;
                use.textContent = 'Usar esta foto';
            }
        });

        const renderLibrary = (): void => {
            grid.replaceChildren();

            if (!library) {
                return;
            }

            libStatus.textContent =
                library.length === 0
                    ? 'Todavía no hay fotos. Subí la primera.'
                    : '';

            library.forEach((photo) => grid.append(libraryCell(photo)));
        };

        const libraryCell = (photo: Photo): HTMLElement => {
            const cell = el('div', { class: 'vx-lib-cell' });
            const item = el(
                'button',
                {
                    class: 'vx-lib-item',
                    type: 'button',
                    'aria-pressed': String(String(photo.id) === current),
                },
                el('img', {
                    src: photo.thumb ?? photo.url,
                    alt: photo.alt || 'Foto sin descripción',
                    loading: 'lazy',
                }),
            );
            item.addEventListener('click', () => {
                photo.used = true;
                onChoose(photo);
                sheet.close();
            });
            cell.append(item);

            if (photo.used) {
                return cell;
            }

            const remove = el(
                'button',
                { class: 'vx-lib-remove', type: 'button' },
                icon(ICONS.trash),
            );
            remove.setAttribute(
                'aria-label',
                `Borrar foto${photo.alt ? `: ${photo.alt}` : ''}`,
            );
            remove.addEventListener('click', () => askDelete(cell, photo));
            cell.append(remove);

            return cell;
        };

        // The confirmation lives inside the photo's own cell: no browser dialog.
        const askDelete = (cell: HTMLElement, photo: Photo): void => {
            const cancel = el('button', { class: 'vx-btn', type: 'button' }, 'No');
            const confirm = el(
                'button',
                { class: 'vx-btn vx-btn-danger', type: 'button' },
                'Borrar',
            );
            const ask = el(
                'div',
                { class: 'vx-lib-ask', role: 'group', 'aria-label': '¿Borrar esta foto?' },
                el('p', {}, '¿Borrar esta foto?'),
                el('div', { class: 'vx-lib-ask-row' }, cancel, confirm),
            );
            const original = Array.from(cell.childNodes);
            cell.replaceChildren(ask);
            cancel.focus();

            cancel.addEventListener('click', () => {
                cell.replaceChildren(...original);
                cell.querySelector<HTMLElement>('.vx-lib-remove')?.focus();
            });
            confirm.addEventListener('click', async () => {
                cancel.disabled = true;
                confirm.disabled = true;
                confirm.textContent = 'Borrando…';

                try {
                    await deletePhoto(config, photo.id);
                    library = (library ?? []).filter((item) => item.id !== photo.id);
                    renderLibrary();
                    toast('Foto borrada.');
                } catch (failure) {
                    cell.replaceChildren(...original);
                    libStatus.textContent =
                        failure instanceof Error
                            ? failure.message
                            : 'No se pudo borrar la foto.';
                }
            });
        };

        const loadLibrary = async (): Promise<void> => {
            libStatus.textContent = 'Cargando fotos…';

            try {
                const response = await fetch(config.urls.media, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });

                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                library = ((await response.json()) as { media: Photo[] }).media;
                renderLibrary();
            } catch {
                const retry = el(
                    'button',
                    { class: 'vx-btn', type: 'button' },
                    'Probar otra vez',
                );
                retry.addEventListener('click', () => void loadLibrary());
                libStatus.replaceChildren(
                    'No se pudieron cargar las fotos. ',
                    retry,
                );
            }
        };

        if (library) {
            renderLibrary();
        } else {
            void loadLibrary();
        }
    }

    function apply(key: string, photo: Photo): void {
        saver.queue(key, String(photo.id));
        const target = targetFor(key);

        if (!target) {
            return;
        }

        if (target instanceof HTMLImageElement) {
            target.removeAttribute('srcset');
            target.src = photo.url;
            target.alt = photo.alt;
            target.style.objectPosition = photo.position ?? '';

            return;
        }

        // An empty spot (placeholder) becomes a real photo.
        const image = el('img', {
            src: photo.url,
            alt: photo.alt,
            'data-edit-media': key,
            'data-edit-label': target.dataset.editLabel,
        });
        image.style.objectPosition = photo.position ?? '';

        if (!target.closest('.hero')) {
            image.addEventListener('click', () => {
                if (!previewing()) {
                    changePhoto(key, target.dataset.editLabel ?? 'Foto');
                }
            });
        }

        target.replaceWith(image);
    }

    // ---- Icons ------------------------------------------------------------------
    const choices = document.getElementById(
        'vx-icons',
    ) as HTMLTemplateElement | null;

    const bindIcons = (root: ParentNode): void =>
        root
            .querySelectorAll<SVGSVGElement>('[data-edit-icon]')
            .forEach((svg) => {
                const key = svg.dataset.editIcon ?? '';
                saver.know(key, svg.dataset.editValue ?? '');
                svg.removeAttribute('aria-hidden');
                svg.setAttribute('role', 'button');
                svg.setAttribute('tabindex', '0');
                svg.setAttribute(
                    'aria-label',
                    `Cambiar ${(svg.dataset.editLabel ?? 'ícono').toLowerCase()}`,
                );

                const open = (): void => {
                    if (!previewing() && choices) {
                        openIcons(svg, key);
                    }
                };
                svg.addEventListener('click', open);
                svg.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        open();
                    }
                });
            });

    function openIcons(svg: SVGSVGElement, key: string): void {
        const grid = el('div', { class: 'vx-icons' });
        grid.append(choices!.content.cloneNode(true));
        const current = saver.current(key);
        const sheet = openSheet({
            title: 'Elegí un ícono',
            subtitle: svg.dataset.editLabel,
            content: [grid],
        });

        grid.querySelectorAll<HTMLButtonElement>('[data-icon]').forEach(
            (button) => {
                const name = button.dataset.icon ?? '';
                button.setAttribute('aria-pressed', String(name === current));

                if (name === current) {
                    button.focus();
                }

                button.addEventListener('click', () => {
                    const shape = button.querySelector('svg');

                    if (shape) {
                        svg.replaceChildren(
                            ...Array.from(shape.cloneNode(true).childNodes),
                        );
                    }

                    saver.queue(key, name);
                    sheet.close();
                });
            },
        );
    }

    bindPhotos(document);
    bindIcons(document);

    return {
        bind: (root) => {
            bindPhotos(root);
            bindIcons(root);
        },
        pickPhoto: (label) =>
            new Promise((resolve) => {
                let chosen: Photo | null = null;
                openPhotos(
                    label,
                    '',
                    (photo) => {
                        chosen = photo;
                    },
                    () => resolve(chosen),
                );
            }),
    };
}

/**
 * Phone photos are large. They are shrunk in the browser (longest side 2400 px, JPEG) so
 * they upload fast on mobile data and stay under the server limit. If the browser cannot
 * read the file, it goes as is and the server explains what is wrong.
 */
async function shrink(file: File): Promise<Blob> {
    try {
        const bitmap = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const scale = Math.min(
            1,
            MAX_SIDE / Math.max(bitmap.width, bitmap.height),
        );

        if (scale === 1 && file.size < 1_500_000) {
            bitmap.close();

            return file;
        }

        const canvas = document.createElement('canvas');
        canvas.width = Math.round(bitmap.width * scale);
        canvas.height = Math.round(bitmap.height * scale);
        const context = canvas.getContext('2d');

        if (!context) {
            bitmap.close();

            return file;
        }

        context.fillStyle = '#fff';
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
        bitmap.close();

        const blob = await new Promise<Blob | null>((resolve) =>
            canvas.toBlob(resolve, 'image/jpeg', 0.85),
        );

        return blob ?? file;
    } catch {
        return file;
    }
}

async function deletePhoto(config: EditorConfig, id: number): Promise<void> {
    let response: Response;

    try {
        response = await fetch(
            config.urls.mediaDestroy.replace('__ID__', String(id)),
            {
                method: 'DELETE',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            },
        );
    } catch {
        throw new Error('No hay conexión. Probá otra vez cuando tengas señal.');
    }

    if (!response.ok) {
        const data = (await response.json().catch(() => ({}))) as {
            message?: string;
        };

        throw new Error(
            response.status === 422 && data.message
                ? data.message
                : 'No se pudo borrar la foto. Probá otra vez.',
        );
    }
}

async function uploadPhoto(
    config: EditorConfig,
    photo: Blob,
    alt: string,
    focal: Focal,
): Promise<Photo> {
    const body = new FormData();
    const name = photo instanceof File ? photo.name : 'foto.jpg';
    body.append('photo', photo, name);
    body.append('alt', alt);
    body.append('focal_x', focal.x.toFixed(4));
    body.append('focal_y', focal.y.toFixed(4));

    // Its colours travel with it, for "De tus fotos" in the "Diseño" panel.
    const palette = await readPalette(photo);

    if (palette) {
        body.append('palette', JSON.stringify(palette));
    }

    let response: Response;

    try {
        response = await fetch(config.urls.media, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': config.csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body,
        });
    } catch {
        throw new Error('No hay conexión. Probá otra vez cuando tengas señal.');
    }

    const data = (await response.json().catch(() => ({}))) as {
        media?: Photo;
        message?: string;
        errors?: Record<string, string[]>;
    };

    if (response.status === 413) {
        throw new Error(
            'La foto pesa más de 8 MB. Probá con otra o tomala de nuevo.',
        );
    }

    if (!response.ok || !data.media) {
        throw new Error(
            data.errors?.photo?.[0] ??
                data.errors?.alt?.[0] ??
                'No se pudo subir la foto. Probá otra vez.',
        );
    }

    return data.media;
}
