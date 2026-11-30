<?php

namespace App\Support;

/**
 * The group's own logo and icons. They live in public/brand/, which git ignores, so a
 * fresh clone falls back to the generic files and the business art never reaches the repo.
 */
final class Brand
{
    public static function logo(): ?string
    {
        return self::asset('logo.svg');
    }

    public static function favicon(): ?string
    {
        return self::asset('favicon.svg');
    }

    public static function appleTouchIcon(): ?string
    {
        return self::asset('apple-touch-icon.png');
    }

    private static function asset(string $file): ?string
    {
        return is_file(public_path('brand/'.$file)) ? '/brand/'.$file : null;
    }
}
