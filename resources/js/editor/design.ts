// "Diseño" panel: colours, letters, cover gradient and cover light. It sits beside the page
// (bottom sheet on phones) without a backdrop, so the owner sees every change on her own page.
// Each tap saves to the draft; the server answers with the CSS tokens and the page repaints.
import { isHex, makeReadable, readableMain } from './color';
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

    const picker = el('input', {
        type: 'color',
        id: 'vx-manual',
        class: 'vx-picker',
        value: choice.manual ?? currentPrimary(),
    });
    const warn = el('p', {
        class: 'vx-warn',
        id: 'vx-manual-warn',
        role: 'status',
        hidden: true,
    });
    const fix = el(
        'button',
        { class: 'vx-btn', type: 'button', hidden: true },
        'Ajustar automáticamente',
    );
    const manual = el(
        'div',
        { class: 'vx-manual', 'data-key': 'palette', 'data-value': 'manual' },
        el(
            'label',
            { for: 'vx-manual', class: 'vx-label' },
            'O elegí tu color principal',
        ),
        picker,
        warn,
        fix,
    );

    const checkPicker = (hex: string): boolean => {
        const ok = readableMain(hex);
        warn.textContent = ok ? '' : HARD_TO_READ;
        warn.hidden = ok;
        fix.hidden = ok;

        if (ok) {
            picker.removeAttribute('aria-describedby');
        } else {
            picker.setAttribute('aria-describedby', 'vx-manual-warn');
        }

        return ok;
    };

    // While dragging, only the main colour moves; the rest is derived on the server.
    picker.addEventListener('input', () => {
        if (checkPicker(picker.value)) {
            root.style.setProperty('--primary', picker.value);
        }
    });
    picker.addEventListener('change', () => {
        if (isHex(picker.value) && checkPicker(picker.value)) {
            choose({ palette: 'manual', manual: picker.value.toUpperCase() });
        }
    });
    fix.addEventListener('click', () => {
        picker.value = makeReadable(picker.value).toLowerCase();
        checkPicker(picker.value);
        choose({ palette: 'manual', manual: picker.value.toUpperCase() });
        picker.focus();
    });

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
            manual,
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
            hooks.state(data.state);
        } catch (error) {
            choice = before;
            // Undo a colour the picker painted while dragging.
            if (applied['--primary']) {
                root.style.setProperty('--primary', applied['--primary']);
            } else {
                root.style.removeProperty('--primary');
            }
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

    function currentPrimary(): string {
        const value = getComputedStyle(root)
            .getPropertyValue('--primary')
            .trim();

        return isHex(value) ? value.toLowerCase() : '#1f2328';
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
