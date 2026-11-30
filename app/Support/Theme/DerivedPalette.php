<?php

namespace App\Support\Theme;

/**
 * Builds the whole palette from one main colour (PLAN §7, modes `manual` and `auto`): a
 * near-white background and near-black text tinted toward its hue, a light accent and a dark
 * second accent. Derived colours that fail ContrastGuard are stepped in lightness until they pass.
 */
final class DerivedPalette
{
    private const STEP = 0.02;

    /**
     * @param  string  $primary  #RRGGBB that already passes ContrastGuard::primaryReadable()
     * @param  float|null  $accentHue  hue for the accents (from a photo); null keeps a neighbour of the main hue
     * @return array<string, string> ThemeCatalog::ROLES => #RRGGBB
     */
    public static function from(string $primary, ?float $accentHue = null): array
    {
        [, $chroma, $hue] = Color::toOklch($primary);
        $tint = min($chroma, 0.12);
        $accentHue ??= fmod($hue + 35, 360);

        $colors = [
            'bg' => Color::fromOklch(0.985, $tint * 0.12, $hue),
            'surface' => Color::fromOklch(0.955, $tint * 0.3, $hue),
            'ink' => Color::fromOklch(0.23, $tint * 0.35, $hue),
            'muted' => Color::fromOklch(0.47, $tint * 0.3, $hue),
            'primary' => strtoupper($primary),
            'on_primary' => '#FFFFFF',
            'accent' => Color::fromOklch(0.86, max(0.06, min($chroma * 0.7, 0.13)), $accentHue),
            'accent_2' => Color::fromOklch(0.38, max(0.04, min($chroma * 0.6, 0.1)), fmod($accentHue + 120, 360)),
        ];

        // Darken text roles, lighten backgrounds, until every pair reads.
        $darken = ['ink', 'muted', 'accent_2'];
        $lighten = ['bg', 'surface', 'accent'];

        for ($i = 0; $i < 30 && ! ContrastGuard::readable($colors); $i++) {
            foreach (ContrastGuard::failures($colors) as $pair) {
                [$text, $background] = explode('/', $pair);

                if (in_array($text, $darken, true)) {
                    $colors[$text] = Color::shiftLightness($colors[$text], -self::STEP);
                } elseif (in_array($background, $lighten, true)) {
                    $colors[$background] = Color::shiftLightness($colors[$background], self::STEP);
                }
            }
        }

        return $colors;
    }
}
