<?php

namespace App\Support\Theme;

/**
 * WCAG AA checks for a palette (PLAN §7): body text and the main colour, which the template
 * also uses as text, must read on the page background. A theme that fails is never saved.
 */
final class ContrastGuard
{
    public const MIN_TEXT = 4.5;

    /** The main colour carries white button text and is used as text on near-white backgrounds. */
    public static function primaryReadable(string $primary): bool
    {
        return Color::contrast($primary, '#FFFFFF') >= self::MIN_TEXT;
    }

    /** @param array<string, string> $colors ThemeCatalog::ROLES => #RRGGBB */
    public static function readable(array $colors): bool
    {
        return self::failures($colors) === [];
    }

    /**
     * Pairs that fail, as "text/background" role names.
     *
     * @param  array<string, string>  $colors
     * @return list<string>
     */
    public static function failures(array $colors): array
    {
        $pairs = [
            ['ink', 'bg'], ['ink', 'surface'], ['muted', 'bg'], ['primary', 'bg'],
            ['on_primary', 'primary'], ['accent_2', 'bg'], ['ink', 'accent'],
        ];

        return array_values(array_map(
            fn (array $pair): string => implode('/', $pair),
            array_filter($pairs, fn (array $pair): bool => Color::contrast($colors[$pair[0]], $colors[$pair[1]]) < self::MIN_TEXT),
        ));
    }
}
