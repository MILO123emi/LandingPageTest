<?php

namespace App\Actions\Sites;

use App\Models\Site;
use App\Support\Theme\ThemeCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Writes one "Diseño" choice into the draft theme. Going back to what is published clears the
 * draft, so "Diseño" leaves the list of changes waiting to be published.
 */
final class SaveThemeDraft
{
    /** @param array<string, string> $changes validated by EditorThemeRequest */
    public static function handle(Site $site, array $changes): Site
    {
        return DB::transaction(function () use ($site, $changes): Site {
            /** @var Site $locked */
            $locked = Site::query()->lockForUpdate()->findOrFail($site->id);
            $published = $locked->theme ?? [];
            $theme = [...($locked->draft_theme ?? $published), ...$changes];

            if (($theme['palette'] ?? null) !== ThemeCatalog::PALETTE_MANUAL) {
                unset($theme['manual']);
            }

            $locked->forceFill(['draft_theme' => self::same($theme, $published) ? null : $theme])->save();

            return $locked;
        });
    }

    /**
     * Unset keys mean the default, so they match the default written out.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private static function same(array $a, array $b): bool
    {
        $defaults = ['palette' => ThemeCatalog::PALETTE_ORIGINAL, 'font' => 'original', 'gradient' => 'original', 'hero_light' => ThemeCatalog::DEFAULT_HERO_LIGHT];
        $a = [...$defaults, ...$a];
        $b = [...$defaults, ...$b];
        ksort($a);
        ksort($b);

        return $a == $b;
    }
}
