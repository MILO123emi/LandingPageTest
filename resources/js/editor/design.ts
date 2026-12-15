// "Diseño" panel: colours, letters, cover gradient and cover light. It sits beside the page
// (bottom sheet on phones) without a backdrop, so the owner sees every change on her own page.
// Each tap saves to the draft; the server answers with the CSS tokens and the page repaints.
import { accentsRead, isHex, makeReadable, readableMain } from './color';
import { readPalette } from './photo-colors';
import { COVER_EVENT, request } from './saver';
import type {
    CoverPhoto,
    CoverUpdate,
    DesignChoice,
    DraftState,
    EditorConfig,
} from './types';
import { el, toast } from './ui';

type Changes = Partial<DesignChoice>;

const HARD_TO_READ =
    'Este color hace que el texto sea difícil de leer. Tocá «Ajustar automáticamente» o elegí uno más oscuro.';

export function initDesign(
    config: EditorConfig,
    hooks: { state: (state: DraftState) => void },
): { open: () => void } {
    const options = config.design;
    let choice: DesignChoice = { ...options.choice };
    let queue: Promise<void> = Promise.resolve();
    let opener: HTMLElement | null = null;
    let applied: Record<string, string> = {};
    let cover: CoverPhoto | null = options.cover;
    let reading: Promise<void> | null = null;
    const reduceMotion = window.matchMedia(
        '(prefers-reduced-motion: reduce)',
    ).matches;
    const root = document.documentElement;
    const heroSrc =
        document.querySelector<HTMLImageElement>('.hero-media img')
            ?.currentSrc ?? '';

    // ---- Building blocks -------------------------------------------------------
    const choiceButton = (
        key: keyof DesignChoice,
        value: string,
        label: string,
        ...children: Node[]
    ): HTMLButtonElement => {
        const button = el(
            'button',
            {
                class: 'vx-choice',
                type: 'button',
                'aria-pressed': 'false',
                'data-key': key,
                'data-value': value,
            },
            ...children,
            el('span', { class: 'vx-choice-label' }, label),
        );
        button.addEventListener('click', () => {
            if (key === 'palette' && value === 'auto') {
                void chooseAuto();
            } else {
                choose({ [key]: value });
            }
        });

        return button;
    };

    const group = (
        id: string,
        title: string,
        help: string,
        ...content: Node[]
    ): HTMLElement =>
        el(
            'section',
            {
                class: 'vx-group',
                role: 'group',
                'aria-labelledby': `vx-design-${id}`,
            },
            el('h3', { id: `vx-design-${id}` }, title),
            el('p', { class: 'vx-help' }, help),
            ...content,
        );

    const photo = (css: string, filter = 'none'): HTMLElement => {
        const preview = el('span', {
            class: 'vx-photo',
            'aria-hidden': 'true',
        });
        preview.style.setProperty(
            '--vx-photo-img',
            heroSrc
                ? `url("${heroSrc.replace(/"/g, '%22')}")`
                : 'linear-gradient(135deg, var(--primary), var(--ink))',
        );
        preview.style.setProperty('--vx-photo-grad', css);
        preview.style.setProperty('--vx-photo-filter', filter);
        preview.append(el('b', {}, 'Título'));

        return preview;
    };

    // ---- Colours ---------------------------------------------------------------
    // Four dots; "De tus fotos" shows the cover photo itself until its colours are known.
    const paintSwatch = (
        swatch: HTMLElement,
        colors: string[] | null,
    ): void => {
        swatch.replaceChildren();
        swatch.classList.toggle('vx-swatch-photo', colors === null);

        if (colors === null) {
            swatch.style.setProperty(
                '--vx-photo-img',
                cover ? `url("${cover.url.replace(/"/g, '%22')}")` : 'none',
            );

            return;
        }

        colors.forEach((color) => {
            const dot = el('i');
            dot.style.setProperty('background', color);
            swatch.append(dot);
        });
    };

    let autoSwatch: HTMLElement | null = null;
    const palettes = el(
        'div',
        { class: 'vx-swatches' },
        ...options.palettes.map((palette) => {
            const swatch = el('span', {
                class: 'vx-swatch',
                'aria-hidden': 'true',
            });
            paintSwatch(swatch, palette.swatch);

            if (palette.key === 'auto') {
                autoSwatch = swatch;
            }

            return choiceButton('palette', palette.key, palette.label, swatch);
        }),
    );

    // ---- Tu paleta: the owner's own palette, saved and listed with the others ----------
    // Three pickers; backgrounds and text still come from the main colour on the server.
    const PREVIEW = ['--primary', '--accent', '--accent-2'] as const;
    let customButton = palettes.querySelector<HTMLButtonElement>(
        '[data-value="custom"]',
    );

    const colorField = (
        id: string,
        label: string,
        help: string,
    ): { field: HTMLElement; input: HTMLInputElement } => {
        const input = el('input', {
            type: 'color',
            id,
            class: 'vx-picker',
            'aria-describedby': `${id}-help`,
        });
        const field = el(
            'div',
            { class: 'vx-custom-color' },
            el('label', { for: id, class: 'vx-label' }, label),
            el('span', { class: 'vx-help', id: `${id}-help` }, help),
            input,
        );

        return { field, input };
    };

    const main = colorField(
        'vx-custom-primary',
        'Principal',
        'Botones y títulos.',
    );
    const accent = colorField('vx-custom-accent', 'Acento', 'Fondo del lema.');
    const second = colorField(
        'vx-custom-accent2',
        'Segundo acento',
        'Notas pequeñas.',
    );
    const name = el('input', {
        type: 'text',
        id: 'vx-custom-name',
        maxlength: '24',
        autocomplete: 'off',
    });
    const warn = el('p', {
        class: 'vx-warn',
        id: 'vx-custom-warn',
        role: 'status',
        hidden: true,
    });
    const fix = el(
        'button',
        { class: 'vx-btn', type: 'button', hidden: true },
        'Ajustar automáticamente',
    );
    const saveCustom = el(
        'button',
        { class: 'vx-btn vx-btn-primary', type: 'button' },
        'Guardar paleta',
    );
    const cancelCustom = el(
        'button',
        { class: 'vx-btn', type: 'button' },
        'Cancelar',
    );
    const form = el(
        'div',
        { class: 'vx-manual vx-custom', id: 'vx-custom-form', hidden: true },
        main.field,
        accent.field,
        second.field,
        el(
            'div',
            { class: 'vx-field' },
            el(
                'label',
                { for: 'vx-custom-name', class: 'vx-label' },
                'Nombre de tu paleta',
            ),
            name,
        ),
        warn,
        fix,
        el('div', { class: 'vx-custom-actions' }, cancelCustom, saveCustom),
    );
    const toggle = el('button', {
        class: 'vx-btn vx-btn-block',
        type: 'button',
        'aria-expanded': 'false',
        'aria-controls': 'vx-custom-form',
    });
    const custom = el('div', { class: 'vx-custom-wrap' }, toggle, form);

    const labelToggle = (): void => {
        toggle.textContent = choice.custom
            ? 'Editar tu paleta'
            : '＋ Crear tu paleta';
    };

    const fillForm = (): void => {
        const saved = choice.custom;
        main.input.value = (saved?.primary ?? token('--primary')).toLowerCase();
        accent.input.value = (saved?.accent ?? token('--accent')).toLowerCase();
        second.input.value = (
            saved?.accent_2 ?? token('--accent-2')
        ).toLowerCase();
        name.value = saved?.name ?? 'Mi paleta';
    };

    /** Live notice; returns false when the main colour cannot be saved. */
    const checkCustom = (): boolean => {
        const mainOk = readableMain(main.input.value);
        const message = !mainOk
            ? HARD_TO_READ
            : accentsRead(
                    main.input.value,
                    accent.input.value,
                    second.input.value,
                )
              ? ''
              : 'Con estos colores el lema se leería poco. Al guardar ajustamos un poco los acentos para que se lea bien.';
        warn.textContent = message;
        warn.hidden = message === '';
        fix.hidden = mainOk;
        saveCustom.disabled = !mainOk;

        return mainOk;
    };

    const previewCustom = (): void => {
        checkCustom();
        root.style.setProperty('--primary', main.input.value);
        root.style.setProperty('--accent', accent.input.value);
        root.style.setProperty('--accent-2', second.input.value);
    };

    /** Puts back the colours the server last painted. */
    const unpreview = (): void => {
        PREVIEW.forEach((prop) => {
            if (applied[prop]) {
                root.style.setProperty(prop, applied[prop]);
            } else {
                root.style.removeProperty(prop);
            }
        });
    };

    const showForm = (on: boolean): void => {
        form.hidden = !on;
        toggle.setAttribute('aria-expanded', String(on));

        if (on) {
            fillForm();
            checkCustom();
            main.input.focus();
        }
    };

    toggle.addEventListener('click', () => showForm(form.hidden));
    [main.input, accent.input, second.input].forEach((input) =>
        input.addEventListener('input', previewCustom),
    );
    fix.addEventListener('click', () => {
        main.input.value = makeReadable(main.input.value).toLowerCase();
        previewCustom();
        main.input.focus();
    });
    cancelCustom.addEventListener('click', () => {
        unpreview();
        showForm(false);
        toggle.focus();
    });
    saveCustom.addEventListener('click', () => {
        if (!checkCustom()) {
            return;
        }

        choose({
            palette: 'custom',
            custom: {
                name: name.value.trim() || 'Mi paleta',
                primary: main.input.value.toUpperCase(),
                accent: accent.input.value.toUpperCase(),
                accent_2: second.input.value.toUpperCase(),
            },
        });
        showForm(false);
        // Keeps the panel where it was instead of jumping when the form closes.
        toggle.focus();
    });

    /** After a save: the "Tu paleta" choice shows the stored name and colours. */
    const syncCustom = (
        sent: Changes,
        tokens: Record<string, string>,
    ): void => {
        const saved = choice.custom;
        labelToggle();

        if (!saved) {
            return;
        }

        const swatch = [
            saved.primary,
            saved.accent,
            tokens['--surface'] ?? '#FFFFFF',
            tokens['--ink'] ?? '#000000',
        ];

        if (!customButton) {
            const dots = el('span', {
                class: 'vx-swatch',
                'aria-hidden': 'true',
            });
            customButton = choiceButton('palette', 'custom', saved.name, dots);
            palettes.append(customButton);
        }

        customButton.querySelector('.vx-choice-label')!.textContent =
            saved.name;

        // Only repaint the dots when the tokens are this palette's.
        if (choice.palette === 'custom') {
            paintSwatch(customButton.querySelector('.vx-swatch')!, swatch);
        }

        const picked = sent.custom;

        if (
            picked &&
            (picked.accent !== saved.accent ||
                picked.accent_2 !== saved.accent_2)
        ) {
            toast(
                'Ajustamos un poco los acentos para que el lema se lea bien.',
            );
        }
    };

    labelToggle();

    // ---- Letters, gradient, light ----------------------------------------------
    const fonts = el(
        'div',
        { class: 'vx-fonts' },
        ...options.fonts.map((font) => {
            const sample = el(
                'span',
                { class: 'vx-aa', 'aria-hidden': 'true' },
                'Aa',
            );
            sample.style.setProperty('font-family', font.head);
            sample.style.setProperty('font-weight', String(font.weight));
            const text = el(
                'span',
                { class: 'vx-font-sample', 'aria-hidden': 'true' },
                'Frutas, café y más',
            );
            text.style.setProperty('font-family', font.body);

            return choiceButton('font', font.key, font.label, sample, text);
        }),
    );

    const gradients = el(
        'div',
        { class: 'vx-photos' },
        ...options.gradients.map((gradient) =>
            choiceButton(
                'gradient',
                gradient.key,
                gradient.label,
                photo(gradient.css),
            ),
        ),
    );

    const lights = el(
        'div',
        { class: 'vx-photos vx-photos-4' },
        ...options.lights.map((light) =>
            choiceButton(
                'hero_light',
                light.key,
                light.label,
                photo('var(--hero-overlay)', light.filter),
            ),
        ),
    );

    // ---- Panel -----------------------------------------------------------------
    const done = el('button', { class: 'vx-btn', type: 'button' }, 'Listo');
    const body = el(
        'div',
        { class: 'vx-design-body' },
        group(
            'colors',
            'Colores',
            'Los botones, los títulos y los fondos toman estos colores.',
            palettes,
            custom,
        ),
        group(
            'fonts',
            'Letras',
            'Cada opción junta una letra para títulos y otra para textos.',
            fonts,
        ),
    );

    // The cover options only make sense where there is a cover.
    if (document.querySelector('.hero')) {
        body.append(
            group(
                'gradient',
                'Degradado de la portada',
                'La sombra sobre la foto principal, para que el título se lea.',
                gradients,
                el(
                    'p',
                    { class: 'vx-help vx-split-only' },
                    'Con la portada «Al lado» la foto no lleva sombra. El degradado se ve con «Completa» o «Franja».',
                ),
            ),
            group(
                'light',
                'Luz de la portada',
                'Aclará u oscurecé la foto principal.',
                lights,
            ),
        );
    }

    const panel = el(
        'aside',
        {
            class: 'vx-ui vx-design',
            'aria-labelledby': 'vx-design-title',
            hidden: true,
        },
        el(
            'div',
            { class: 'vx-design-head' },
            el('h2', { id: 'vx-design-title' }, 'Diseño'),
            done,
        ),
        body,
    );
    document.body.append(panel);

    const refresh = (): void => {
        panel.querySelectorAll<HTMLElement>('[data-key]').forEach((node) => {
            const key = node.dataset.key as keyof DesignChoice;
            const on = choice[key] === node.dataset.value;

            if (node instanceof HTMLButtonElement) {
                node.setAttribute('aria-pressed', String(on));
            } else {
                node.classList.toggle('is-on', on);
            }
        });
    };

    const close = (): void => {
        if (panel.hidden) {
            return;
        }

        panel.classList.remove('open');
        document.body.classList.remove('vx-design-open');
        window.setTimeout(() => (panel.hidden = true), reduceMotion ? 0 : 260);
        opener?.focus();
    };

    done.addEventListener('click', close);
    panel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        }
    });

    refresh();

    // ---- Saving ----------------------------------------------------------------
    function choose(changes: Changes): void {
        const before = { ...choice };
        choice = { ...choice, ...changes };

        if (changes.palette && changes.palette !== 'manual') {
            choice.manual = null;
        }

        refresh();

        if (changes.gradient || changes.hero_light) {
            showCover();
        }

        queue = queue.then(() => save(changes, before));
    }

    async function save(changes: Changes, before: DesignChoice): Promise<void> {
        panel.setAttribute('aria-busy', 'true');

        try {
            const response = await request(
                config,
                'PATCH',
                config.urls.theme,
                changes,
            );
            const data = (await response.json().catch(() => ({}))) as {
                tokens?: Record<string, string>;
                choice?: DesignChoice;
                state?: DraftState;
                errors?: Record<string, string[]>;
            };

            if (!response.ok || !data.tokens || !data.choice || !data.state) {
                const first = data.errors
                    ? Object.values(data.errors)[0]?.[0]
                    : null;
                throw new Error(
                    first ??
                        'No se pudo guardar el diseño. Revisá la conexión y probá otra vez.',
                );
            }

            paint(data.tokens);
            choice = data.choice;
            syncCustom(changes, data.tokens);
            hooks.state(data.state);
        } catch (error) {
            choice = before;
            // Undo the colours the pickers painted while dragging.
            unpreview();
            toast((error as Error).message);
        } finally {
            panel.removeAttribute('aria-busy');
            refresh();
        }
    }

    function paint(tokens: Record<string, string>): void {
        applied = tokens;
        Object.entries(tokens).forEach(([name, value]) =>
            root.style.setProperty(name, value),
        );
    }

    // ---- Colours from the cover photo ------------------------------------------
    function applyCover(update: CoverUpdate): void {
        cover = update.cover;

        if (autoSwatch) {
            paintSwatch(autoSwatch, update.auto_swatch);
        }

        if (update.tokens) {
            paint(update.tokens);
        }

        choice = update.choice;
        refresh();
    }

    /** A cover photo stored before 6b has no colours: read them once from the page. */
    function ensureCoverColors(): Promise<void> {
        if (!cover || cover.has_colors) {
            return Promise.resolve();
        }

        const photo = cover;

        reading ??= (async () => {
            const palette = await readPalette(photo.url);

            if (!palette) {
                return;
            }

            const response = await request(
                config,
                'PUT',
                config.urls.mediaColors.replace('__ID__', String(photo.id)),
                { palette },
            ).catch(() => null);
            const data = (await response?.json().catch(() => null)) as {
                design?: CoverUpdate;
                state?: DraftState;
            } | null;

            // Only if the cover is still the same photo.
            if (response?.ok && data?.design && cover?.id === photo.id) {
                applyCover(data.design);

                if (data.state) {
                    hooks.state(data.state);
                }
            }
        })().finally(() => (reading = null));

        return reading;
    }

    async function chooseAuto(): Promise<void> {
        await ensureCoverColors();

        if (!cover?.has_colors) {
            toast(
                'No pudimos leer los colores de la foto de portada. Elegí una de las otras paletas o cambiá la foto.',
            );

            return;
        }

        choose({ palette: 'auto' });
    }

    document.addEventListener(COVER_EVENT, (event) => {
        applyCover((event as CustomEvent<CoverUpdate>).detail);
        void ensureCoverColors();
    });

    function showCover(): void {
        const hero = document.querySelector('.hero');

        if (hero && hero.getBoundingClientRect().bottom < 120) {
            hero.scrollIntoView({
                behavior: reduceMotion ? 'auto' : 'smooth',
                block: 'start',
            });
        }
    }

    /** A colour the page paints now, as #RRGGBB, for the pickers to start from. */
    function token(name: string): string {
        const value = getComputedStyle(root).getPropertyValue(name).trim();

        return isHex(value) ? value.toUpperCase() : '#1F2328';
    }

    return {
        open: () => {
            opener = document.activeElement as HTMLElement | null;
            panel.hidden = false;
            document.body.classList.add('vx-design-open');
            requestAnimationFrame(() => panel.classList.add('open'));
            void ensureCoverColors();
            (
                panel.querySelector<HTMLElement>('[aria-pressed="true"]') ??
                done
            ).focus({ preventScroll: true });
        },
    };
}
