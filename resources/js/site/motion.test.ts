import { describe, expect, it } from 'vitest';
import { STAGGER_MS, staggerIndex } from './motion';

describe('staggerIndex', () => {
    it('caps long batches so the last card does not wait', () => {
        expect(staggerIndex(3)).toBe(3);
        expect(staggerIndex(23)).toBe(8);
        expect(staggerIndex(23) * STAGGER_MS).toBe(480);
    });
});
