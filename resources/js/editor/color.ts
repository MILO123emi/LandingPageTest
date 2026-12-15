// WCAG contrast for the colour picker in "Diseño". The server checks the same rule
// (App\Support\Theme\ContrastGuard) before it saves, so this only drives the live warning.

export const MIN_TEXT = 4.5;

export function isHex(value: string): boolean {
    return /^#[0-9a-f]{6}$/i.test(value);
}

function channels(hex: string): [number, number, number] {
    const n = parseInt(hex.slice(1), 16);

    return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

function luminance(hex: string): number {
    const [r, g, b] = channels(hex).map((c) => {
        const v = c / 255;

        return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    });

    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contrast(a: string, b: string): number {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);

    return (hi + 0.05) / (lo + 0.05);
}

/** The main colour carries white button text and is used as text on light backgrounds. */
export function readableMain(hex: string): boolean {
    return contrast(hex, '#FFFFFF') >= MIN_TEXT;
}

/** The slogan is very large text, so it needs less contrast than body text. */
export const MIN_LARGE_TEXT = 3;

/**
 * Whether the slogan band reads as picked: the main colour on the accent, and the second
 * accent on the accent and on the page. The server lightens or darkens the accents when not
 * (App\Support\Theme\CustomPalette), so this only drives the live notice.
 */
export function accentsRead(
    primary: string,
    accent: string,
    accent2: string,
): boolean {
    return (
        contrast(primary, accent) >= MIN_LARGE_TEXT &&
        contrast(accent2, accent) >= MIN_TEXT &&
        contrast(accent2, '#FFFFFF') >= MIN_TEXT
    );
}

/** Darkens a colour in small steps, keeping its hue, until white text reads on it. */
export function makeReadable(hex: string): string {
    let rgb = channels(hex);
    let out = hex.toUpperCase();

    for (let i = 0; i < 60 && !readableMain(out); i++) {
        rgb = rgb.map((c) => Math.floor(c * 0.95)) as [number, number, number];
        out =
            `#${rgb.map((c) => c.toString(16).padStart(2, '0')).join('')}`.toUpperCase();
    }

    return out;
}
