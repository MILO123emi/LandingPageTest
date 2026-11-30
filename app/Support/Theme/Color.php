<?php

namespace App\Support\Theme;

/**
 * Colour maths for the theme: #RRGGBB, WCAG contrast and OKLCH (Björn Ottosson's OKLab),
 * which keeps lightness steps even across hues. Pure functions, no state.
 */
final class Color
{
    /** WCAG 2 contrast ratio between two #RRGGBB colours (1 to 21). */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(self::toLinear(...), self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** @return array{0: float, 1: float, 2: float} lightness 0–1, chroma, hue in degrees */
    public static function toOklch(string $hex): array
    {
        [$r, $g, $b] = array_map(self::toLinear(...), self::rgb($hex));

        $l = self::cbrt(0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b);
        $m = self::cbrt(0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b);
        $s = self::cbrt(0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b);

        $lightness = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        $hue = rad2deg(atan2($bb, $a));

        return [$lightness, sqrt($a * $a + $bb * $bb), $hue < 0 ? $hue + 360 : $hue];
    }

    /** OKLCH to #RRGGBB. Out-of-gamut colours lose chroma until they fit, keeping hue and lightness. */
    public static function fromOklch(float $lightness, float $chroma, float $hue): string
    {
        $lightness = max(0.0, min(1.0, $lightness));
        $chroma = max(0.0, $chroma);

        for ($i = 0; $i < 40; $i++) {
            $rgb = self::oklchToLinear($lightness, $chroma, $hue);

            if (min($rgb) >= -0.0001 && max($rgb) <= 1.0001) {
                break;
            }

            $chroma *= 0.9;
        }

        return sprintf('#%02X%02X%02X', ...array_map(
            fn (float $channel): int => (int) round(self::fromLinear(max(0.0, min(1.0, $channel))) * 255),
            self::oklchToLinear($lightness, $chroma, $hue),
        ));
    }

    /** Same hue and chroma, lightness moved by $step (negative = darker). */
    public static function shiftLightness(string $hex, float $step): string
    {
        [$l, $c, $h] = self::toOklch($hex);

        return self::fromOklch($l + $step, $c, $h);
    }

    /** @return array{0: int, 1: int, 2: int} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [(int) hexdec(substr($hex, 0, 2)), (int) hexdec(substr($hex, 2, 2)), (int) hexdec(substr($hex, 4, 2))];
    }

    /** @return array{0: float, 1: float, 2: float} */
    private static function oklchToLinear(float $lightness, float $chroma, float $hue): array
    {
        $a = $chroma * cos(deg2rad($hue));
        $b = $chroma * sin(deg2rad($hue));

        $l = ($lightness + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($lightness - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($lightness - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    private static function toLinear(int $channel): float
    {
        $c = $channel / 255;

        return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    }

    private static function fromLinear(float $c): float
    {
        return $c <= 0.0031308 ? 12.92 * $c : 1.055 * ($c ** (1 / 2.4)) - 0.055;
    }

    private static function cbrt(float $x): float
    {
        return $x < 0 ? -((-$x) ** (1 / 3)) : $x ** (1 / 3);
    }
}
