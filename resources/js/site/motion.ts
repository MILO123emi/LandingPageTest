// Pure helpers for the public page motion (kept free of the DOM so they can be unit tested).

export const STAGGER_MS = 60;

/** Words and the whitespace between them, as separate tokens; `join('')` gives the text back. */
export function wordTokens(text: string): string[] {
    return text.match(/\s+|\S+/g) ?? [];
}

/** Position in a stagger, capped so a long grid does not keep its last items waiting. */
export function staggerIndex(i: number, cap = 8): number {
    return Math.min(i, cap);
}
