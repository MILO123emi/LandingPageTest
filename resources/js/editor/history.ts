// "Historial": the last published versions of the page. Going back to one loads it as the
// draft; customers see it only after "Publicar". Products and categories never change here.
import type { Saver } from './saver';
import { request } from './saver';
import { versionOf } from './text-rules';
import type { EditorConfig } from './types';
import { confirmDialog, el, openSheet, toast } from './ui';

type Revision = {
    id: number;
    when: string;
    by: string | null;
    note: string;
    live: boolean;
};

const RESTORED_KEY = 'vx-restored';

export function openHistory(
    config: EditorConfig,
    saver: Saver,
    hasChanges: () => boolean,
): void {
    const body = el('div', { class: 'vx-history', 'aria-live': 'polite' });
    const sheet = openSheet({
        title: 'Historial',
        subtitle:
            'Cada vez que publicás guardamos una copia de la página. Podés volver a cualquiera de las últimas 20.',
        content: [body],
    });

    const load = async (): Promise<void> => {
        body.replaceChildren(
            el('p', { class: 'vx-history-msg' }, 'Cargando versiones…'),
        );
        body.setAttribute('aria-busy', 'true');

        try {
            const response = await request(config, 'GET', config.urls.history);

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const { revisions } = (await response.json()) as {
                revisions: Revision[];
            };
            render(revisions);
        } catch {
            const retry = el(
                'button',
                { class: 'vx-btn', type: 'button' },
                'Probar otra vez',
            );
            retry.addEventListener('click', () => void load());
            body.replaceChildren(
                el(
                    'p',
                    { class: 'vx-error' },
                    'No se pudo cargar el historial. Revisá la conexión.',
                ),
                retry,
            );
        } finally {
            body.removeAttribute('aria-busy');
        }
    };

    const render = (revisions: Revision[]): void => {
        if (revisions.length === 0) {
            body.replaceChildren(
                el(
                    'p',
                    { class: 'vx-history-msg' },
                    'Todavía no hay versiones guardadas. La primera aparece cuando publiques un cambio.',
                ),
            );

            return;
        }

        body.replaceChildren(
            el(
                'ol',
                { class: 'vx-history-list' },
                ...revisions.map((revision) => row(revision)),
            ),
            el(
                'p',
                { class: 'vx-help' },
                'Los productos y las categorías no cambian al volver a una versión.',
            ),
        );
    };

    const row = (revision: Revision): HTMLLIElement => {
        const meta = [revision.when, revision.by].filter(Boolean).join(' · ');
        const info = el(
            'div',
            { class: 'vx-history-info' },
            el('strong', {}, revision.note),
            el('span', {}, meta),
        );

        if (revision.live) {
            return el(
                'li',
                { class: 'vx-history-item is-live' },
                info,
                el(
                    'span',
                    { class: 'vx-history-live' },
                    'La que ven tus clientes',
                ),
            );
        }

        const restore = el(
            'button',
            { class: 'vx-btn', type: 'button' },
            'Volver a esta versión',
        );
        restore.setAttribute(
            'aria-label',
            `Volver a ${versionOf(revision.when)}`,
        );
        restore.addEventListener('click', () => void confirmRestore(revision));

        return el('li', { class: 'vx-history-item' }, info, restore);
    };

    const confirmRestore = async (revision: Revision): Promise<void> => {
        if (!(await saver.drain())) {
            toast(
                'Todavía hay cambios sin guardar. Esperá a que vuelva la conexión.',
            );

            return;
        }

        sheet.close();
        const ok = await confirmDialog({
            title: `¿Volver a ${versionOf(revision.when)}?`,
            body: [
                el(
                    'p',
                    {},
                    'La página queda como estaba en esa versión. Tus clientes no ven nada hasta que toques «Publicar».',
                ),
                hasChanges()
                    ? el(
                          'p',
                          {},
                          'Los cambios de la página que no publicaste se reemplazan.',
                      )
                    : null,
            ].filter((node): node is HTMLParagraphElement => node !== null),
            confirm: 'Volver a esta versión',
            cancel: 'Cancelar',
        });

        if (!ok) {
            return;
        }

        try {
            const response = await request(
                config,
                'POST',
                config.urls.restore.replace('__ID__', String(revision.id)),
            );

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            saver.forget();
            remember(versionOf(revision.when));
            window.location.reload();
        } catch {
            toast(
                'No se pudo volver a esa versión. Revisá la conexión y probá otra vez.',
            );
        }
    };

    void load();
}

/** After the reload that shows a restored version: the toast that explains what happened. */
export function restoredNotice(): string | null {
    try {
        const when = sessionStorage.getItem(RESTORED_KEY);
        sessionStorage.removeItem(RESTORED_KEY);

        return when
            ? `Cargamos ${when} Revisala y tocá «Publicar» para que la vean tus clientes.`
            : null;
    } catch {
        return null;
    }
}

function remember(when: string): void {
    try {
        sessionStorage.setItem(RESTORED_KEY, when);
    } catch {
        // Storage blocked: the page still shows the restored draft, only the toast is lost.
    }
}
