<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Prints `data-*` attributes with every key and value escaped by e(). Unlike printing a
 * ComponentAttributeBag directly (which only backslashes quotes), this is safe for any text.
 */
final class HtmlAttributes
{
    /** @param array<string, string|int|null> $attributes */
    public static function render(array $attributes): HtmlString
    {
        $html = [];

        foreach ($attributes as $name => $value) {
            if ($value !== null) {
                $html[] = e($name).'="'.e((string) $value).'"';
            }
        }

        return new HtmlString(implode(' ', $html));
    }
}
