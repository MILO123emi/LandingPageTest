// Autosave queue. One request at a time; the newest text of each field wins. Anything not
// confirmed by the server is kept in localStorage and sent again, so nothing typed is lost.
import type { CoverUpdate, EditorConfig, DraftState } from './types';

export const COVER_EVENT = 'vx:cover';

type Pending = { key: string; value: string; base: string };

export type SaveStatus =
    | { kind: 'idle' }
    | { kind: 'saving' }
    | { kind: 'saved' }
    | { kind: 'offline' }
    | { kind: 'error'; message: string };

type Handlers = {
    status: (status: SaveStatus) => void;
    state: (state: DraftState) => void;
    fieldError: (key: string, message: string) => void;
    conflict: (message: string) => void;
};

const RETRY_SECONDS = [2, 5, 10, 20, 30];

export class Saver {
    private confirmed = new Map<string, string>();
    private pending = new Map<string, Pending>();
    private busy = false;
    private retries = 0;
    private timer: number | undefined;

    constructor(
        private readonly config: EditorConfig,
        private readonly on: Handlers,
    ) {
        window.addEventListener('online', () => void this.flush());
    }

    /** Value the server holds for a field, as rendered in the page. */
    know(key: string, value: string): void {
        if (!this.confirmed.has(key)) {
            this.confirmed.set(key, value);
        }
    }

    /** Latest value of a field, saved or not. */
    current(key: string): string {
        return this.pending.get(key)?.value ?? this.confirmed.get(key) ?? '';
    }

    /** Drops what is known about a section, before it is rendered again from the server. */
    forgetSection(sectionId: string): void {
        for (const key of this.confirmed.keys()) {
            if (key.startsWith(`${sectionId}:`) && !this.pending.has(key)) {
                this.confirmed.delete(key);
            }
        }
    }

    hasPending(): boolean {
        return this.pending.size > 0 || this.busy;
    }

    queue(key: string, value: string): void {
        if (value === this.current(key)) {
            return;
        }

        this.pending.set(key, {
            key,
            value,
            base: this.pending.get(key)?.base ?? this.confirmed.get(key) ?? '',
        });
        this.persist();
        void this.flush();
    }

    /** Edits left in localStorage by a page that closed before saving. */
    restore(): Pending[] {
        const saved = this.read();

        saved.forEach((item) => {
            this.confirmed.set(item.key, item.base);
            this.pending.set(item.key, item);
        });

        if (saved.length > 0) {
            void this.flush();
        }

        return saved;
    }

    forget(): void {
        this.pending.clear();
        this.persist();
    }

    /** Resolves when every edit is saved, or false if the connection is down. */
    async drain(): Promise<boolean> {
        await this.flush();

        return this.pending.size === 0;
    }

    async flush(): Promise<void> {
        if (this.busy) {
            return;
        }

        window.clearTimeout(this.timer);
        this.busy = true;

        try {
            while (this.pending.size > 0) {
                const item = this.pending.values().next().value as Pending;
                this.on.status({ kind: 'saving' });

                if (!(await this.send(item))) {
                    return;
                }
            }

            this.on.status({ kind: 'saved' });
        } finally {
            this.busy = false;
        }
    }

    /** Sends one edit. Returns false when the queue has to stop and wait. */
    private async send(item: Pending): Promise<boolean> {
        const [section, ...path] = item.key.split(':');
        let response: Response;

        try {
            response = await request(
                this.config,
                'PATCH',
                this.config.urls.field.replace('__ID__', section),
                {
                    field: path.join(':'),
                    value: item.value,
                    previous: this.confirmed.get(item.key) ?? item.base,
                },
            );
        } catch {
            this.retryLater();

            return false;
        }

        const done = (): void => {
            if (this.pending.get(item.key) === item) {
                this.pending.delete(item.key);
            }

            this.persist();
        };

        if (response.ok) {
            const data = (await response.json()) as {
                value: string;
                state: DraftState;
                design?: CoverUpdate;
            };
            this.retries = 0;
            this.confirmed.set(item.key, data.value);
            done();
            this.on.state(data.state);

            // A new cover photo: the "Diseño" panel updates its colours (design.ts).
            if (data.design) {
                document.dispatchEvent(
                    new CustomEvent<CoverUpdate>(COVER_EVENT, {
                        detail: data.design,
                    }),
                );
            }

            return true;
        }

        if (response.status === 422 || response.status === 409) {
            const data = (await response.json().catch(() => ({}))) as {
                message?: string;
                errors?: Record<string, string[]>;
            };
            const message =
                data.errors?.value?.[0] ??
                data.errors?.field?.[0] ??
                data.message ??
                'No se pudo guardar.';
            done();

            if (response.status === 409) {
                this.on.conflict(message);
            } else {
                this.on.fieldError(item.key, message);
            }

            return true;
        }

        if ([401, 403, 404, 419].includes(response.status)) {
            this.on.status({
                kind: 'error',
                message: 'Tu sesión se cerró. Recargá la página para seguir.',
            });

            return false;
        }

        this.retryLater();

        return false;
    }

    private retryLater(): void {
        const seconds =
            RETRY_SECONDS[Math.min(this.retries, RETRY_SECONDS.length - 1)];
        this.retries++;
        this.on.status({ kind: 'offline' });
        this.timer = window.setTimeout(() => void this.flush(), seconds * 1000);
    }

    private persist(): void {
        try {
            if (this.pending.size === 0) {
                localStorage.removeItem(this.config.storageKey);
            } else {
                localStorage.setItem(
                    this.config.storageKey,
                    JSON.stringify([...this.pending.values()]),
                );
            }
        } catch {
            // Private mode or full storage: the queue still lives in memory.
        }
    }

    private read(): Pending[] {
        try {
            const data: unknown = JSON.parse(
                localStorage.getItem(this.config.storageKey) ?? '[]',
            );

            return Array.isArray(data)
                ? data.filter(
                      (item): item is Pending =>
                          typeof item?.key === 'string' &&
                          typeof item?.value === 'string' &&
                          typeof item?.base === 'string',
                  )
                : [];
        } catch {
            return [];
        }
    }
}

export async function request(
    config: EditorConfig,
    method: string,
    url: string,
    body?: unknown,
): Promise<Response> {
    return fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': config.csrf,
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
}
