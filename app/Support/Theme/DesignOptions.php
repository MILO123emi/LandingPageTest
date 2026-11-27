<?php

namespace App\Support\Theme;

use App\Models\Site;

/**
 * What the "Diseño" panel shows: the closed lists with their previews, and what the draft
 * has chosen now. Printed in the editor config; the panel never builds CSS of its own.
 */
final class DesignOptions
{
    /** @return array<string, mixed> */
    public static function for(Site $site): array
    {
        $theme = $site->draft_theme ?? $site->theme ?? [];
        $original = ThemeTokens::fromTheme([...$theme, 'palette' => ThemeCatalog::PALETTE_ORIGINAL, 'font' => 'original', 'gradient' => 'original']);

        // "Original" only means something when the shop brought its own colours or letters.
        $palettes = is_array($theme['colors'] ?? null)
            ? [['key' => ThemeCatalog::PALETTE_ORIGINAL, 'label' => 'Original de la tienda', 'swatch' => self::swatch($original, '--')]]
            : [];

        foreach (ThemeCatalog::PALETTES as $key => $palette) {
            $palettes[] = ['key' => $key, 'label' => $palette['label'], 'swatch' => self::swatch($palette['colors'])];
        }

        $fonts = is_string($theme['font_original'] ?? null)
            ? [['key' => 'original', 'label' => 'Original de la tienda', 'head' => $original['--font-head'], 'body' => $original['--font-body'], 'weight' => (int) $original['--head-weight']]]
            : [];

        foreach (ThemeCatalog::SELECTABLE_FONT_PAIRS as $key) {
            $pair = ThemeCatalog::FONT_PAIRS[$key];
            $fonts[] = ['key' => $key, 'label' => $pair['label'], 'head' => $pair['head'], 'body' => $pair['body'], 'weight' => $pair['weight']];
        }

        $gradients = [];

        foreach (ThemeCatalog::GRADIENTS as $key => $gradient) {
            $gradients[] = ['key' => $key, 'label' => $gradient['label'], 'css' => $gradient['css'] ?? $original['--hero-overlay']];
        }

        $lights = [];

        foreach (ThemeCatalog::HERO_LIGHTS as $key => $light) {
            $lights[] = ['key' => $key, 'label' => $light['label'], 'filter' => $light['filter']];
        }

        return [
            'palettes' => $palettes,
            'fonts' => $fonts,
            'gradients' => $gradients,
            'lights' => $lights,
            'choice' => self::choice($theme),
        ];
    }

    /**
     * @param  array<string, mixed>  $theme
     * @return array{palette: string, manual: string|null, font: string, gradient: string, hero_light: string}
     */
    public static function choice(array $theme): array
    {
        $palette = $theme['palette'] ?? ThemeCatalog::PALETTE_ORIGINAL;
        $font = $theme['font'] ?? 'original';
        $gradient = $theme['gradient'] ?? 'original';

        return [
            'palette' => is_string($palette) ? $palette : ThemeCatalog::PALETTE_ORIGINAL,
            'manual' => ThemeTokens::hex($theme['manual'] ?? null),
            'font' => is_string($font) ? $font : 'original',
            'gradient' => is_string($gradient) ? $gradient : 'original',
            'hero_light' => ThemeTokens::heroLight($theme),
        ];
    }

    /**
     * Main colour, accent, surface and text, the four colours a palette is recognised by.
     *
     * @param  array<string, string>  $colors
     * @return list<string>
     */
    private static function swatch(array $colors, string $prefix = ''): array
    {
        $key = fn (string $role): string => $prefix === '' ? $role : $prefix.str_replace('_', '-', $role);

        return [$colors[$key('primary')], $colors[$key('accent')], $colors[$key('surface')], $colors[$key('ink')]];
    }
}
