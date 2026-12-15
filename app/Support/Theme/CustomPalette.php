<?php

namespace App\Support\Theme;

/**
 * The palette an owner builds in "Diseño": her main colour, accent and second accent. The
 * backgrounds and text come from the main colour (DerivedPalette); the two accents are hers,
 * stepped in lightness only as far as needed so the slogan band and its note stay readable.
 *
 * Stored in the theme JSON as `custom` and kept while another palette is chosen.
 */
final class CustomPalette
{
    public const MAX_NAME = 24;

    /** The slogan sits on the accent in very large type, so the large-text minimum applies. */
    public const MIN_LARGE_TEXT = 3.0;

    private const STEP = 0.02;

    private const HEX = '/^#[0-9A-Fa-f]{6}$/';

    /**
     * The stored palette, or null when something is missing or not a plain colour.
     *
     * @return array{name: string, primary: string, accent: string, accent_2: string}|null
     */
    public static function clean(mixed $custom): ?array
    {
        if (! is_array($custom) || ! is_string($custom['name'] ?? null) || trim($custom['name']) === '') {
            return null;
        }

        foreach (['primary', 'accent', 'accent_2'] as $role) {
            if (! is_string($custom[$role] ?? null) || preg_match(self::HEX, $custom[$role]) !== 1) {
                return null;
            }
        }

        return [
            'name' => mb_substr(trim($custom['name']), 0, self::MAX_NAME),
            'primary' => strtoupper($custom['primary']),
            'accent' => strtoupper($custom['accent']),
            'accent_2' => strtoupper($custom['accent_2']),
        ];
    }

    /**
     * The owner's colours with the accents moved just enough to read. Colours that already
     * read come back unchanged.
     *
     * @param  array{name: string, primary: string, accent: string, accent_2: string}  $custom
     * @return array{name: string, primary: string, accent: string, accent_2: string}
     */
    public static function fit(array $custom): array
    {
        $colors = self::colors($custom);

        return [...$custom, 'accent' => $colors['accent'], 'accent_2' => $colors['accent_2']];
    }

    /**
     * Every role of the palette, readable.
     *
     * @param  array{name: string, primary: string, accent: string, accent_2: string}  $custom
     * @return array<string, string> ThemeCatalog::ROLES => #RRGGBB
     */
    public static function colors(array $custom): array
    {
        $colors = [
            ...DerivedPalette::from($custom['primary']),
            'accent' => strtoupper($custom['accent']),
            'accent_2' => strtoupper($custom['accent_2']),
        ];

        // The accent is a background: lighten it until the ink and the slogan read on it.
        for ($i = 0; $i < 50 && ! self::accentReads($colors); $i++) {
            $colors['accent'] = Color::shiftLightness($colors['accent'], self::STEP);
        }

        // The second accent is text, on the page and on the accent: darken it until it reads.
        for ($i = 0; $i < 50 && ! self::secondReads($colors); $i++) {
            $colors['accent_2'] = Color::shiftLightness($colors['accent_2'], -self::STEP);
        }

        return $colors;
    }

    /** @param array<string, string> $colors */
    private static function accentReads(array $colors): bool
    {
        return Color::contrast($colors['ink'], $colors['accent']) >= ContrastGuard::MIN_TEXT
            && Color::contrast($colors['primary'], $colors['accent']) >= self::MIN_LARGE_TEXT;
    }

    /** @param array<string, string> $colors */
    private static function secondReads(array $colors): bool
    {
        return Color::contrast($colors['accent_2'], $colors['bg']) >= ContrastGuard::MIN_TEXT
            && Color::contrast($colors['accent_2'], $colors['accent']) >= ContrastGuard::MIN_TEXT;
    }
}
