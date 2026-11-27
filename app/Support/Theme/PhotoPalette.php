<?php

namespace App\Support\Theme;

/**
 * Colours taken from a photo (PLAN §7, mode `auto`). The browser measures the six named
 * swatches (`media.palette`); this class cleans them and picks the main colour and the
 * accent hue. DerivedPalette builds the rest of the theme from those two.
 */
final class PhotoPalette
{
    public const SWATCHES = ['Vibrant', 'Muted', 'DarkVibrant', 'DarkMuted', 'LightVibrant', 'LightMuted'];

    /** Swatches covering less than this share of the measured pixels are specks, not the photo's colours. */
    private const MIN_SHARE = 0.03;

    /** Below this OKLCH chroma a colour reads as grey and gives no hue to the accent. */
    private const GREY = 0.04;

    /** An accent closer than this to the main hue is no contrast; a neighbour hue is used instead. */
    private const MIN_HUE_GAP = 40.0;

    private const STEP = 0.02;

    /**
     * Only the known swatch names, each with a #RRGGBB and a whole population. Anything else
     * is dropped, so what is stored is always safe to read back.
     *
     * @return array<string, array{hex: string, population: int}>|null
     */
    public static function clean(mixed $palette): ?array
    {
        if (! is_array($palette)) {
            return null;
        }

        $clean = [];

        foreach (self::SWATCHES as $name) {
            $swatch = $palette[$name] ?? null;
            $hex = is_array($swatch) ? ThemeTokens::hex($swatch['hex'] ?? null) : null;
            $population = is_array($swatch) && is_numeric($swatch['population'] ?? null) ? (int) $swatch['population'] : -1;

            if ($hex !== null && $population >= 0) {
                $clean[$name] = ['hex' => $hex, 'population' => min($population, 100_000_000)];
            }
        }

        return $clean === [] ? null : $clean;
    }

    /**
     * Main colour: the most colourful swatch with a real share of the photo, preferring
     * OKLCH lightness 0.35–0.65, then darkened in 0.02 steps until white text reads on it.
     * Accent hue: the colourful swatch farthest in hue from the main one.
     *
     * @return array{primary: string, accent_hue: float|null}|null
     */
    public static function pick(mixed $palette): ?array
    {
        $swatches = self::clean($palette);

        if ($swatches === null) {
            return null;
        }

        $total = max(1, array_sum(array_column($swatches, 'population')));
        $candidates = [];

        foreach ($swatches as $name => $swatch) {
            [$lightness, $chroma, $hue] = Color::toOklch($swatch['hex']);
            $share = (float) ($swatch['population'] / $total);
            $inBand = $lightness >= 0.35 && $lightness <= 0.65;
            // Colourful and common wins; a colour outside the band is kept only as a fallback.
            $score = $chroma * sqrt(max($share, 0.0001)) * ($inBand ? 1.0 : 0.6);
            $candidates[$name] = compact('lightness', 'chroma', 'hue', 'share', 'score') + ['hex' => $swatch['hex']];
        }

        $common = array_filter($candidates, fn (array $c): bool => $c['share'] >= self::MIN_SHARE);
        $pool = $common === [] ? $candidates : $common;
        uasort($pool, fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        $main = reset($pool);

        if ($main === false) {
            return null;
        }

        // A very dark or very light swatch is moved into the band before the contrast steps.
        $primary = Color::fromOklch(max(0.35, min(0.65, $main['lightness'])), $main['chroma'], $main['hue']);

        for ($i = 0; $i < 40 && ! ContrastGuard::primaryReadable($primary); $i++) {
            $primary = Color::shiftLightness($primary, -self::STEP);
        }

        return ['primary' => $primary, 'accent_hue' => self::accentHue($candidates, $main)];
    }

    /**
     * @param  array<string, array{lightness: float, chroma: float, hue: float, share: float, score: float, hex: string}>  $candidates
     * @param  array{lightness: float, chroma: float, hue: float, share: float, score: float, hex: string}  $main
     */
    private static function accentHue(array $candidates, array $main): ?float
    {
        if ($main['chroma'] < self::GREY) {
            return null;
        }

        $best = null;
        $gap = self::MIN_HUE_GAP;

        foreach ($candidates as $candidate) {
            if ($candidate['chroma'] < self::GREY) {
                continue;
            }

            $distance = abs(fmod($candidate['hue'] - $main['hue'] + 540, 360) - 180);

            if ($distance >= $gap) {
                $gap = $distance;
                $best = $candidate['hue'];
            }
        }

        return $best === null ? null : round($best, 1);
    }
}
