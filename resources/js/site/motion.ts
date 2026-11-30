// Pure helpers for the public page motion (kept free of the DOM so they can be unit tested).

export const STAGGER_MS = 60;

/** Position in a stagger, capped so a long grid does not keep its last items waiting. */
export function staggerIndex(i: number, cap = 8): number {
    return Math.min(i, cap);
}
