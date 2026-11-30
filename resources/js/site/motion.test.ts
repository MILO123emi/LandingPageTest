import { describe, expect, it } from 'vitest';
import { STAGGER_MS, staggerIndex, wordTokens } from './motion';

describe('wordTokens', () => {
    it('keeps words and the exact whitespace between them', () => {
        expect(wordTokens('Todo  fresco\nhoy')).toEqual(['Todo', '  ', 'fresco', '\n', 'hoy']);
    });

    it('handles one word and empty text', () => {
        expect(wordTokens('Hola')).toEqual(['Hola']);
        expect(wordTokens('')).toEqual([]);
    });

    it('never loses or doubles text', () => {
        const title = '  Café de altura, recién tostado ';
        expect(wordTokens(title).join('')).toBe(title);
    });
});

describe('staggerIndex', () => {
    it('caps long batches so the last card does not wait', () => {
        expect(staggerIndex(3)).toBe(3);
        expect(staggerIndex(23)).toBe(8);
        expect(staggerIndex(23) * STAGGER_MS).toBe(480);
    });
});
