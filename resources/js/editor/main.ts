// In-place editor of a landing (`/{tienda}?edit=1`). Loaded only for an owner with the
// manage permission: the page is rendered from the draft and editable texts carry data-edit.
import { initCatalog } from './catalog';
import { initDesign } from './design';
import { openHistory, restoredNotice } from './history';
import { initMedia } from './media';
import { initSections } from './sections';
import { Saver, request } from './saver';
import type { SaveStatus } from './saver';
import {
    changesLabel,
    charCount,
    counterState,
    fit,
    normalize,
} from './text-rules';
import type { DraftState, EditorConfig } from './types';
import { ICONS, confirmDialog, el, icon, toast } from './ui';

const configNode = document.getElementById('vx-config');

if (configNode?.textContent) {
    start(JSON.parse(configNode.textContent) as EditorConfig);
}

function start(config: EditorConfig): void {
    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;
    let state: DraftState = config.state;
    let saveStatus: SaveStatus = { kind: 'idle' };
    let savedTimer: number | undefined;

    document.body.classList.add('vx-editing');

    // ---- Bottom bar -------------------------------------------------------------
    const status = el('p', {
        class: 'vx-status',
        role: 'status',
        'aria-live': 'polite',
    });
    const exit = el(
        'a',
        { class: 'vx-exit', href: config.publicUrl },
        icon(ICONS.close),
        el('span', {}, 'Salir'),
    );
    exit.setAttribute('aria-label', 'Salir del modo edición');
    const designButton = el(
        'button',
        { class: 'vx-btn vx-btn-tile', type: 'button' },
        icon(ICONS.palette),
        el('span', {}, 'Diseño'),
    );
    const preview = el(
        'button',
        { class: 'vx-btn vx-btn-tile', type: 'button' },
        icon(ICONS.eye),
        el('span', {}, 'Vista previa'),
    );
    const publish = el(
        'button',
        { class: 'vx-btn vx-btn-primary', type: 'button' },
        icon(ICONS.send),
        el('span', {}, 'Publicar'),
    );
    const moreMenu = el(
        'div',
        { class: 'vx-menu', id: 'vx-more-menu', hidden: true },
        el(
            'button',
            { class: 'vx-menu-item', type: 'button', 'data-action': 'history' },
            'Historial',
        ),
        el(
            'button',
            { class: 'vx-menu-item', type: 'button', 'data-action': 'discard' },
            'Descartar cambios',
        ),
    );
    const more = el(
        'button',
        {
            class: 'vx-btn vx-btn-icon',
            type: 'button',
            'aria-expanded': 'false',
            'aria-controls': 'vx-more-menu',
            'aria-label': 'Más opciones',
        },
        icon(ICONS.more),
    );
    const dock = el(
        'div',
        { class: 'vx-ui vx-dock', role: 'region', 'aria-label': 'Edición' },
        el('div', { class: 'vx-dock-info' }, exit, status),
        el(
            'div',
            { class: 'vx-dock-actions' },
            designButton,
            preview,
            publish,
            el('div', { class: 'vx-more' }, more, moreMenu),
        ),
    );
    const resume = el(
        'button',
        { class: 'vx-ui vx-exit-preview', type: 'button' },
        icon(ICONS.pencil),
        el('span', {}, 'Seguir editando'),
    );
    document.body.append(dock, resume);

    const renderStatus = (): void => {
        const pending = saver.hasPending();
        let kind = state.count > 0 ? 'draft' : 'ok';
        let text = changesLabel(state.count);

        if (saveStatus.kind === 'saving') {
            [kind, text] = ['busy', 'Guardando…'];
        } else if (saveStatus.kind === 'offline') {
            [kind, text] = ['error', 'Sin conexión, reintentando…'];
        } else if (saveStatus.kind === 'error') {
            [kind, text] = ['error', saveStatus.message];
        } else if (saveStatus.kind === 'saved' && !pending) {
            [kind, text] = ['ok', 'Guardado ✓'];
        }

        status.dataset.kind = kind;
        status.textContent = text;
    };

    const saver = new Saver(config, {
        status: (next) => {
            saveStatus = next;
            window.clearTimeout(savedTimer);

            if (next.kind === 'saved') {
                savedTimer = window.setTimeout(() => {
                    saveStatus = { kind: 'idle' };
                    renderStatus();
                }, 1800);
            }

            renderStatus();
        },
        state: (next) => {
            state = next;
            renderStatus();
        },
        fieldError: (key, message) => {
            const field = fields.get(key);

            if (field) {
                showError(field, message);
            } else {
                toast(message);
            }
        },
        conflict: (message) =>
            toast(message, {
                label: 'Recargar',
                onClick: () => window.location.reload(),
            }),
    });

    // ---- Editable texts ---------------------------------------------------------
    const fields = new Map<string, HTMLElement>();
    const counter = el('div', { class: 'vx-ui vx-counter', hidden: true });
    counter.setAttribute('aria-hidden', 'true');
    document.body.append(counter);

    const bindTexts = (root: ParentNode): void =>
        root.querySelectorAll<HTMLElement>('[data-edit]').forEach((field) => {
            const key = field.dataset.edit ?? '';
            fields.set(key, field);
            saver.know(key, field.dataset.editValue ?? '');
            field.setAttribute('role', 'textbox');
            field.setAttribute(
                'aria-label',
                field.dataset.editLabel ?? 'Texto',
            );

            if (field.dataset.editMultiline !== undefined) {
                field.setAttribute('aria-multiline', 'true');
            }

            setEditable(field, true);
            bindField(field, key);
        });

    bindTexts(document);

    function setEditable(field: HTMLElement, on: boolean): void {
        if (!on) {
            field.contentEditable = 'false';
            field.removeAttribute('tabindex');

            return;
        }

        field.contentEditable = 'plaintext-only';

        // Browsers without plaintext-only fall back to a plain editable box; paste is
        // still reduced to text below.
        if (field.contentEditable !== 'plaintext-only') {
            field.contentEditable = 'true';
        }

        field.tabIndex = 0;
    }

    function readText(field: HTMLElement): string {
        return normalize(
            field.innerText,
            field.dataset.editMultiline !== undefined,
        );
    }

    function bindField(field: HTMLElement, key: string): void {
        const max = Number(field.dataset.editMax ?? '0');
        const multiline = field.dataset.editMultiline !== undefined;
        let startText = '';
        let startValue = '';
        let timer: number | undefined;

        const commit = (final: boolean): void => {
            window.clearTimeout(timer);
            const value = readText(field);

            if (field.innerText === startText && !final) {
                return;
            }

            if (
                field.innerText === startText &&
                saver.current(key) === startValue
            ) {
                return;
            }

            if (field.dataset.editRequired !== undefined && value === '') {
                if (final) {
                    field.textContent = saver.current(key) || startText;
                    showError(
                        field,
                        'Este texto no puede quedar vacío. Dejamos el anterior.',
                    );
                }

                return;
            }

            clearError(field);
            saver.queue(key, value);
        };

        // The template leaves spaces around the text; they would show while editing
        // and make every focus rewrite the field.
        trimEdges(field);

        field.addEventListener('focus', () => {
            const raw = saver.current(key);

            // Show the stored text (without the [PENDIENTE] styling) while editing.
            // Rewriting the field drops the caret the click placed, so only do it when
            // the text really differs, and then put the caret at the end.
            if (raw !== '' && field.textContent !== raw) {
                field.textContent = raw;
                caretToEnd(field);
            }

            startText = field.innerText;
            startValue = raw;
            field.classList.add('vx-active');
            updateCounter(field, max);
            keepVisible(field);
        });

        field.addEventListener('blur', () => {
            field.classList.remove('vx-active');
            counter.hidden = true;
            commit(true);
        });

        field.addEventListener('input', () => {
            updateCounter(field, max);
            window.clearTimeout(timer);
            timer = window.setTimeout(() => commit(false), 800);
        });

        field.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                window.clearTimeout(timer);
                field.textContent = startText;

                if (saver.current(key) !== startValue) {
                    saver.queue(key, startValue);
                }

                clearError(field);
                field.blur();
            } else if (event.key === 'Enter' && !multiline) {
                event.preventDefault();
                field.blur();
            }
        });

        // Hard limit: nothing is typed past the maximum.
        field.addEventListener('beforeinput', (event) => {
            if (
                !event.inputType.startsWith('insert') ||
                event.inputType === 'insertFromPaste'
            ) {
                return;
            }

            const added =
                event.data ??
                (event.inputType === 'insertParagraph' ||
                event.inputType === 'insertLineBreak'
                    ? '\n'
                    : '');

            if (
                charCount(field.innerText) -
                    selectedLength(field) +
                    charCount(added) >
                max
            ) {
                event.preventDefault();
                bump(field);
            }
        });

        field.addEventListener('paste', (event) => {
            event.preventDefault();
            const pasted = normalize(
                event.clipboardData?.getData('text/plain') ?? '',
                multiline,
            );
            const room =
                max - charCount(field.innerText) + selectedLength(field);
            const text = fit(pasted, room);

            if (text.length < pasted.length) {
                bump(field);
            }

            if (text !== '') {
                document.execCommand('insertText', false, text);
            }
        });

        field.addEventListener('drop', (event) => event.preventDefault());
    }

    function selectedLength(field: HTMLElement): number {
        const selection = window.getSelection();

        if (
            !selection ||
            selection.rangeCount === 0 ||
            !field.contains(selection.anchorNode)
        ) {
            return 0;
        }

        return charCount(selection.toString());
    }

    function updateCounter(field: HTMLElement, max: number): void {
        const count = charCount(field.innerText.replace(/\n$/, ''));
        const level = counterState(count, max);
        counter.hidden = level === 'hidden';

        if (counter.hidden) {
            return;
        }

        counter.dataset.state = level;
        counter.textContent = `${count}/${max}`;
        const box = field.getBoundingClientRect();
        counter.style.top = `${box.bottom + window.scrollY + 8}px`;
        counter.style.left = `${Math.max(8, Math.min(box.right + window.scrollX - 72, window.innerWidth - 88))}px`;
    }

    function bump(field: HTMLElement): void {
        if (reduceMotion) {
            return;
        }

        field.classList.remove('vx-shake');
        void field.offsetWidth;
        field.classList.add('vx-shake');
    }

    // The phone keyboard must not cover the text being edited.
    function trimEdges(field: HTMLElement): void {
        const first = field.firstChild;
        const last = field.lastChild;

        if (first?.nodeType === Node.TEXT_NODE) {
            first.textContent = (first.textContent ?? '').trimStart();
        }

        if (last?.nodeType === Node.TEXT_NODE) {
            last.textContent = (last.textContent ?? '').trimEnd();
        }

        // An empty field must match :empty so its "✎ label" hint shows.
        if (field.textContent === '' && !field.querySelector('br')) {
            field.replaceChildren();
        }
    }

    function caretToEnd(field: HTMLElement): void {
        const selection = window.getSelection();

        if (!selection) {
            return;
        }

        const range = document.createRange();
        range.selectNodeContents(field);
        range.collapse(false);
        selection.removeAllRanges();
        selection.addRange(range);
    }

    function keepVisible(field: HTMLElement): void {
        const center = (): void =>
            field.scrollIntoView({
                block: 'center',
                behavior: reduceMotion ? 'auto' : 'smooth',
            });
        window.setTimeout(center, 300);
        const viewport = window.visualViewport;

        if (viewport) {
            const onResize = (): void => {
                if (document.activeElement === field) {
                    center();
                }
            };
            viewport.addEventListener('resize', onResize);
            field.addEventListener(
                'blur',
                () => viewport.removeEventListener('resize', onResize),
                { once: true },
            );
        }
    }

    function showError(field: HTMLElement, message: string): void {
        const id = `vx-err-${(field.dataset.edit ?? '').replace(/[^a-z0-9]/gi, '-')}`;
        document.getElementById(id)?.remove();
        const bubble = el(
            'div',
            { class: 'vx-ui vx-field-error', id, role: 'alert' },
            message,
        );
        const box = field.getBoundingClientRect();
        bubble.style.top = `${box.bottom + window.scrollY + 8}px`;
        bubble.style.left = `${Math.max(8, box.left + window.scrollX)}px`;
        document.body.append(bubble);
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('aria-describedby', id);
        window.setTimeout(() => clearError(field), 6000);
    }

    function clearError(field: HTMLElement): void {
        const id = field.getAttribute('aria-describedby');

        if (id) {
            document.getElementById(id)?.remove();
        }

        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
    }

    const media = initMedia(config, saver);
    const setState = (next: DraftState): void => {
        state = next;
        renderStatus();
    };
    initSections(config, saver, media, {
        bind: (root) => {
            bindTexts(root);
            media.bind(root);
        },
        state: setState,
    });
    initCatalog(config, saver, media, setState);
    const design = initDesign(config, { state: setState });
    designButton.addEventListener('click', () => design.open());

    // ---- Links: the page stays put while editing ----------------------------------
    let linkHintAt = 0;
    document.addEventListener(
        'click',
        (event) => {
            const link = (event.target as Element).closest('a');

            if (!link || link.closest('.vx-ui')) {
                return;
            }

            const hash = link.getAttribute('href')?.startsWith('#') ?? false;

            if (hash && !(event.target as Element).closest('[data-edit]')) {
                return;
            }

            event.preventDefault();

            // Links between pages being edited (catalog chips, pages) keep working.
            if (link.closest('[data-vx-nav]')) {
                void saver
                    .drain()
                    .then(() => window.location.assign(link.href));

                return;
            }

            if (
                !(event.target as Element).closest('[data-edit]') &&
                !(event.target as Element).closest('[data-vx-product]') &&
                Date.now() - linkHintAt > 4000
            ) {
                linkHintAt = Date.now();
                toast(
                    'Los enlaces no se abren mientras editás. Usá «Vista previa» para ver la página.',
                );
            }
        },
        true,
    );

    // ---- Preview ----------------------------------------------------------------
    const setPreview = (on: boolean): void => {
        document.body.classList.toggle('vx-preview', on);
        fields.forEach((field) => setEditable(field, !on));
        (on ? resume : preview).focus();
    };
    preview.addEventListener('click', () => setPreview(true));
    resume.addEventListener('click', () => setPreview(false));
    document.addEventListener('keydown', (event) => {
        if (
            event.key === 'Escape' &&
            document.body.classList.contains('vx-preview')
        ) {
            setPreview(false);
        }
    });

    // ---- More menu: discard -----------------------------------------------------
    const openMenu = (on: boolean): void => {
        moreMenu.hidden = !on;
        more.setAttribute('aria-expanded', String(on));

        if (on) {
            moreMenu.querySelector<HTMLElement>('button')?.focus();
        }
    };
    more.addEventListener('click', () => openMenu(moreMenu.hidden));
    document.addEventListener('pointerdown', (event) => {
        if (
            !moreMenu.hidden &&
            !(event.target as Element).closest('.vx-more')
        ) {
            openMenu(false);
        }
    });
    moreMenu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            openMenu(false);
            more.focus();
        }
    });

    moreMenu
        .querySelector('[data-action="history"]')
        ?.addEventListener('click', () => {
            openMenu(false);
            openHistory(
                config,
                saver,
                () => state.count > 0 || saver.hasPending(),
            );
        });

    moreMenu
        .querySelector('[data-action="discard"]')
        ?.addEventListener('click', async () => {
            openMenu(false);
            await saver.drain();

            if (state.count === 0 && !saver.hasPending()) {
                toast('No hay cambios sin publicar.');

                return;
            }

            const ok = await confirmDialog({
                title: '¿Descartar todos los cambios sin publicar?',
                body: [
                    el(
                        'p',
                        {},
                        'La página vuelve a quedar como la ven tus clientes. Esto no se puede deshacer.',
                    ),
                ],
                confirm: 'Sí, descartar',
                cancel: 'Seguir editando',
                danger: true,
            });

            if (!ok) {
                return;
            }

            saver.forget();

            try {
                const response = await request(
                    config,
                    'POST',
                    config.urls.discard,
                );

                if (!response.ok) {
                    throw new Error(String(response.status));
                }

                window.location.reload();
            } catch {
                toast(
                    'No se pudieron descartar los cambios. Revisá la conexión y probá otra vez.',
                );
            }
        });

    // ---- Publish ----------------------------------------------------------------
    publish.addEventListener('click', async () => {
        if (!(await saver.drain())) {
            toast(
                'Todavía hay cambios sin guardar. Esperá a que vuelva la conexión para publicar.',
            );

            return;
        }

        if (state.count === 0) {
            toast(
                'No hay cambios para publicar. Tus clientes ya ven esta versión.',
            );

            return;
        }

        const ok = await confirmDialog({
            title: '¿Publicar los cambios?',
            body: [
                el('p', {}, 'Vas a publicar:'),
                el(
                    'ul',
                    { class: 'vx-list' },
                    ...state.changes.map((change) => el('li', {}, change)),
                ),
            ],
            confirm: 'Publicar ahora',
            cancel: 'Seguir editando',
        });

        if (!ok) {
            return;
        }

        publish.disabled = true;

        try {
            const response = await request(config, 'POST', config.urls.publish);

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            state = ((await response.json()) as { state: DraftState }).state;
            renderStatus();
            toast('Listo, tus clientes ya lo ven.', {
                label: 'Ver sitio',
                href: config.publicUrl,
            });
        } catch {
            toast('No se pudo publicar. Revisá la conexión y probá otra vez.');
        } finally {
            publish.disabled = false;
        }
    });

    // ---- Leaving ----------------------------------------------------------------
    window.addEventListener('beforeunload', (event) => {
        if (saver.hasPending()) {
            event.preventDefault();
        }
    });

    // Edits that never reached the server (closed tab, no signal) come back and are sent.
    const restored = saver.restore();
    restored.forEach((item) => {
        const field = fields.get(item.key);

        if (field) {
            field.textContent = item.value;
        }
    });

    renderStatus();
    const restoredVersion = restoredNotice();

    if (restoredVersion) {
        toast(restoredVersion);
    } else if (restored.length > 0) {
        toast('Recuperamos cambios que no se habían guardado.');
    } else if (!seenHint()) {
        toast(
            'Tocá cualquier texto para cambiarlo. Nada se ve para tus clientes hasta que toques «Publicar».',
        );
    }
}

function seenHint(): boolean {
    try {
        if (localStorage.getItem('vx-hint-seen')) {
            return true;
        }

        localStorage.setItem('vx-hint-seen', '1');
    } catch {
        // Storage blocked: show the hint every time.
    }

    return false;
}
