<?php

namespace App\Support\Theme;

use App\Models\Media;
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

        $cover = CoverPhoto::for($site);

        // First, because the shop's own photo is the default PLAN §7 aims for.
        if ($cover !== null) {
            array_unshift($palettes, ['key' => ThemeCatalog::PALETTE_AUTO, 'label' => 'De tus fotos', 'swatch' => self::autoSwatch($site)]);
        }

        foreach (ThemeCatalog::PALETTES as $key => $palette) {
            $palettes[] = ['key' => $key, 'label' => $palette['label'], 'swatch' => self::swatch($palette['colors'])];
        }

        $custom = CustomPalette::clean($theme['custom'] ?? null);

        if ($custom !== null) {
            $palettes[] = ['key' => ThemeCatalog::PALETTE_CUSTOM, 'label' => $custom['name'], 'swatch' => self::swatch(CustomPalette::colors($custom))];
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
            'cover' => self::cover($site, $cover),
            'fonts' => $fonts,
            'gradients' => $gradients,
            'lights' => $lights,
            'choice' => self::choice($theme),
        ];
    }

    /**
     * @param  array<string, mixed>  $theme
     * @return array{palette: string, manual: string|null, custom: array{name: string, primary: string, accent: string, accent_2: string}|null, font: string, gradient: string, hero_light: string}
     */
    public static function choice(array $theme): array
    {
        $palette = $theme['palette'] ?? ThemeCatalog::PALETTE_ORIGINAL;
        $font = $theme['font'] ?? 'original';
        $gradient = $theme['gradient'] ?? 'original';

        return [
            'palette' => is_string($palette) ? $palette : ThemeCatalog::PALETTE_ORIGINAL,
            'manual' => ThemeTokens::hex($theme['manual'] ?? null),
            'custom' => CustomPalette::clean($theme['custom'] ?? null),
            'font' => is_string($font) ? $font : 'original',
            'gradient' => is_string($gradient) ? $gradient : 'original',
            'hero_light' => ThemeTokens::heroLight($theme),
        ];
    }

    /**
     * The draft's cover photo. The editor reads the colours of an older one stored without them.
     *
     * @return array{id: int, url: string, has_colors: bool}|null
     */
    public static function cover(Site $site, ?Media $cover = null): ?array
    {
        $cover ??= CoverPhoto::for($site);

        return $cover === null ? null : [
            'id' => $cover->id,
            'url' => $cover->url(),
            'has_colors' => PhotoPalette::clean($cover->palette) !== null,
        ];
    }

    /**
     * The palette "De tus fotos" would give now, or null while the cover photo has no colours.
     *
     * @return list<string>|null
     */
    public static function autoSwatch(Site $site): ?array
    {
        $colors = CoverPhoto::colors($site);

        return $colors === null ? null : self::swatch(DerivedPalette::from($colors['primary'], $colors['accent_hue']));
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
