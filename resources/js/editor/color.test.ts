import { describe, expect, it } from 'vitest';
import {
    accentsRead,
    contrast,
    isHex,
    makeReadable,
    readableMain,
} from './color';

describe('colour checks of the design panel', () => {
    it('measures contrast like WCAG', () => {
        expect(contrast('#000000', '#FFFFFF')).toBeCloseTo(21, 1);
        expect(contrast('#767676', '#FFFFFF')).toBeCloseTo(4.54, 2);
    });

    it('accepts only #RRGGBB', () => {
        expect(isHex('#7a1f5c')).toBe(true);
        expect(isHex('red')).toBe(false);
        expect(isHex('#fff')).toBe(false);
    });

    it('agrees with the server on what reads', () => {
        expect(readableMain('#7A1F5C')).toBe(true);
        expect(readableMain('#F5D90A')).toBe(false);
    });

    it('darkens a light colour until white text reads, keeping a readable one as it is', () => {
        const fixed = makeReadable('#F5D90A');

        expect(readableMain(fixed)).toBe(true);
        expect(fixed).not.toBe('#000000');
        expect(makeReadable('#7a1f5c')).toBe('#7A1F5C');
    });

    it('warns when the slogan would read poorly on the accent', () => {
        expect(accentsRead('#D70512', '#FFD400', '#1E3F94')).toBe(true);
        expect(accentsRead('#D70512', '#D4AF37', '#1E3F94')).toBe(false);
    });
});
