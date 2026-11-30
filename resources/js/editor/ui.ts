// Small DOM helpers for the editor: elements, toasts and native dialogs.

type Attrs = Record<string, string | boolean | undefined>;

export function el<K extends keyof HTMLElementTagNameMap>(
    tag: K,
    attrs: Attrs = {},
    ...children: (Node | string | null)[]
): HTMLElementTagNameMap[K] {
    const node = document.createElement(tag);

    for (const [name, value] of Object.entries(attrs)) {
        if (value === undefined || value === false) {
            continue;
        }

        if (name === 'class') {
            node.className = String(value);
        } else {
            node.setAttribute(name, value === true ? '' : value);
        }
    }

    children.forEach((child) => child !== null && node.append(child));

    return node;
}

export function icon(path: string): SVGSVGElement {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    const shape = document.createElementNS(
        'http://www.w3.org/2000/svg',
        'path',
    );
    shape.setAttribute('d', path);
    svg.append(shape);

    return svg;
}

export const ICONS = {
    eye: 'M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Zm10 3a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
    send: 'M5 12h14M13 6l6 6-6 6',
    more: 'M5 12h.01M12 12h.01M19 12h.01',
    close: 'M6 6l12 12M18 6 6 18',
    pencil: 'M4 20h4L19 9l-4-4L4 16v4ZM14 6l4 4',
    up: 'M12 19V5M6 11l6-6 6 6',
    down: 'M12 5v14M6 13l6 6 6-6',
    plus: 'M12 5v14M5 12h14',
    camera: 'M4 8h3l2-3h6l2 3h3v11H4V8Zm8 9a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z',
    trash: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
    palette:
        'M12 21a9 9 0 1 1 9-9c0 2-1.5 3-3.5 3H15a2 2 0 0 0-1.5 3.3c.6.8.1 2.7-1.5 2.7ZM7.5 11h.01M10 7.5h.01M14 7.5h.01M16.5 11h.01',
};

let toastTimer: number | undefined;

/** One toast at a time, announced by the polite live region it lives in. */
export function toast(
    message: string,
    action?: { label: string; href?: string; onClick?: () => void },
): void {
    const region =
        document.getElementById('vx-toast') ??
        document.body.appendChild(
            el('div', {
                id: 'vx-toast',
                class: 'vx-ui vx-toast',
                role: 'status',
                'aria-live': 'polite',
            }),
        );

    region.replaceChildren(el('span', {}, message));

    if (action) {
        const button = action.href
            ? el(
                  'a',
                  {
                      class: 'vx-toast-action',
                      href: action.href,
                      target: '_blank',
                      rel: 'noopener',
                  },
                  action.label,
              )
            : el(
                  'button',
                  { class: 'vx-toast-action', type: 'button' },
                  action.label,
              );

        if (action.onClick) {
            button.addEventListener('click', action.onClick);
        }

        region.append(button);
    }

    region.classList.add('in');
    window.clearTimeout(toastTimer);
    toastTimer = window.setTimeout(
        () => region.classList.remove('in'),
        action ? 7000 : 4000,
    );
}

/**
 * A native modal dialog (bottom sheet on phones). Escape and the cancel button close it,
 * and focus goes back to what opened it. Resolves true when the main button is used.
 */
export function confirmDialog(options: {
    title: string;
    body: (Node | string)[];
    confirm: string;
    cancel: string;
    danger?: boolean;
}): Promise<boolean> {
    const opener = document.activeElement as HTMLElement | null;
    const titleId = `vx-dialog-${Date.now()}`;
    const cancel = el(
        'button',
        { class: 'vx-btn', type: 'button', value: 'cancel' },
        options.cancel,
    );
    const confirm = el(
        'button',
        {
            class: options.danger
                ? 'vx-btn vx-btn-danger'
                : 'vx-btn vx-btn-primary',
            type: 'button',
            value: 'ok',
        },
        options.confirm,
    );
    const dialog = el(
        'dialog',
        { class: 'vx-ui vx-dialog', 'aria-labelledby': titleId },
        el('h2', { id: titleId }, options.title),
        ...options.body,
        el('div', { class: 'vx-dialog-actions' }, cancel, confirm),
    );

    document.body.append(dialog);

    return new Promise((resolve) => {
        let result = false;
        cancel.addEventListener('click', () => dialog.close());
        confirm.addEventListener('click', () => {
            result = true;
            dialog.close();
        });
        dialog.addEventListener('close', () => {
            dialog.remove();
            opener?.focus();
            resolve(result);
        });
        dialog.showModal();
        cancel.focus();
    });
}

/**
 * A native modal sheet (bottom sheet on phones) with a close button. Focus goes back to
 * what opened it when it closes.
 */
export function openSheet(options: {
    title: string;
    subtitle?: string;
    content: Node[];
    wide?: boolean;
}): { dialog: HTMLDialogElement; close: () => void } {
    const opener = document.activeElement as HTMLElement | null;
    const titleId = `vx-sheet-${Date.now()}`;
    const closeButton = el(
        'button',
        { class: 'vx-btn', type: 'button' },
        'Cancelar',
    );
    const dialog = el(
        'dialog',
        {
            class: options.wide
                ? 'vx-ui vx-dialog vx-dialog-wide'
                : 'vx-ui vx-dialog',
            'aria-labelledby': titleId,
        },
        el('h2', { id: titleId }, options.title),
        options.subtitle ? el('p', {}, options.subtitle) : null,
        ...options.content,
        el('div', { class: 'vx-dialog-actions' }, closeButton),
    );

    closeButton.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        dialog.remove();
        opener?.focus();
    });
    document.body.append(dialog);
    dialog.showModal();

    return { dialog, close: () => dialog.close() };
}
