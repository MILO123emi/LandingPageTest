// Pure rules of the in-place text editor. Kept apart from the DOM so they can be unit tested.

/** Characters as the server counts them (mb_strlen counts code points, not UTF-16 units). */
export function charCount(text: string): number {
    return Array.from(text).length;
}

/** Plain text as the server will store it: no control characters, one line unless multiline. */
export function normalize(text: string, multiline: boolean): string {
    let value = text.replace(/\r\n?/g, '\n').replace(/ /g, ' ');
    // eslint-disable-next-line no-control-regex
    value = value.replace(/[\u0000-\u0009\u000b-\u001f\u007f]/g, '');

    if (!multiline) {
        value = value.replace(/\s*\n\s*/g, ' ');
    }

    return value.replace(/\n{3,}/g, '\n\n').trim();
}

/** Cuts pasted text to the room left in the field. */
export function fit(text: string, room: number): string {
    return room <= 0 ? '' : Array.from(text).slice(0, room).join('');
}

export type CounterState = 'hidden' | 'ok' | 'near' | 'max';

/** The counter appears from 80 % of the limit. */
export function counterState(count: number, max: number): CounterState {
    if (count >= max) {
        return 'max';
    }

    if (count >= max * 0.9) {
        return 'near';
    }

    return count >= max * 0.8 ? 'ok' : 'hidden';
}

export function changesLabel(count: number): string {
    if (count === 0) {
        return 'Todo publicado';
    }

    return count === 1
        ? '1 cambio sin publicar'
        : `${count} cambios sin publicar`;
}

/**
 * A history date inside a sentence: "la versión de hoy, 3:05 p. m." or "la versión del
 * 12 de noviembre, 4:00 p. m.". The label already ends with "m.", so no period goes after it.
 */
export function versionOf(when: string): string {
    if (/^\d/.test(when)) {
        return `la versión del ${when}`;
    }

    return `la versión de ${when.charAt(0).toLowerCase()}${when.slice(1)}`;
}
