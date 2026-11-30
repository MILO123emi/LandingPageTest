import { describe, expect, it } from 'vite-plus/test';
import {
    changesLabel,
    charCount,
    counterState,
    versionOf,
    fit,
    normalize,
} from './text-rules';

describe('normalize', () => {
    it('keeps single-line fields on one line', () => {
        expect(normalize('  Hola\n  mundo \n', false)).toBe('Hola mundo');
    });

    it('keeps paragraphs in multiline fields but no more than one blank line', () => {
        expect(normalize('Uno\r\n\n\n\nDos', true)).toBe('Uno\n\nDos');
    });

    it('drops control characters and non-breaking spaces', () => {
        expect(normalize('A\u0007B C', false)).toBe('AB C');
    });
});

describe('charCount and fit', () => {
    it('counts emoji as one character, like the server', () => {
        expect(charCount('Café 🛒')).toBe(6);
    });

    it('cuts pasted text to the room left', () => {
        expect(fit('🛒🛒🛒', 2)).toBe('🛒🛒');
        expect(fit('abc', 0)).toBe('');
    });
});

describe('counterState', () => {
    it('shows the counter only near the limit', () => {
        expect(counterState(10, 60)).toBe('hidden');
        expect(counterState(48, 60)).toBe('ok');
        expect(counterState(55, 60)).toBe('near');
        expect(counterState(60, 60)).toBe('max');
    });
});

describe('changesLabel', () => {
    it('speaks in plain words', () => {
        expect(changesLabel(0)).toBe('Todo publicado');
        expect(changesLabel(1)).toBe('1 cambio sin publicar');
        expect(changesLabel(3)).toBe('3 cambios sin publicar');
    });
});

describe('versionOf', () => {
    it('reads well inside a sentence', () => {
        expect(versionOf('Hoy, 3:05 p. m.')).toBe(
            'la versión de hoy, 3:05 p. m.',
        );
        expect(versionOf('Ayer, 9:40 a. m.')).toBe(
            'la versión de ayer, 9:40 a. m.',
        );
        expect(versionOf('12 de noviembre, 4:00 p. m.')).toBe(
            'la versión del 12 de noviembre, 4:00 p. m.',
        );
    });
});
