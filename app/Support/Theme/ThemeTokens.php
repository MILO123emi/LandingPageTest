<?php

namespace App\Support\Theme;

use App\Models\Site;

/**
 * Turns a site's theme JSON into CSS custom properties. Every value is either taken from
 * ThemeCatalog or is a validated #RRGGBB colour, so the output is safe inside <style>.
 *
 * Theme JSON (sites.theme / sites.draft_theme):
 *   palette        "original" | "manual" | ThemeCatalog::PALETTES key
 *   colors         the shop's own colours, used when palette = original
 *   manual         #RRGGBB main colour picked by hand, used when palette = manual
 *   auto           {primary, accent_hue} PhotoPalette took from the cover photo, used when palette = auto
 *   custom         {name, primary, accent, accent_2} the owner's own palette, used when palette = custom
 *   font           "original" | ThemeCatalog::SELECTABLE_FONT_PAIRS key
 *   font_original  ThemeCatalog::FONT_PAIRS key the shop started with
 *   gradient       ThemeCatalog::GRADIENTS key
 *   hero_light     ThemeCatalog::HERO_LIGHTS key, brightness of the cover photo
 *   overlay        #RRGGBB used by the "original" gradient
 *   door_button    "primary" | "accent", colour of the button on the home page card
 */
final class ThemeTokens
{
    /** @return array<string, string> CSS custom property => value */
    public static function for(Site $site, bool $draft = false): array
    {
        $theme = ($draft ? $site->draft_theme : null) ?? $site->theme ?? [];

        return self::fromTheme($theme);
    }

    /**
     * @param  array<string, mixed>  $theme
     * @return array<string, string>
     */
    public static function fromTheme(array $theme): array
    {
        $colors = self::colors($theme);
        $font = self::fontPair($theme);
        $overlay = self::hex($theme['overlay'] ?? null) ?? ThemeCatalog::DEFAULT_OVERLAY;

        $tokens = [];

        foreach (ThemeCatalog::ROLES as $role) {
            $tokens['--'.str_replace('_', '-', $role)] = $colors[$role];
        }

        $doorAccent = ($theme['door_button'] ?? 'primary') === 'accent';

        return $tokens + [
            '--font-head' => $font['head'],
            '--font-body' => $font['body'],
            '--head-weight' => (string) $font['weight'],
            '--head-track' => $font['track'],
            '--hero-weight' => (string) $font['hero_weight'],
            '--hero-overlay' => self::gradient($theme, $overlay),
            '--hero-filter' => ThemeCatalog::HERO_LIGHTS[self::heroLight($theme)]['filter'],
            '--door-bg' => $doorAccent ? 'var(--accent)' : 'var(--primary)',
            '--door-ink' => $doorAccent ? 'var(--ink)' : 'var(--on-primary)',
        ];
    }

    /** @param array<string, string> $tokens */
    public static function inline(array $tokens): string
    {
        return collect($tokens)->map(fn (string $value, string $name): string => "{$name}: {$value}")->implode('; ');
    }

    /**
     * The colours PhotoPalette picked from the cover photo, when they are still valid.
     *
     * @param  array<string, mixed>  $theme
     * @return array{primary: string, accent_hue: float|null}|null
     */
    public static function auto(array $theme): ?array
    {
        $auto = is_array($theme['auto'] ?? null) ? $theme['auto'] : [];
        $primary = self::hex($auto['primary'] ?? null);
        $hue = $auto['accent_hue'] ?? null;

        if ($primary === null || ! ContrastGuard::primaryReadable($primary)) {
            return null;
        }

        return ['primary' => $primary, 'accent_hue' => is_numeric($hue) ? fmod(abs((float) $hue), 360) : null];
    }

    public static function hex(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^#[0-9A-Fa-f]{6}$/', $value) === 1 ? strtoupper($value) : null;
    }

    /**
     * @param  array<string, mixed>  $theme
     * @return array<string, string>
     */
    private static function colors(array $theme): array
    {
        $palette = $theme['palette'] ?? 'original';
        $fallback = ThemeCatalog::PALETTES[ThemeCatalog::DEFAULT_PALETTE]['colors'];

        if (is_string($palette) && isset(ThemeCatalog::PALETTES[$palette])) {
            return ThemeCatalog::PALETTES[$palette]['colors'];
        }

        $manual = self::hex($theme['manual'] ?? null);

        if ($palette === ThemeCatalog::PALETTE_MANUAL && $manual !== null && ContrastGuard::primaryReadable($manual)) {
            return DerivedPalette::from($manual);
        }

        $custom = CustomPalette::clean($theme['custom'] ?? null);

        if ($palette === ThemeCatalog::PALETTE_CUSTOM && $custom !== null && ContrastGuard::primaryReadable($custom['primary'])) {
            return CustomPalette::colors($custom);
        }

        $auto = self::auto($theme);

        if ($palette === ThemeCatalog::PALETTE_AUTO && $auto !== null) {
            return DerivedPalette::from($auto['primary'], $auto['accent_hue']);
        }

        $own = is_array($theme['colors'] ?? null) ? $theme['colors'] : [];
        $colors = [];

        foreach (ThemeCatalog::ROLES as $role) {
            $colors[$role] = self::hex($own[$role] ?? null) ?? $fallback[$role];
        }

        return $colors;
    }

    /**
     * @param  array<string, mixed>  $theme
     * @return array{label: string, head: string, body: string, weight: int, track: string, hero_weight: int}
     */
    private static function fontPair(array $theme): array
    {
        $font = $theme['font'] ?? 'original';

        if (is_string($font) && in_array($font, ThemeCatalog::SELECTABLE_FONT_PAIRS, true)) {
            return ThemeCatalog::FONT_PAIRS[$font];
        }

        $original = $theme['font_original'] ?? null;

        return is_string($original) && isset(ThemeCatalog::FONT_PAIRS[$original])
            ? ThemeCatalog::FONT_PAIRS[$original]
            : ThemeCatalog::FONT_PAIRS[ThemeCatalog::DEFAULT_FONT_PAIR];
    }

    /** @param array<string, mixed> $theme */
    public static function heroLight(array $theme): string
    {
        $light = $theme['hero_light'] ?? null;

        return is_string($light) && isset(ThemeCatalog::HERO_LIGHTS[$light]) ? $light : ThemeCatalog::DEFAULT_HERO_LIGHT;
    }

    /** @param array<string, mixed> $theme */
    private static function gradient(array $theme, string $overlay): string
    {
        $key = $theme['gradient'] ?? 'original';
        $css = is_string($key) ? (ThemeCatalog::GRADIENTS[$key]['css'] ?? null) : null;

        if ($css !== null) {
            return $css;
        }

        [$r, $g, $b] = array_map('hexdec', str_split(substr($overlay, 1), 2));

        return "linear-gradient(180deg, rgba({$r},{$g},{$b},.05) 30%, rgba({$r},{$g},{$b},.76))";
    }
}
